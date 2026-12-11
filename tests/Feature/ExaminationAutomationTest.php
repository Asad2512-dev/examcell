<?php

namespace Tests\Feature;

use App\Models as M;
use App\Notifications\WorkflowNotice;
use App\Services as S;
use App\Services\Automation\AutomationEngine;
use App\Services\Automation\AutomationNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Fixture;
use Tests\TestCase;

class ExaminationAutomationTest extends TestCase
{
    use Fixture, RefreshDatabase;

    private function rule(array $f, string $key, string $mode = 'automatic'): M\AutomationRule
    {
        return M\AutomationRule::create(['examination_id' => $f['exam']->id, 'key' => $key, 'mode' => $mode, 'settings' => ['starts_on' => '2026-10-14', 'days' => 14]]);
    }

    public function test_default_rules_are_idempotent_and_semi_automatic(): void
    {
        $f = $this->fixture();
        $engine = app(AutomationEngine::class);
        $engine->install($f['exam']);
        $engine->install($f['exam']);
        $this->assertSame(count(config('automation.rules')), M\AutomationRule::count());
        $this->assertSame(0, M\AutomationRule::where('mode', '!=', 'semi')->count());
    }

    public function test_semi_mode_needs_recorded_approval_and_deduplicates_requests(): void
    {
        Bus::fake();
        $f = $this->fixture();
        $rule = $this->rule($f, 'prepare', 'semi');
        $engine = app(AutomationEngine::class);
        $run = $engine->request($rule, $f['admin']->id);
        $this->assertSame($run->id, $engine->request($rule)->id);
        $engine->execute($run->id);
        $this->assertFalse($f['ec']->fresh()->schedule()->exists());
        $engine->decide($run, $f['admin']->id, true, 'Ready to prepare');
        $engine->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertNotNull($f['ec']->fresh()->schedule);
        $this->assertSame('draft', $f['exam']->fresh()->status);
    }

    public function test_disabled_rule_cannot_be_requested(): void
    {
        $f = $this->fixture();
        $rule = $this->rule($f, 'summary');
        $rule->update(['enabled' => false]);
        $this->expectException(ValidationException::class);
        app(AutomationEngine::class)->request($rule, $f['admin']->id);
    }

    public function test_disabling_rule_cancels_already_queued_execution(): void
    {
        Bus::fake();
        $f = $this->fixture();
        $rule = $this->rule($f, 'prepare');
        $engine = app(AutomationEngine::class);
        $run = $engine->request($rule, $f['admin']->id);
        $rule->update(['enabled' => false]);
        $engine->execute($run->id);
        $this->assertSame('cancelled', $run->fresh()->status);
    }

    public function test_manual_mode_is_ignored_by_discovery(): void
    {
        Bus::fake();
        $f = $this->fixture();
        $rule = $this->rule($f, 'summary', 'manual');
        app(AutomationEngine::class)->discover($f['exam']->id);
        $this->assertSame(0, M\AutomationRun::count());
        app(AutomationEngine::class)->request($rule, $f['admin']->id);
        $this->assertSame(1, M\AutomationRun::count());
    }

    public function test_arrangements_reuse_services_and_prepare_department_reserve(): void
    {
        Bus::fake();
        $f = $this->fixture();
        $this->actingAs($f['admin']);
        app(S\SchedulingService::class)->schedule($f['ec'], $f['room']->id, '2026-10-14 09:00');
        app(S\SchedulingService::class)->transition($f['exam'], 'approved');
        $engine = app(AutomationEngine::class);
        $run = $engine->request($this->rule($f, 'arrange'), $f['admin']->id);
        $engine->execute($run->id);
        $this->assertSame(2, M\SeatAssignment::count());
        $this->assertSame(1, M\DutyAssignment::where('reserve', true)->count());
        $this->assertSame('approved', $f['exam']->fresh()->status);
    }

    public function test_accessible_seats_are_required_and_reserved_first(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin']);
        $f['student']->profile->update(['special_needs' => true]);
        $f['room']->update(['accessible_seats' => [2]]);
        $entry = app(S\SchedulingService::class)->schedule($f['ec'], $f['room']->id, '2026-10-14 09:00');
        $plan = app(S\SeatingService::class)->allocate($entry, $f['admin']->id);
        $this->assertSame(2, $plan->seats()->where('student_id', $f['student']->id)->value('seat_number'));
    }

    public function test_deadline_locks_teacher_and_administrator_reopens_with_reason(): void
    {
        $f = $this->fixture();
        $this->publish($f);
        $f['ec']->update(['marks_due_at' => now()->subHour(), 'lock_marks_after_deadline' => true]);
        $this->actingAs($f['teacher']);
        try {
            app(S\MarksService::class)->save($f['ec']->fresh(), [], $f['teacher']->id);
            $this->fail('Teacher was not locked');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('locked after', $e->getMessage());
        }
        $this->actingAs($f['admin'])->post('/admin/automation/papers/'.$f['ec']->id.'/reopen', ['until' => now()->addDay()->toDateTimeString(), 'reason' => 'Extension approved by examination office'])->assertRedirect();
        $this->actingAs($f['teacher']);
        app(S\MarksService::class)->save($f['ec']->fresh(), [], $f['teacher']->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marks.reopened']);
    }

    public function test_marks_reminders_are_deduplicated(): void
    {
        Bus::fake();
        Notification::fake();
        $f = $this->fixture();
        $f['ec']->update(['marks_due_at' => now()->addDays(3)]);
        $engine = app(AutomationEngine::class);
        $run = $engine->request($this->rule($f, 'remind'), $f['admin']->id);
        $engine->execute($run->id);
        $engine->execute($run->id);
        Notification::assertSentToTimes($f['teacher'], WorkflowNotice::class, 1);
        $this->assertSame(1, DB::table('automation_deliveries')->where('user_id', $f['teacher']->id)->count());
    }

    public function test_unapproved_results_never_publish_and_failed_run_is_retryable(): void
    {
        Bus::fake();
        $f = $this->fixture();
        $engine = app(AutomationEngine::class);
        $run = $engine->request($this->rule($f, 'publish'), $f['admin']->id);
        try {
            $engine->execute($run->id);
        } catch (\RuntimeException) {
        }
        $engine->fail($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        $engine->retry($run->fresh());
        $this->assertSame('queued', $run->fresh()->status);
        $this->assertNull($f['exam']->fresh()->batch);
    }

    public function test_complete_marks_generate_draft_results_using_existing_grading(): void
    {
        Bus::fake();
        $f = $this->fixture();
        $this->publish($f);
        $this->submitted($f);
        $engine = app(AutomationEngine::class);
        $run = $engine->request($this->rule($f, 'results'), $f['admin']->id);
        $engine->execute($run->id);
        $this->assertSame('draft', $f['exam']->fresh()->batch->status);
        $this->assertDatabaseHas('calculated_results', ['student_id' => $f['student']->id, 'grade' => 'A']);
    }

    public function test_approved_due_results_publish_through_existing_transition(): void
    {
        Bus::fake();
        $f = $this->fixture();
        $this->publish($f);
        $this->submitted($f);
        $this->actingAs($f['admin']);
        $service = app(S\ResultsService::class);
        $batch = $service->calculate($f['exam']->fresh());
        foreach (['submitted', 'under_review', 'approved'] as $status) {
            $service->transition($batch, $status, $f['admin']->id);
        }
        $batch->refresh()->update(['publish_at' => now()->subMinute()]);
        $engine = app(AutomationEngine::class);
        $run = $engine->request($this->rule($f, 'publish'), $f['admin']->id);
        $engine->execute($run->id);
        $this->assertSame('published', $batch->fresh()->status);
    }

    public function test_roles_and_academic_context_are_enforced(): void
    {
        $f = $this->fixture();
        $rule = $this->rule($f, 'summary');
        $this->actingAs($f['teacher'])->get('/admin/automation')->assertForbidden();
        $this->actingAs($f['student'])->post('/admin/automation/rules/'.$rule->id, ['action' => 'run'])->assertForbidden();
        $otherSession = M\AcademicSession::create(['name' => 'Other', 'starts_on' => '2027-01-01', 'ends_on' => '2027-06-01']);
        $this->actingAs($f['admin'])->withSession([S\AcademicContext::SESSION_KEY => ['user_id' => $f['admin']->id, 'session_id' => $otherSession->id]])->post('/admin/automation/rules/'.$rule->id, ['action' => 'run'])->assertNotFound();
    }

    public function test_automation_pages_render_real_data(): void
    {
        $f = $this->fixture();
        app(AutomationEngine::class)->install($f['exam']);
        foreach (['overview', 'rules', 'history'] as $tab) {
            $this->actingAs($f['admin'])->get('/admin/automation?exam='.$f['exam']->id.'&tab='.$tab)->assertOk()->assertSee('Automation');
        }
    }

    public function test_missing_accessible_seats_roll_back_seating(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin']);
        $f['student']->profile->update(['special_needs' => true]);
        $entry = app(S\SchedulingService::class)->schedule($f['ec'], $f['room']->id, '2026-10-14 09:00');
        try {
            app(S\SeatingService::class)->allocate($entry, $f['admin']->id);
            $this->fail('Accessible seating must be configured');
        } catch (ValidationException) {
            $this->assertSame(0, M\SeatingPlan::count());
        }
    }

    public function test_invalid_stored_marks_cannot_generate_official_results(): void
    {
        $f = $this->fixture();
        $this->publish($f);
        $this->submitted($f);
        M\Mark::where('student_id', $f['student']->id)->update(['score' => 999]);
        $this->actingAs($f['admin']);
        $this->expectException(ValidationException::class);
        app(S\ResultsService::class)->calculate($f['exam']->fresh());
    }

    public function test_changed_session_is_rejected_at_execution(): void
    {
        Bus::fake();
        $f = $this->fixture();
        $engine = app(AutomationEngine::class);
        $run = $engine->request($this->rule($f, 'summary'), $f['admin']->id);
        $session = M\AcademicSession::create(['name' => 'Other session', 'starts_on' => '2026-01-01', 'ends_on' => '2027-01-01']);
        $f['exam']->update(['academic_session_id' => $session->id]);
        try {
            $engine->execute($run->id);
            $this->fail('Context change accepted');
        } catch (\RuntimeException) {
            $this->assertSame('retrying', $run->fresh()->status);
        }
    }

    public function test_notification_preferences_are_honored(): void
    {
        $f = $this->fixture();
        S\Settings::set('notify.reminders', false);
        app(AutomationNotices::class)->send($f['exam'], $f['teacher'], 'preference-test', 'Marks submission reminder', 'Due soon', '/teacher/marks-entry');
        $this->assertSame(0, $f['teacher']->notifications()->count());
    }

    public function test_horizon_requires_redis_and_an_active_administrator(): void
    {
        $f = $this->fixture();
        config(['queue.default' => 'database']);
        $this->actingAs($f['admin'])->get('/horizon')->assertForbidden();
        config(['queue.default' => 'redis']);
        $this->actingAs($f['teacher'])->get('/horizon')->assertForbidden();
        $this->actingAs($f['student'])->get('/horizon')->assertForbidden();
        $this->actingAs($f['admin'])->get('/horizon')->assertOk();
    }
}
