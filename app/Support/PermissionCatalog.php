<?php

namespace App\Support;

/**
 * Reads config/permissions.php (CR-2026-10 Fase 0, issue #167).
 *
 * Roles stay in the database and are read on every request, so a role taken away stops
 * working with the next call (FR-T1-002 AC 2) — there is no cache here and none should
 * be added. This class answers two questions: which permission covers an operation, and
 * which permissions a set of roles carries.
 *
 * Since Paket A the file is no longer what authorizes a request: `PermissionSeeder` copies
 * it into `permissions`, `RolePermissionSeeder` builds `role_permission` from the same
 * pairs, and `App\Support\PermissionGate` answers every check from those tables. The file
 * stays the single source the seeders read, held to the contract by LPermissionCatalogTest.
 */
final class PermissionCatalog
{
    /**
     * @return array<string, string>
     */
    public static function operations(): array
    {
        return config('permissions.operations', []);
    }

    /**
     * Permission code => the roles that hold it.
     *
     * @return array<string, list<string>>
     */
    public static function grants(): array
    {
        return config('permissions.grants', []);
    }

    /**
     * The permission covering a contract operation, or null when the catalogue has none.
     */
    public static function codeFor(string $operationId): ?string
    {
        return self::operations()[$operationId] ?? null;
    }

    /**
     * The roles holding one permission. A code granted to nobody is public, which is what
     * `auth.login` is.
     *
     * @return list<string>
     */
    public static function rolesFor(string $code): array
    {
        return self::grants()[$code] ?? [];
    }
}
