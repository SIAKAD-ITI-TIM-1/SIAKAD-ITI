<?php

namespace App\Support;

/**
 * Reads config/permissions.php (CR-2026-10 Fase 0, issue #167).
 *
 * Roles stay in the database and are read on every request, so a role taken away stops
 * working with the next call (FR-T1-002 AC 2) — there is no cache here and none should be
 * added. This class only answers two questions: which permission covers an operation, and
 * which permissions a set of roles carries.
 *
 * Nothing calls can() yet. Fase 0 exists so that code written from now on asks for a
 * permission instead of a role name, and Paket A can then swap the source of the map
 * without touching a single call site.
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

    /**
     * Every permission the given roles carry, once each, in a stable order.
     *
     * @param  iterable<int, string>  $roles
     * @return list<string>
     */
    public static function forRoles(iterable $roles): array
    {
        $byRole = [];

        foreach (self::grants() as $code => $granted) {
            foreach ($granted as $role) {
                $byRole[$role][$code] = true;
            }
        }

        $held = [];

        foreach ($roles as $role) {
            foreach (array_keys($byRole[$role] ?? []) as $code) {
                $held[$code] = true;
            }
        }

        $codes = array_keys($held);
        sort($codes);

        return $codes;
    }
}
