<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Academic periods: the list, the active one, and the update that also opens or
 * closes the KRS phase. The database keeps at most one active period.
 */
class M02AcademicPeriodTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
    }

    private function tokenFor(string ...$roles): string
    {
        $user = User::factory()->create();

        foreach ($roles as $role) {
            $user->roles()->attach($role);
        }

        return $user->createToken('api')->plainTextToken;
    }

    private function fetch(string $uri, ?string $token = null): TestResponse
    {
        $headers = $token === null ? [] : ['Authorization' => "Bearer {$token}"];

        return $this->withHeaders($headers)->getJson($uri);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function body(array $override = []): array
    {
        return $override + [
            'name' => '2025/2026 Genap',
            'type' => 'GENAP',
            'isActive' => true,
            'isKrsPhase' => true,
            'krsRegularDeadline' => '2026-02-10T23:59:59Z',
            'krsMbkmDeadline' => '2026-02-17T23:59:59Z',
            'startDate' => '2026-02-16',
            'endDate' => '2026-06-30',
        ];
    }

    public function test_both_periods_are_listed_with_the_newest_first(): void
    {
        $this->fetch('/api/v1/academic-periods', $this->tokenFor('role_student'))
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2)
            ->assertJsonPath('data.0.academicPeriodId', 'prd_20261')
            ->assertJsonPath('data.0.name', '2026/2027 Ganjil')
            ->assertJsonPath('data.0.type', 'GANJIL')
            ->assertJsonPath('data.0.isActive', true)
            ->assertJsonPath('data.0.isKrsPhase', true)
            ->assertJsonPath('data.0.startDate', '2026-08-17')
            ->assertJsonPath('data.1.isActive', false);
    }

    public function test_the_active_period_carries_the_krs_phase_and_the_two_deadlines(): void
    {
        $response = $this->fetch('/api/v1/academic-periods/active', $this->tokenFor('role_lecturer'))->assertOk();

        $response->assertJsonPath('data.academicPeriodId', 'prd_20261')
            ->assertJsonPath('data.isKrsPhase', true);

        $this->assertStringEndsWith('Z', $response->json('data.krsRegularDeadline'));
        $this->assertStringStartsWith('2026-12-07', $response->json('data.krsRegularDeadline'));
        $this->assertStringStartsWith('2026-12-14', $response->json('data.krsMbkmDeadline'));
    }

    public function test_updating_a_period_to_active_switches_the_previous_one_off(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->putJson('/api/v1/academic-periods/prd_20252', $this->body())
            ->assertOk()
            ->assertJsonPath('data.academicPeriodId', 'prd_20252')
            ->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.isKrsPhase', true);

        $this->assertSame('prd_20252', DB::table('academic_periods')->where('academic_period_is_active', true)->value('academic_period_id'));
        $this->assertSame(1, DB::table('academic_periods')->where('academic_period_is_active', true)->count());
    }

    public function test_updating_a_missing_period_is_not_found(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->putJson('/api/v1/academic-periods/prd_tidak_ada', $this->body())
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_body_outside_the_rules_is_a_validation_error(): void
    {
        $token = $this->tokenFor('role_admin_academic');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/v1/academic-periods/prd_20252', $this->body(['type' => 'TRIWULAN']))
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'type');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/v1/academic-periods/prd_20252', $this->body(['startDate' => '2026-06-30', 'endDate' => '2026-02-16']))
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'endDate');
    }

    public function test_a_reading_role_cannot_update_a_period(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_kaprodi'))
            ->putJson('/api/v1/academic-periods/prd_20252', $this->body())
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->fetch('/api/v1/academic-periods/active')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }
}
