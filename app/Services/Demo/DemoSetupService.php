<?php

namespace App\Services\Demo;

use App\Jobs\DiscoverExaminationAutomation;
use App\Models as M;
use App\Services as S;
use App\Services\Automation\AutomationEngine;
use Carbon\Carbon;
use Illuminate\Queue\Jobs\DatabaseJob;
use Illuminate\Queue\Jobs\DatabaseJobRecord;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class DemoSetupService
{
    private $progress;

    private M\User $admin;

    private M\User $reviewer;

    private M\AcademicSession $session;

    private array $groups = [];

    private Carbon $anchor;

    private array $roomIds = [];

    public function run(callable $progress): array
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Local/testing only.');
        }
        $this->progress = $progress;
        $oldUser = Auth::user();
        $oldNow = Carbon::getTestNow();
        $savedConfig = ['automation.email' => config('automation.email'), 'openai.api_key' => config('openai.api_key'), 'queue.default' => config('queue.default'), 'queue.connections.database.queue' => config('queue.connections.database.queue'), 'ai.demo_fallback' => config('ai.demo_fallback')];
        config(['automation.email' => false, 'openai.api_key' => null, 'ai.demo_fallback' => true, 'queue.default' => 'database', 'queue.connections.database.queue' => 'examcell-demo']);
        try {
            $anchor = S\Settings::get('fyp.demo.anchor');
            if (! $anchor) {
                $anchor = now()->toDateTimeString();
                S\Settings::set('fyp.demo.anchor', $anchor);
            }
            $this->anchor = Carbon::parse($anchor);
            ($this->progress)('Seeding isolated academic configuration and 332 dedicated accounts…');
            $this->seed();
            foreach ([['completed', -30, 'final'], ['marks', -10, 'midterm'], ['ongoing', -1, 'midterm'], ['upcoming', 14, 'final']] as [$stage, $offset, $type]) {
                ($this->progress)('Preparing '.$stage.' examination using actual services and jobs…');
                $this->scenario($stage, $offset, $type);
            }
            Carbon::setTestNow($oldNow);
            $this->examples();
            $this->releasePlanningDiscoveries();
            $this->drain();
            ($this->progress)('Verifying published results, seating, cards, GPA and automation history…');

            return $this->verify();
        } finally {
            Carbon::setTestNow($oldNow);
            config($savedConfig);
            $oldUser ? Auth::setUser($oldUser) : Auth::forgetUser();
        }
    }

    private function account(string $name, string $local, string $role): M\User
    {
        $email = $local.DemoDataset::DOMAIN;
        $linked = S\Settings::get('fyp.demo.login_ids', [])[$email] ?? null;
        $existing = $linked ? M\User::findOrFail($linked) : M\User::where('email', $email)->first();
        if ($existing) {
            if ($existing->name !== $name || $existing->role !== $role) {
                throw new \RuntimeException('Reserved demo account collision; existing account retained.');
            }

            return $existing;
        }
        static $hash;
        $hash ??= Hash::make('FypDemo2026!');

        return M\User::create(['name' => $name, 'email' => $email, 'role' => $role, 'password' => $hash, 'active' => true]);
    }

    private function seed(): void
    {
        DB::transaction(function () {
            $this->admin = $this->account('FYP Demo Examination Administrator', 'admin', 'admin');
            $this->reviewer = $this->account('FYP Demo Independent Reviewer', 'reviewer', 'admin');
            Auth::setUser($this->admin);
            $this->session = M\AcademicSession::firstOrCreate(['name' => DemoDataset::SESSION], ['starts_on' => $this->anchor->copy()->subYear()->toDateString(), 'ends_on' => $this->anchor->copy()->addYear()->toDateString(), 'active' => true]);
            foreach (['university.name' => 'Mehran Valley University (Fictional Demonstration), Hyderabad', 'university.short_name' => 'MVU Demo', 'university.timezone' => 'Asia/Karachi', 'university.terms' => ['Fall', 'Spring'], 'university.configured' => true] as $key => $value) {
                if (S\Settings::get($key) === null) {
                    S\Settings::set($key, $value);
                }
            }
            $semester = M\Semester::firstOrCreate(['academic_session_id' => $this->session->id, 'name' => 'FYP DEMO Fall Semester 5'], ['number' => 5]);
            $scheme = M\GradingScheme::firstOrCreate(['name' => 'FYP DEMO Illustrative HEC-style 4.0 Scale'], ['status' => 'approved', 'rounding_places' => 2]);
            foreach ([[0, 'F', 0], [50, 'D', 1], [60, 'C', 2], [70, 'B', 3], [80, 'A-', 3.7], [85, 'A', 4]] as [$min,$grade,$points]) {
                M\GradeBoundary::firstOrCreate(['grading_scheme_id' => $scheme->id, 'minimum' => $min], ['grade' => $grade, 'grade_points' => $points]);
            }
            $first = ['Ayesha', 'Bilal', 'Fatima', 'Hassan', 'Hira', 'Usman', 'Zainab', 'Hamza', 'Iqra', 'Danish'];
            $last = ['Khan', 'Iqbal', 'Siddiqui', 'Raza', 'Ahmed', 'Malik', 'Shah', 'Farooq', 'Akhtar', 'Qureshi'];
            $programs = [];
            foreach (['CS' => ['Computer Science', 'BS Computer Science', 'Database Systems', 'Operating Systems', 'Software Engineering', 'Computer Networks'], 'EE' => ['Electrical Engineering', 'BS Electrical Engineering', 'Circuit Analysis', 'Digital Logic Design', 'Signals and Systems', 'Control Engineering'], 'BA' => ['Business Administration', 'BBA', 'Financial Accounting', 'Marketing Principles', 'Business Statistics', 'Human Resource Management']] as $code => $names) {
                $department = M\Department::firstOrCreate(['code' => 'FYP-'.$code], ['name' => 'FYP DEMO '.$names[0]]);
                $programs[] = ['department_id' => $department->id, 'name' => $names[1]];
                $teachers = collect();
                for ($i = 0; $i < 10; $i++) {
                    $teacher = $this->account('Dr '.$first[$i].' '.$last[($i + 2) % 10].' (FYP '.$code.')', strtolower($code).'.teacher'.($i + 1), 'teacher');
                    M\TeacherProfile::firstOrCreate(['teacher_id' => $teacher->id], ['department_id' => $department->id, 'reserve' => $i >= 6, 'max_duties_per_day' => 3]);
                    $teachers->push($teacher);
                    M\TeacherAvailability::firstOrCreate(['teacher_id' => $teacher->id, 'starts_at' => $this->anchor->copy()->addDays(40)->startOfDay()], ['ends_at' => $this->anchor->copy()->addDays(41)->startOfDay(), 'available' => false, 'reason' => 'FYP DEMO faculty training workshop']);
                }
                $courses = collect();
                for ($i = 0; $i < 4; $i++) {
                    $courses->push(M\Course::firstOrCreate(['code' => 'FYP-'.$code.'30'.($i + 1)], ['department_id' => $department->id, 'name' => $names[$i + 2], 'credits' => $i === 2 ? 4 : 3]));
                }
                foreach (['A', 'B'] as $sectionIndex => $letter) {
                    $section = M\Section::firstOrCreate(['department_id' => $department->id, 'semester_id' => $semester->id, 'name' => 'FYP DEMO '.$names[1].' 5-'.$letter]);
                    $room = M\Room::firstOrCreate(['name' => 'FYP DEMO '.$code.' Hall '.$letter], ['capacity' => 60, 'seat_rows' => 10, 'seat_columns' => 6, 'aisles' => [3], 'accessible_seats' => [1, 2, 3, 4], 'door_side' => 'right', 'active' => true]);
                    $this->roomIds[] = $room->id;
                    $students = collect();
                    for ($i = 1; $i <= 50; $i++) {
                        $student = $this->account($first[($i - 1) % 10].' '.$last[intdiv($i - 1, 10)].' (FYP '.$code.$letter.sprintf('%02d', $i).')', strtolower($code.'.'.$letter).'.student'.$i, 'student');
                        M\StudentProfile::firstOrCreate(['user_id' => $student->id], ['section_id' => $section->id, 'roll_number' => 'FYP-26-'.$code.'-'.$letter.'-'.sprintf('%03d', $i), 'eligible' => true, 'special_needs' => $i === 1]);
                        foreach ($courses as $course) {
                            M\Enrollment::firstOrCreate(['student_id' => $student->id, 'course_id' => $course->id, 'section_id' => $section->id]);
                        }
                        $students->push($student);
                    }
                    foreach ($courses as $i => $course) {
                        M\TeacherAssignment::firstOrCreate(['teacher_id' => $teachers[$i]->id, 'course_id' => $course->id, 'section_id' => $section->id]);
                    }
                    $this->groups[] = compact('section', 'room', 'students', 'courses', 'teachers');
                }
            }
            S\Settings::set('fyp.demo.programs', $programs); // Program names belong to existing sections; no duplicate academic module.
            S\Settings::set('fyp.demo.session_id', $this->session->id);
        });
    }

    private function task(M\Examination $exam, string $key, bool $approve = true): M\AutomationRun
    {
        Auth::setUser($this->admin);
        $rule = M\AutomationRule::where('examination_id', $exam->id)->where('key', $key)->firstOrFail();
        $run = app(AutomationEngine::class)->request($rule, $this->admin->id);
        if ($run->status === 'awaiting_approval' && $approve) {
            app(AutomationEngine::class)->decide($run, $this->reviewer->id, true, 'FYP DEMO: verified prerequisites and authorized demonstration operation.');
        }
        if ($run->status === 'failed') {
            app(AutomationEngine::class)->retry($run);
        }
        $this->drain();

        return $run->fresh();
    }

    private function drain(): void
    {
        // Native database worker consumes ONLY the reserved demo queue, never unrelated pending jobs.
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'examcell-demo', '--stop-when-empty' => true, '--sleep' => 0, '--tries' => 1, '--timeout' => 360, '--memory' => 512]);
    }

    private function scenario(string $stage, int $offset, string $type): void
    {
        $labels = ['completed' => 'Completed Finals — Published Results', 'marks' => 'Marks Collection Midterms', 'ongoing' => 'Ongoing Midterms', 'upcoming' => 'Upcoming Finals'];
        $scheme = M\GradingScheme::where('name', 'FYP DEMO Illustrative HEC-style 4.0 Scale')->firstOrFail();
        $exam = M\Examination::firstOrCreate(['name' => 'FYP DEMO — '.$labels[$stage]], ['type' => $type, 'academic_session_id' => $this->session->id, 'grading_scheme_id' => $scheme->id, 'admit_enabled' => in_array($stage, ['ongoing', 'upcoming'])]);
        foreach ($this->groups as $group) {
            foreach ($group['courses'] as $course) {
                $paper = M\ExamCourse::firstOrCreate(['examination_id' => $exam->id, 'course_id' => $course->id, 'section_id' => $group['section']->id], ['duration_minutes' => 120, 'maximum' => 100, 'passing' => 50, 'marks_due_at' => $this->anchor->copy()->addDays($offset + 8)]);
                foreach ([['Written examination', 70], ['Coursework and practical', 30]] as [$name,$weight]) {
                    M\AssessmentComponent::firstOrCreate(['exam_course_id' => $paper->id, 'name' => $name], ['maximum' => $weight, 'weight' => $weight]);
                }
            }
        }
        app(AutomationEngine::class)->install($exam);
        foreach (M\AutomationRule::where('examination_id', $exam->id)->get() as $rule) {
            $settings = $rule->settings ?? [];
            $settings += ['starts_on' => $this->anchor->copy()->addDays($offset)->toDateString(), 'days' => 14, 'room_ids' => $stage === 'ongoing' ? array_slice($this->roomIds, 0, 3) : $this->roomIds, 'reserve_required' => true, 'reminder_days' => [7, 3, 1], 'ai_advice' => false];
            $rule->update(['enabled' => true, 'mode' => (in_array($rule->key, ['prepare', 'arrange', 'publish']) || ($stage === 'upcoming' && $rule->key === 'results')) ? 'semi' : 'automatic', 'settings' => $settings]);
        }
        // Model a real planning session before historical sittings. All time-sensitive service checks remain active.
        Carbon::setTestNow($offset > 0 ? $this->anchor : $this->anchor->copy()->addDays($offset - 7));
        Auth::setUser($this->admin);
        if ($exam->status === 'draft') {
            $run = $this->task($exam, 'prepare');
            if ($run->status !== 'completed') {
                throw new \RuntimeException('Date sheet preparation failed for '.$stage.': '.$run->error);
            }
            app(S\SchedulingService::class)->transition($exam->fresh(), 'approved');
        }
        if ($exam->fresh()->status === 'approved') {
            $run = $this->task($exam->fresh(), 'arrange');
            if ($run->status !== 'completed') {
                throw new \RuntimeException('Arrangements failed for '.$stage.': '.$run->error);
            }
            Auth::setUser($this->reviewer);
            app(S\SchedulingService::class)->transition($exam->fresh(), 'published');
        }
        Carbon::setTestNow($this->anchor);
        if ($exam->fresh()->admit_enabled) {
            ($this->progress)('Generating/verifying 300 private QR admit cards for '.$stage.'…');
            $run = $this->task($exam->fresh(), 'admit');
            if ($run->status !== 'completed') {
                throw new \RuntimeException('Admit batch did not complete: '.$run->status);
            }
        }
        if (in_array($stage, ['completed', 'marks'])) {
            $this->marks($exam->fresh(), $stage === 'completed');
        }
        if ($stage === 'completed' && $exam->fresh()->batch?->status !== 'published') {
            $this->publishResults($exam->fresh());
        }
        $this->task($exam->fresh(), 'remind');
        $this->task($exam->fresh(), 'summary');
        if ($stage === 'upcoming') {
            $this->task($exam->fresh(), 'results', false);
        }
    }

    private function marks(M\Examination $exam, bool $complete): void
    {
        foreach ($exam->courses()->with('components', 'submission')->orderBy('id')->get() as $index => $paper) {
            if ($paper->submission?->status === 'submitted' || (! $complete && $paper->submission)) {
                continue;
            }
            if (! $complete && $index % 3 === 2) {
                continue;
            }
            $teacher = M\TeacherAssignment::where('course_id', $paper->course_id)->where('section_id', $paper->section_id)->firstOrFail()->teacher;
            Auth::setUser($teacher);
            $rows = [];
            foreach ($paper->eligible()->orderBy('student_id')->get() as $n => $en) {
                foreach ($paper->components as $component) {
                    if (! $complete && $index % 3 === 1 && $n % 5 === 0) {
                        continue;
                    }
                    // One genuine low outlier per paper, ordinary distribution for the rest.
                    $percent = $n === 0 ? 8 : 64 + (($n * 7 + $index * 3) % 25);
                    $rows[] = ['student_id' => $en->student_id, 'assessment_component_id' => $component->id, 'score' => number_format($component->maximum * $percent / 100, 2, '.', ''), 'absent' => false];
                }
            }
            app(S\MarksService::class)->save($paper, $rows, $teacher->id, $complete || $index % 3 === 0);
        }
        Auth::setUser($this->admin);
    }

    private function publishResults(M\Examination $exam): void
    {
        $run = $this->task($exam, 'results');
        if ($run->status !== 'completed') {
            throw new \RuntimeException('Results calculation failed.');
        }
        Auth::setUser($this->reviewer);
        foreach (M\AnalysisFlag::where('examination_id', $exam->id)->where('status', 'open')->get() as $flag) {
            $flag->update(['status' => 'dismissed', 'review_reason' => 'FYP DEMO independent review: synthetic low score verified against the entered assessment; no correction required.']);
            app(S\AuditService::class)->record('flag.reviewed', $flag, ['status' => 'dismissed', 'reason' => $flag->review_reason]);
        }
        $batch = $exam->fresh()->batch;
        $service = app(S\ResultsService::class);
        foreach (['draft' => 'submitted', 'submitted' => 'under_review', 'under_review' => 'approved'] as $before => $after) {
            if ($batch->fresh()->status === $before) {
                $service->transition($batch->fresh(), $after, $this->reviewer->id);
            }
        }
        if (! $batch->fresh()->publish_at) {
            $batch->update(['publish_at' => now()->addMinute()]);
            app(S\AuditService::class)->record('results.publication_scheduled', $batch, ['publish_at' => $batch->publish_at->toIso8601String(), 'reason' => 'FYP DEMO approved scheduled release']);
        }
        Carbon::setTestNow($batch->fresh()->publish_at->addSecond());
        $this->task($exam->fresh(), 'publish');
        Carbon::setTestNow($this->anchor);
    }

    private function examples(): void
    {
        Auth::setUser($this->admin);
        $completed = M\Examination::where('name', 'FYP DEMO — Completed Finals — Published Results')->firstOrFail();
        $result = $completed->batch->results()->orderBy('id')->firstOrFail();
        if (! M\RecheckRequest::where('calculated_result_id', $result->id)->exists()) {
            app(S\ResultsService::class)->recheck($result, $result->student_id, 'FYP DEMO: kindly recheck the written paper total and feedback.');
        }
        $mark = M\Mark::where('student_id', $result->student_id)->whereHas('component.examCourse', fn ($q) => $q->where('examination_id', $completed->id))->firstOrFail();
        if (! M\ResultCorrection::where('mark_id', $mark->id)->exists()) {
            app(S\ResultsService::class)->requestCorrection($mark, (string) min($mark->component->maximum, $mark->score + 1), false, 'FYP DEMO department verification: proposed one-mark totaling correction.', $this->admin->id);
        }
        $upcoming = M\Examination::where('name', 'FYP DEMO — Upcoming Finals')->firstOrFail();
        $duty = M\DutyAssignment::whereHas('scheduleEntry.examCourse', fn ($q) => $q->where('examination_id', $upcoming->id))->where('reserve', false)->orderBy('id')->firstOrFail();
        if (! M\DutyRequest::where('duty_assignment_id', $duty->id)->exists()) {
            app(S\DutyService::class)->request($duty, $duty->teacher_id, 'FYP DEMO faculty development seminar; requesting approved reserve cover.');
        }
        $marks = M\Examination::where('name', 'FYP DEMO — Marks Collection Midterms')->firstOrFail();
        if (! M\AiAnalysisRun::where('examination_id', $marks->id)->exists()) {
            app(S\AnalysisService::class)->run($marks, $this->admin->id);
        }
        // A deliberate, safe precondition failure (results requested with missing marks), then an actual retry.
        $rule = M\AutomationRule::where('examination_id', $marks->id)->where('key', 'results')->firstOrFail();
        $failed = M\AutomationRun::where('automation_rule_id', $rule->id)->first();
        if (! $failed) {
            app(AutomationEngine::class)->request($rule, $this->admin->id);
            $this->drain();
        }
        $marksFailure = M\AutomationRun::where('automation_rule_id', $rule->id)->first();
        if ($marksFailure?->status === 'retrying') {
            $this->exhaustRetries($marksFailure);
        }
        // Separate failure-and-success exercise is persisted by its normal rule/run identity.
        $exercise = M\Examination::firstOrCreate(['name' => 'FYP DEMO — Retry Safety Exercise'], ['type' => 'midterm', 'academic_session_id' => $this->session->id, 'grading_scheme_id' => $completed->grading_scheme_id]);
        app(AutomationEngine::class)->install($exercise);
        $r = M\AutomationRule::where('examination_id', $exercise->id)->where('key', 'prepare')->firstOrFail();
        if (! M\AutomationRun::where('automation_rule_id', $r->id)->exists()) {
            $r->update(['mode' => 'automatic', 'settings' => ['starts_on' => $this->anchor->copy()->addDays(60)->toDateString(), 'days' => 14, 'room_ids' => $this->roomIds]]);
            $this->task($exercise, 'prepare'); // fails genuinely: no papers
        }
        $run = M\AutomationRun::where('automation_rule_id', $r->id)->firstOrFail();
        if ($run->status === 'retrying') {
            $this->exhaustRetries($run);
            $run->refresh();
        }
        if ($run->status === 'failed') {
            $source = $upcoming->courses()->firstOrFail();
            $paper = M\ExamCourse::firstOrCreate(['examination_id' => $exercise->id, 'course_id' => $source->course_id, 'section_id' => $source->section_id], ['duration_minutes' => 120, 'maximum' => 100, 'passing' => 50]);
            M\AssessmentComponent::firstOrCreate(['exam_course_id' => $paper->id, 'name' => 'Written paper'], ['maximum' => 100, 'weight' => 100]);
            app(AutomationEngine::class)->retry($run);
            $this->drain();
            if ($run->fresh()->status !== 'completed') {
                throw new \RuntimeException('Retry exercise did not recover.');
            }
        }
        if (! M\AuditLog::where('action', 'demo.setup_verified')->where('entity_type', M\AcademicSession::class)->where('entity_id', $this->session->id)->exists()) {
            app(S\AuditService::class)->record('demo.setup_verified', $this->session, ['dataset' => 'FYP isolated demo', 'source' => 'actual services and queue jobs']);
        }
    }

    /** Release only this dataset's deferred discovery events from a previous simulated planning clock. */
    private function releasePlanningDiscoveries(): void
    {
        $type = DiscoverExaminationAutomation::class;
        foreach (DB::table('jobs')->where('queue', 'examcell-demo')->whereNull('reserved_at')->where('available_at', '>', time())->get() as $record) {
            $payload = json_decode($record->payload, true);
            if (($payload['displayName'] ?? null) !== $type) {
                continue;
            }
            $command = unserialize($payload['data']['command'], ['allowed_classes' => [$type]]);
            if (! $command instanceof DiscoverExaminationAutomation) {
                continue;
            }
            if (! M\Examination::whereKey($command->examId)->where('academic_session_id', $this->session->id)->exists()) {
                continue;
            }
            $job = new DatabaseJob(app(), Queue::connection('database'), new DatabaseJobRecord($record), 'database', 'examcell-demo');
            $job->release(0);
        }
    }

    private function exhaustRetries(M\AutomationRun $run): void
    {
        $clock = Carbon::getTestNow();
        try {
            foreach ([61, 301, 901] as $seconds) {
                if (! in_array($run->fresh()->status, ['queued', 'retrying'])) {
                    break;
                }
                Carbon::setTestNow(now()->addSeconds($seconds));
                $this->drain();
            }
        } finally {
            Carbon::setTestNow($clock);
        }
        if ($run->fresh()->status !== 'failed') {
            throw new \RuntimeException('Expected demonstration failure has not exhausted its supported queue retries.');
        }
    }

    public function verify(): array
    {
        $exams = M\Examination::where('academic_session_id', $this->session->id)->get();
        $papers = M\ExamCourse::whereIn('examination_id', $exams->pluck('id'))->pluck('id');
        $users = DemoDataset::scopeUsers(M\User::query());
        $completed = $exams->firstWhere('name', 'FYP DEMO — Completed Finals — Published Results');
        if ($completed?->batch?->status !== 'published' || $completed->batch->results()->count() !== 1200) {
            throw new \RuntimeException('Published demonstration results are incomplete.');
        }
        foreach ($exams->where('admit_enabled', true) as $exam) {
            $cards = M\AdmitCard::where('examination_id', $exam->id)->get();
            if ($cards->count() !== 300 || $cards->contains(fn ($card) => ! Storage::exists($card->path))) {
                throw new \RuntimeException('Private admit cards incomplete.');
            }
        }
        $student = $this->groups[0]['students']->first();
        $results = $completed->batch->results()->where('student_id', $student->id)->with('examCourse.examination', 'batch')->get();
        if (app(S\GradingService::class)->gpa($results) === null || app(S\GradingService::class)->academicGpa($results) === null) {
            throw new \RuntimeException('GPA calculation unavailable.');
        }

        return ['administrators' => (clone $users)->where('role', 'admin')->count(), 'teachers' => (clone $users)->where('role', 'teacher')->count(), 'students' => (clone $users)->where('role', 'student')->count(), 'departments' => M\Department::where('code', 'like', 'FYP-%')->count(), 'programs' => count(S\Settings::get('fyp.demo.programs', [])), 'sections' => count($this->groups), 'courses' => M\Course::where('code', 'like', 'FYP-%')->count(), 'enrollments' => M\Enrollment::whereIn('section_id', collect($this->groups)->pluck('section.id'))->count(), 'examinations' => $exams->count(), 'papers' => $papers->count(), 'rooms' => count($this->roomIds), 'seats' => M\SeatAssignment::whereHas('seatingPlan.scheduleEntry.examCourse', fn ($q) => $q->whereIn('id', $papers))->count(), 'marks' => M\Mark::whereHas('component', fn ($q) => $q->whereIn('exam_course_id', $papers))->count(), 'published_results' => $completed->batch->results()->count(), 'admit_cards' => M\AdmitCard::whereIn('examination_id', $exams->pluck('id'))->count(), 'automation_runs' => M\AutomationRun::whereIn('examination_id', $exams->pluck('id'))->count(), 'notifications' => DB::table('notifications')->whereIn('notifiable_id', (clone $users)->select('id'))->count()];
    }
}
