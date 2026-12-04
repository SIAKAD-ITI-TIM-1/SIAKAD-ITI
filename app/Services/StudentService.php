<?php

namespace App\Services;

use App\Support\RowReach;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
    /**
     * FR-T1-018 AC 3 keeps the bytes outside the public directory, so the photo lives on
     * the private disk: `storage/app/private`, never `public/`.
     */
    private const PHOTO_DISK = 'local';

    private const PHOTO_DIRECTORY = 'photos/students';

    private const FILTER_TO_DB = [
        'ACTIVE' => 'AKTIF',
        'CUTI' => 'CUTI',
        'NON_ACTIVE' => 'NON_AKTIF',
        'KAMPUS_MERDEKA' => 'KAMPUS_MERDEKA',
        'LULUS' => 'LULUS',
    ];

    private const DB_TO_CONTRACT = [
        'AKTIF' => 'ACTIVE',
        'CUTI' => 'CUTI',
        'NON_AKTIF' => 'NON_ACTIVE',
        'KAMPUS_MERDEKA' => 'KAMPUS_MERDEKA',
        'LULUS' => 'LULUS',
    ];

    /**
     * @param  array{studyProgramId?: list<string>|null, entryYear?: list<int>|null, academicStatus?: list<string>|null, search?: string|null}  $filters
     */
    public function paginate(array $filters, int $page, int $limit, ?RowReach $reach = null, ?string $userId = null): LengthAwarePaginator
    {
        $query = $this->rows();

        // How far the caller's `students.view` reaches, decided by the permission matrix rather
        // than by a role name (CR-2026-10 Paket A). A null reach keeps the old answer — every
        // row — for callers that never ask the question, such as a setup script.
        $reach ??= RowReach::all();

        if ($reach->reachesOwnRowsOnly()) {
            // SELF means the caller's own record and the students of the classes they teach,
            // the same rule a single record read applies.
            $query->where(function (Builder $inner) use ($userId) {
                $inner->where('students.student_user_id', $userId)
                    ->orWhereIn('students.student_id', $this->taughtStudentIds((string) $userId));
            });
        } elseif (! $reach->reachesAll()) {
            $query->whereIn('students.student_study_program_id', $reach->studyProgramsOrNothing());
        }

        // Each filter arrives as a list: contract §6.17 lets one filter carry several
        // values, and the controller has already split and checked them.
        if (isset($filters['studyProgramId'])) {
            $query->whereIn('students.student_study_program_id', $filters['studyProgramId']);
        }

        if (isset($filters['entryYear'])) {
            $query->whereIn('students.student_entry_year', $filters['entryYear']);
        }

        if (isset($filters['academicStatus'])) {
            $query->whereIn(
                'students.student_status',
                array_map(fn (string $status) => self::FILTER_TO_DB[$status], $filters['academicStatus']),
            );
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
     * Whether the caller teaches a class the student has on a plan.
     *
     * This is what SELF means for a lecturer: the students of the classes they were assigned,
     * not every record in the faculty. One definition serves both the single-record read and
     * the list, so the two can never disagree about who is "theirs".
     */
    public function teaches(string $userId, string $studentId): bool
    {
        return $this->taughtStudentIds($userId)
            ->where('krs_student_id', $studentId)
            ->exists();
    }

    /**
     * The students the caller teaches, as a subquery a list can filter on.
     */
    private function taughtStudentIds(string $userId): Builder
    {
        return DB::table('krs_items')
            ->join('krs', 'krs_id', '=', 'krs_item_krs_id')
            ->join('classes', 'class_id', '=', 'krs_item_class_id')
            ->join('lecturers', 'lecturer_id', '=', 'class_lecturer_id')
            ->where('lecturer_user_id', $userId)
            ->distinct()
            ->select('krs_student_id');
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

    /**
     * Create the student record and the account behind it.
     *
     * One transaction writes three rows — the account, its STUDENT role, and the
     * student record — so a half-created student can never exist. A NIM already in
     * use, by a student or by any account identifier, is a duplicate rather than a
     * validation error, which is the answer the contract gives for this conflict.
     *
     * @param  array<string, mixed>  $input
     * @return array{result: string, row: object|null}
     */
    public function create(array $input, ?string $password): array
    {
        if ($this->nimExists($input['nim'])) {
            return ['result' => 'duplicate_nim', 'row' => null];
        }

        $userId = 'usr_'.Str::ulid();
        $studentId = 'std_'.Str::ulid();

        try {
            DB::transaction(function () use ($input, $password, $userId, $studentId) {
                DB::table('users')->insert([
                    'user_id' => $userId,
                    'user_identifier' => $input['nim'],
                    // Without a password the secret is random and nobody holds it, so
                    // the account is created inactive: no password means no way in.
                    'user_password_hash' => Hash::make($password ?? Str::random(32)),
                    'user_full_name' => $input['fullName'],
                    'user_language' => 'ID',
                    'user_status' => $password === null ? 'INACTIVE' : 'ACTIVE',
                    'user_created_at' => now(),
                    'user_updated_at' => now(),
                ]);

                DB::table('role_user')->insert([
                    'role_user_user_id' => $userId,
                    'role_user_role_id' => 'role_student',
                ]);

                DB::table('students')->insert([
                    'student_id' => $studentId,
                    'student_user_id' => $userId,
                    'student_nim' => $input['nim'],
                    'student_full_name' => $input['fullName'],
                    'student_study_program_id' => $input['studyProgramId'],
                    'student_entry_year' => $input['entryYear'],
                    'student_curriculum_id' => $input['curriculumId'],
                    'student_system' => 'Reguler',
                    'student_status' => 'AKTIF',
                ]);
            });
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return ['result' => 'duplicate_nim', 'row' => null];
            }

            throw $e;
        }

        return ['result' => 'created', 'row' => $this->find($studentId)];
    }

    /**
     * Update the editable fields, keeping the account name in step with the record.
     *
     * @param  array<string, mixed>  $input
     * @return array{result: string, row: object|null}
     */
    public function update(string $studentId, array $input): array
    {
        $existing = DB::table('students')->where('student_id', $studentId)->first();

        if ($existing === null) {
            return ['result' => 'missing', 'row' => null];
        }

        DB::transaction(function () use ($existing, $input, $studentId) {
            DB::table('students')->where('student_id', $studentId)->update([
                'student_full_name' => $input['fullName'],
                'student_study_program_id' => $input['studyProgramId'],
                'student_entry_year' => $input['entryYear'],
                'student_curriculum_id' => $input['curriculumId'],
                'student_status' => self::FILTER_TO_DB[$input['status']] ?? $input['status'],
            ]);

            DB::table('users')->where('user_id', $existing->student_user_id)->update([
                'user_full_name' => $input['fullName'],
                'user_updated_at' => now(),
            ]);
        });

        return ['result' => 'updated', 'row' => $this->find($studentId)];
    }

    /**
     * Delete the record and the account behind it.
     *
     * A student that already has a KRS is refused: the plan points at the record and
     * the ERD keeps that reference strict, so the admin removes the plans first.
     *
     * @return string one of 'deleted', 'missing', 'in_use'
     */
    public function delete(string $studentId): string
    {
        $existing = DB::table('students')->where('student_id', $studentId)->first();

        if ($existing === null) {
            return 'missing';
        }

        if (DB::table('krs')->where('krs_student_id', $studentId)->exists()) {
            return 'in_use';
        }

        DB::transaction(function () use ($existing, $studentId) {
            // Tokens carry no foreign key, so they are removed before the account.
            DB::table('personal_access_tokens')
                ->where('tokenable_id', $existing->student_user_id)
                ->delete();

            DB::table('students')->where('student_id', $studentId)->delete();
            DB::table('users')->where('user_id', $existing->student_user_id)->delete();
        });

        return 'deleted';
    }

    private function nimExists(string $nim): bool
    {
        return DB::table('students')->where('student_nim', $nim)->exists()
            || DB::table('users')->where('user_identifier', $nim)->exists();
    }

    /**
     * Store the uploaded photo for the account behind the student record.
     *
     * The file name is the account id plus the extension the upload carries, so a second
     * upload takes the first one's place instead of filling the directory with orphans.
     * The old file is removed afterwards, once the record already points at the new one:
     * a failed write then leaves the previous photo in place rather than a broken link.
     *
     * @return array{result: string, photoPath: string|null, updatedAt: string|null}
     */
    public function storePhoto(string $studentId, UploadedFile $file): array
    {
        $existing = $this->find($studentId);

        if ($existing === null) {
            return ['result' => 'missing', 'photoPath' => null, 'updatedAt' => null];
        }

        $userId = $existing->student_user_id;
        $name = $userId.'.'.strtolower($file->extension() ?: 'jpg');

        $previous = DB::table('users')->where('user_id', $userId)->value('user_photo_path');

        $stored = $file->storeAs(self::PHOTO_DIRECTORY, $name, self::PHOTO_DISK);

        if ($stored === false) {
            return ['result' => 'failed', 'photoPath' => null, 'updatedAt' => null];
        }

        $updatedAt = now();

        DB::table('users')->where('user_id', $userId)->update([
            'user_photo_path' => $stored,
            'user_updated_at' => $updatedAt,
        ]);

        // Same id, different extension means a different file: the one it replaced is
        // dead weight, and nothing points at it any more.
        if ($previous !== null && $previous !== $stored) {
            Storage::disk(self::PHOTO_DISK)->delete($previous);
        }

        return ['result' => 'stored', 'photoPath' => $stored, 'updatedAt' => $updatedAt->toIso8601String()];
    }

    /**
     * The stored photo of a student, as a path and a content type, or null when there is none.
     *
     * CR-2026-08.1: the bytes live on the private disk, so a page cannot point a plain URL at
     * them. This method answers what the read endpoint needs — where the file is and what it
     * is — and stays honest about a row that names a file the disk no longer holds.
     *
     * @return array{path: string, mime: string}|null
     */
    public function photoFile(string $studentId): ?array
    {
        $existing = $this->find($studentId);

        if ($existing === null) {
            return null;
        }

        $path = DB::table('users')
            ->where('user_id', $existing->student_user_id)
            ->value('user_photo_path');

        if ($path === null || ! Storage::disk(self::PHOTO_DISK)->exists($path)) {
            return null;
        }

        return [
            'path' => $path,
            'mime' => Storage::disk(self::PHOTO_DISK)->mimeType($path) ?: 'application/octet-stream',
        ];
    }

    /**
     * Remove the photo of the student's account and say whether there was one.
     *
     * A delete with nothing to delete is still the state the caller asked for, so the
     * answer is a success; it is not a change, and the caller records it as such.
     *
     * @return array{result: string, removed: bool}
     */
    public function removePhoto(string $studentId): array
    {
        $existing = $this->find($studentId);

        if ($existing === null) {
            return ['result' => 'missing', 'removed' => false];
        }

        $userId = $existing->student_user_id;
        $previous = DB::table('users')->where('user_id', $userId)->value('user_photo_path');

        if ($previous === null) {
            return ['result' => 'removed', 'removed' => false];
        }

        // The record is the source of truth, so it is cleared first; a file left behind by
        // a failed unlink is invisible to every reader and can be cleaned up later.
        DB::table('users')->where('user_id', $userId)->update([
            'user_photo_path' => null,
            'user_updated_at' => now(),
        ]);

        Storage::disk(self::PHOTO_DISK)->delete($previous);

        return ['result' => 'removed', 'removed' => true];
    }

    private function isDuplicate(QueryException $e): bool
    {
        return str_contains($e->getMessage(), 'students_student_nim_unique')
            || str_contains($e->getMessage(), 'users_user_identifier_unique');
    }

    private function rows(): Builder
    {
        return DB::table('students')
            ->join('study_programs', 'study_programs.study_program_id', '=', 'students.student_study_program_id')
            ->select('students.*', 'study_programs.study_program_name');
    }
}
