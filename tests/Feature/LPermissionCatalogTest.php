<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * The permission catalogue (CR-2026-10 Fase 0, issue #167).
 *
 * The catalogue is one file of configuration until the tables arrive, so its value rests on
 * one promise: it says exactly what the contract says. The first three tests hold it to that
 * promise against `docs/openapi.yaml`; the rest prove that `/auth/me` hands the union of the
 * caller's roles to the client and that nothing is cached between requests.
 */
class LPermissionCatalogTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    protected function setUp(): void
    {
        parent::setUp();

        // `/auth/me` answers from the tables since Paket A, so the catalogue has to be
        // seeded for the same values the file holds to come back.
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->seed(MasterDataSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
    }

    /**
     * Every operation of the contract copy: operationId, method, path, and the roles of the
     * `x-roles` list the contract declares for it.
     *
     * @return array<string, array{method: string, path: string, roles: list<string>}>
     */
    private function contractOperations(): array
    {
        $spec = Yaml::parseFile(base_path('docs/openapi.yaml'));
        $operations = [];

        foreach ($spec['paths'] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (! in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    continue;
                }

                $operations[$operation['operationId']] = [
                    'method' => strtoupper($method),
                    'path' => $path,
                    'roles' => $operation['x-roles'] ?? [],
                ];
            }
        }

        return $operations;
    }

    private function tokenForIdentifier(string $identifier): string
    {
        return User::where('user_identifier', $identifier)->firstOrFail()
            ->createToken('api')->plainTextToken;
    }

    private function me(string $token): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/auth/me');
    }

    public function test_the_catalogue_covers_every_operation_of_the_contract(): void
    {
        $contract = $this->contractOperations();
        $catalogue = PermissionCatalog::operations();

        $this->assertCount(113, $contract);
        $this->assertSame(
            [],
            array_values(array_diff(array_keys($contract), array_keys($catalogue))),
            'Operasi kontrak yang belum punya izin',
        );
        $this->assertSame(
            [],
            array_values(array_diff(array_keys($catalogue), array_keys($contract))),
            'Izin yang tidak punya operasi di kontrak',
        );
    }

    public function test_every_permission_is_granted_to_the_roles_the_contract_names(): void
    {
        $codes = array_values(array_unique(array_values(PermissionCatalog::operations())));

        $this->assertSame(
            [],
            array_values(array_diff($codes, array_keys(PermissionCatalog::grants()))),
            'Izin yang tidak punya baris grants',
        );

        foreach ($this->contractOperations() as $operationId => $operation) {
            $code = PermissionCatalog::codeFor($operationId);
            $granted = PermissionCatalog::rolesFor((string) $code);
            $expected = $operation['roles'];

            sort($granted);
            sort($expected);

            $this->assertSame($expected, $granted, "Peran untuk {$operationId} ({$code})");
        }
    }

    public function test_the_public_sign_in_is_granted_to_nobody(): void
    {
        $this->assertSame([], PermissionCatalog::rolesFor('auth.login'));
    }

    public function test_me_lists_the_permissions_a_lecturer_holds(): void
    {
        $response = $this->me($this->tokenForIdentifier('0415088501'));

        $response->assertStatus(200);

        $permissions = $response->json('data.permissions');

        $this->assertContains('grades.input', $permissions);
        $this->assertContains('attendances.record', $permissions);
        $this->assertContains('schedules.view', $permissions);
        $this->assertNotContains('krs.fill', $permissions);
        $this->assertNotContains('audit_logs.view', $permissions);
    }

    public function test_me_lists_what_a_student_may_do_and_nothing_more(): void
    {
        $response = $this->me($this->tokenForIdentifier('1153000001'));

        $response->assertStatus(200);

        $permissions = $response->json('data.permissions');

        $this->assertContains('krs.fill', $permissions);
        $this->assertContains('krs.submit', $permissions);
        $this->assertContains('leaves.request', $permissions);
        $this->assertNotContains('grades.input', $permissions);
        $this->assertNotContains('students.create', $permissions);
    }

    public function test_the_roles_field_keeps_its_shape_and_its_value(): void
    {
        $this->me($this->tokenForIdentifier('1153000001'))
            ->assertStatus(200)
            ->assertJsonPath('data.roles', ['STUDENT'])
            ->assertJsonStructure([
                'data' => ['userId', 'identifier', 'fullName', 'roles', 'language', 'permissions'],
            ]);
    }

    public function test_a_role_taken_away_stops_working_with_the_next_request(): void
    {
        $token = $this->tokenForIdentifier('9000000001');

        $before = $this->me($token)->assertStatus(200)->json('data.permissions');
        $this->assertContains('audit_logs.view', $before);

        DB::table('role_user')->where('role_user_user_id', 'usr_9000000001')->delete();

        $after = $this->me($token)->assertStatus(200)->json('data');

        $this->assertSame([], $after['roles']);
        $this->assertSame([], $after['permissions']);
    }
}
