<?php

namespace App\Services\Automation;

use App\Jobs\DiscoverExaminationAutomation;
use App\Jobs\FinishAutomationAdmits;
use App\Jobs\GenerateAutomationAdmit;
use App\Jobs\GenerateAutomationAdvice;
use App\Models as M;
use App\Services as S;
use App\Services\Demo\DemoDataset;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException as V;

class LifecycleActions
{
    public function eligible(M\AutomationRule $rule, M\Examination $exam): bool
    {
        return match ($rule->key) {
            'prepare' => $exam->status === 'draft' && $exam->courses()->exists() && ! $this->preparationIssues($exam),
            'arrange' => $exam->status === 'approved',
            'admit' => $exam->status === 'published' && $exam->admit_enabled,
            'results' => $exam->status === 'published' && ! $exam->batch && ! app(S\ResultsService::class)->complete($exam),
            'publish' => $exam->batch?->status === 'approved' && $exam->batch?->publish_at && $exam->batch->publish_at->lte(now()),
            'remind', 'summary' => true,
            default => false,
        };
    }

    public function preparationIssues(M\Examination $exam): array
    {
        $issues = [];
        if ($exam->gradingScheme?->status !== 'approved') {
            $issues[] = 'Approve the grading scheme.';
        }
        if (! $exam->courses()->exists()) {
            $issues[] = 'Add examination papers.';
        }
        if (! M\Room::where('active', true)->exists()) {
            $issues[] = 'Add active examination rooms.';
        }
        foreach ($exam->courses()->with('section.semester')->get() as $course) {
            if ($course->section?->semester?->academic_session_id !== $exam->academic_session_id) {
                $issues[] = 'A paper belongs to another academic session.';
            }
            if (! $course->eligible()->exists()) {
                $issues[] = 'Paper #'.$course->id.' has no eligible students.';
            }
            if (! M\TeacherAssignment::where('course_id', $course->course_id)->where('section_id', $course->section_id)->whereHas('teacher', fn ($q) => $q->where('active', true))->exists()) {
                $issues[] = 'Paper #'.$course->id.' needs an active teacher.';
            }
            if (bccomp((string) $course->components()->sum('weight'), '100', 2) !== 0) {
                $issues[] = 'Paper #'.$course->id.' needs component weights totaling 100%.';
            }
        }

        return $issues;
    }

    public function execute(string $key, M\Examination $exam, M\AutomationRun $run): array
    {
        $settings = $run->configuration;
        switch ($key) {
            case 'prepare':
                if ($exam->status !== 'draft') {
                    throw V::withMessages(['automation' => 'Only draft examinations can be scheduled.']);
                }
                if ($issues = $this->preparationIssues($exam)) {
                    throw V::withMessages(['automation' => $issues]);
                }
                $from = $settings['starts_on'] ?? now()->addDay()->toDateString();
                $entries = app(S\SchedulingService::class)->generate($exam, $from, (int) ($settings['days'] ?? 14), $settings['room_ids'] ?? null);
                app(AutomationNotices::class)->admins($exam, 'draft-ready:'.$run->id, 'Date sheet ready for review', $exam->name.' has a draft date sheet. Review and approve it in Examinations.');

                return ['generated_papers' => count($entries)];
            case 'arrange':
                if ($exam->status !== 'approved') {
                    throw V::withMessages(['automation' => 'Approve the complete date sheet first.']);
                }
                $seated = $duties = 0;
                foreach ($exam->courses()->with('schedule')->get() as $course) {
                    $entry = $course->schedule;
                    if (! $entry) {
                        throw V::withMessages(['automation' => 'Every paper needs a schedule.']);
                    }
                    if (! $entry->seatingPlan) {
                        app(S\SeatingService::class)->allocate($entry, $run->requested_by);
                        $seated++;
                    }
                    foreach ($entry->allocatedRooms() as $room) {
                        if (! $entry->duties()->where('room_id', $room->id)->where('reserve', false)->where('status', 'assigned')->exists()) {
                            $candidate = $this->teacher($entry, false);
                            if (! $candidate) {
                                throw V::withMessages(['automation' => 'Insufficient available department teachers.']);
                            }
                            app(S\DutyService::class)->assign($entry, $candidate->id, false, $room->id);
                            $duties++;
                        }
                    }
                    if (($settings['reserve_required'] ?? true) && ! $entry->duties()->where('reserve', true)->where('status', 'assigned')->exists()) {
                        $candidate = $this->teacher($entry, true);
                        if (! $candidate) {
                            throw V::withMessages(['automation' => 'No available department reserve; configure reserve staff or change the rule.']);
                        }
                        app(S\DutyService::class)->assign($entry, $candidate->id, true);
                        $duties++;
                    }
                }
                app(AutomationNotices::class)->admins($exam, 'arranged:'.$run->id, 'Arrangements ready for review', 'Review seating and invigilation before publishing '.$exam->name.'.');

                return ['seating_plans' => $seated, 'duties' => $duties];
            case 'admit':
                if ($exam->status !== 'published' || ! $exam->admit_enabled) {
                    throw V::withMessages(['automation' => 'Publish approved arrangements and enable admit cards first.']);
                }
                $ids = $exam->courses->flatMap(fn ($c) => $c->eligible()->pluck('student_id'))->unique();
                if ($ids->isEmpty()) {
                    throw V::withMessages(['automation' => 'No eligible students.']);
                }
                // Dispatch after the orchestration transaction commits. Every card is its own retryable job.
                DB::afterCommit(function () use ($ids, $run) {
                    $jobs = $ids->map(fn ($id) => new GenerateAutomationAdmit($run->id, $id))->all();
                    $batch = Bus::batch($jobs)->onQueue(DemoDataset::examination($run->examination) ? 'examcell-demo' : config('queue.connections.'.config('queue.default').'.queue', 'default'))->name('ExamCell admit cards #'.$run->id)
                        ->then(function (Batch $batch) use ($run) {
                            Bus::chain([new FinishAutomationAdmits($run->id), new DiscoverExaminationAutomation($run->examination_id)])->dispatch();
                        })->catch(function (Batch $batch, \Throwable $error) use ($run) {
                            app(AutomationEngine::class)->fail($run->id);
                        })->dispatch();
                    M\AutomationRun::whereKey($run->id)->update(['batch_id' => $batch->id]);
                });

                return ['students' => $ids->count()];
            case 'remind': return $this->reminders($exam, $settings);
            case 'results':
                if ($exam->status !== 'published') {
                    throw V::withMessages(['automation' => 'Publish the examination first.']);
                }
                $batch = app(S\ResultsService::class)->calculate($exam);
                app(AutomationNotices::class)->admins($exam, 'results-draft:'.$run->id, 'Results ready for review', 'Draft results and deterministic anomaly flags are ready. Complete the academic review before approval.');

                return ['batch_id' => $batch->id, 'results' => $batch->results()->count()];
            case 'publish':
                $batch = $exam->batch;
                if (! $batch || $batch->status !== 'approved' || ! $batch->publish_at || $batch->publish_at->gt(now())) {
                    throw V::withMessages(['automation' => 'Only approved results with a due publication time can be released.']);
                }
                app(S\ResultsService::class)->transition($batch, 'published', $run->requested_by);

                return $this->summary($exam->fresh());
            case 'summary':
                if ($settings['ai_advice'] ?? false) {
                    GenerateAutomationAdvice::dispatch($run->id)->afterCommit();
                }
                $summary = $this->summary($exam);
                app(AutomationNotices::class)->admins($exam, 'summary:'.today()->toDateString(), 'Examination summary', $exam->name.': '.$summary['completed_papers'].' completed papers; '.$summary['missing_mark_count'].' missing component marks.');

                return $summary;
        }
        throw V::withMessages(['automation' => 'Unknown automation rule.']);
    }

    private function teacher(M\ScheduleEntry $entry, bool $reserve): ?M\User
    {
        $department = $entry->examCourse->section->department_id;

        return M\User::where('role', 'teacher')->where('active', true)
            ->where(function ($q) use ($department, $entry, $reserve) {
                $q->whereHas('teacherProfile', fn ($p) => $p->where('department_id', $department)->when($reserve, fn ($p) => $p->where('reserve', true)));
                if (! $reserve) {
                    $q->orWhereHas('assignments', fn ($a) => $a->where('section_id', $entry->examCourse->section_id));
                }
            })->withCount(['assignments'])->get()
            ->filter(fn ($u) => ! app(S\DutyService::class)->blocked($u->id, $entry))
            ->sortBy(fn ($u) => sprintf('%06d:%09d', M\DutyAssignment::where('teacher_id', $u->id)->where('status', 'assigned')->count(), $u->id))->first();
    }

    private function reminders(M\Examination $exam, array $settings): array
    {
        $notices = app(AutomationNotices::class);
        $missing = 0;
        foreach ($exam->courses()->with('schedule', 'submission', 'submissionDeadlines')->get() as $course) {
            $entry = $course->schedule;
            if ($exam->status === 'published' && $entry && $entry->starts_at->between(now(), now()->addDay())) {
                $key = 'exam-reminder:'.$entry->id.':'.$entry->starts_at->timestamp;
                M\User::whereIn('id', $course->eligible()->select('student_id'))->each(fn ($u) => $notices->send($exam, $u, $key, 'Examination reminder', $course->course->code.' starts '.$entry->starts_at->format('d M H:i').'. Check your current room and seat.', '/student/examination-schedule'));
                foreach ($entry->duties()->where('status', 'assigned')->with('teacher')->get() as $d) {
                    $notices->send($exam, $d->teacher, $key, 'Duty reminder', 'Your duty starts '.$entry->starts_at->format('d M H:i').'.', '/teacher/invigilation-duties');
                }
            }
            if ($course->submission?->status === 'submitted') {
                continue;
            }
            $missing += count(app(S\MarksService::class)->missing($course));
            foreach (M\TeacherAssignment::where('course_id', $course->course_id)->where('section_id', $course->section_id)->with('teacher')->get() as $assignment) {
                $teacher = $assignment->teacher;
                $due = $course->submissionDeadlineFor($teacher);
                if (! $due) {
                    continue;
                }
                $days = (int) today()->diffInDays($due->copy()->startOfDay(), false);
                if ($due->isPast() || in_array($days, $settings['reminder_days'] ?? [7, 3, 1], true)) {
                    $late = $due->isPast();
                    $notices->send($exam, $teacher, 'marks:'.$course->id.':'.$due->timestamp.':'.today()->toDateString(), $late ? 'Overdue marks' : 'Marks submission reminder', 'Marks for '.$course->course->code.' are due '.$due->format('d M Y H:i').'.', '/teacher/marks-entry');
                    if ($late) {
                        $notices->admins($exam, 'overdue:'.$course->id.':'.today()->toDateString(), 'Overdue marks', 'Paper #'.$course->id.' still needs submitted marks.');
                    }
                }
            }
        }

        return ['missing_mark_count' => $missing];
    }

    public function summary(M\Examination $exam): array
    {
        $courses = $exam->courses()->with('schedule', 'submission')->get();

        return [
            'papers' => $courses->count(),
            'upcoming_papers' => $courses->filter(fn ($c) => $c->schedule?->starts_at->gt(now()))->count(),
            'completed_papers' => $courses->filter(fn ($c) => $c->schedule?->ends_at->lte(now()))->count(),
            'submitted_papers' => $courses->filter(fn ($c) => $c->submission?->status === 'submitted')->count(),
            'missing_mark_count' => $courses->sum(fn ($c) => count(app(S\MarksService::class)->missing($c))),
            'result_status' => $exam->batch?->status ?? 'not_calculated',
            'result_count' => $exam->batch?->results()->count() ?? 0,
        ];
    }
}
