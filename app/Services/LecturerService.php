<?php

namespace App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Lecturer records as the contract's Lecturer schema shows them.
 *
 * The status filter is written as "aktif atau non_aktif" in the contract table; the
 * database stores AKTIF and NON_AKTIF. Both spellings are accepted and the stored
 * code is what the response carries.
 *
 * Creating a lecturer also creates the account behind the record, for the same reason
 * students get one: `lecturers.lecturer_user_id` is not nullable, and a lecturer who
 * cannot sign in cannot teach anything through the API.
 */
class LecturerService
{
    /**
     * @param  array{unitId?: list<string>|null, status?: list<string>|null, search?: string|null}  $filters
     */
    public function paginate(array $filters, int $page, int $limit): LengthAwarePaginator
    {
        $query = $this->rows();

        // Each filter arrives as a list: contract §6.17 lets one filter carry several
        // values, and the controller has already split, checked, and upper-cased them.
        if (isset($filters['unitId'])) {
            $query->whereIn('lecturers.lecturer_unit_id', $filters['unitId']);
        }

        if (isset($filters['status'])) {
            $query->whereIn('lecturers.lecturer_status', $filters['status']);
        }

        if (isset($filters['search'])) {
            $needle = '%'.$filters['search'].'%';

            $query->where(function (Builder $inner) use ($needle) {
                $inner->where('lecturers.lecturer_nidn', 'ilike', $needle)
                    ->orWhere('lecturers.lecturer_full_name', 'ilike', $needle);
            });
        }

        return $query
            ->orderBy('lecturers.lecturer_full_name')
            ->paginate(perPage: $limit, page: $page);
    }

    public function find(string $lecturerId): ?object
    {
        return $this->rows()->where('lecturers.lecturer_id', $lecturerId)->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'lecturerId' => $row->lecturer_id,
            'nidn' => $row->lecturer_nidn,
            'fullName' => $row->lecturer_full_name,
            'unitId' => $row->lecturer_unit_id,
            'unitName' => $row->unit_name,
            'status' => $row->lecturer_status,
            'userId' => $row->lecturer_user_id,
        ];
    }

    private function rows(): Builder
    {
        return DB::table('lecturers')
            ->join('units', 'units.unit_id', '=', 'lecturers.lecturer_unit_id')
            ->select('lecturers.*', 'units.unit_name');
    }

    /**
     * Create the lecturer record and the account behind it.
     *
     * @param  array<string, mixed>  $input
     * @return array{result: string, row: object|null}
     */
    public function create(array $input, ?string $password): array
    {
        if ($this->nidnExists($input['nidn'])) {
            return ['result' => 'duplicate_nidn', 'row' => null];
        }

        $userId = 'usr_'.Str::ulid();
        $lecturerId = 'lec_'.Str::ulid();

        try {
            DB::transaction(function () use ($input, $password, $userId, $lecturerId) {
                DB::table('users')->insert([
                    'user_id' => $userId,
                    'user_identifier' => $input['nidn'],
                    // Same rule as a student: no password means no way in, so the
                    // account is created inactive instead of pretending otherwise.
                    'user_password_hash' => Hash::make($password ?? Str::random(32)),
                    'user_full_name' => $input['fullName'],
                    'user_language' => 'ID',
                    'user_status' => $password === null ? 'INACTIVE' : 'ACTIVE',
                    'user_created_at' => now(),
                    'user_updated_at' => now(),
                ]);

                DB::table('role_user')->insert([
                    'role_user_user_id' => $userId,
                    'role_user_role_id' => 'role_lecturer',
                ]);

                DB::table('lecturers')->insert([
                    'lecturer_id' => $lecturerId,
                    'lecturer_user_id' => $userId,
                    'lecturer_nidn' => $input['nidn'],
                    'lecturer_full_name' => $input['fullName'],
                    'lecturer_unit_id' => $input['unitId'],
                    'lecturer_status' => strtoupper($input['status']),
                ]);
            });
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return ['result' => 'duplicate_nidn', 'row' => null];
            }

            throw $e;
        }

        return ['result' => 'created', 'row' => $this->find($lecturerId)];
    }

    /**
     * Update the record; the NIDN is part of the contract input, so renaming it is
     * allowed as long as no other lecturer holds the new one.
     *
     * @param  array<string, mixed>  $input
     * @return array{result: string, row: object|null}
     */
    public function update(string $lecturerId, array $input): array
    {
        $existing = DB::table('lecturers')->where('lecturer_id', $lecturerId)->first();

        if ($existing === null) {
            return ['result' => 'missing', 'row' => null];
        }

        if ($this->nidnExists($input['nidn'], $lecturerId)) {
            return ['result' => 'duplicate_nidn', 'row' => null];
        }

        try {
            DB::transaction(function () use ($existing, $input, $lecturerId) {
                DB::table('lecturers')->where('lecturer_id', $lecturerId)->update([
                    'lecturer_nidn' => $input['nidn'],
                    'lecturer_full_name' => $input['fullName'],
                    'lecturer_unit_id' => $input['unitId'],
                    'lecturer_status' => strtoupper($input['status']),
                ]);

                DB::table('users')->where('user_id', $existing->lecturer_user_id)->update([
                    'user_identifier' => $input['nidn'],
                    'user_full_name' => $input['fullName'],
                    'user_updated_at' => now(),
                ]);
            });
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return ['result' => 'duplicate_nidn', 'row' => null];
            }

            throw $e;
        }

        return ['result' => 'updated', 'row' => $this->find($lecturerId)];
    }

    /**
     * Delete the record and the account behind it.
     *
     * A lecturer who still teaches a class is refused: the class would lose the person
     * in front of it, and the ERD keeps that reference strict.
     *
     * @return string one of 'deleted', 'missing', 'in_use'
     */
    public function delete(string $lecturerId): string
    {
        $existing = DB::table('lecturers')->where('lecturer_id', $lecturerId)->first();

        if ($existing === null) {
            return 'missing';
        }

        if (DB::table('classes')->where('class_lecturer_id', $lecturerId)->exists()) {
            return 'in_use';
        }

        DB::transaction(function () use ($existing, $lecturerId) {
            DB::table('personal_access_tokens')
                ->where('tokenable_id', $existing->lecturer_user_id)
                ->delete();

            DB::table('lecturers')->where('lecturer_id', $lecturerId)->delete();
            DB::table('users')->where('user_id', $existing->lecturer_user_id)->delete();
        });

        return 'deleted';
    }

    private function nidnExists(string $nidn, ?string $exceptLecturerId = null): bool
    {
        $takenByLecturer = DB::table('lecturers')
            ->where('lecturer_nidn', $nidn)
            ->when($exceptLecturerId !== null, fn ($query) => $query->where('lecturer_id', '!=', $exceptLecturerId))
            ->exists();

        if ($takenByLecturer) {
            return true;
        }

        // Account identifiers are unique across every role, but the lecturer's own
        // account must not count against them: an edit keeps the NIDN it already has.
        $ownUserId = $exceptLecturerId === null
            ? null
            : DB::table('lecturers')->where('lecturer_id', $exceptLecturerId)->value('lecturer_user_id');

        return DB::table('users')
            ->where('user_identifier', $nidn)
            ->when($ownUserId !== null, fn ($query) => $query->where('user_id', '!=', $ownUserId))
            ->exists();
    }

    private function isDuplicate(QueryException $e): bool
    {
        return str_contains($e->getMessage(), 'lecturers_lecturer_nidn_unique')
            || str_contains($e->getMessage(), 'users_user_identifier_unique');
    }
}
