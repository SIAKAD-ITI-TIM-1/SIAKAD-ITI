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
 * M03 KRS — filling a plan: adding and removing classes.
 *
 * Only the student who owns the plan may change it, only while it is a draft, a
 * class appears once, and the credit limit is checked before anything is written.
 */
class M03KrsItemTest extends TestCase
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

    /**
     * Open the plan of the demo student and return its id.
     */
    private function openPlan(string $token): string
    {
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/krs')
            ->assertOk();

        return $response->json('data.krsId');
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function add(string $token, string $krsId, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/krs/{$krsId}/items", $body);
    }

    public function test_a_student_adds_a_class_and_the_plan_counts_the_credits(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);
        $classId = $this->insertClass('cls_if101');

        $this->add($token, $krsId, ['classId' => $classId])
            ->assertStatus(201)
            ->assertJsonPath('message', 'KRS item added successfully')
            ->assertJsonPath('data.totalCredits', 3)
            ->assertJsonPath('data.maxCredits', 20);

        $this->assertSame(1, DB::table('krs_items')->count());
        $this->assertSame(3, (int) DB::table('krs')->where('krs_id', $krsId)->value('krs_total_sks'));

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/krs')
            ->assertJsonPath('data.totalCredits', 3)
            ->assertJsonPath('data.items.0.classId', $classId);
    }

    public function test_a_course_from_a_higher_semester_marks_the_plan(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        // IF301 sits in semester 4; the demo student is in semester 3.
        $this->add($token, $krsId, ['classId' => $this->insertClass('cls_if301', 'crs_IF301')])
            ->assertStatus(201);

        $this->assertTrue((bool) DB::table('krs')->where('krs_id', $krsId)->value('krs_has_above_semester_item'));
    }

    public function test_the_same_class_twice_is_a_conflict(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);
        $classId = $this->insertClass('cls_if101');

        $this->add($token, $krsId, ['classId' => $classId])->assertStatus(201);

        $this->add($token, $krsId, ['classId' => $classId])
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'DUPLICATE_RESOURCE');

        $this->assertSame(1, DB::table('krs_items')->count());
    }

    public function test_a_class_from_another_period_is_a_validation_error(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);
        $classId = $this->insertClass('cls_lama', 'crs_IF101', 'prd_20252');

        $this->add($token, $krsId, ['classId' => $classId])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'classId');

        $this->assertSame(0, DB::table('krs_items')->count());
    }

    public function test_an_unknown_class_is_not_found(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->add($token, $krsId, ['classId' => 'cls_tidak_ada'])
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_crossing_the_credit_limit_is_a_validation_error(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        DB::table('krs')->where('krs_id', $krsId)->update(['krs_max_sks' => 2]);

        $this->add($token, $krsId, ['classId' => $this->insertClass('cls_if101')])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Batas SKS terlampaui')
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'totalCredits')
            ->assertJsonPath('error.details.0.message', 'Total SKS yang diajukan (3) melebihi batas 2 SKS.');

        $this->assertSame(0, DB::table('krs_items')->count());
    }

    public function test_a_submitted_plan_cannot_be_changed(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);
        $classId = $this->insertClass('cls_if101');

        DB::table('krs')->where('krs_id', $krsId)->update(['krs_status' => 'SUBMITTED']);

        $this->add($token, $krsId, ['classId' => $classId])
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'STATE_CONFLICT')
            ->assertJsonPath('message', 'KRS tidak dapat diubah pada status saat ini');
    }

    public function test_a_student_removes_a_class_and_the_credits_drop(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $itemId = $this->add($token, $krsId, ['classId' => $this->insertClass('cls_if101')])
            ->assertStatus(201)
            ->json('data.krsItemId');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson("/api/v1/krs/{$krsId}/items/{$itemId}")
            ->assertNoContent();

        $this->assertSame(0, DB::table('krs_items')->count());
        $this->assertSame(0, (int) DB::table('krs')->where('krs_id', $krsId)->value('krs_total_sks'));
    }

    public function test_an_unknown_item_is_not_found(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson("/api/v1/krs/{$krsId}/items/kri_tidak_ada")
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_another_students_plan_is_not_found(): void
    {
        $token = $this->tokenForIdentifier('1153000001');

        // A plan that belongs to the other demo student.
        DB::table('krs')->insert([
            'krs_id' => 'krs_orang_lain',
            'krs_student_id' => 'std_1153000002',
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => 0,
            'krs_max_sks' => 20,
            'krs_has_above_semester_item' => false,
            'krs_status' => 'DRAFT',
        ]);

        $this->add($token, 'krs_orang_lain', ['classId' => $this->insertClass('cls_if101')])
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');

        $this->assertSame(0, DB::table('krs_items')->count());
    }

    public function test_a_lecturer_cannot_fill_a_plan(): void
    {
        $token = $this->tokenFor('role_lecturer');

        $this->add($token, 'krs_apa_saja', ['classId' => 'cls_apa_saja'])
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    private function insertClass(string $id, string $courseId = 'crs_IF101', string $periodId = 'prd_20261'): string
    {
        DB::table('classes')->insert([
            'class_id' => $id,
            'class_course_id' => $courseId,
            'class_academic_period_id' => $periodId,
            'class_name' => 'Kelas '.$id,
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'Ruang 301',
        ]);

        return $id;
    }
}
