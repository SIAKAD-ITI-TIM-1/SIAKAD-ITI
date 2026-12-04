<?php

namespace App\Services;

use App\Models\User;
use App\Support\Concerns\NarrowsByScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Attendance per meeting (FR-T1-011, ERD T15).
 *
 * The contract has no endpoint that creates a meeting or an attendance row, so the sheet is opened
 * from the read: a caller who may record asks for one meeting (`classId` + `meetingNumber`) and the
 * rows appear for the students on that class's plan, one per student, the first time. The unique
 * key is what makes the repeat harmless.
 *
 * An opened row is ALPA with `recorded_by` null. None of the four statuses means "not yet", and a
 * blank status would break the column's enum; `recorded_by` is what says whether a human has
 * decided. A page can show the placeholder as "belum dicatat" without a fifth value.
 */
class AttendanceService
{
    use NarrowsByScope;

    /** The four statuses of the contract; the opening placeholder is the first one that fits. */
    public const STATUSES = ['HADIR', 'SAKIT', 'IZIN', 'ALPA'];

    public const OPENING_STATUS = 'ALPA';

    /**
     * @param  array{classId?: list<string>|null, studentId?: list<string>|null, meetingNumber?: int|null}  $filters
     */
    public function listFor(User $user, array $filters, int $page, int $limit): LengthAwarePaginator
    {
        $query = $this->rows();

        // How far `attendances.view` reaches (CR-2026-10 Paket A): every row, the rows of the
        // programmes the assignment names, or the caller's own — a student's own record, or the
        // classes a lecturer teaches.
        $reach = $this->rowReach($user, 'attendances.view');

        if ($reach->reachesAll()) {
            // Nothing to narrow.
        } elseif (! $reach->reachesOwnRowsOnly()) {
            $query->whereIn('courses.course_study_program_id', $reach->studyProgramsOrNothing());
        } else {
            $student = $this->student($user);
            $lecturerId = $this->lecturerId($user);

            if ($student !== null) {
                $query->where('attendances.attendance_student_id', $student->student_id);
            } elseif ($lecturerId !== null) {
                $query->where('classes.class_lecturer_id', $lecturerId);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if (($classes = $filters['classId'] ?? null) !== null) {
            $query->whereIn('classes.class_id', $classes);
        }

        if (($students = $filters['studentId'] ?? null) !== null) {
            $query->whereIn('attendances.attendance_student_id', $students);
        }

        if (($meeting = $filters['meetingNumber'] ?? null) !== null) {
            $query->where('schedules.schedule_meeting_number', $meeting);
        }

        return $query
            ->orderBy('schedules.schedule_date')
            ->orderBy('students.student_nim')
            ->paginate(perPage: $limit, page: $page);
    }

    /**
     * Open the sheet of one meeting: one row per student on the class's plan.
     *
     * @return int the number of rows this call opened, zero when the meeting does not exist
     */
    public function openMeeting(string $classId, int $meetingNumber): int
    {
        $scheduleId = DB::table('schedules')
            ->where('schedule_class_id', $classId)
            ->where('schedule_meeting_number', $meetingNumber)
            ->value('schedule_id');

        if ($scheduleId === null) {
            return 0;
        }

        $students = DB::table('krs_items')
            ->join('krs', 'krs_id', '=', 'krs_item_krs_id')
            ->where('krs_item_class_id', $classId)
            ->distinct()
            ->pluck('krs_student_id');

        $now = now();
        $opened = 0;

        foreach ($students as $studentId) {
            $opened += DB::table('attendances')->insertOrIgnore([
                'attendance_id' => 'att_'.Str::ulid(),
                'attendance_schedule_id' => $scheduleId,
                'attendance_student_id' => $studentId,
                'attendance_status' => self::OPENING_STATUS,
                'attendance_created_at' => $now,
                'attendance_updated_at' => $now,
            ]);
        }

        return $opened;
    }

    /**
     * Write one status.
     *
     * @return array{status: string, row: object|null} one of 'recorded', 'missing', 'forbidden'
     */
    public function record(User $user, string $attendanceId, string $status, ?string $note): array
    {
        $row = $this->rows()
            ->addSelect('classes.class_lecturer_id', 'courses.course_study_program_id')
            ->where('attendances.attendance_id', $attendanceId)
            ->first();

        if ($row === null) {
            return ['status' => 'missing', 'row' => null];
        }

        if (! $this->mayRecord($user, $row)) {
            return ['status' => 'forbidden', 'row' => null];
        }

        DB::table('attendances')->where('attendance_id', $attendanceId)->update([
            'attendance_status' => $status,
            'attendance_note' => $note,
            'attendance_recorded_by' => $user->user_id,
            'attendance_recorded_at' => now(),
            'attendance_updated_at' => now(),
        ]);

        return ['status' => 'recorded', 'row' => $this->find($attendanceId)];
    }

    public function find(string $attendanceId): ?object
    {
        return $this->rows()->where('attendances.attendance_id', $attendanceId)->first();
    }

    /**
     * The student record behind a signed-in account, or null for a staff account.
     */
    public function student(User $user): ?object
    {
        return DB::table('students')->where('student_user_id', $user->user_id)->first();
    }

    /**
     * The lecturer record behind a signed-in account, or null for anybody else.
     */
    public function lecturerId(User $user): ?string
    {
        return DB::table('lecturers')->where('lecturer_user_id', $user->user_id)->value('lecturer_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'attendanceId' => $row->attendance_id,
            'classId' => $row->schedule_class_id,
            'studentId' => $row->attendance_student_id,
            'meetingNumber' => (int) $row->schedule_meeting_number,
            'date' => substr((string) $row->schedule_date, 0, 10),
            'status' => $row->attendance_status,
            'note' => $row->attendance_note,
            'recordedBy' => $row->attendance_recorded_by,
        ];
    }

    /**
     * Whether this caller may write the status of this row: a code that reaches the class's
     * programme, or the lecturer the class belongs to.
     */
    private function mayRecord(User $user, object $row): bool
    {
        if ($this->reachesProgramme($user, 'attendances.record', $row->course_study_program_id)) {
            return true;
        }

        $lecturerId = $this->lecturerId($user);

        return $lecturerId !== null && $lecturerId === $row->class_lecturer_id;
    }

    private function rows(): Builder
    {
        return DB::table('attendances')
            ->join('schedules', 'schedule_id', '=', 'attendance_schedule_id')
            ->join('classes', 'class_id', '=', 'schedule_class_id')
            ->join('courses', 'course_id', '=', 'class_course_id')
            ->join('students', 'student_id', '=', 'attendance_student_id')
            ->select(
                'attendances.*',
                'schedules.schedule_class_id',
                'schedules.schedule_meeting_number',
                'schedules.schedule_date',
                'students.student_nim',
            );
    }
}
