<?php

namespace Tests\Feature;

use App\Models as M;
use App\Services\AI;
use App\Services\SchedulingService;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenAI\Laravel\Facades\OpenAI;
use Tests\Fixture;
use Tests\TestCase;

class OfflineAiTest extends TestCase
{
    use Fixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['openai.api_key' => '', 'ai.demo_fallback' => true, 'queue.default' => 'sync']);
        OpenAI::fake([]);
    }

    public function test_offline_date_sheet_uses_database_capacity_availability_and_configured_times(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin']);
        Settings::set('university.slots', ['10:30']);
        M\RoomUnavailability::create(['room_id' => $f['room']->id, 'starts_at' => '2026-09-01 00:00', 'ends_at' => '2027-02-01 00:00', 'reason' => 'Repairs']);
        $result = app(AI\DateSheetService::class)->generate($f['exam'], null, $f['admin']->id);
        $this->assertSame([], $result['errors']);
        $entry = $result['proposal']['entries'][0];
        $this->assertSame([$f['room2']->id], $entry['room_ids']);
        $this->assertStringEndsWith('10:30', $entry['starts_at']);
        $this->assertDatabaseCount('schedule_entries', 0);
    }

    public function test_offline_duties_skip_unavailable_teachers(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin']);
        app(SchedulingService::class)->schedule($f['ec'], $f['room']->id, '2026-10-14 09:00');
        M\TeacherAvailability::create(['teacher_id' => $f['teacher']->id, 'starts_at' => '2026-10-14 08:00', 'ends_at' => '2026-10-14 12:00', 'available' => false, 'reason' => 'Leave']);
        $result = app(AI\DutyAiService::class)->generate($f['exam'], $f['admin']->id);
        $this->assertSame([], $result['errors']);
        $this->assertSame($f['replacement']->id, $result['proposal']['duties'][0]['teacher_id']);
        $this->assertDatabaseCount('duty_assignments', 0);
    }

    public function test_historical_papers_are_not_offered_for_manual_or_ai_assignment(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin']);
        app(SchedulingService::class)->schedule($f['ec'], $f['room']->id, '2026-10-14 09:00');
        $entry = $f['ec']->fresh()->schedule;
        $f['exam']->update(['status' => 'archived']);
        $this->assertSame([], app(AI\DutyAiService::class)->context($f['exam'])['slots']);
        $this->get('/admin/invigilation')->assertOk()->assertSee('No upcoming papers are available for assignment.')->assertDontSee('data-route-form="/workflow/duty/"', false);
        $f['exam']->update(['status' => 'draft']);
        $entry->update(['starts_at' => now()->subHours(3), 'ends_at' => now()->subHour()]);
        $this->assertSame([], app(AI\DutyAiService::class)->context($f['exam'])['slots']);
        $this->get('/admin/invigilation')->assertOk()->assertSee('Schedule upcoming papers');
        $this->post('/workflow/duty/'.$entry->id, ['teacher_id' => $f['teacher']->id])->assertSessionHasErrors('duty');
        $this->assertDatabaseCount('duty_assignments', 0);
    }

    public function test_offline_commands_recognize_missing_marks_and_named_examinations(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin']);
        $service = app(AI\CommandService::class);
        $this->assertSame('missing_marks', $service->interpret('Who has not submitted marks?', $f['admin'])['action']);
        $this->assertStringContainsString('CS301', implode(' ', $service->missingMarks($f['admin'])));
        $out = $service->interpret('Generate a date sheet for Final test', $f['admin']);
        $this->assertSame('datesheet', $out['action']);
        $this->assertSame($f['exam']->id, $out['exam_id']);
        $this->assertSame('triage_recheck', $service->interpret('Review rechecking requests', $f['admin'])['action']);
    }

    public function test_offline_seating_uses_enrolled_students_and_allocated_rooms(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin']);
        app(SchedulingService::class)->schedule($f['ec'], $f['room2']->id, '2026-10-14 09:00');
        $entry = $f['ec']->fresh()->schedule;
        $result = app(AI\SeatingAiService::class)->generate($entry, $f['admin']->id);
        $this->assertSame([], $result['errors']);
        $assignments = collect($result['proposal']['assignments']);
        $this->assertEqualsCanonicalizing([$f['student']->id, $f['other']->id], $assignments->pluck('student_id')->all());
        $this->assertSame([$f['room2']->id], $assignments->pluck('room_id')->unique()->values()->all());
        $this->assertSame(2, $assignments->pluck('seat_number')->unique()->count());
        $this->assertDatabaseCount('seat_assignments', 0);
    }

    public function test_offline_report_respects_named_exam_and_department(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin']);
        $plan = app(AI\ReportAiService::class)->plan('Pass rate by course for Final test in IT', $f['admin']);
        $this->assertSame('pass_rate', $plan['metric']);
        $this->assertSame($f['exam']->id, $plan['examination_id']);
        $this->assertSame('IT', $plan['department_code']);
    }
}
