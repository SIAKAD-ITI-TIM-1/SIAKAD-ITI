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
 * M04 grades — the row lifecycle and the reading (FR-T1-012, FR-T1-058 AC 1).
 *
 * A grade row is opened when the plan is validated and taken away again when the
 * validation is cancelled, as long as nobody wrote in it. Reading is scoped: a lecturer
 * sees the classes they teach, the academic administrator sees everything, and a student
 * sees only their own grades once each is published.
 */
class M04GradeTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    private const STUDENT = 'std_1153000001';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
    }

    private function tokenForIdentifier(string $identifier): string
    {
        return User::where('user_identifier', $identifier)->firstOrFail()
            ->createToken('api')->plainTextToken;
    }

    private function classRow(string $classId, string $courseId, string $lecturerId = 'lec_0415088501'): void
    {
        DB::table('classes')->insert([
            'class_id' => $classId,
            'class_course_id' => $courseId,
            'class_academic_period_id' => 'prd_20261',
            'class_name' => $classId,
            'class_lecturer_id' => $lecturerId,
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.301',
            'class_system' => 'REGULER',
        ]);
    }

    /**
     * @param  list<string>  $classIds
     */
    private function plan(string $status, array $classIds, string $studentId = self::STUDENT): string
    {
        $krsId = 'krs_'.md5($status.implode(',', $classIds));

        DB::table('krs')->insert([
            'krs_id' => $krsId,
            'krs_student_id' => $studentId,
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => 3 * count($classIds),
            'krs_max_sks' => 20,
            'krs_status' => $status,
        ]);

        foreach ($classIds as $index => $classId) {
            DB::table('krs_items')->insert([
                'krs_item_id' => 'kri_'.$krsId.'_'.$index,
                'krs_item_krs_id' => $krsId,
                'krs_item_class_id' => $classId,
                'krs_item_sks' => 3,
            ]);
        }

        return $krsId;
    }

    private function decide(string $token, string $krsId, string $action): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/krs/{$krsId}/{$action}");
    }

    /**
     * A grade row written straight to the table, for the reading tests.
     */
    private function gradeRow(
        string $classId,
        string $courseId,
        string $status = 'DRAFT',
        ?string $letter = null,
        ?float $point = null,
        ?float $weight = null,
        ?array $scores = null,
        int $attempt = 1,
        string $studentId = self::STUDENT,
    ): string {
        $gradeId = 'grd_'.md5($classId.$status);

        DB::table('grades')->insert([
            'grade_id' => $gradeId,
            'grade_student_id' => $studentId,
            'grade_class_id' => $classId,
            'grade_course_id' => $courseId,
            'grade_academic_period_id' => 'prd_20261',
            'grade_attempt_number' => $attempt,
            'grade_component_scores' => $scores === null ? null : json_encode($scores),
            'grade_letter' => $letter,
            'grade_point' => $point,
            'grade_weight' => $weight,
            'grade_publish_status' => $status,
            'grade_updated_at' => now(),
        ]);

        return $gradeId;
    }

    private function fetch(string $token, string $query = ''): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/grades'.$query);
    }

    public function test_validating_a_plan_opens_one_grade_for_each_class(): void
    {
        $this->classRow('cls_a', 'crs_IF101');
        $this->classRow('cls_b', 'crs_IF202');
        $krsId = $this->plan('SUBMITTED', ['cls_a', 'cls_b']);

        $this->decide($this->tokenForIdentifier('9000000001'), $krsId, 'validate')
            ->assertOk()
            ->assertJsonPath('data.status', 'VALIDATED');

        $rows = DB::table('grades')->orderBy('grade_class_id')->get();

        $this->assertCount(2, $rows);
        $this->assertSame(['DRAFT', 'DRAFT'], $rows->pluck('grade_publish_status')->all());
        $this->assertSame([1, 1], $rows->pluck('grade_attempt_number')->all());
        $this->assertSame(['crs_IF101', 'crs_IF202'], $rows->pluck('grade_course_id')->all());
        $this->assertNull($rows[0]->grade_letter);
    }

    public function test_cancelling_a_validation_removes_the_untouched_grades(): void
    {
        $this->classRow('cls_a', 'crs_IF101');
        $krsId = $this->plan('SUBMITTED', ['cls_a']);
        $token = $this->tokenForIdentifier('9000000001');

        $this->decide($token, $krsId, 'validate')->assertOk();
        $this->assertSame(1, DB::table('grades')->count());

        $this->decide($token, $krsId, 'unvalidate')->assertOk();

        $this->assertSame(0, DB::table('grades')->count());
    }

    public function test_a_grade_that_already_has_scores_survives_a_cancelled_validation(): void
    {
        $this->classRow('cls_a', 'crs_IF101');
        $krsId = $this->plan('SUBMITTED', ['cls_a']);
        $token = $this->tokenForIdentifier('9000000001');

        $this->decide($token, $krsId, 'validate')->assertOk();

        DB::table('grades')->update(['grade_component_scores' => json_encode(['tugas' => 80])]);

        $this->decide($token, $krsId, 'unvalidate')->assertOk();

        $this->assertSame(1, DB::table('grades')->count());
    }

    public function test_a_plan_validated_twice_keeps_one_row_per_class(): void
    {
        $this->classRow('cls_a', 'crs_IF101');
        $krsId = $this->plan('SUBMITTED', ['cls_a']);
        $token = $this->tokenForIdentifier('9000000001');

        $this->decide($token, $krsId, 'validate')->assertOk();
        $this->decide($token, $krsId, 'unvalidate')->assertOk();

        // Cancelling the validation returns the plan to DRAFT, so it has to be submitted
        // again before it can be validated a second time.
        DB::table('krs')->where('krs_id', $krsId)->update(['krs_status' => 'SUBMITTED']);

        $this->decide($token, $krsId, 'validate')->assertOk();

        $this->assertSame(1, DB::table('grades')->count());
    }

    public function test_a_lecturer_reads_only_the_classes_they_teach(): void
    {
        $other = User::factory()->create();
        DB::table('lecturers')->insert([
            'lecturer_id' => 'lec_9000000009',
            'lecturer_user_id' => $other->user_id,
            'lecturer_nidn' => '9000000009',
            'lecturer_full_name' => 'Dosen Lain',
            'lecturer_unit_id' => '55201',
            'lecturer_status' => 'AKTIF',
        ]);

        $this->classRow('cls_milik', 'crs_IF101');
        $this->classRow('cls_lain', 'crs_IF202', 'lec_9000000009');

        $this->gradeRow('cls_milik', 'crs_IF101');
        $this->gradeRow('cls_lain', 'crs_IF202');

        $response = $this->fetch($this->tokenForIdentifier('0415088501'));

        $response->assertOk()->assertJsonPath('meta.totalItems', 1);
        $this->assertSame('cls_milik', $response->json('data.0.classId'));
    }

    public function test_a_student_reads_a_grade_only_once_it_is_published(): void
    {
        $this->classRow('cls_draf', 'crs_IF101');
        $this->classRow('cls_umum', 'crs_IF202');
        $this->classRow('cls_kunci', 'crs_IF301');

        $this->gradeRow('cls_draf', 'crs_IF101');
        $this->gradeRow('cls_umum', 'crs_IF202', 'PUBLISHED', 'B', 3.00, 9.00, ['tugas' => 80]);
        $this->gradeRow('cls_kunci', 'crs_IF301', 'LOCKED', 'A', 4.00, 12.00, ['tugas' => 90]);

        $response = $this->fetch($this->tokenForIdentifier('1153000001'));

        $response->assertOk()->assertJsonPath('meta.totalItems', 2);

        $ids = array_column($response->json('data'), 'classId');
        $this->assertNotContains('cls_draf', $ids);

        $published = $response->json('data.0');
        $locked = $response->json('data.1');

        // Published: the components are visible, the final number is not yet.
        $this->assertSame('PUBLISHED', $published['status']);
        $this->assertSame(80, $published['componentScores']['tugas']);
        $this->assertSame('', $published['letter']);
        $this->assertEquals(0, $published['point']);

        // Locked: the letter, the point, and the weight are theirs.
        $this->assertSame('LOCKED', $locked['status']);
        $this->assertSame('A', $locked['letter']);
        $this->assertEquals(4, $locked['point']);
        $this->assertEquals(12, $locked['weight']);
    }

    public function test_a_student_cannot_read_somebody_elses_grades_by_naming_them(): void
    {
        $this->classRow('cls_lain', 'crs_IF101');
        $this->gradeRow('cls_lain', 'crs_IF101', 'LOCKED', 'A', 4.00, 12.00, null, 1, 'std_1153000002');

        $this->fetch($this->tokenForIdentifier('1153000001'), '?studentId=std_1153000002')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 0);
    }

    public function test_the_academic_administrator_reads_every_grade(): void
    {
        $this->classRow('cls_a', 'crs_IF101');
        $this->classRow('cls_b', 'crs_IF202');

        $this->gradeRow('cls_a', 'crs_IF101');
        $this->gradeRow('cls_b', 'crs_IF202');

        $this->fetch($this->tokenForIdentifier('9000000001'))
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);
    }

    public function test_the_list_filters_by_class(): void
    {
        $this->classRow('cls_a', 'crs_IF101');
        $this->classRow('cls_b', 'crs_IF202');

        $this->gradeRow('cls_a', 'crs_IF101');
        $this->gradeRow('cls_b', 'crs_IF202');

        $response = $this->fetch($this->tokenForIdentifier('9000000001'), '?classId=cls_b');

        $response->assertOk()->assertJsonPath('meta.totalItems', 1);
        $this->assertSame('cls_b', $response->json('data.0.classId'));
    }

    public function test_a_role_outside_the_contract_is_refused(): void
    {
        $this->fetch($this->tokenForIdentifier('9000000003'))
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->getJson('/api/v1/grades')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }
}
