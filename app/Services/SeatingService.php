<?php

namespace App\Services;

use App\Models as M;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException as V;

class SeatingService
{
    public function preview(M\ScheduleEntry $entry): array
    {
        $errors = app(SchedulingService::class)->entryConflicts($entry);
        $proposed = $this->assignments($entry);

        return ['schedule_id' => $entry->id, 'rooms' => $entry->allocatedRooms()->map(fn ($r) => ['name' => $r->name, 'capacity' => $r->capacity])->all(), 'conflicts' => $errors, 'proposed' => $proposed, 'current' => $entry->seatingPlan?->seats()->with('room')->get()->toArray() ?? []];
    }

    private function assignments(M\ScheduleEntry $entry): array
    {
        $students = $entry->examCourse->eligible()->with('student.profile')->orderBy('student_id')->get()->values();
        $students = $students->sortByDesc(fn ($en) => (bool) $en->student->profile?->special_needs)->values();
        $rows = [];
        $taken = $this->takenByOthers($entry);
        foreach ($students as $en) {
            $needs = (bool) $en->student->profile?->special_needs;
            $chosen = null;
            foreach ($entry->allocatedRooms()->sortBy('id') as $room) {
                $accessible = array_map('intval', $room->accessible_seats ?? []);
                for ($seat = 1; $seat <= $room->capacity; $seat++) {
                    if (isset($taken[$room->id.':'.$seat]) || ! $room->layout()->position($seat)) {
                        continue;
                    }
                    if ($needs && ! in_array($seat, $accessible, true)) {
                        continue;
                    }
                    $chosen = ['student_id' => $en->student_id, 'student' => $en->student->name, 'roll' => $en->student->profile?->roll_number, 'room_id' => $room->id, 'room' => $room->name, 'seat_number' => $seat];
                    $taken[$room->id.':'.$seat] = true;
                    break 2;
                }
            }
            if (! $chosen) {
                throw V::withMessages(['seats' => $needs ? 'Insufficient configured accessible seating. Configure accessible seats in the allocated rooms.' : 'Insufficient free seats in the allocated rooms.']);
            }
            $rows[] = $chosen;
        }

        return $rows;
    }

    public function allocate(M\ScheduleEntry $entry, int $actor, ?array $override = null): M\SeatingPlan
    {
        return DB::transaction(function () use ($entry, $actor, $override) {
            M\Room::orderBy('id')->lockForUpdate()->get();
            $entry = M\ScheduleEntry::lockForUpdate()->findOrFail($entry->id);
            $exam = M\Examination::lockForUpdate()->findOrFail($entry->examCourse->examination_id);
            $existing = $entry->seatingPlan;
            if (in_array($exam->status, ['published', 'archived'])) {
                throw V::withMessages(['seats' => 'Published plans are immutable; create a new examination version.']);
            }
            $errors = app(SchedulingService::class)->entryConflicts($entry);
            if ($errors) {
                throw V::withMessages(['seats' => $errors]);
            }
            $students = $entry->examCourse->eligible()->orderBy('student_id')->pluck('student_id');
            if ($students->isEmpty()) {
                throw V::withMessages(['seats' => 'No eligible students.']);
            }
            $plan = $existing ?? M\SeatingPlan::create(['schedule_entry_id' => $entry->id, 'created_by' => $actor]);
            $old = $plan->seats()->get()->toArray();
            if ($existing) {
                $plan->seats()->delete();
                $plan->increment('revision');
            }
            if ($override !== null) {
                $this->assertValidOverride($entry, $override);
            }
            $rows = $override ?? $this->assignments($entry);
            $this->assertValidOverride($entry, $rows);
            foreach ($rows as $seat) {
                $plan->seats()->create(collect($seat)->only('student_id', 'room_id', 'seat_number')->all());
            }
            app(AuditService::class)->record('seating.allocated', $plan, ['previous' => $old, 'revision' => $plan->revision, 'count' => $students->count()]);

            return $plan;
        });
    }

    /** Every eligible student exactly once, in an allocated room, inside capacity, no duplicate seat. */
    public function assertValidOverride(M\ScheduleEntry $entry, array $rows): void
    {
        $rooms = $entry->allocatedRooms()->keyBy('id');
        $expected = $entry->examCourse->eligible()->pluck('student_id')->sort()->values()->all();
        $given = collect($rows)->pluck('student_id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $taken = collect($rows)->map(fn ($r) => $r['room_id'].':'.$r['seat_number']);
        $bad = collect($rows)->contains(fn ($r) => ! $rooms->has($r['room_id']) || $r['seat_number'] < 1 || $r['seat_number'] > $rooms[$r['room_id']]->capacity);
        $special = $entry->examCourse->eligible()->whereHas('student.profile', fn ($q) => $q->where('special_needs', true))->pluck('student_id');
        foreach ($rows as $row) {
            $room = $rooms->get($row['room_id']);
            if ($room && ! $room->layout()->position((int) $row['seat_number'])) {
                $bad = true;
            }
            if ($special->contains((int) $row['student_id']) && ! in_array((int) $row['seat_number'], array_map('intval', $room?->accessible_seats ?? []), true)) {
                $bad = true;
            }
        }
        if ($given !== $expected || $taken->unique()->count() !== $taken->count() || $bad) {
            throw V::withMessages(['seats' => 'The seat layout is incomplete, duplicates a seat, or exceeds room capacity.']);
        }
        $others = $this->takenByOthers($entry);
        if ($taken->contains(fn ($k) => isset($others[$k]))) {
            throw V::withMessages(['seats' => 'A seat is already used by another paper sharing this room in the same slot.']);
        }
    }

    /** Papers in the same slot (same start time) connected by shared rooms, including $entry itself. */
    public function slotGroup(M\ScheduleEntry $entry): Collection
    {
        $slot = M\ScheduleEntry::with('rooms', 'room', 'examCourse.course', 'examCourse.section', 'examCourse.examination')->where('starts_at', $entry->starts_at)->whereHas('examCourse.examination', fn ($q) => $q->where('status', '!=', 'archived'))->get()->keyBy('id');
        $group = collect([$entry->id => $slot[$entry->id] ?? $entry]);
        $rooms = $group->first()->allocatedRooms()->pluck('id');
        do {
            $added = false;
            foreach ($slot as $id => $e) {
                if (! $group->has($id) && $e->allocatedRooms()->pluck('id')->intersect($rooms)->isNotEmpty()) {
                    $group->put($id, $e);
                    $rooms = $rooms->merge($e->allocatedRooms()->pluck('id'))->unique();
                    $added = true;
                }
            }
        } while ($added);

        return $group->sortBy('id')->values();
    }

    /** "room:seat" keys occupied by other plans of the slot group. */
    public function takenByOthers(M\ScheduleEntry $entry): array
    {
        $ids = $this->slotGroup($entry)->pluck('id')->reject(fn ($id) => $id === $entry->id);

        return M\SeatAssignment::whereHas('seatingPlan', fn ($q) => $q->whereIn('schedule_entry_id', $ids))->get()->mapWithKeys(fn ($s) => [$s->room_id.':'.$s->seat_number => true])->all();
    }
}
