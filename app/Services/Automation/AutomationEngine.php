<?php

namespace App\Services\Automation;

use App\Jobs\ExecuteAutomation;
use App\Models as M;
use App\Services\AuditService;
use App\Services\Demo\DemoDataset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException as V;

class AutomationEngine
{
    public function install(M\Examination $exam): void
    {
        foreach (array_keys(config('automation.rules')) as $key) {
            M\AutomationRule::firstOrCreate(['examination_id' => $exam->id, 'key' => $key], ['mode' => 'semi', 'settings' => []]);
        }
    }

    public function discover(int $examId): void
    {
        if (! config('automation.enabled')) {
            return;
        }
        $exam = M\Examination::find($examId);
        if (! $exam || $exam->status === 'archived') {
            return;
        }
        M\AutomationRun::where('examination_id', $examId)->whereIn('status', ['queued', 'retrying'])->where('updated_at', '<', now()->subMinutes(15))->each(function ($run) {
            ExecuteAutomation::dispatch($run->id)->afterCommit();
        });
        // Rules are explicitly installed from the Automation Center: existing exams are opt-in.
        foreach (M\AutomationRule::where('examination_id', $examId)->where('enabled', true)->where('mode', '!=', 'manual')->get() as $rule) {
            if (app(LifecycleActions::class)->eligible($rule, $exam)) {
                $this->request($rule);
            }
        }
    }

    public function request(M\AutomationRule $rule, ?int $actor = null): ?M\AutomationRun
    {
        return DB::transaction(function () use ($rule, $actor) {
            $rule = M\AutomationRule::lockForUpdate()->findOrFail($rule->id);
            if (! config('automation.enabled') || ! $rule->enabled) {
                throw V::withMessages(['automation' => 'This automation is disabled.']);
            }
            $exam = $rule->examination;
            if ($exam->status === 'archived') {
                throw V::withMessages(['automation' => 'Archived examinations cannot run automation.']);
            }
            if (! $actor && $rule->mode === 'manual') {
                return null;
            }
            $actor ??= M\User::where('role', 'admin')->where('active', true)->when(DemoDataset::examination($exam), fn ($q) => DemoDataset::scopeUsers($q))->orderBy('id')->value('id');
            if (! $actor) {
                throw V::withMessages(['automation' => 'An active administrator is required.']);
            }
            $period = in_array($rule->key, ['remind', 'summary']) ? today()->toDateString() : 'lifecycle';
            $key = hash('sha256', $rule->id.':'.$period);
            $run = M\AutomationRun::firstOrCreate(['idempotency_key' => $key], [
                'automation_rule_id' => $rule->id, 'examination_id' => $exam->id,
                'academic_session_id' => $exam->academic_session_id, 'requested_by' => $actor,
                'configuration' => $rule->settings ?? [],
                'status' => $rule->mode === 'semi' ? 'awaiting_approval' : 'queued',
            ]);
            if (! $run->wasRecentlyCreated) {
                return $run;
            }
            if ($run->status === 'awaiting_approval') {
                DB::table('automation_approvals')->insert(['automation_run_id' => $run->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                app(AutomationNotices::class)->admins($exam, 'approval:'.$run->id, 'Automation approval requested', 'Review '.config('automation.rules.'.$rule->key.'.name').' for '.$exam->name.'.');
            } else {
                ExecuteAutomation::dispatch($run->id)->afterCommit();
            }
            app(AuditService::class)->record('automation.requested', $run, ['rule' => $rule->key]);

            return $run;
        });
    }

    public function decide(M\AutomationRun $run, int $actor, bool $approve, string $reason): void
    {
        DB::transaction(function () use ($run, $actor, $approve, $reason) {
            $this->administrator($actor);
            $run = M\AutomationRun::lockForUpdate()->findOrFail($run->id);
            if ($run->status !== 'awaiting_approval') {
                throw V::withMessages(['automation' => 'This request has already been decided.']);
            }
            DB::table('automation_approvals')->where('automation_run_id', $run->id)->where('status', 'pending')->update([
                'status' => $approve ? 'approved' : 'rejected', 'decided_by' => $actor, 'reason' => $reason, 'decided_at' => now(), 'updated_at' => now(),
            ]);
            $run->update(['status' => $approve ? 'queued' : 'cancelled', 'requested_by' => $actor]);
            app(AuditService::class)->record('automation.'.($approve ? 'approved' : 'rejected'), $run, ['reason' => $reason]);
            if ($approve) {
                ExecuteAutomation::dispatch($run->id)->afterCommit();
            }
        });
    }

    public function retry(M\AutomationRun $run): void
    {
        DB::transaction(function () use ($run) {
            $run = M\AutomationRun::lockForUpdate()->findOrFail($run->id);
            if ($run->status !== 'failed') {
                throw V::withMessages(['automation' => 'Only failed runs may be retried.']);
            }
            if ($run->batch_id && ($batch = Bus::findBatch($run->batch_id)) && $batch->pendingJobs > 0 && ! $batch->cancelled()) {
                throw V::withMessages(['automation' => 'Cancel or finish the outstanding card batch first.']);
            }
            $run->update(['status' => 'queued', 'error' => null]);
            app(AuditService::class)->record('automation.retried', $run);
            ExecuteAutomation::dispatch($run->id)->afterCommit();
        });
    }

    public function execute(int $id): void
    {
        $old = Auth::user();
        try {
            DB::transaction(function () use ($id) {
                $run = M\AutomationRun::lockForUpdate()->findOrFail($id);
                if (! in_array($run->status, ['queued', 'retrying'])) {
                    return;
                }
                $rule = M\AutomationRule::lockForUpdate()->findOrFail($run->automation_rule_id);
                $exam = M\Examination::lockForUpdate()->findOrFail($run->examination_id);
                if (! config('automation.enabled') || ! $rule->enabled || $exam->status === 'archived') {
                    $run->update(['status' => 'cancelled', 'finished_at' => now()]);

                    return;
                }
                if ($exam->academic_session_id !== $run->academic_session_id || $rule->examination_id !== $exam->id) {
                    throw V::withMessages(['automation' => 'Academic context changed; create a new request.']);
                }
                if (DB::table('automation_approvals')->where('automation_run_id', $id)->where('status', '!=', 'approved')->exists()) {
                    throw V::withMessages(['automation' => 'Administrator approval is required.']);
                }
                $actor = $this->administrator($run->requested_by);
                Auth::setUser($actor);
                $run->update(['status' => 'running', 'started_at' => now(), 'attempts' => $run->attempts + 1, 'error' => null]);
                $details = app(LifecycleActions::class)->execute($rule->key, $exam, $run);
                DB::table('automation_run_steps')->updateOrInsert(['automation_run_id' => $id, 'key' => $rule->key], ['status' => 'completed', 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
                $run->update(['status' => $rule->key === 'admit' ? 'waiting_batch' : 'completed', 'details' => $details, 'finished_at' => $rule->key === 'admit' ? null : now()]);
                app(AuditService::class)->record('automation.executed', $run, ['rule' => $rule->key]);
            }, 3);
        } catch (\Throwable $e) {
            M\AutomationRun::whereKey($id)->increment('attempts');
            DB::table('automation_run_steps')->updateOrInsert(['automation_run_id' => $id, 'key' => 'execution_failure'], ['status' => 'failed', 'details' => json_encode(['message' => 'Prerequisite validation or execution failed; no official approval was bypassed.']), 'created_at' => now(), 'updated_at' => now()]);
            M\AutomationRun::whereKey($id)->whereIn('status', ['queued', 'retrying', 'running'])->update(['status' => 'retrying', 'error' => 'Execution failed. Review prerequisites and worker logs; sensitive error details are withheld.']);
            // Do not serialize raw database errors / student data into failed_jobs.
            throw new \RuntimeException('Automation execution failed; check examination prerequisites.');
        } finally {
            $old ? Auth::setUser($old) : Auth::forgetUser();
        }
    }

    public function fail(int $id): void
    {
        $run = M\AutomationRun::find($id);
        if (! $run || in_array($run->status, ['completed', 'cancelled'])) {
            return;
        }
        $run->update(['status' => 'failed', 'finished_at' => now(), 'error' => 'Automatic retries exhausted or worker interrupted. Review prerequisites before retrying.']);
        app(AutomationNotices::class)->admins($run->examination, 'failed:'.$id, 'Automation failed', 'Automation run #'.$id.' needs attention.');
    }

    private function administrator(?int $id): M\User
    {
        return M\User::whereKey($id)->where('role', 'admin')->where('active', true)->firstOrFail();
    }
}
