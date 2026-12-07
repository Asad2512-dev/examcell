@props(['active'])
@php
    $steps = [
        'setup' => ['Academic setup', 'Add classes, teachers and students', '/admin/academic-setup'],
        'rooms' => ['Rooms', 'Add rooms and seat counts', '/admin/rooms'],
        'exams' => ['Date sheet', 'Choose dates and allocate rooms', '/admin/exams?tab=datesheet'],
        'seating' => ['Seating', 'Place students and review', '/admin/seating'],
        'invigilation' => ['Invigilation', 'Assign teachers to exam rooms', '/admin/invigilation'],
        'marks' => ['Marks & results', 'Collect marks, review and publish results', '/admin/marks'],
        'reports' => ['Reports', 'Review outcomes and follow up', '/admin/reports'],
    ];
    if (request()->filled('exam') && ctype_digit((string) request('exam'))) {
        $steps['exams'][2] .= '&exam=' . request('exam');
    }
    $guidance = match ($active) {
        'setup' => 'Save each setup step in order. Once classes, teachers and students are ready, add your exam rooms.',
        'rooms' => 'Add your rooms and their seat counts. Custom seat layouts are optional.',
        'exams' => 'Choose an examination and generate its date sheet. Available rooms are assigned automatically.',
        'seating' => 'Choose an exam slot, generate its seating plan, then review the seats.',
        'invigilation' => 'Assign a primary invigilator to every allocated room. Review cover requests, then return to the date sheet to approve and publish.',
        'marks' => 'Collect submitted marks, calculate results, submit for review, approve, then publish. Corrections and rechecking have their own tabs.',
        'reports' => 'Review published outcomes and outstanding findings. Return to the dashboard to start the next examination.',
        default => 'Follow the steps in order. Return to the dashboard whenever you need to check what is ready and what needs attention.',
    };
@endphp
<nav class="admin-flow" aria-label="Administrator workflow">
    <ol>
        @foreach ($steps as $key => [$label, $description, $url])
            <li>
                <a href="{{ $url }}" @if ($active === $key) aria-current="step" @endif>
                    <span class="admin-flow-number" aria-hidden="true">{{ $loop->iteration }}</span>
                    <span><strong>{{ $label }}</strong><small>{{ $description }}</small></span>
                    <x-icon name="chevron" :size="16" />
                </a>
            </li>
        @endforeach
    </ol>
    <p>{{ $guidance }} <a href="/admin/admin-dashboard">View progress and next task</a></p>
</nav>
