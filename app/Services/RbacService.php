<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The authority tables (CR-2026-10 Paket A, issue #168): the role list with the matrix each
 * role holds, the permission catalogue, and the changes an admin may make to either.
 *
 * Every list here is read whole. Eight roles, 101 codes, and 299 pairs are a bounded set, and
 * the matrix screen draws every row it receives, so paging would add a parameter the contract
 * does not declare. Nothing is cached: an admin who moves a permission sees the new matrix on
 * the next read, the same promise the gate makes on every request.
 *
 * The write methods return what happened rather than throwing, because the controller needs to
 * answer three different refusals — a role that does not exist, a system role, and a role still
 * held by somebody — with the type the contract gives each of them.
 */
class RbacService
{
    /**
     * Every role, ordered by name, each carrying the permissions it holds.
     *
     * @return array<int, object>
     */
    public function rolesWithMatrix(): array
    {
        $roles = DB::table('roles')
            ->orderBy('role_name')
            ->get(['role_id', 'role_name', 'role_display_name', 'role_is_system', 'role_is_preset', 'role_description', 'role_created_at', 'role_updated_at'])
            ->keyBy('role_id');

        foreach ($roles as $role) {
            $role->permissions = [];
        }

        $items = DB::table('role_permission')
            ->join('permissions', 'permission_id', '=', 'role_permission_permission_id')
            ->orderBy('permission_code')
            ->get(['role_permission_role_id', 'permission_id', 'role_permission_data_scope']);

        foreach ($items as $item) {
            $roles[$item->role_permission_role_id]->permissions[] = [
                'permissionId' => $item->permission_id,
                'dataScope' => $item->role_permission_data_scope,
            ];
        }

        return array_values($roles->all());
    }

    /**
     * One role with its matrix, or null when it does not exist.
     */
    public function roleWithMatrix(string $roleId): ?object
    {
        foreach ($this->rolesWithMatrix() as $role) {
            if ($role->role_id === $roleId) {
                return $role;
            }
        }

        return null;
    }

    /**
     * The catalogue, grouped by module for the matrix screen: the group is the part of the
     * code before the dot, so the screen can lay one block per module without a second list.
     *
     * @return array<int, object>
     */
    public function permissions(): array
    {
        return DB::table('permissions')
            ->orderBy('permission_group')
            ->orderBy('permission_code')
            ->get(['permission_id', 'permission_code', 'permission_group', 'permission_label', 'permission_description'])
            ->all();
    }

    /**
     * Create a role an admin names. Its slug is derived from the name, because the contract's
     * RoleInput carries no slug and the pattern `^role_` has to hold for every row.
     *
     * @param  array{name: string, displayName: string, description?: string|null}  $data
     * @return array{created: bool, field?: string, role?: object}
     */
    public function createRole(array $data): array
    {
        $name = trim($data['name']);

        // Compared lower-cased: `PENGAWAS` and `pengawas` would be two rows that read the same
        // to a human, and the database's unique index would let both in.
        $taken = DB::table('roles')->whereRaw('lower(role_name) = ?', [mb_strtolower($name)])->exists();

        if ($taken) {
            return ['created' => false, 'field' => 'name'];
        }

        $roleId = 'role_'.Str::slug($name, '_');

        if (DB::table('roles')->where('role_id', $roleId)->exists()) {
            return ['created' => false, 'field' => 'name'];
        }

        $now = now();

        DB::table('roles')->insert([
            'role_id' => $roleId,
            'role_name' => $name,
            'role_display_name' => $data['displayName'],
            'role_is_system' => false,
            'role_is_preset' => false,
            'role_description' => $data['description'] ?? null,
            'role_created_at' => $now,
            'role_updated_at' => $now,
        ]);

        return ['created' => true, 'role' => $this->roleWithMatrix($roleId)];
    }

    /**
     * Change the name a screen shows and the description. The slug is not touched: see
     * UpdateRoleRequest for why.
     *
     * @param  array{displayName: string, description?: string|null}  $data
     * @return array{found: bool, before?: array<string, mixed>, role?: object}
     */
    public function updateRole(string $roleId, array $data): array
    {
        $row = DB::table('roles')->where('role_id', $roleId)->first();

        if ($row === null) {
            return ['found' => false];
        }

        $before = $this->snapshot($row);

        DB::table('roles')->where('role_id', $roleId)->update([
            'role_display_name' => $data['displayName'],
            'role_description' => $data['description'] ?? null,
            'role_updated_at' => now(),
        ]);

        return ['found' => true, 'before' => $before, 'role' => $this->roleWithMatrix($roleId)];
    }

    /**
     * Delete a role no one holds. A system role never goes, and neither does one a `role_user`
     * row still points at: removing it would take authority away from a person without anybody
     * deciding that (ERD integrity rule 25).
     *
     * @return array{outcome: string, before?: array<string, mixed>}
     */
    public function deleteRole(string $roleId): array
    {
        $row = DB::table('roles')->where('role_id', $roleId)->first();

        if ($row === null) {
            return ['outcome' => 'missing'];
        }

        if ($row->role_is_system) {
            return ['outcome' => 'system', 'before' => $this->snapshot($row)];
        }

        if (DB::table('role_user')->where('role_user_role_id', $roleId)->exists()) {
            return ['outcome' => 'in_use', 'before' => $this->snapshot($row)];
        }

        $before = $this->snapshot($row);

        // `role_permission` rows leave with the role: the foreign key cascades, so a matrix
        // cannot survive the role it described.
        DB::table('roles')->where('role_id', $roleId)->delete();

        return ['outcome' => 'deleted', 'before' => $before];
    }

    /**
     * Replace one role's matrix with the pairs the caller sends.
     *
     * The body is the whole matrix, not a diff: the screen sends what its checkboxes say, and
     * the table is made to say the same. Deleting and inserting inside one transaction keeps a
     * reader from seeing a role with half a matrix while the call is in flight.
     *
     * @param  array<int, array{permissionId: string, dataScope: string}>  $items
     * @return array{found: bool, before?: array<int, array<string, string>>, after?: array<int, array<string, string>>}
     */
    public function replaceMatrix(string $roleId, array $items): array
    {
        if (! DB::table('roles')->where('role_id', $roleId)->exists()) {
            return ['found' => false];
        }

        $before = $this->matrixOf($roleId);

        $after = array_map(fn (array $item): array => [
            'permissionId' => $item['permissionId'],
            'dataScope' => $item['dataScope'],
        ], $items);

        usort($after, fn (array $a, array $b): int => strcmp($a['permissionId'], $b['permissionId']));

        $now = now();

        DB::transaction(function () use ($roleId, $after, $now): void {
            DB::table('role_permission')->where('role_permission_role_id', $roleId)->delete();

            if ($after === []) {
                return;
            }

            DB::table('role_permission')->insert(array_map(fn (array $item): array => [
                'role_permission_id' => 'rpm_'.$roleId.'_'.substr($item['permissionId'], strlen('prm_')),
                'role_permission_role_id' => $roleId,
                'role_permission_permission_id' => $item['permissionId'],
                'role_permission_data_scope' => $item['dataScope'],
                'role_permission_created_at' => $now,
                'role_permission_updated_at' => $now,
            ], $after));
        });

        return ['found' => true, 'before' => $before, 'after' => $after];
    }

    /**
     * The matrix a role holds now, in the order the catalogue lists it.
     *
     * @return array<int, array{permissionId: string, dataScope: string}>
     */
    private function matrixOf(string $roleId): array
    {
        return DB::table('role_permission')
            ->join('permissions', 'permission_id', '=', 'role_permission_permission_id')
            ->where('role_permission_role_id', $roleId)
            ->orderBy('permission_code')
            ->get(['permission_id', 'role_permission_data_scope'])
            ->map(fn (object $row): array => [
                'permissionId' => $row->permission_id,
                'dataScope' => $row->role_permission_data_scope,
            ])
            ->all();
    }

    /**
     * The roles one user holds.
     *
     * @return array<int, object>
     */
    public function assignmentsFor(string $userId): array
    {
        return DB::table('role_user')
            ->join('roles', 'role_id', '=', 'role_user_role_id')
            ->where('role_user_user_id', $userId)
            ->orderBy('roles.role_name')
            ->orderBy('role_user_unit_id')
            ->get([
                'role_user_id',
                'role_user_user_id',
                'role_user_role_id',
                'role_name',
                'role_user_unit_id',
                'role_user_assigned_by',
                'role_user_created_at',
            ])
            ->all();
    }

    /**
     * Hand a user one role, for one unit when the role reaches across a programme.
     *
     * ERD integrity rule 26 in one place: a role whose codes are scoped STUDY_PROGRAM or FACULTY
     * needs a unit of the matching level, and a role whose codes are all SELF or UNIVERSITY must
     * not carry one — an empty unit there would read as "every programme" to a careless reader,
     * which is the opposite of what SELF means. PostgreSQL cannot check one table against another
     * without a trigger, so the check lives here and is refused with 422.
     *
     * @return array{outcome: string, assignment?: object, before?: array<string, mixed>}
     */
    public function assignRole(string $userId, string $roleId, ?string $unitId, ?string $actorId): array
    {
        if (! DB::table('roles')->where('role_id', $roleId)->exists()) {
            return ['outcome' => 'role_missing'];
        }

        $reachesProgramme = $this->reaches($roleId, ['STUDY_PROGRAM', 'FACULTY']);

        if ($reachesProgramme && $unitId === null) {
            return ['outcome' => 'unit_required'];
        }

        if (! $reachesProgramme && $unitId !== null) {
            return ['outcome' => 'unit_forbidden'];
        }

        if ($unitId !== null) {
            $level = DB::table('units')->where('unit_id', $unitId)->value('unit_level');
            $wanted = $this->reaches($roleId, ['FACULTY']) ? 'FAKULTAS' : 'PRODI';

            if ($level !== $wanted) {
                return ['outcome' => 'unit_level'];
            }
        }

        $duplicate = DB::table('role_user')
            ->where('role_user_user_id', $userId)
            ->where('role_user_role_id', $roleId)
            ->where(fn ($query) => $unitId === null
                ? $query->whereNull('role_user_unit_id')
                : $query->where('role_user_unit_id', $unitId))
            ->exists();

        if ($duplicate) {
            return ['outcome' => 'duplicate'];
        }

        $roleUserId = 'ru_'.Str::uuid();
        $now = now();

        DB::table('role_user')->insert([
            'role_user_id' => $roleUserId,
            'role_user_user_id' => $userId,
            'role_user_role_id' => $roleId,
            'role_user_unit_id' => $unitId,
            'role_user_assigned_by' => $actorId,
            'role_user_created_at' => $now,
            'role_user_updated_at' => $now,
        ]);

        return ['outcome' => 'assigned', 'assignment' => $this->assignment($userId, $roleUserId)];
    }

    /**
     * Take one assignment away. The row is addressed by its own id, so revoking a role a user
     * holds for one programme leaves the same role held for another alone.
     *
     * @return array{outcome: string, before?: array<string, mixed>}
     */
    public function revokeRole(string $userId, string $roleUserId): array
    {
        $row = DB::table('role_user')
            ->where('role_user_id', $roleUserId)
            ->where('role_user_user_id', $userId)
            ->first();

        if ($row === null) {
            return ['outcome' => 'missing'];
        }

        DB::table('role_user')->where('role_user_id', $roleUserId)->delete();

        return ['outcome' => 'revoked', 'before' => [
            'roleId' => $row->role_user_role_id,
            'unitId' => $row->role_user_unit_id,
        ]];
    }

    /**
     * One assignment, shaped for the response.
     */
    private function assignment(string $userId, string $roleUserId): ?object
    {
        foreach ($this->assignmentsFor($userId) as $row) {
            if ($row->role_user_id === $roleUserId) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Whether any code the role holds reaches one of the given scopes.
     *
     * @param  array<int, string>  $scopes
     */
    private function reaches(string $roleId, array $scopes): bool
    {
        return DB::table('role_permission')
            ->where('role_permission_role_id', $roleId)
            ->whereIn('role_permission_data_scope', $scopes)
            ->exists();
    }

    /**
     * The fields worth keeping in an audit row: what the role was called and how far it reached.
     *
     * @return array<string, mixed>
     */
    private function snapshot(object $row): array
    {
        return [
            'name' => $row->role_name,
            'displayName' => $row->role_display_name,
            'isSystem' => (bool) $row->role_is_system,
            'isPreset' => (bool) $row->role_is_preset,
            'description' => $row->role_description,
        ];
    }
}
