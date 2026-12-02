<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * M03 KRS — handing the plan to the advisor.
 *
 * An empty plan is refused, a plan that was already sent is a state conflict, and
 * a period outside its KRS window closes the door. A refused submit leaves the plan
 * a draft, so the student can fix it and try again.
 */
class M03KrsSubmitTest extends TestCase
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

    private function openPlan(string $token): string
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/krs')
            ->assertOk()
            ->json('data.krsId');
    }

    private function submit(string $token): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/krs/submit');
    }

    private function addOneItem(string $krsId): void
    {
        $classId = 'cls_if101';

        DB::table('classes')->insert([
            'class_id' => $classId,
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF101 A',
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'Ruang 301',
        ]);

        DB::table('krs_items')->insert([
            'krs_item_id' => 'kri_satu',
            'krs_item_krs_id' => $krsId,
            'krs_item_class_id' => $classId,
            'krs_item_sks' => 3,
        ]);

        DB::table('krs')->where('krs_id', $krsId)->update(['krs_total_sks' => 3]);
    }

    public function test_an_empty_plan_cannot_be_submitted(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->submit($token)
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'items');

        $this->assertSame('DRAFT', DB::table('krs')->where('krs_id', $krsId)->value('krs_status'));
    }

    public function test_a_plan_with_a_class_is_submitted_and_locked(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);
        $this->addOneItem($krsId);

        $this->submit($token)
            ->assertOk()
            ->assertJsonPath('message', 'KRS submitted successfully')
            ->assertJsonPath('data.status', 'SUBMITTED')
            ->assertJsonPath('data.totalCredits', 3);

        $this->assertSame('SUBMITTED', DB::table('krs')->where('krs_id', $krsId)->value('krs_status'));

        // A second submit is a state conflict, not a second submission.
        $this->submit($token)
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'STATE_CONFLICT');
    }

    public function test_a_period_outside_its_krs_phase_is_closed(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);
        $this->addOneItem($krsId);

        DB::table('academic_periods')
            ->where('academic_period_id', 'prd_20261')
            ->update(['academic_period_is_krs_phase' => false]);

        $this->submit($token)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Jendela pengisian KRS sudah ditutup');

        $this->assertSame('DRAFT', DB::table('krs')->where('krs_id', $krsId)->value('krs_status'));
    }

    public function test_a_deadline_in_the_past_closes_the_window(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);
        $this->addOneItem($krsId);

        DB::table('academic_periods')
            ->where('academic_period_id', 'prd_20261')
            ->update(['academic_period_krs_regular_deadline' => now()->subDay()]);

        $this->submit($token)
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'STATE_CONFLICT');
    }

    public function test_a_lecturer_cannot_submit(): void
    {
        $this->submit($this->tokenFor('role_lecturer'))
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }
}
