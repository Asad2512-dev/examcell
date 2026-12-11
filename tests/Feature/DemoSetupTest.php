<?php

namespace Tests\Feature;

use App\Jobs\DiscoverExaminationAutomation;
use App\Models as M;
use App\Notifications\WorkflowNotice;
use App\Services as S;
use App\Services\Demo\DemoDataset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixture;
use Tests\TestCase;

class DemoSetupTest extends TestCase
{
    use Fixture, RefreshDatabase;

    public function test_demo_queue_is_isolated_from_normal_examinations(): void
    {
        $f = $this->fixture();
        $this->assertNull((new DiscoverExaminationAutomation($f['exam']->id))->queue);
        $f['exam']->update(['name' => 'FYP DEMO — Isolated test']);
        $this->assertSame('examcell-demo', (new DiscoverExaminationAutomation($f['exam']->id))->queue);
    }

    public function test_demo_notices_do_not_reach_existing_administrators(): void
    {
        $f = $this->fixture();
        $f['exam']->update(['name' => 'FYP DEMO — Isolation test']);
        $demo = M\User::create(['name' => 'Demo', 'email' => 'admin'.DemoDataset::DOMAIN, 'role' => 'admin', 'password' => 'LocalTesting2026!']);
        app(S\Automation\AutomationNotices::class)->admins($f['exam'], 'demo-isolation', 'Examination summary', 'Synthetic counts');
        $this->assertSame(0, $f['admin']->notifications()->count());
        $this->assertSame(1, $demo->notifications()->count());
    }

    public function test_demo_account_email_is_never_sent_even_when_email_is_enabled(): void
    {
        $f = $this->fixture();
        config(['automation.email' => true]);
        $f['student']->update(['email' => 'student'.DemoDataset::DOMAIN]);
        $channels = (new WorkflowNotice('Examination summary', 'Demo'))->via($f['student']);
        $this->assertSame(['database'], $channels);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_scheduling_can_be_constrained_to_reserved_demo_rooms(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['admin']);
        $entries = app(S\SchedulingService::class)->generate($f['exam'], '2026-10-14', 2, [$f['room']->id]);
        $this->assertCount(1, $entries);
        $this->assertSame([$f['room']->id], $entries[0]->allocatedRooms()->pluck('id')->all());
    }

    public function test_setup_is_refused_outside_local_or_testing(): void
    {
        $this->app->instance('env', 'production');
        $this->artisan('examcell:demo-setup')->expectsOutput('Demo setup is local/testing only.')->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}
