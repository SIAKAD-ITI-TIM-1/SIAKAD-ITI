<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\KrsService;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * M03 KRS — reading the plan of one student in the running period.
 *
 * The contract has no endpoint that creates a KRS, so the first read opens the
 * draft. These tests hold that the draft is created once, that the limit follows
 * the tiered rule, that a student only ever sees their own plan, and that a staff
 * account has none of its own.
 */
class M03KrsTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
    }

    private function tokenForIdentifier(string $identifier): string
    {
        $user = User::where('user_identifier', $identifier)->firstOrFail();

        return $user->createToken('api')->plainTextToken;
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
        return $token === null
            ? $this->getJson($uri)
            : $this->withHeader('Authorization', "Bearer {$token}")->getJson($uri);
    }

    public function test_the_first_read_opens_one_draft_for_the_running_period(): void
    {
        $token = $this->tokenForIdentifier('1153000001');

        $first = $this->fetch('/api/v1/krs', $token)
            ->assertOk()
            ->assertJsonPath('message', 'Data retrieved successfully')
            ->assertJsonPath('data.studentId', 'std_1153000001')
            ->assertJsonPath('data.academicPeriodId', 'prd_20261')
            ->assertJsonPath('data.status', 'DRAFT')
            ->assertJsonPath('data.totalCredits', 0)
            ->assertJsonPath('data.maxCredits', 20)
            ->assertJsonPath('data.items', []);

        $second = $this->fetch('/api/v1/krs', $token)->assertOk();

        $this->assertSame($first->json('data.krsId'), $second->json('data.krsId'));
        $this->assertSame(1, DB::table('krs')->count());
    }

    public function test_the_credit_limit_follows_the_semester_and_the_last_ips(): void
    {
        // KrsService now carries the grade rows a validation opens, so it is resolved
        // from the container instead of being built by hand.
        $service = $this->app->make(KrsService::class);

        $this->assertSame(20, $service->maxCredits(1));
        $this->assertSame(20, $service->maxCredits(4, 3.75));
        $this->assertSame(20, $service->maxCredits(5, 2.99));
        $this->assertSame(24, $service->maxCredits(5, 3.00));
        $this->assertSame(20, $service->maxCredits(7, null));
    }

    public function test_the_history_lists_every_period_newest_first(): void
    {
        $token = $this->tokenForIdentifier('1153000001');

        // The running period, opened by the read itself.
        $this->fetch('/api/v1/krs', $token)->assertOk();

        // An older plan written straight into the table, as an earlier period would have.
        DB::table('krs')->insert([
            'krs_id' => 'krs_lama',
            'krs_student_id' => 'std_1153000001',
            'krs_academic_period_id' => 'prd_20252',
            'krs_total_sks' => 0,
            'krs_max_sks' => 20,
            'krs_has_above_semester_item' => false,
            'krs_status' => 'VALIDATED',
        ]);

        $this->fetch('/api/v1/krs/history', $token)
            ->assertOk()
            ->assertJsonPath('message', 'List retrieved successfully')
            ->assertJsonPath('meta.totalItems', 2)
            ->assertJsonPath('data.0.academicPeriodId', 'prd_20261')
            ->assertJsonPath('data.1.academicPeriodId', 'prd_20252');
    }

    public function test_an_account_without_a_student_record_reads_nothing(): void
    {
        $token = $this->tokenFor('role_student');

        $this->fetch('/api/v1/krs', $token)
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND')
            ->assertJsonPath('message', 'Data yang diminta tidak ada');

        $this->fetch('/api/v1/krs/history', $token)->assertStatus(404);
    }

    public function test_a_guest_reads_no_plan(): void
    {
        $this->fetch('/api/v1/krs')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_a_lecturer_reads_no_plan(): void
    {
        $this->fetch('/api/v1/krs', $this->tokenFor('role_lecturer'))
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }
}
