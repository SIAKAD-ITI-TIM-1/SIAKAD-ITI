<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Supporting activities behind FR-T1-035 (ERD T30-T31).
 *
 * A student records KKN, kerja praktek, PKM, competitions, and student activities against
 * a period, and reads their own rows back. `ADMIN_PRODI` reads every row, because the
 * contract gives this endpoint no `studentId` parameter to narrow with.
 *
 * The decree pair is what makes a row official, so a second row with the same decree for
 * the same student, type, and period is refused instead of silently doubling the record.
 * The unique key in the table says the same thing; the check below answers 422 before the
 * database has to raise anything.
 */
class SupportingActivityService
{
    /** The roles that read every row instead of only their own. */
    private const STAFF_ROLES = ['ADMIN_PRODI'];

    /**
     * The rows the caller may read.
     */
    public function listFor(User $user, int $page, int $limit): LengthAwarePaginator
    {
        $roles = $user->roles()->pluck('role_name')->all();
        $student = $this->student($user);

        $query = DB::table('supporting_activities')
            ->orderByDesc('supporting_activity_start_date')
            ->orderByDesc('supporting_activity_id');

        if (array_intersect($roles, self::STAFF_ROLES) === []) {
            if ($student === null) {
                // A role without a student record has nothing of its own to read.
                $query->whereRaw('1 = 0');
            } else {
                $query->where('supporting_activity_student_id', $student->student_id);
            }
        }

        return $query->paginate(perPage: $limit, page: $page);
    }

    /**
     * Record one activity for the signed-in student.
     *
     * @param  array<string, mixed>  $input
     * @return array{status: string, activity: ?object}
     */
    public function create(object $student, array $input): array
    {
        $duplicate = DB::table('supporting_activities')
            ->where('supporting_activity_student_id', $student->student_id)
            ->where('supporting_activity_type_id', $input['typeId'])
            ->where('supporting_activity_academic_period_id', $input['academicPeriodId'])
            ->where('supporting_activity_decree_number', $input['decreeNumber'])
            ->exists();

        if ($duplicate) {
            return ['status' => 'duplicate', 'activity' => null];
        }

        $activityId = 'sup_'.Str::ulid();

        DB::table('supporting_activities')->insert([
            'supporting_activity_id' => $activityId,
            'supporting_activity_student_id' => $student->student_id,
            'supporting_activity_unit_id' => $input['unitId'],
            'supporting_activity_academic_period_id' => $input['academicPeriodId'],
            'supporting_activity_type_id' => $input['typeId'],
            'supporting_activity_department_id' => $input['departmentId'],
            'supporting_activity_department_en' => $input['departmentEn'],
            'supporting_activity_group' => $input['group'] ?? null,
            'supporting_activity_company_name' => $input['companyName'] ?? null,
            'supporting_activity_company_address' => $input['companyAddress'] ?? null,
            'supporting_activity_start_date' => $input['startDate'],
            'supporting_activity_end_date' => $input['endDate'],
            'supporting_activity_decree_number' => $input['decreeNumber'],
            'supporting_activity_decree_date' => $input['decreeDate'],
        ]);

        return ['status' => 'created', 'activity' => $this->find($activityId)];
    }

    /**
     * One row, or null when the id is unknown.
     */
    public function find(string $activityId): ?object
    {
        return DB::table('supporting_activities')
            ->where('supporting_activity_id', $activityId)
            ->first();
    }

    /**
     * The student record behind a signed-in account, or null for a staff account.
     */
    public function student(User $user): ?object
    {
        return DB::table('students')->where('student_user_id', $user->user_id)->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'supportingId' => $row->supporting_activity_id,
            'studentId' => $row->supporting_activity_student_id,
            'unitId' => $row->supporting_activity_unit_id,
            'academicPeriodId' => $row->supporting_activity_academic_period_id,
            'typeId' => $row->supporting_activity_type_id,
            'departmentId' => $row->supporting_activity_department_id,
            'departmentEn' => $row->supporting_activity_department_en,
            'group' => $row->supporting_activity_group,
            'companyName' => $row->supporting_activity_company_name,
            'companyAddress' => $row->supporting_activity_company_address,
            'startDate' => substr((string) $row->supporting_activity_start_date, 0, 10),
            'endDate' => substr((string) $row->supporting_activity_end_date, 0, 10),
            'decreeNumber' => $row->supporting_activity_decree_number,
            'decreeDate' => substr((string) $row->supporting_activity_decree_date, 0, 10),
        ];
    }
}
