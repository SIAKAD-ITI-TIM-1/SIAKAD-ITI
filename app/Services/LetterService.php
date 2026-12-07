<?php

namespace App\Services;

use App\Models\User;
use App\Support\Concerns\NarrowsByScope;
use App\Support\RowReach;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Letters behind FR-T1-031 (ERD T24/T25).
 *
 * A student files one request for one type and one period; the row opens at status `P` and a
 * BAAK account without a student record has nothing to file against.
 *
 * Scope: a student reads their own letters; a scope that reaches a study programme reads the
 * letters of its students, and BAAK (UNIVERSITY) reads every one (CR-2026-10 Paket A). The
 * letter belongs to a student, so the student's programme is what places it.
 */
class LetterService
{
    use NarrowsByScope;

    /** The four status codes (BR-T1-017). */
    public const STATUS_SUBMITTED = 'P';

    public const STATUS_REJECTED = 'R';

    public const STATUS_DONE = 'D';

    public const STATUS_COLLECTED = 'U';

    public const STATUSES = [self::STATUS_SUBMITTED, self::STATUS_REJECTED, self::STATUS_DONE, self::STATUS_COLLECTED];

    /**
     * The rows the caller may read.
     *
     * @param  array<string, mixed>  $filters
     */
    public function listFor(User $user, array $filters, int $page, int $limit): LengthAwarePaginator
    {
        $student = $this->student($user);

        $query = $this->rows()
            ->orderByDesc('letters.letter_submitted_at')
            ->orderByDesc('letters.letter_id');

        // How far `letters.view` reaches (CR-2026-10 Paket A).
        $reach = $this->rowReach($user, 'letters.view');

        if ($reach->reachesAll()) {
            // Nothing to narrow.
        } elseif (! $reach->reachesOwnRowsOnly()) {
            $query->whereIn('letters.letter_student_id', $this->studentsOf($reach));
        } elseif ($student === null) {
            $query->whereRaw('1 = 0');
        } else {
            $query->where('letters.letter_student_id', $student->student_id);
        }

        if (isset($filters['status'])) {
            $query->whereIn('letters.letter_status', $filters['status']);
        }

        if (isset($filters['letterTypeId'])) {
            $query->whereIn('letters.letter_letter_type_id', $filters['letterTypeId']);
        }

        if (isset($filters['academicPeriodId'])) {
            $query->whereIn('letters.letter_academic_period_id', $filters['academicPeriodId']);
        }

        return $query->paginate(perPage: $limit, page: $page);
    }

    /**
     * File one letter for a student.
     *
     * The working unit is the one behind the student's study programme; the contract's
     * LetterInput names no unit, and the reference form files a letter under the programme's
     * unit rather than one the student picks.
     *
     * @param  array<string, mixed>  $input
     * @return array{status: string, letter: ?object}
     */
    public function create(object $student, array $input): array
    {
        $unitId = DB::table('study_programs')
            ->where('study_program_id', $student->student_study_program_id)
            ->value('study_program_unit_id');

        if ($unitId === null) {
            return ['status' => 'no_unit', 'letter' => null];
        }

        $letterId = 'ltr_'.Str::ulid();

        DB::table('letters')->insert([
            'letter_id' => $letterId,
            'letter_student_id' => $student->student_id,
            'letter_letter_type_id' => $input['letterTypeId'],
            'letter_unit_id' => $unitId,
            'letter_academic_period_id' => $input['academicPeriodId'],
            'letter_submitted_at' => now(),
            'letter_number' => null,
            'letter_status' => self::STATUS_SUBMITTED,
            'letter_admin_note' => null,
            'letter_note' => $input['note'],
            'letter_file_path' => $input['filePath'],
        ]);

        return ['status' => 'created', 'letter' => $this->find($letterId)];
    }

    /**
     * One row with its type name, or null when the id is unknown.
     */
    public function find(string $letterId): ?object
    {
        return $this->rows()->where('letters.letter_id', $letterId)->first();
    }

    /**
     * The student record behind a signed-in account, or null for a staff account.
     */
    public function student(User $user): ?object
    {
        return DB::table('students')->where('student_user_id', $user->user_id)->first();
    }

    /**
     * The students of the programmes a scope reaches, as a subquery the list filters on.
     */
    private function studentsOf(RowReach $reach): Builder
    {
        return DB::table('students')
            ->select('student_id')
            ->whereIn('student_study_program_id', $reach->studyProgramsOrNothing());
    }

    private function rows(): Builder
    {
        return DB::table('letters')
            ->join('letter_types', 'letter_types.letter_type_id', '=', 'letters.letter_letter_type_id')
            ->select('letters.*', 'letter_types.letter_type_name');
    }

    /**
     * The shape from the contract's Letter schema.
     *
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'letterId' => $row->letter_id,
            'studentId' => $row->letter_student_id,
            'letterTypeId' => $row->letter_letter_type_id,
            'letterTypeName' => $row->letter_type_name,
            'unitId' => $row->letter_unit_id,
            'academicPeriodId' => $row->letter_academic_period_id,
            'submittedAt' => date(DATE_ATOM, strtotime((string) $row->letter_submitted_at)),
            'number' => $row->letter_number,
            'status' => $row->letter_status,
            'adminNote' => $row->letter_admin_note,
            'note' => $row->letter_note,
            'filePath' => $row->letter_file_path,
            'validLecturerAt' => $row->letter_valid_lecturer_at === null
                ? null
                : date(DATE_ATOM, strtotime((string) $row->letter_valid_lecturer_at)),
            'validDeanAt' => $row->letter_valid_dean_at === null
                ? null
                : date(DATE_ATOM, strtotime((string) $row->letter_valid_dean_at)),
        ];
    }
}
