<?php

namespace App\Services\AI;

use App\Models\ExamCourse;
use App\Services\University;
use Carbon\Carbon;

/**
 * Deterministic, offline proposals used when OpenAI is missing or unavailable.
 * These outputs still pass through every normal validator and approval screen.
 */
class DemoAiService
{
    public function structured(string $feature, string|array $user): array
    {
        $data = is_string($user) ? json_decode($user, true) : null;

        return match ($feature) {
            'settings.test' => ['ok' => true],
            'datesheet.rules' => $this->rules(is_string($user) ? $user : ''),
            'datesheet.generate' => $this->dateSheet($data ?? []),
            'seating.generate' => $this->seating($data ?? []),
            'duties.generate' => $this->duties($data ?? []),
            'duties.replacement' => $this->replacement($data ?? []),
            'import.map' => $this->mapping($data ?? []),
            'report.plan' => $this->report($data ?? []),
            'notification.draft' => $this->announcement($data ?? []),
            'triage.recheck' => $this->rechecks($data ?? []),
            'triage.anomaly' => $this->anomalies($data ?? []),
            'assistant.command' => $this->command($data ?? []),
            'import.extract' => throw new AiException('Offline import supports CSV, TSV, TXT and XLSX files. Please upload a spreadsheet instead of a scanned image or PDF.'),
            default => throw new AiException('This feature needs a valid API key and has no safe offline demo.'),
        };
    }

    private function rules(string $text): array
    {
        $lower = strtolower($text);
        $blocked = [];
        if (str_contains($lower, 'friday') && (str_contains($lower, 'afternoon') || str_contains($lower, 'after 12'))) {
            $blocked[] = ['weekday' => 5, 'from_hour' => 12, 'to_hour' => 18];
        }
        preg_match('/(?:max(?:imum)?|only)\s+(\d+)\s+(?:paper|exam)/i', $text, $max);

        return ['blocked_slots' => $blocked, 'max_papers_per_day_per_section' => isset($max[1]) ? (int) $max[1] : null, 'min_gap_days_before_major' => null, 'major_course_codes' => [], 'notes' => 'Offline demo interpreted the supported scheduling constraints.'];
    }

    private function dateSheet(array $payload): array
    {
        $data = $payload['data'] ?? [];
        $paper = ExamCourse::find($data['courses'][0]['id'] ?? 0);
        if (! $paper) {
            return ['entries' => [], 'explanation' => 'Add examination papers before generating a date sheet.'];
        }
        $service = app(DateSheetService::class);
        $ctx = $service->context($paper->examination);
        $rules = $payload['rules'] ?? [];
        $entries = [];
        $included = [];
        foreach ($ctx['courses'] as $course) {
            $included[] = $course;
            $partial = array_replace($ctx, ['courses' => $included]);
            $date = Carbon::parse(max($ctx['session']['starts_on'], min(now()->toDateString(), $ctx['session']['ends_on'])))->startOfDay();
            $found = false;
            while ($date->toDateString() <= $ctx['session']['ends_on'] && ! $found) {
                if (! $date->isWeekend()) {
                    foreach (University::slots() as $time) {
                        $start = $date->copy()->setTimeFromTimeString($time);
                        $end = $start->copy()->addMinutes($course['duration_minutes']);
                        $available = collect($ctx['rooms'])->filter(function ($room) use ($ctx, $start, $end) {
                            return ! collect($ctx['room_unavailable'])->contains(fn ($u) => $u->room_id === $room->id && $u->starts_at < $end && $u->ends_at > $start)
                                && ! collect($ctx['external'])->contains(fn ($busy) => in_array($room->id, $busy['rooms']) && $busy['starts'] < $end && $busy['ends'] > $start);
                        })->sortByDesc('capacity');
                        $rooms = [];
                        $capacity = 0;
                        foreach ($available as $room) {
                            $rooms[] = $room->id;
                            $capacity += $room->capacity;
                            if ($capacity >= $course['eligible_students']) {
                                break;
                            }
                        }
                        $candidate = ['exam_course_id' => $course['id'], 'room_ids' => $rooms, 'starts_at' => $start->format('Y-m-d H:i')];
                        if (! $service->validate(['entries' => [...$entries, $candidate]], $partial, $rules)) {
                            $entries[] = $candidate;
                            $found = true;
                            break;
                        }
                    }
                }
                $date->addDay();
            }
        }

        return ['entries' => $entries, 'explanation' => 'Prepared from current database records using configured exam times, room capacity, availability and conflict checks. Review before approval.'];
    }

    private function seating(array $data): array
    {
        $students = collect($data['students'] ?? [])->keyBy('id');
        $unassigned = $students->keys()->map(fn ($id) => (int) $id)->all();
        $allowed = collect($data['entries'] ?? [])->mapWithKeys(fn ($entry) => [(int) $entry['id'] => array_map('intval', $entry['room_ids'] ?? [])]);
        $assignments = [];
        foreach ($data['rooms'] ?? [] as $room) {
            foreach ($room['seat_grid'] ?? [] as $row) {
                $previousSection = null;
                foreach ($row as $seat) {
                    if ($seat === null) {
                        $previousSection = null;

                        continue;
                    }
                    $candidates = collect($unassigned)->filter(function ($id) use ($students, $allowed, $room, $previousSection, $seat) {
                        $student = $students[$id];
                        $accessible = array_map('intval', $room['accessible_seats'] ?? []);

                        return in_array((int) $room['id'], $allowed[(int) $student['entry_id']] ?? [], true)
                            && (int) $student['section_id'] !== $previousSection
                            && (! $student['special_needs'] || ! $accessible || in_array((int) $seat, $accessible, true));
                    });
                    if ($candidates->isEmpty()) {
                        $previousSection = null;

                        continue;
                    }
                    $id = (int) $candidates->sortByDesc(fn ($candidate) => collect($unassigned)->filter(fn ($other) => (int) $students[$other]['section_id'] === (int) $students[$candidate]['section_id'])->count())->first();
                    $assignments[] = ['student_id' => $id, 'room_id' => (int) $room['id'], 'seat_number' => (int) $seat];
                    $previousSection = (int) $students[$id]['section_id'];
                    $unassigned = array_values(array_diff($unassigned, [$id]));
                }
            }
        }

        return ['assignments' => $assignments, 'explanation' => 'Offline demo alternated classes across each row and respected the configured rooms and usable seat grid.'];
    }

    private function duties(array $data): array
    {
        $teachers = collect($data['teachers'] ?? [])->sortBy(fn ($teacher) => [(bool) ($teacher['reserve_staff'] ?? false), (int) ($teacher['existing_duties'] ?? 0), (int) $teacher['id']])->values();
        $loads = $teachers->pluck('existing_duties', 'id')->all();
        $picked = [];
        $assigned = [];
        foreach ($data['slots'] ?? [] as $slot) {
            $candidate = $teachers->filter(function ($teacher) use ($slot, $assigned) {
                if (isset($slot['eligible_teacher_ids']) && ! in_array($teacher['id'], $slot['eligible_teacher_ids'], true)) {
                    return false;
                }
                $previous = collect($assigned[$teacher['id']] ?? []);

                return ! $previous->contains(fn ($other) => $other['starts_at'] < $slot['ends_at'] && $other['ends_at'] > $slot['starts_at'])
                    && $previous->filter(fn ($other) => substr($other['starts_at'], 0, 10) === substr($slot['starts_at'], 0, 10))->count() + ($slot['existing_daily_load'][$teacher['id']] ?? 0) < $teacher['max_per_day'];
            })->sortBy(fn ($teacher) => [$loads[$teacher['id']] ?? 0, (bool) ($teacher['reserve_staff'] ?? false)])->first();
            if (! $candidate) {
                continue;
            }
            $picked[] = ['schedule_entry_id' => (int) $slot['schedule_entry_id'], 'room_id' => (int) $slot['room_id'], 'teacher_id' => (int) $candidate['id']];
            $loads[$candidate['id']] = ($loads[$candidate['id']] ?? 0) + 1;
            $assigned[$candidate['id']][] = $slot;
        }

        return ['duties' => $picked, 'explanation' => 'Offline demo assigned the currently least-loaded active teacher and kept reserve staff later in the order.'];
    }

    private function replacement(array $data): array
    {
        $candidate = collect($data['candidates'] ?? [])->sortBy(fn ($row) => [(int) ($row['duties_that_day'] ?? 0), (int) ($row['assigned_duties'] ?? 0), (int) $row['id']])->first();

        return ['candidate_id' => (int) ($candidate['id'] ?? 0), 'explanation' => 'Offline demo selected the eligible teacher with the lightest duty load.'];
    }

    private function mapping(array $data): array
    {
        $rows = $data['sample_rows'] ?? [];
        $headers = array_map(fn ($value) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $value)), $rows[0] ?? []);
        $target = ($data['forced_target'] ?? null) ?: $this->detectTarget($headers);
        $aliases = [
            'roll_number' => ['roll', 'rollno', 'rollnumber', 'reg', 'regno', 'registrationnumber'], 'name' => ['name', 'fullname', 'studentname', 'teachername', 'coursename'],
            'email' => ['email', 'mail', 'emailaddress'], 'section' => ['section', 'class', 'classname'], 'department_code' => ['department', 'departmentcode', 'dept', 'deptcode'],
            'code' => ['code', 'coursecode'], 'credits' => ['credits', 'credit'], 'score' => ['score', 'marks', 'mark'], 'absent' => ['absent', 'absence'],
        ];
        $fields = ImportAiService::TARGETS[$target] ?? [];
        $mappings = [];
        foreach ($headers as $index => $header) {
            $field = collect($fields)->first(fn ($candidate) => in_array($header, $aliases[$candidate] ?? [$candidate], true)) ?? 'ignore';
            $mappings[] = ['column_index' => $index, 'field' => $field];
        }

        return ['target' => $target, 'header_rows' => 1, 'mappings' => $mappings, 'notes' => 'Offline demo matched common spreadsheet column names.'];
    }

    private function detectTarget(array $headers): string
    {
        if (array_intersect($headers, ['marks', 'mark', 'score', 'absent'])) {
            return 'marks';
        }
        if (array_intersect($headers, ['roll', 'rollno', 'rollnumber', 'regno'])) {
            return 'students';
        }
        if (array_intersect($headers, ['credits', 'coursecode'])) {
            return 'courses';
        }

        return 'teachers';
    }

    private function report(array $data): array
    {
        $question = strtolower((string) ($data['question'] ?? ''));
        $metric = str_contains($question, 'pass') ? 'pass_rate' : (str_contains($question, 'count') ? 'result_count' : (str_contains($question, 'grade point') ? 'average_grade_points' : 'average_percentage'));
        $group = collect(['department', 'course', 'section', 'grade', 'examination'])->first(fn ($item) => str_contains($question, $item)) ?? 'course';
        $exam = collect($data['examinations'] ?? [])->sortByDesc(fn ($item) => mb_strlen($item['name']))->first(fn ($item) => str_contains($question, strtolower($item['name'])));
        $department = collect($data['departments'] ?? [])->first(fn ($code) => preg_match('/(?<![a-z0-9])'.preg_quote(strtolower($code), '/').'(?![a-z0-9])/', $question));

        return ['title' => ucwords(str_replace('_', ' ', $metric)).' by '.ucfirst($group), 'metric' => $metric, 'group_by' => $group, 'chart' => 'bar', 'examination_id' => $exam['id'] ?? null, 'department_code' => $department, 'course_code' => null, 'summary' => 'Calculated from authorized database results using the selected metric and grouping.'];
    }

    private function announcement(array $data): array
    {
        $kind = $data['kind'] ?? 'schedule';
        $facts = $data['facts'] ?? [];
        $exam = $facts['examination'] ?? 'Examination';
        $message = match ($kind) {
            'results' => "$exam results have been updated. Please sign in to review the published information.",
            'duties' => "$exam invigilation duties are ready. Please sign in and review your assignment.",
            default => "$exam schedule is available. Please sign in to review your paper dates, times and rooms.",
        };

        return ['title' => $exam.' '.($kind === 'results' ? 'results' : ($kind === 'duties' ? 'duties' : 'schedule')), 'message' => $message];
    }

    private function rechecks(array $rows): array
    {
        return ['summary' => 'Offline demo prepared pending requests for human review.', 'items' => array_map(fn ($row) => ['request_id' => (int) $row['request_id'], 'recommendation' => 'needs_review', 'rationale' => 'Review the request reason and original marking before deciding.'], $rows)];
    }

    private function anomalies(array $rows): array
    {
        return ['summary' => 'Offline demo prioritised open statistical flags for review.', 'items' => array_map(fn ($row) => ['flag_id' => (int) $row['flag_id'], 'priority' => 'medium', 'comment' => 'Check the underlying marks and assessment evidence.'], $rows)];
    }

    private function command(array $data): array
    {
        $text = strtolower((string) ($data['request'] ?? ''));
        $exams = collect($data['examinations'] ?? []);
        $exam = $exams->sortByDesc(fn ($item) => mb_strlen($item['name']))->first(fn ($item) => str_contains($text, strtolower($item['name']))) ?? $exams->first();
        $papers = collect($data['scheduled_papers'] ?? []);
        $entry = $papers->first(fn ($item) => preg_match('/(?<![a-z0-9])'.preg_quote(strtolower($item['course']), '/').'(?![a-z0-9])/', $text)) ?? $papers->first();
        $action = 'answer';
        $navigate = null;
        foreach (['seating', 'duties', 'report', 'announcement', 'datesheet'] as $candidate) {
            if (str_contains($text, $candidate) || ($candidate === 'duties' && str_contains($text, 'invigil'))) {
                $action = $candidate;
                break;
            }
        }
        if (preg_match('/missing marks|not submitted|pending marks|late marks/', $text)) {
            $action = 'missing_marks';
        } elseif (str_contains($text, 'recheck')) {
            $action = 'triage_recheck';
        } elseif (preg_match('/anomal|findings|unusual marks/', $text)) {
            $action = 'triage_anomaly';
        } elseif (preg_match('/date sheet|timetable|generate.*schedule/', $text)) {
            $action = 'datesheet';
        } elseif (preg_match('/pass rate|average|grade distribution|how many.*result/', $text)) {
            $action = 'report';
        }
        foreach (CommandService::NAV as $destination) {
            if (str_contains($text, str_replace('-', ' ', $destination)) && $action === 'answer') {
                $action = 'navigate';
                $navigate = $destination;
                break;
            }
        }

        $summary = $exams->isEmpty() ? 'No examinations are available in your current academic scope. Start with Academic Setup, then create an examination.' : 'Examinations in your current scope: '.$exams->map(fn ($item) => $item['name'].' ('.$item['status'].')')->implode('; ').'. '.$papers->count().' scheduled papers are available to this assistant. Ask for missing marks, a date sheet, seating, duties or a results report.';

        return ['action' => $action, 'exam_id' => in_array($action, ['datesheet', 'duties', 'announcement', 'triage_recheck', 'triage_anomaly'], true) ? ($exam['id'] ?? null) : null, 'entry_id' => $action === 'seating' ? ($entry['id'] ?? null) : null, 'announcement_kind' => $action === 'announcement' ? 'schedule' : null, 'report_question' => $action === 'report' ? ($data['request'] ?? '') : null, 'navigate_to' => $navigate, 'reply' => $action === 'answer' ? $summary : 'Prepared from current database records for your review.'];
    }
}
