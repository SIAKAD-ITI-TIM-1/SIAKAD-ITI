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
 * Letters behind FR-T1-031 and FR-T1-032 (ERD T24/T25).
 *
 * A student files one request for one type and one period; the row opens at status `P`. The
 * two-level validation then fills the lecturer column first and the dean column second, and
 * a refusal at either level ends the request with `R` and the admin note. The status is
 * decided by the row, never by what the caller sends: the dean level is refused until the
 * lecturer level has been approved, which is the jump FR-T1-032 AC 1 forbids.
 *
 * Which role owns which level is written as a table (LEVEL_ROLE): the contract gives the
 * validate endpoint to both roles, and the level names the one that may decide it. The
 * person who decides must also hold that role, so a BAAK account cannot sign the lecturer
 * level even though the route admits it.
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

    /** The two validation levels, named after the ERD columns. */
    public const LEVEL_LECTURER = 'LECTURER';

    public const LEVEL_DEAN = 'DEAN';

    public const LEVELS = [self::LEVEL_LECTURER, self::LEVEL_DEAN];

    public const DECISION_APPROVED = 'APPROVED';

    public const DECISION_REJECTED = 'REJECTED';

    public const DECISIONS = [self::DECISION_APPROVED, self::DECISION_REJECTED];

    /** The role that may decide each level (BR-T1-051, BR-T1-060). */
    public const LEVEL_ROLE = [
        self::LEVEL_LECTURER => 'ACADEMIC_ADVISOR',
        self::LEVEL_DEAN => 'BAAK',
    ];

    /** The status a level must find before it may decide. */
    private const LEVEL_PREVIOUS = [
        self::LEVEL_LECTURER => self::STATUS_SUBMITTED,
        self::LEVEL_DEAN => self::STATUS_SUBMITTED,
    ];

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
     * Decide one validation level.
     *
     * @return array{status: string}
     */
    public function decide(string $letterId, User $user, string $level, string $decision, ?string $note): array
    {
        return DB::transaction(function () use ($letterId, $user, $level, $decision, $note) {
            $letter = DB::table('letters')->where('letter_id', $letterId)->lockForUpdate()->first();

            if ($letter === null) {
                return ['status' => 'missing'];
            }

            // A letter that is refused, done, or already collected accepts no more decisions.
            if (in_array($letter->letter_status, [self::STATUS_REJECTED, self::STATUS_DONE, self::STATUS_COLLECTED], true)) {
                return ['status' => 'closed'];
            }

            if ($level === self::LEVEL_LECTURER && $letter->letter_valid_lecturer_at !== null) {
                return ['status' => 'already'];
            }

            // The dean level cannot open before the lecturer level is approved (FR-T1-032 AC 1).
            if ($level === self::LEVEL_DEAN && ($letter->letter_valid_lecturer_at === null || $letter->letter_status !== self::LEVEL_PREVIOUS[self::LEVEL_DEAN])) {
                return ['status' => 'out_of_turn'];
            }

            if ($decision === self::DECISION_REJECTED) {
                DB::table('letters')->where('letter_id', $letterId)->update([
                    'letter_status' => self::STATUS_REJECTED,
                    'letter_admin_note' => $note,
                ]);

                return ['status' => 'rejected'];
            }

            $row = ['letter_admin_note' => $note ?? $letter->letter_admin_note];

            if ($level === self::LEVEL_LECTURER) {
                $row['letter_valid_lecturer_by'] = $user->user_id;
                $row['letter_valid_lecturer_at'] = now();
            } else {
                $row['letter_valid_dean_by'] = $user->user_id;
                $row['letter_valid_dean_at'] = now();
                // Both levels approved, so the letter is finished (status D).
                $row['letter_status'] = self::STATUS_DONE;
            }

            DB::table('letters')->where('letter_id', $letterId)->update($row);

            return ['status' => 'approved'];
        });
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
