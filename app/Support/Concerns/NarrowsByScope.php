<?php

namespace App\Support\Concerns;

use App\Models\User;
use App\Support\PermissionGate;

/**
 * How far a permission reaches for the caller (CR-2026-10 Paket A, issue #168).
 *
 * The matrix stores a scope per (role, code). SELF means the caller's own rows or the rows
 * assigned to them directly — the classes they teach, the students they advise; STUDY_PROGRAM,
 * FACULTY, and UNIVERSITY all mean the code reaches beyond that, and the difference between the
 * three is about which unit a query should filter on, not about whether it filters at all yet.
 *
 * A controller or service asks this instead of comparing role names, so a role an admin creates
 * tomorrow narrows exactly like the built-in one it copies. The value is read on every call and
 * never cached, for the same reason the gate never caches: a scope an admin widens has to take
 * effect on the next request.
 */
trait NarrowsByScope
{
    /**
     * The scope the caller holds a code at, or null when they do not hold it.
     */
    protected function scopeOf(User $user, string $code): ?string
    {
        return app(PermissionGate::class)->scopeFor($user, $code);
    }

    /**
     * Whether the code reaches rows the caller neither owns nor is assigned to.
     */
    protected function reachesEveryRow(User $user, string $code): bool
    {
        $scope = $this->scopeOf($user, $code);

        return $scope !== null && $scope !== 'SELF';
    }

    /**
     * Whether the code reaches only the caller's own rows and the rows assigned to them.
     */
    protected function reachesOwnRowsOnly(User $user, string $code): bool
    {
        return $this->scopeOf($user, $code) === 'SELF';
    }
}
