<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Copy the permission catalogue into `permissions` (ERD T50, CR-2026-10 Paket A).
 *
 * `config/permissions.php` stays the single source: it is written by hand against
 * contract v1.13 and LPermissionCatalogTest already refuses to let it drift from
 * `docs/openapi.yaml`. This seeder only moves the codes into rows, so the gate and the
 * matrix screen can read the database instead of an array in code.
 *
 * Group and label are derived from the code rather than typed a second time —
 * `krs.submit` lands in group `krs` with label `KRS · submit`. The wording a human
 * reads on the admin screen belongs to that screen (issue #169), which is the only
 * place that knows how the matrix should be laid out.
 *
 * Codes are taken from both maps: an operation always names a code, and a grant always
 * points at one, so the union is the catalogue even if one side is edited first.
 * `upsert` on the code keeps a second run from duplicating rows, renumbering ids, or
 * touching `permission_created_at`.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $codes = array_values(array_unique(array_merge(
            array_values(config('permissions.operations', [])),
            array_keys(config('permissions.grants', [])),
        )));

        sort($codes);

        $now = now();

        $rows = array_map(fn (string $code): array => [
            'permission_id' => 'prm_'.str_replace('.', '_', $code),
            'permission_code' => $code,
            'permission_group' => explode('.', $code, 2)[0],
            'permission_label' => self::label($code),
            'permission_description' => null,
            'permission_created_at' => $now,
            'permission_updated_at' => $now,
        ], $codes);

        DB::table('permissions')->upsert(
            $rows,
            ['permission_code'],
            ['permission_group', 'permission_label', 'permission_updated_at'],
        );
    }

    /**
     * `krs.submit` becomes `KRS · submit`: the group in capitals, the action readable.
     */
    private static function label(string $code): string
    {
        [$group, $action] = array_pad(explode('.', $code, 2), 2, '');

        return strtoupper($group).' · '.str_replace('_', ' ', $action);
    }
}
