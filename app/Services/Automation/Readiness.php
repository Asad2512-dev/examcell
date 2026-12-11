<?php

namespace App\Services\Automation;

use App\Models as M;
use App\Services\MarksService;
use App\Services\SchedulingService;
use App\Services\SeatingService;
use Illuminate\Validation\ValidationException;

class Readiness
{
    public function forExam(M\Examination $exam): array
    {
        $requirements = [];
        $add = function (string $label, bool $done, string $url) use (&$requirements) {
            $requirements[] = compact('label', 'done', 'url');
        };
        $add('Approved grading scheme', $exam->gradingScheme?->status === 'approved', '/admin/settings?tab=grading');
        $courses = $exam->courses()->with('schedule.seatingPlan', 'submission', 'section')->get();
        $add('Examination papers', $courses->isNotEmpty(), '/admin/exams/new?exam='.$exam->id);
        foreach ($courses as $course) {
            $label = $course->course->code.' · '.($course->section?->name ?? '');
            $add($label.': enrolled students', $course->eligible()->exists(), '/admin/academic-setup?step=students');
            $add($label.': assigned teacher', M\TeacherAssignment::where('course_id', $course->course_id)->where('section_id', $course->section_id)->whereHas('teacher', fn ($q) => $q->where('active', true))->exists(), '/admin/academic-setup?step=teachers');
            $add($label.': marks breakdown', bccomp((string) $course->components()->sum('weight'), '100', 2) === 0, '/admin/records?resource=components');
            $entry = $course->schedule;
            $add($label.': conflict-free date and rooms', $entry && ! app(SchedulingService::class)->entryConflicts($entry), '/admin/exams?exam='.$exam->id.'&tab=datesheet');
            $expected = $course->eligible()->pluck('student_id')->sort()->values()->all();
            $seats = $entry?->seatingPlan?->seats()->get() ?? collect();
            $validSeats = $expected && $seats->pluck('student_id')->sort()->values()->all() === $expected;
            if ($validSeats) {
                try {
                    app(SeatingService::class)->assertValidOverride($entry, $seats->toArray());
                } catch (ValidationException) {
                    $validSeats = false;
                }
            }
            $add($label.': seating for all students', (bool) $validSeats, '/admin/seating');
            $covered = $entry && $entry->allocatedRooms()->isNotEmpty() && $entry->allocatedRooms()->every(fn ($room) => $entry->duties()->where('room_id', $room->id)->where('reserve', false)->where('status', 'assigned')->exists());
            $add($label.': invigilation in every room', (bool) $covered, '/admin/invigilation');
            $add($label.': marks submitted and complete', $course->submission?->status === 'submitted' && ! app(MarksService::class)->missing($course), '/admin/marks');
        }
        $add('Date sheet approved', in_array($exam->status, ['approved', 'published']), '/admin/exams?exam='.$exam->id.'&tab=datesheet');
        $add('Examination published', $exam->status === 'published', '/admin/exams?exam='.$exam->id.'&tab=datesheet');
        if ($exam->admit_enabled) {
            $ids = $courses->flatMap(fn ($c) => $c->eligible()->pluck('student_id'))->unique();
            $add('Admit cards for every eligible student', $ids->isNotEmpty() && M\AdmitCard::where('examination_id', $exam->id)->whereIn('student_id', $ids)->count() === $ids->count(), '/admin/exams?exam='.$exam->id.'&tab=admit');
        }
        $expectedResults = $courses->sum(fn ($c) => $c->eligible()->count());
        $add('Results calculated', $expectedResults > 0 && $exam->batch?->results()->count() === $expectedResults, '/admin/marks?tab=processing');
        $add('Results approved', in_array($exam->batch?->status, ['approved', 'published']), '/admin/marks?tab=processing');
        $add('Results published', $exam->batch?->status === 'published', '/admin/marks?tab=processing');
        $done = count(array_filter($requirements, fn ($r) => $r['done']));

        return ['requirements' => $requirements, 'done' => $done, 'total' => count($requirements), 'percent' => (int) round(100 * $done / count($requirements))];
    }
}
