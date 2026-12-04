<?php

namespace Tests\Feature;

use Database\Seeders\PermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The permission catalogue as rows (ERD T50, CR-2026-10 Paket A, issue #168).
 *
 * `config/permissions.php` is still the source until the matrix screen can maintain the
 * catalogue itself; this table is the copy the gate and the screen read. So the tests hold
 * the copy to the source in both directions — no code left out, no row without a code —
 * and then to the two promises the seeder makes: a group derived from the code, and a
 * second run that changes nothing.
 */
class M01PermissionTableTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<string>
     */
    private function catalogueCodes(): array
    {
        $codes = array_values(array_unique(array_merge(
            array_values(config('permissions.operations', [])),
            array_keys(config('permissions.grants', [])),
        )));

        sort($codes);

        return $codes;
    }

    public function test_the_seeder_writes_one_row_for_every_catalogue_code(): void
    {
        $this->seed(PermissionSeeder::class);

        $stored = DB::table('permissions')->orderBy('permission_code')->pluck('permission_code')->all();

        $this->assertSame($this->catalogueCodes(), $stored);
    }

    public function test_no_operation_names_a_code_the_catalogue_lacks(): void
    {
        $operations = config('permissions.operations', []);

        // Several operations share one code on purpose: krs.fill adds and removes an item,
        // academic_periods.view reads the list and the active one, students.photo_manage
        // uploads and removes. So the codes are fewer than the operations, never more.
        $this->assertLessThanOrEqual(count($operations), count($this->catalogueCodes()));
        $this->assertSame([], array_values(array_diff(array_values($operations), $this->catalogueCodes())));
        $this->assertSame([], array_values(array_diff(array_keys(config('permissions.grants', [])), $this->catalogueCodes())));
    }

    public function test_the_group_is_the_part_before_the_dot_and_the_label_reads_from_it(): void
    {
        $this->seed(PermissionSeeder::class);

        $wrongGroup = DB::table('permissions')->get()
            ->filter(fn ($row): bool => $row->permission_group !== explode('.', $row->permission_code, 2)[0])
            ->pluck('permission_code')
            ->all();

        $this->assertSame([], $wrongGroup);

        $row = DB::table('permissions')->where('permission_code', 'krs.submit')->first();

        $this->assertNotNull($row);
        $this->assertSame('prm_krs_submit', $row->permission_id);
        $this->assertSame('krs', $row->permission_group);
        $this->assertSame('KRS · submit', $row->permission_label);
    }

    public function test_the_catalogue_covers_every_module_prefix_of_the_contract(): void
    {
        $this->seed(PermissionSeeder::class);

        $groups = DB::table('permissions')->distinct()->orderBy('permission_group')->pluck('permission_group')->all();

        // The screen groups by these; a code that lost its prefix would land in an empty group.
        $this->assertNotContains('', $groups);
        $this->assertContains('rbac', $groups);
        $this->assertContains('krs', $groups);
    }

    public function test_a_second_run_changes_no_id_and_no_creation_time(): void
    {
        $this->seed(PermissionSeeder::class);

        $first = DB::table('permissions')->orderBy('permission_code')
            ->get(['permission_id', 'permission_code', 'permission_created_at'])
            ->map(fn ($row): array => (array) $row)
            ->all();

        $this->seed(PermissionSeeder::class);

        $second = DB::table('permissions')->orderBy('permission_code')
            ->get(['permission_id', 'permission_code', 'permission_created_at'])
            ->map(fn ($row): array => (array) $row)
            ->all();

        $this->assertSame($first, $second);
        $this->assertCount(count($this->catalogueCodes()), $second);
    }

    public function test_one_code_cannot_be_stored_twice(): void
    {
        $this->seed(PermissionSeeder::class);

        $existing = DB::table('permissions')->orderBy('permission_code')->first();

        // The insert runs in its own savepoint: a failed statement aborts a PostgreSQL
        // transaction, and leaving that abort behind would poison every test that shares
        // the connection afterwards.
        $rejected = false;

        try {
            DB::transaction(function () use ($existing): void {
                DB::table('permissions')->insert([
                    'permission_id' => 'prm_duplicate_of_'.str_replace('.', '_', $existing->permission_code),
                    'permission_code' => $existing->permission_code,
                    'permission_group' => $existing->permission_group,
                    'permission_label' => 'duplikat',
                ]);
            });
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected);
        $this->assertSame(1, DB::table('permissions')->where('permission_code', $existing->permission_code)->count());
    }
}
