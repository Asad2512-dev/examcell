@extends('layouts.app')
@section('content')
    <x-page-header title="{{ ui_text('admin.copy.academic_setup_0e4e69') }}"
        description="A clear path from your session to your students. Save each step, then continue when you’re ready.">
        <x-slot:eyebrow>{{ ui_text('admin.copy.your_academic_workspace') }}</x-slot:eyebrow><x-button
            variant="secondary"
            href="/admin/records?resource=departments">{{ ui_text('admin.copy.manage_existing_records') }}</x-button>
        @if (in_array($step, ['session', 'departments']))
            <x-button variant="secondary" icon="upload"
                href="/admin/import?kind={{ $step === 'session' ? 'sessions' : 'departments' }}">Import or export
                {{ $step === 'session' ? 'sessions' : 'departments' }}</x-button>
        @endif
        @if ($session && $step !== $next)
            <x-button :href="route('academic-setup', ['step' => $next])">{{ ui_text('admin.copy.continue_setup') }}</x-button>
        @endif
    </x-page-header>
    @if (session('status'))
        <div class="callout callout-success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="callout callout-danger" role="alert" tabindex="-1" data-setup-errors>
            <strong>{{ ui_text('admin.copy.please_check_these_details') }}</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <p>{{ ui_text('admin.copy.your_changes_were_not_saved_correct_the_fields_below_and') }}</p>
        </div>
    @endif
    <x-admin-flow active="setup" />
    <div class="setup-context">
        <div><span
                class="eyebrow">{{ ui_text('admin.copy.selected_session') }}</span><strong>{{ $session?->name ?? 'Choose Fall or Spring to begin' }}</strong>
            <p>{{ ui_text('admin.copy.setup_covers_every_semester_in_this_session_departments') }}</p>
        </div>
        @if ($session)
            <x-button variant="secondary"
                href="{{ route('academic-setup', ['step' => 'session']) }}">{{ ui_text('admin.copy.change_session') }}</x-button>
        @endif
    </div>
    <x-setup-progress :steps="$steps" :step="$step" :progress="$progress" />
    <div class="setup-section-heading">
        <div><span class="eyebrow">STEP {{ array_search($step, array_keys($steps)) + 1 }} OF 6</span>
            <h2>{{ ui_text('admin.setup.steps.' . $step, [], ui_text('admin.setup.steps.default')) }}</h2>
            <p>{{ ui_text('admin.setup.descriptions.' . $step, [], ui_text('admin.setup.descriptions.default')) }}</p>
        </div>
    </div>
    @if (!$session && $step !== 'session')
        <x-card title="{{ ui_text('admin.copy.choose_a_session_first') }}">
            <div class="card-body">
                <p>{{ ui_text('admin.copy.your_academic_records_need_a_session_context') }}</p><x-button
                    href="{{ route('academic-setup') }}">{{ ui_text('admin.copy.select_a_session') }}</x-button>
            </div>
        </x-card>
    @elseif($step === 'session')
        <div class="setup-session-grid">
            @foreach (collect(\App\Services\University::terms())->mapWithKeys(fn($t) => [$t => ui_text('admin.setup.' . strtolower($t) . '_caption', [], 'Pick a year, or create a new one below.')]) as $term => $caption)
                @php $termSessions=$sessions->filter(fn($s)=>str_starts_with(strtolower($s->name),strtolower($term))); @endphp
                <x-card :title="$term . ' session'" :description="$caption">
                    <div class="card-body">
                        @if ($termSessions->isNotEmpty())
                            <form method="POST" action="{{ route('academic-setup.save', 'session') }}" data-setup-form>
                                @csrf<input type="hidden" name="mode" value="existing"><x-form-field
                                    label="Choose session and year"><select name="session_id" required>
                                        @foreach ($termSessions as $s)
                                            <option value="{{ $s->id }}" @selected($session?->id === $s->id)>
                                                {{ $s->name }} · {{ $s->starts_on->format('d M Y') }} –
                                                {{ $s->ends_on->format('d M Y') }}</option>
                                        @endforeach
                                    </select>
                                </x-form-field><x-button type="submit">Use {{ $term }} session</x-button></form>
                        @else<p>No {{ strtolower($term) }} session yet. Create one below with its academic year and
                                dates.</p>
                        @endif
                    </div>
                </x-card>
            @endforeach
        </div>
        @php $otherSessions=$sessions->reject(fn($s)=>preg_match('/^(fall|spring)/i',$s->name)); @endphp
        @if ($otherSessions->isNotEmpty())
            <details class="setup-disclosure">
                <summary>{{ ui_text('admin.copy.other_existing_academic_sessions') }}</summary>
                <form method="POST" action="{{ route('academic-setup.save', 'session') }}" class="setup-form"
                    data-setup-form>@csrf<input type="hidden" name="mode" value="existing"><x-form-field
                        label="Existing session"><select name="session_id" required>
                            @foreach ($otherSessions as $s)
                                <option value="{{ $s->id }}">{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </x-form-field><x-button type="submit">{{ ui_text('admin.copy.use_this_session') }}</x-button></form>
            </details>
        @endif
        <details class="setup-disclosure" @if ($sessions->isEmpty() || old('mode') === 'new') open @endif>
            <summary>{{ ui_text('admin.copy.create_a_new_fall_or_spring_session') }}</summary>
            <form method="POST" action="{{ route('academic-setup.save', 'session') }}" class="setup-form" data-setup-form>
                @csrf<input type="hidden" name="mode" value="new">
                <div class="setup-fields"><x-form-field label="Session"><select name="term" required>
                            @foreach (\App\Services\University::terms() as $term)
                                <option @selected(old('term') === $term)>{{ $term }}</option>
                            @endforeach
                        </select>
                    </x-form-field><x-setup-input name="year" label="Academic year" type="number" :value="now()->year"
                        min="2000" max="2100" /><x-setup-input name="starts_on" label="Start date"
                        type="date" /><x-setup-input name="ends_on" label="End date" type="date" /></div>
                <p class="muted">{{ ui_text('admin.setup.example_intro') }} Fall {{ now()->year }}.
                    {{ ui_text('admin.setup.actual_dates') }}</p><x-button
                    type="submit">{{ ui_text('admin.copy.create_and_select_session') }}</x-button>
            </form>
        </details>
    @elseif($step === 'departments')
        <x-card title="{{ ui_text('admin.copy.your_departments') }}"
            description="These definitions are available in both Fall and Spring; you don’t need to add them twice.">
            <div class="setup-records">
                @forelse($departments as $department)
                    <div class="setup-record">
                        <div><strong>{{ $department->name }}</strong><span>{{ $department->code }} ·
                                {{ $courses->where('department_id', $department->id)->count() }} courses ·
                                {{ $sections->where('department_id', $department->id)->count() }} classes in this
                                session</span></div><a class="btn btn-secondary"
                            href="/admin/records?resource=departments&id={{ $department->id }}">{{ ui_text('admin.copy.edit_department') }}</a>
                </div>@empty<p>{{ ui_text('admin.copy.no_departments_yet_add_your_first_department_below') }}</p>
                @endforelse
            </div>
        </x-card>
        <x-card title="{{ ui_text('admin.copy.add_a_department') }}">
            <form method="POST" action="{{ route('academic-setup.save', 'department') }}" class="setup-form"
                data-setup-form>@csrf<div class="setup-fields"><x-setup-input name="name" label="Department name"
                        placeholder="{{ ui_text('admin.copy.e_g_computer_science') }}" maxlength="120" /><x-setup-input
                        name="code" label="Department code" placeholder="{{ ui_text('admin.copy.e_g_cs') }}"
                        maxlength="20" /></div><x-button
                    type="submit">{{ ui_text('admin.copy.add_department') }}</x-button></form>
        </x-card>
    @elseif($step === 'courses')
        <x-card title="{{ ui_text('admin.copy.1_add_a_course') }}"
            description="Courses belong to departments and can be reused across sessions.">
            <form method="POST" action="{{ route('academic-setup.save', 'course') }}" class="setup-form" data-setup-form>
                @csrf<div class="setup-fields"><x-form-field label="Department"><select name="department_id" required>
                            <option value="">{{ ui_text('admin.copy.choose_department') }}</option>
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" @selected(old('department_id') == $d->id)>{{ $d->name }}
                                </option>
                            @endforeach
                        </select>
                    </x-form-field><x-setup-input name="name" label="Course name"
                        placeholder="{{ ui_text('admin.copy.e_g_database_systems') }}" /><x-setup-input name="code"
                        label="Course code" placeholder="{{ ui_text('admin.copy.e_g_cs301') }}" /><x-setup-input
                        name="credits" label="Credit hours" type="number" value="3" min="0.01"
                        max="30" step="0.01" /></div><x-button type="submit"
                    :disabled="$departments->isEmpty()">{{ ui_text('admin.copy.add_course') }}</x-button></form>
        </x-card>
        <x-card title="{{ ui_text('admin.copy.course_directory') }}">
            <div class="setup-records">
                @forelse($courses as $course)
                    <div class="setup-record">
                        <div><strong>{{ $course->code }} ·
                                {{ $course->name }}</strong><span>{{ $course->department->name }} ·
                                {{ $course->credits }} credit hours</span></div><a class="btn btn-secondary"
                            href="/admin/records?resource=courses&id={{ $course->id }}">{{ ui_text('admin.copy.edit_course') }}</a>
                </div>@empty<p>{{ ui_text('admin.copy.no_courses_yet_add_a_department_then_create_its_courses') }}</p>
                @endforelse
            </div>
        </x-card>
        <details class="setup-disclosure" @if ($semesters->isEmpty() || $errors->has('number')) open @endif>
            <summary>2. Add a semester to {{ $session->name }}</summary>
            <form method="POST" action="{{ route('academic-setup.save', 'semester') }}" class="setup-form"
                data-setup-form>@csrf<div class="setup-fields"><x-setup-input name="name" label="Semester name"
                        placeholder="{{ ui_text('admin.copy.e_g_semester_1') }}" /><x-setup-input name="number"
                        label="Semester number" type="number" min="1" max="12" /></div>
                <p class="muted">{{ ui_text('admin.copy.semesters_are_levels_within_your_selected_session_they_a') }}</p>
                <x-button type="submit">{{ ui_text('admin.copy.add_semester') }}</x-button>
            </form>
            <div class="setup-records">
                @foreach ($semesters as $semester)
                    <div class="setup-record"><strong>{{ $semester->name }}</strong><a class="btn btn-secondary"
                            href="/admin/records?resource=semesters&id={{ $semester->id }}">{{ ui_text('admin.copy.edit_semester') }}</a>
                    </div>
                @endforeach
            </div>
        </details>
        <details class="setup-disclosure" @if ($sections->isEmpty() || $errors->has('semester_id')) open @endif>
            <summary>{{ ui_text('admin.copy.3_add_a_class_section') }}</summary>
            <form method="POST" action="{{ route('academic-setup.save', 'section') }}" class="setup-form"
                data-setup-form>@csrf<div class="setup-fields"><x-form-field label="Department"><select
                            name="department_id" required>
                            <option value="">{{ ui_text('admin.copy.choose_department') }}</option>
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" @selected(old('department_id') == $d->id)>{{ $d->name }}
                                </option>
                            @endforeach
                        </select>
                    </x-form-field><x-form-field label="Semester in this session"><select name="semester_id" required>
                            <option value="">{{ ui_text('admin.copy.choose_semester') }}</option>
                            @foreach ($semesters as $semester)
                                <option value="{{ $semester->id }}" @selected(old('semester_id') == $semester->id)>{{ $semester->name }}
                                </option>
                            @endforeach
                        </select>
                    </x-form-field><x-setup-input name="name" label="Class / section name"
                        placeholder="{{ ui_text('admin.copy.e_g_bscs_1_a') }}" /></div><x-button type="submit"
                    :disabled="$semesters->isEmpty() || $departments->isEmpty()">{{ ui_text('admin.copy.add_class_section') }}</x-button></form>
            <div class="setup-records">
                @foreach ($sections as $section)
                    <div class="setup-record">
                        <div><strong>{{ $section->name }}</strong><span>{{ $section->department->name }} ·
                                {{ $section->semester->name }}</span></div><a class="btn btn-secondary"
                            href="/admin/records?resource=sections&id={{ $section->id }}">{{ ui_text('admin.copy.edit_class') }}</a>
                    </div>
                @endforeach
            </div>
        </details>
    @elseif(in_array($step, ['teachers', 'students']))
        @php
            $isTeacher = $step === 'teachers';
            $kind = $isTeacher ? 'teacher' : 'student';
            $accounts = $isTeacher ? $teachers : $studentAccounts;
        @endphp
        <div class="account-directory-context">
            <p>{{ ui_text('admin.copy.need_a_new_login_create_the_account_in_its_dedicated_dir') }}</p><span
                class="page-actions"><x-button href="/admin/import?kind={{ $step }}" icon="upload">Add many
                    from a spreadsheet</x-button><x-button variant="secondary" href="/admin/{{ $step }}">Open
                    {{ $step }} and logins</x-button></span>
        </div>
        @if ($sections->isEmpty() || $courses->isEmpty())
            <div class="callout callout-warning">
                <strong>{{ ui_text('admin.copy.add_courses_and_a_class_first') }}</strong>
                <p>Teachers and students need a class in {{ $session->name }}. <a
                        href="{{ route('academic-setup', ['step' => 'courses']) }}">{{ ui_text('admin.copy.open_courses_and_classes') }}</a>
                </p>
            </div>
        @endif
        <x-card :title="$isTeacher ? 'Add a teacher and assign courses' : 'Add a student and enroll in courses'"
            description="Existing accounts can be reused. All details are validated together before anything is saved.">
            <form method="POST" action="{{ route('academic-setup.save', $kind) }}" class="setup-form" data-setup-form
                x-data="{ mode: @js(old('mode', $accounts->isEmpty() ? 'new' : 'existing')), sectionId: @js((string) old('section_id', '')), search: '', sections: @js($sections->map(fn($s) => ['id' => $s->id, 'department_id' => $s->department_id])->values()), get department() { return this.sections.find(s => String(s.id) === this.sectionId)?.department_id } }">@csrf
                <fieldset class="setup-account-choice">
                    <legend>{{ ucfirst($kind) }} account</legend><label><input type="radio" name="mode"
                            value="existing" x-model="mode" @checked(old('mode', $accounts->isEmpty() ? 'new' : 'existing') === 'existing')> Use an existing
                        {{ $kind }}</label><label><input type="radio" name="mode" value="new"
                            x-model="mode" @checked(old('mode', $accounts->isEmpty() ? 'new' : 'existing') === 'new')> Create a new {{ $kind }}</label>
                </fieldset>
                <div x-show="mode==='existing'" class="setup-fields"><x-form-field :label="'Select ' . $kind"
                        :error="$errors->first('account_id')"><select name="account_id" :disabled="mode !== 'existing'"
                            :required="mode === 'existing'">
                            <option value="">Choose {{ $kind }}</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->id }}" @selected(old('account_id') == $account->id)>{{ $account->name }}
                                    · {{ $account->email }}</option>
                            @endforeach
                        </select>
                    </x-form-field></div>
                <div x-show="mode==='new'" class="setup-fields"><x-setup-input name="name" label="Full name"
                        :required="false" x-bind:disabled="mode !== 'new'"
                        x-bind:required="mode === 'new'" /><x-setup-input name="email" label="Email address"
                        type="email" :required="false" x-bind:disabled="mode !== 'new'"
                        x-bind:required="mode === 'new'" /><x-setup-input name="password" label="Temporary password"
                        type="password" hint="At least 12 characters. Share this privately with the account owner."
                        :required="false" x-bind:disabled="mode !== 'new'" x-bind:required="mode === 'new'" />
                </div>
                <div class="setup-fields"><x-form-field label="Class / section" :error="$errors->first('section_id')"><select
                            name="section_id" required x-model="sectionId"
                            @change="$el.form.querySelectorAll('[name=\'course_ids[]\']').forEach(c=>c.checked=false)">
                            <option value="">{{ ui_text('admin.copy.choose_class_section') }}</option>
                            @foreach ($sections as $section)
                                <option value="{{ $section->id }}" @selected(old('section_id') == $section->id)>{{ $section->name }}
                                    · {{ $section->department->name }} · {{ $section->semester->name }}</option>
                            @endforeach
                        </select>
                    </x-form-field>
                    @if (!$isTeacher)
                        <x-setup-input name="roll_number" label="Roll number" :required="false"
                            hint="Required for a new student profile. Leave blank to keep an existing student’s roll number." />
                    @endif
                </div>
                <fieldset class="setup-course-choice">
                    <legend>{{ $isTeacher ? 'Assign courses' : 'Enroll in courses' }}</legend>
                    <p>{{ ui_text('admin.copy.select_courses_from_the_classs_department_choose_a_class') }}</p>
                    <x-form-field label="Find a course"><input type="search" x-model="search"
                            placeholder="{{ ui_text('admin.copy.search_course_name_or_code') }}"
                            aria-label="{{ ui_text('admin.copy.find_a_course') }}"></x-form-field>
                    <div class="setup-course-list">
                        @foreach ($courses as $course)
                            <label
                                x-show="(!department||department=={{ $course->department_id }})&&@js(strtolower($course->code . ' ' . $course->name)).includes(search.toLowerCase())"><input
                                    type="checkbox" name="course_ids[]" value="{{ $course->id }}"
                                    :disabled="department && department != {{ $course->department_id }}"
                                    @checked(in_array($course->id, old('course_ids', [])))><span><strong>{{ $course->code }} ·
                                        {{ $course->name }}</strong><small>{{ $course->department->name }}</small></span></label>
                        @endforeach
                    </div>
                    @if ($courses->isEmpty())
                        <p>{{ ui_text('admin.copy.no_courses_available_yet') }}</p>
                    @endif @error('course_ids')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </fieldset>
            <x-button type="submit"
                :disabled="$sections->isEmpty() || $courses->isEmpty()">{{ $isTeacher ? 'Save teacher and assignments' : 'Save student and enrollments' }}</x-button>
        </form>
    </x-card>
    <x-card :title="$isTeacher ? 'Teaching assignments in this session' : 'Students in this session'">
        <div class="setup-records">
            @if ($isTeacher)
                @forelse($assignments as $assignment)
                    <div class="setup-record">
                        <div><strong>{{ $assignment->teacher->name }}</strong><span>{{ $assignment->course->code }}
                                · {{ $assignment->course->name }} · {{ $assignment->section->name }}</span></div><a
                            class="btn btn-secondary"
                            href="/admin/records?resource=teacher-assignments&id={{ $assignment->id }}">{{ ui_text('admin.copy.review_assignment') }}</a>
                </div>@empty<p>{{ ui_text('admin.copy.no_teaching_assignments_in_this_session_yet') }}</p>
                @endforelse
            @else
                @forelse($students as $student)
                    <div class="setup-record">
                        <div><strong>{{ $student->user->name }} ·
                                {{ $student->roll_number }}</strong><span>{{ $student->section->name }} ·
                                {{ $enrollments->where('student_id', $student->user_id)->count() }} enrollments</span>
                        </div><a class="btn btn-secondary"
                            href="/admin/records?resource=students&id={{ $student->id }}">{{ ui_text('admin.copy.review_student') }}</a>
                </div>@empty<p>{{ ui_text('admin.copy.no_student_profiles_in_this_session_yet') }}</p>
                @endforelse
            @endif
        </div>
    </x-card>
@else
    <div class="setup-review-grid">
        @foreach (['departments' => $departments->count(), 'courses' => $courses->count(), 'teachers' => $assignments->pluck('teacher_id')->unique()->count(), 'students' => $students->count()] as $key => $count)
            <a href="{{ route('academic-setup', ['step' => $key]) }}"
                class="setup-review-item"><span>{{ $steps[$key] }}</span><strong>{{ $count }}</strong><small>{{ $progress[$key] ? ui_text('admin.setup.progress_ready') : ui_text('admin.setup.progress_needs_attention') }}
                    · Review →</small></a>
        @endforeach
    </div>
    <x-card title="{{ ui_text('admin.copy.before_you_plan_examinations') }}">
        <div class="setup-records">
            @foreach (['departments' => ui_text('admin.setup.add_department_needed'), 'courses' => ui_text('admin.setup.add_courses_needed'), 'teachers' => ui_text('admin.setup.assign_teachers_needed'), 'students' => ui_text('admin.setup.add_students_needed')] as $key => $message)
                <div class="setup-record">
                    <div><strong>{{ $progress[$key] ? ui_text('admin.setup.progress_ready') : ui_text('admin.setup.progress_needs_attention') }}
                            · {{ $steps[$key] }}</strong><span>{{ $message }}</span></div><x-button
                        variant="secondary"
                        :href="route('academic-setup', ['step' => $key])">{{ $progress[$key] ? ui_text('admin.setup.review') : ui_text('admin.setup.fix') }}</x-button>
                </div>
            @endforeach
            @if ($unassigned->isNotEmpty())
                <p class="callout callout-warning">Courses without teaching assignments:
                    {{ $unassigned->pluck('code')->join(', ') }}. Review whether these courses are offered this
                    session.</p>
            @endif
        </div>
    </x-card>
    <div class="callout"><strong>{{ ui_text('admin.copy.your_academic_records_remain_under_your_control') }}</strong>
        <p>Finishing records this review. It does not publish exams or results. Reusable departments and courses are
            institution-wide; assignments and enrollments shown here belong to {{ $session->name }}.</p>
    </div>
    <form method="POST" action="{{ route('academic-setup.save', 'finish') }}">@csrf<x-button
            type="submit">{{ ui_text('admin.copy.finish_setup') }}</x-button> <x-button variant="secondary"
            href="/admin/exams">{{ ui_text('admin.copy.go_to_examination_planning') }}</x-button></form>
@endif
@php
    $stepKeys = array_keys($steps);
    $index = array_search($step, $stepKeys);
@endphp
<div class="setup-navigation">
    @if ($index > 0)
        <x-button variant="secondary" :href="route('academic-setup', ['step' => $stepKeys[$index - 1]])">←
        {{ $steps[$stepKeys[$index - 1]] }}</x-button>@else<x-button variant="secondary"
            href="/admin/admin-dashboard">{{ ui_text('admin.copy.back_to_dashboard') }}</x-button>
    @endif
    @if ($index < count($stepKeys) - 1 && $session)
        <x-button
            :href="route('academic-setup', ['step' => $stepKeys[$index + 1]])">{{ $step === 'students' ? 'Review academic setup' : 'Continue to ' . strtolower($steps[$stepKeys[$index + 1]]) }}
            →</x-button>
    @endif
</div>
@endsection
