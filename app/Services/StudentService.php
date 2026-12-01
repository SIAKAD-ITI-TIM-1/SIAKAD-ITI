<?php

namespace App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Student records as the contract's Student schema shows them.
 *
 * The academic status has two vocabularies: the contract filters with
 * ACTIVE/CUTI/NON_ACTIVE, while the database stores the SIAKAD codes AKTIF/CUTI/
 * NON_AKTIF (plus the later KAMPUS_MERDEKA and LULUS). This class is the one place
 * that translates between them, in both directions.
 *
 * `advisorLecturerId` and `advisorLecturerName` are answered as null for now. The
 * ERD keeps the advisor on `student_periods.student_period_advisor_lecturer_id`,
 * and that table belongs to M04 and does not exist yet. Both properties are
 * nullable and none of them is required, so the answer is honest rather than
 * invented.
 */
class StudentService
{
    private const FILTER_TO_DB = [
        'ACTIVE' => 'AKTIF',
        'CUTI' => 'CUTI',
        'NON_ACTIVE' => 'NON_AKTIF',
    ];

    private const DB_TO_CONTRACT = [
        'AKTIF' => 'ACTIVE',
        'CUTI' => 'CUTI',
        'NON_AKTIF' => 'NON_ACTIVE',
        'KAMPUS_MERDEKA' => 'KAMPUS_MERDEKA',
        'LULUS' => 'LULUS',
    ];

    /**
     * @param  array{studyProgramId?: string, entryYear?: int, academicStatus?: string, search?: string}  $filters
     */
    public function paginate(array $filters, int $page, int $limit): LengthAwarePaginator
    {
        $query = $this->rows();

        if (isset($filters['studyProgramId'])) {
            $query->where('students.student_study_program_id', $filters['studyProgramId']);
        }

        if (isset($filters['entryYear'])) {
            $query->where('students.student_entry_year', $filters['entryYear']);
        }

        if (isset($filters['academicStatus'])) {
            $query->where('students.student_status', self::FILTER_TO_DB[$filters['academicStatus']]);
        }

        if (isset($filters['search'])) {
            $needle = '%'.$filters['search'].'%';

            $query->where(function (Builder $inner) use ($needle) {
                $inner->where('students.student_nim', 'ilike', $needle)
                    ->orWhere('students.student_full_name', 'ilike', $needle);
            });
        }

        return $query
            ->orderBy('students.student_nim')
            ->paginate(perPage: $limit, page: $page);
    }

    public function find(string $studentId): ?object
    {
        return $this->rows()->where('students.student_id', $studentId)->first();
    }

    /**
     * The record of the account behind the signed-in student, if there is one.
     */
    public function forUser(string $userId): ?object
    {
        return $this->rows()->where('students.student_user_id', $userId)->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'studentId' => $row->student_id,
            'nim' => $row->student_nim,
            'fullName' => $row->student_full_name,
            'studyProgramId' => $row->student_study_program_id,
            'studyProgramName' => $row->study_program_name,
            'entryYear' => (int) $row->student_entry_year,
            'curriculumId' => (string) $row->student_curriculum_id,
            'status' => self::DB_TO_CONTRACT[$row->student_status] ?? $row->student_status,
            'advisorLecturerId' => null,
            'advisorLecturerName' => null,
            'campusEmail' => (string) $row->student_campus_email,
            'phone' => (string) $row->student_phone,
        ];
    }

    private function rows(): Builder
    {
        return DB::table('students')
            ->join('study_programs', 'study_programs.study_program_id', '=', 'students.student_study_program_id')
            ->select('students.*', 'study_programs.study_program_name');
    }
}
