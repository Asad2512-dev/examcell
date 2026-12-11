<?php

namespace App\Http\Controllers;

use App\Models as M;
use App\Services\AcademicContext;
use App\Services\AuditService;
use App\Services\Automation\AutomationEngine;
use App\Services\Automation\LifecycleActions;
use App\Services\Automation\Readiness;
use App\Services\Demo\DemoDataset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException as V;

class AutomationController
{
    private function exam(int $id): M\Examination
    {
        return app(AcademicContext::class)->apply(M\Examination::query())->findOrFail($id);
    }

    public function index(Request $request)
    {
        $exams = app(AcademicContext::class)->apply(M\Examination::query())->where('status', '!=', 'archived')->latest('id')->get();
        $exam = $request->filled('exam') ? $this->exam($request->integer('exam')) : (DemoDataset::user($request->user()) ? ($exams->firstWhere('name', 'FYP DEMO — Upcoming Finals') ?? $exams->first()) : $exams->first());
        $rules = $exam ? M\AutomationRule::where('examination_id', $exam->id)->get() : collect();
        $query = M\AutomationRun::whereIn('examination_id', $exams->pluck('id'));
        if ($exam) {
            $query->where('examination_id', $exam->id);
        }
        $counts = (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $pending = (clone $query)->where('status', 'awaiting_approval')->with('rule')->latest()->get();
        $recent = (clone $query)->with('rule')->latest()->limit(8)->get();
        $history = (clone $query)->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('search'), fn ($q) => $q->whereHas('rule', fn ($q) => $q->whereIn('key', collect(config('automation.rules'))->filter(fn ($definition, $key) => str_contains(strtolower($key.' '.$definition['name']), strtolower($request->string('search')->toString())))->keys())))->with('rule', 'examination')->latest()->paginate(20)->withQueryString();
        $readiness = $exam ? app(Readiness::class)->forExam($exam) : null;
        $summary = $exam ? app(LifecycleActions::class)->summary($exam) : null;
        $papers = $exam?->courses()->with('course', 'section')->get() ?? collect();
        $tab = in_array($request->query('tab'), ['rules', 'history']) ? $request->query('tab') : 'overview';

        return view('admin.automation', compact('exam', 'exams', 'rules', 'counts', 'pending', 'recent', 'history', 'readiness', 'summary', 'papers', 'tab'));
    }

    public function install(Request $request, M\Examination $exam)
    {
        $exam = $this->exam($exam->id);
        app(AutomationEngine::class)->install($exam);
        app(AuditService::class)->record('automation.installed', $exam);

        return back()->with('status', 'Predefined rules added in Semi-Automatic mode.');
    }

    public function rule(Request $request, M\AutomationRule $rule)
    {
        $this->exam($rule->examination_id);
        $data = $request->validate(['action' => 'required|in:save,run', 'enabled' => 'sometimes|boolean', 'mode' => 'sometimes|in:manual,semi,automatic', 'starts_on' => 'nullable|date', 'days' => 'nullable|integer|between:1,90', 'ai_advice' => 'sometimes|boolean', 'reserve_required' => 'sometimes|boolean', 'reminder_days' => 'nullable|array', 'reminder_days.*' => 'integer|in:7,3,1']);
        if ($data['action'] === 'run') {
            app(AutomationEngine::class)->request($rule, $request->user()->id);
        } else {
            DB::transaction(function () use ($rule, $data, $request) {
                $rule = M\AutomationRule::lockForUpdate()->findOrFail($rule->id);
                $rule->update(['enabled' => $request->boolean('enabled'), 'mode' => $data['mode'] ?? $rule->mode, 'settings' => array_merge($rule->settings ?? [], array_intersect_key($data, array_flip(['starts_on', 'days', 'reserve_required', 'reminder_days', 'ai_advice'])), $rule->key === 'remind' && $request->has('mode') ? ['reminder_days' => array_map('intval', $data['reminder_days'] ?? [])] : [])]);
                app(AuditService::class)->record('automation.rule_updated', $rule, $rule->only('enabled', 'mode', 'settings'));
            });
        }

        return back()->with('status', $data['action'] === 'run' ? 'Execution requested. Semi-Automatic tasks await approval.' : 'Rule saved.');
    }

    public function run(Request $request, M\AutomationRun $run, string $action)
    {
        $this->exam($run->examination_id);
        $engine = app(AutomationEngine::class);
        if ($action === 'retry') {
            $engine->retry($run);
        } elseif ($action === 'cancel') {
            DB::transaction(function () use ($run) {
                $run = M\AutomationRun::lockForUpdate()->findOrFail($run->id);
                if (! in_array($run->status, ['queued', 'retrying', 'awaiting_approval', 'waiting_batch', 'failed'])) {
                    throw V::withMessages(['automation' => 'This execution cannot be cancelled.']);
                }
                if ($run->batch_id) {
                    Bus::findBatch($run->batch_id)?->cancel();
                }
                $run->update(['status' => 'cancelled', 'finished_at' => now()]);
                DB::table('automation_approvals')->where('automation_run_id', $run->id)->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]);
                app(AuditService::class)->record('automation.cancelled', $run);
            });
        } else {
            $data = $request->validate(['reason' => 'required|string|min:5|max:1000']);
            $engine->decide($run, $request->user()->id, $action === 'approve', $data['reason']);
        }

        return back()->with('status', 'Execution updated.');
    }

    public function reopen(Request $request, M\ExamCourse $course)
    {
        $this->exam($course->examination_id);
        $data = $request->validate(['reason' => 'required|string|min:10|max:1000', 'until' => 'required|date|after:now']);
        DB::transaction(function () use ($course, $data) {
            M\Examination::whereKey($course->examination_id)->lockForUpdate()->firstOrFail();
            if (in_array($course->examination->batch?->status, ['approved', 'published'])) {
                throw V::withMessages(['marks' => 'Approved results require the existing correction workflow.']);
            }
            $course->update(['marks_reopened_until' => $data['until']]);
            app(AuditService::class)->record('marks.reopened', $course, $data);
        });

        return back()->with('status', 'Marks entry reopened until the recorded time. Submitted marks still require returning for correction.');
    }

    public function lock(Request $request, M\ExamCourse $course)
    {
        $this->exam($course->examination_id);
        $request->validate(['enabled' => 'required|boolean']);
        $course->update(['lock_marks_after_deadline' => $request->boolean('enabled')]);
        app(AuditService::class)->record('marks.deadline_lock_configured', $course, ['enabled' => $course->lock_marks_after_deadline]);

        return back()->with('status', 'Deadline locking updated.');
    }

    public function schedule(Request $request, M\ResultBatch $batch)
    {
        $this->exam($batch->examination_id);
        $data = $request->validate(['publish_at' => 'nullable|date|after:now']);
        DB::transaction(function () use ($batch, $data) {
            $batch = M\ResultBatch::lockForUpdate()->findOrFail($batch->id);
            if ($batch->status !== 'approved') {
                throw V::withMessages(['results' => 'Only approved results can be scheduled.']);
            }
            $batch->update(['publish_at' => $data['publish_at'] ?? null]);
            app(AuditService::class)->record('results.publication_scheduled', $batch, $data);
        });

        return back()->with('status', 'Publication time saved. Enable the publication rule to release results at that time.');
    }
}
