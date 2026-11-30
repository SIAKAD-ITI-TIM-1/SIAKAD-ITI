<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * GET /study-programs and GET /curricula: the read-only master data the KRS
 * screens need, with the courses each curriculum offers.
 */
class M02MasterDataEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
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

    public function test_a_student_reads_the_three_study_programmes(): void
    {
        $this->fetch('/api/v1/study-programs', $this->tokenFor('role_student'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.totalItems', 3)
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.studyProgramId', 'sp_sistem_informasi')
            ->assertJsonPath('data.0.name', 'Sistem Informasi')
            ->assertJsonPath('data.0.level', 'S1')
            ->assertJsonPath('data.0.faculty', 'Fakultas Teknologi Industri')
            ->assertJsonPath('data.0.unitId', '57201');
    }

    public function test_a_curriculum_lists_its_courses_per_semester(): void
    {
        $response = $this->fetch('/api/v1/curricula', $this->tokenFor('role_kaprodi'))->assertOk();

        $response->assertJsonPath('meta.totalItems', 3)
            ->assertJsonCount(3, 'data')
            ->assertJsonCount(6, 'data.0.courses')
            ->assertJsonPath('data.0.curriculumId', 'cur_si_2025')
            ->assertJsonPath('data.0.studyProgramId', 'sp_sistem_informasi')
            ->assertJsonPath('data.0.year', 2025)
            ->assertJsonPath('data.0.courses.0.semester', 1)
            ->assertJsonPath('data.0.courses.0.curriculumId', 'cur_si_2025')
            ->assertJsonPath('data.0.courses.0.code', 'SI101')
            ->assertJsonPath('data.0.courses.5.semester', 4);

        $semesters = array_column($response->json('data.0.courses'), 'semester');
        $sorted = $semesters;
        sort($sorted);
        $this->assertSame($sorted, $semesters, 'courses must arrive ordered by semester');
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->fetch('/api/v1/study-programs')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');

        $this->fetch('/api/v1/curricula')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_a_token_without_a_role_is_forbidden(): void
    {
        $this->fetch('/api/v1/curricula', $this->tokenFor())
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }
}
