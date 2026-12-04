<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Answers "may this user do this?" from the tables Paket A created (CR-2026-10, issue #168).
 *
 * The chain is short: `role_user` says which roles a user holds, `role_permission` what each
 * of those roles may do and how far the code reaches, and `permissions` the code itself.
 * This class is the only reader of that chain, so there is one place to look when an answer
 * is wrong.
 *
 * Nothing is cached. A permission taken from a role has to stop working on the next request
 * (FR-T1-002 AC 2), and a cached matrix would keep answering from the state before the
 * change. Two indexed joins per check are the price, and it is small.
 */
final class PermissionGate
{
    /**
     * Widest first, so a user whose two roles reach differently gets the wider scope.
     */
    private const SCOPE_ORDER = "case role_permission_data_scope
        when 'UNIVERSITY' then 1
        when 'FACULTY' then 2
        when 'STUDY_PROGRAM' then 3
        else 4 end";

    /**
     * Whether one of the user's roles carries a code.
     */
    public function allows(User $user, string $code): bool
    {
        return $this->held($user)->where('permission_code', $code)->exists();
    }

    /**
     * Every code the user holds, once each, in a stable order.
     *
     * @return list<string>
     */
    public function codesFor(User $user): array
    {
        return $this->held($user)
            ->distinct()
            ->orderBy('permission_code')
            ->pluck('permission_code')
            ->all();
    }

    /**
     * How far a code reaches for this user, or null when they do not hold it.
     */
    public function scopeFor(User $user, string $code): ?string
    {
        return $this->held($user)
            ->where('permission_code', $code)
            ->orderByRaw(self::SCOPE_ORDER)
            ->value('role_permission_data_scope');
    }

    /**
     * Every (scope, unit) pair this user holds a code at — one row per role that carries it.
     *
     * A code may reach differently through two roles, because the matrix stores the scope per
     * row. The widest answer is picked by the caller, not here: this class answers what the
     * tables say, and the caller knows what it is filtering.
     *
     * @return list<array{scope: string, unitId: string|null}>
     */
    public function reachFor(User $user, string $code): array
    {
        $rows = $this->held($user)
            ->where('permission_code', $code)
            ->get(['role_permission_data_scope as scope', 'role_user_unit_id as unit_id']);

        return array_map(
            fn (object $row) => [
                'scope' => (string) $row->scope,
                'unitId' => $row->unit_id === null ? null : (string) $row->unit_id,
            ],
            $rows->all(),
        );
    }

    /**
     * Whether the user holds a role by name. Only the SUPERADMIN boundary asks this — every
     * other decision asks for a permission, never for a role.
     */
    public function holdsRole(User $user, string $roleName): bool
    {
        return DB::table('role_user')
            ->join('roles', 'role_id', '=', 'role_user_role_id')
            ->where('role_user_user_id', $user->user_id)
            ->where('role_name', $roleName)
            ->exists();
    }

    /**
     * One row per (role the user holds) × (code that role carries).
     */
    private function held(User $user): Builder
    {
        return DB::table('role_user')
            ->join('role_permission', 'role_permission_role_id', '=', 'role_user_role_id')
            ->join('permissions', 'permission_id', '=', 'role_permission_permission_id')
            ->where('role_user_user_id', $user->user_id);
    }
}
