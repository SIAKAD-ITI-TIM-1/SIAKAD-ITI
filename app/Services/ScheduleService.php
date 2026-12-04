<?php

namespace App\Services;

use App\Models\User;
use App\Support\Concerns\NarrowsByScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The timetable behind GET /schedules (T-18, FR-007, FR-018).
 *
 * The contract gives this endpoint no query parameter, so the rows are narrowed by who asks,
 * not by what they send, and how far the caller's `schedules.view` reaches decides which branch
 * they get:
 *
 *   scope wider than SELF    the whole running period
 *   scope SELF, has a student record   the meetings of the classes on their own plan
 *   scope SELF, teaches      the meetings of the classes they teach
 *   neither                  an empty list
 *
 * Every branch stays inside the period the database marks active: a timetable is
 * about the semester that runs, and the class already names its period, so no join
 * through the plan is needed for the wide branch.
 *
 * A student's plan is read whatever its status is — a draft is still the plan they
 * made — and a student with no plan reads an empty list instead of an error, because
 * nothing has gone wrong: they have not chosen anything yet.
 */
class ScheduleService
{
    use NarrowsByScope;

    /**
     * The meetings the caller may see.
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(User $user): array
    {
        $periodId = $this->activePeriodId();

        if ($periodId === null) {
            return [];
        }

        $query = $this->withDetails()
            ->where('classes.class_academic_period_id', $periodId);

        // How far `schedules.view` reaches (CR-2026-10 Paket A): every meeting, the meetings of
        // the courses in the programmes the assignment names, or only the caller's own plan or
        // classes.
        $reach = $this->rowReach($user, 'schedules.view');

        if ($reach->reachesAll()) {
            // Nothing to narrow.
        } elseif (! $reach->reachesOwnRowsOnly()) {
            $query->whereIn('courses.course_study_program_id', $reach->studyProgramsOrNothing());
        } elseif (($student = $this->student($user)) !== null) {
            $query->whereIn('schedules.schedule_class_id', $this->planClassIds($student->student_id, $periodId));
        } elseif (($lecturerId = $this->lecturerId($user)) !== null) {
            $query->where('classes.class_lecturer_id', $lecturerId);
        } else {
            return [];
        }

        return $query
            ->orderBy('schedules.schedule_date')
            ->orderBy('schedules.schedule_start')
            ->orderBy('courses.course_code')
            ->get()
            ->map(fn (object $row) => $this->present($row))
            ->all();
    }

    /**
     * The meetings a proposed meeting would clash with: the same room, the same
     * lecturer, or another meeting of the same class, at an overlapping hour on the
     * same date.
     *
     * Nothing calls this yet, because the contract has no endpoint that writes a
     * meeting. It lives here with its tests so the rule T-18 names (a clash answers
     * 409) has one place to be enforced the moment such an endpoint arrives, instead
     * of being reinvented inside a controller.
     *
     * Two meetings that merely touch — one ends at 10:30, the next starts at 10:30 —
     * are not a clash: the room and the lecturer are free again at that minute.
     *
     * @return list<array<string, mixed>>
     */
    public function conflicts(string $classId, string $date, string $start, string $end, string $room): array
    {
        $lecturerId = DB::table('classes')->where('class_id', $classId)->value('class_lecturer_id');

        if ($lecturerId === null) {
            return [];
        }

        return $this->withDetails()
            ->where('schedules.schedule_date', $date)
            ->where('schedules.schedule_start', '<', $end)
            ->where('schedules.schedule_end', '>', $start)
            ->where(function (Builder $query) use ($classId, $room, $lecturerId) {
                $query->where('schedules.schedule_room', $room)
                    ->orWhere('schedules.schedule_class_id', $classId)
                    ->orWhere('classes.class_lecturer_id', $lecturerId);
            })
            ->orderBy('schedules.schedule_start')
            ->get()
            ->map(fn (object $row) => $this->present($row))
            ->all();
    }

    /**
     * The one period marked active; the database keeps at most one.
     */
    public function activePeriodId(): ?string
    {
        return DB::table('academic_periods')
            ->where('academic_period_is_active', true)
            ->value('academic_period_id');
    }

    /**
     * The classes on a student's plan for one period, or an empty list when they have
     * no plan there yet.
     *
     * @return list<string>
     */
    private function planClassIds(string $studentId, string $periodId): array
    {
        return DB::table('krs_items')
            ->join('krs', 'krs.krs_id', '=', 'krs_items.krs_item_krs_id')
            ->where('krs.krs_student_id', $studentId)
            ->where('krs.krs_academic_period_id', $periodId)
            ->pluck('krs_items.krs_item_class_id')
            ->all();
    }

    /**
     * The student record behind a signed-in account, or null for an account that only
     * holds a staff role.
     */
    private function student(User $user): ?object
    {
        return DB::table('students')->where('student_user_id', $user->user_id)->first();
    }

    /**
     * The lecturer record behind a signed-in account. An advisor is a lecturer with one
     * more role, so both read through this.
     */
    private function lecturerId(User $user): ?string
    {
        return DB::table('lecturers')->where('lecturer_user_id', $user->user_id)->value('lecturer_id');
    }

    private function withDetails(): Builder
    {
        return DB::table('schedules')
            ->join('classes', 'classes.class_id', '=', 'schedules.schedule_class_id')
            ->join('courses', 'courses.course_id', '=', 'classes.class_course_id')
            ->join('lecturers', 'lecturers.lecturer_id', '=', 'classes.class_lecturer_id')
            ->select(
                'schedules.*',
                'classes.class_name',
                'courses.course_code',
                'courses.course_name',
                'lecturers.lecturer_full_name',
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function present(object $row): array
    {
        return [
            'scheduleId' => $row->schedule_id,
            'classId' => $row->schedule_class_id,
            'courseCode' => $row->course_code,
            'courseName' => $row->course_name,
            'className' => $row->class_name,
            'meetingNumber' => (int) $row->schedule_meeting_number,
            'date' => substr((string) $row->schedule_date, 0, 10),
            'startTime' => substr((string) $row->schedule_start, 0, 5),
            'endTime' => substr((string) $row->schedule_end, 0, 5),
            'type' => $row->schedule_type,
            'topic' => $row->schedule_topic,
            'room' => $row->schedule_room,
            'lecturerName' => $row->lecturer_full_name,
        ];
    }
}
