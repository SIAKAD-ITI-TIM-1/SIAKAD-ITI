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
 * M05 — the gate BR-T1-012 puts in front of a grade (FR-T1-026 AC 6).
 *
 * A period whose questionnaires are not all answered is closed: the course rows stay, the
 * letter, the point, the weight, and the IPS do not. The set that has to be answered is read
 * from the plans, because the PENDING rows themselves are only opened when the list is read —
 * a student who never opened it must not pass the gate on an empty table.
 *
 * Staff are not gated: the lecturer behind the grade and the academic administrator still read
 * the numbers, and a period with no class owes nothing.
 */
class M05QuestionnaireGateTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    private const STUDENT = '1153000001';

    private const OTHER_STUDENT = '1153000002';

    private const LECTURER = '0415088501';

    private const PERIOD = 'prd_20261';

    private const OLD_PERIOD = 'prd_20252';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
    }

    public function test_the_khs_closes_the_period_while_a_questionnaire_is_pending(): void
    {
        $this->classRow('cls_gate', 'crs_IF101', self::PERIOD);
        $this->plan(self::STUDENT, self::PERIOD, 'cls_gate');
        $this->gradeRow('grd_gate', 'cls_gate', 'crs_IF101', 'A', 4.00, self::PERIOD);

        $response = $this->fetchAs($this->tokenOf(self::STUDENT), '/api/v1/khs');

        $response->assertOk()
            ->assertJsonPath('data.lockedByQuestionnaire', true)
            ->assertJsonPath('data.academicPeriodId', self::PERIOD)
            ->assertJsonPath('data.totalCredits', 3)
            ->assertJsonPath('data.ips', null)
            ->assertJsonPath('data.items.0.courseCode', 'IF101')
            ->assertJsonPath('data.items.0.credits', 3)
            // The row stays so the student can see what they took; the number does not.
            ->assertJsonPath('data.items.0.letter', null)
            ->assertJsonPath('data.items.0.point', null)
            ->assertJsonPath('data.items.0.weight', null)
            ->assertJsonPath('data.items.0.status', 'LOCKED');

        $this->assertEquals(0.0, $response->json('data.ipk'));
        $this->assertEquals(0.0, $response->json('data.ipkLulus'));
    }

    public function test_answering_every_questionnaire_of_the_period_opens_it(): void
    {
        $this->classRow('cls_gate', 'crs_IF101', self::PERIOD);
        $this->plan(self::STUDENT, self::PERIOD, 'cls_gate');
        $this->gradeRow('grd_gate', 'cls_gate', 'crs_IF101', 'A', 4.00, self::PERIOD);

        $this->answer(self::STUDENT);

        $response = $this->fetchAs($this->tokenOf(self::STUDENT), '/api/v1/khs');

        $response->assertOk()
            ->assertJsonPath('data.lockedByQuestionnaire', false)
            ->assertJsonPath('data.items.0.letter', 'A');

        $this->assertEquals(4.0, $response->json('data.ips'));
        $this->assertEquals(4.0, $response->json('data.ipk'));
    }

    public function test_the_grades_list_hides_the_numbers_of_a_closed_period(): void
    {
        $this->classRow('cls_gate', 'crs_IF101', self::PERIOD);
        $this->plan(self::STUDENT, self::PERIOD, 'cls_gate');
        $this->gradeRow('grd_gate', 'cls_gate', 'crs_IF101', 'A', 4.00, self::PERIOD);

        $response = $this->fetchAs($this->tokenOf(self::STUDENT), '/api/v1/grades');

        $response->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.lockedByQuestionnaire', true)
            ->assertJsonPath('data.0.status', 'LOCKED')
            ->assertJsonPath('data.0.letter', '')
            ->assertJsonPath('data.0.finalScore', null);

        $this->assertEquals(0, $response->json('data.0.point'));
        $this->assertEquals(0, $response->json('data.0.weight'));
        $this->assertSame([], $response->json('data.0.componentScores'));
    }

    public function test_a_lecturer_still_reads_the_number_of_their_own_class(): void
    {
        $this->classRow('cls_gate', 'crs_IF101', self::PERIOD);
        $this->plan(self::STUDENT, self::PERIOD, 'cls_gate');
        $this->gradeRow('grd_gate', 'cls_gate', 'crs_IF101', 'A', 4.00, self::PERIOD);

        $response = $this->fetchAs($this->tokenOf(self::LECTURER), '/api/v1/grades');

        $response->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.letter', 'A')
            ->assertJsonPath('data.0.lockedByQuestionnaire', false);
    }

    public function test_an_answered_period_keeps_its_numbers_while_the_running_one_is_closed(): void
    {
        $this->classRow('cls_lama', 'crs_IF101', self::OLD_PERIOD);
        $this->plan(self::STUDENT, self::OLD_PERIOD, 'cls_lama');
        $this->gradeRow('grd_lama', 'cls_lama', 'crs_IF101', 'A', 4.00, self::OLD_PERIOD);

        $this->classRow('cls_kini', 'crs_IF202', self::PERIOD);
        $this->plan(self::STUDENT, self::PERIOD, 'cls_kini');
        $this->gradeRow('grd_kini', 'cls_kini', 'crs_IF202', 'B', 3.00, self::PERIOD);

        $this->answer(self::STUDENT, self::OLD_PERIOD);

        $token = $this->tokenOf(self::STUDENT);

        $olded = $this->fetchAs($token, '/api/v1/khs?academicPeriodId='.self::OLD_PERIOD);

        $olded->assertOk()
            ->assertJsonPath('data.lockedByQuestionnaire', false)
            ->assertJsonPath('data.items.0.letter', 'A');

        // 4,00 × 3 SKS / 3 SKS: the closed period contributes nothing to the cumulative pair.
        $this->assertEquals(4.0, $olded->json('data.ipk'));

        $this->fetchAs($token, '/api/v1/khs')
            ->assertOk()
            ->assertJsonPath('data.academicPeriodId', self::PERIOD)
            ->assertJsonPath('data.lockedByQuestionnaire', true)
            ->assertJsonPath('data.items.0.letter', null);
    }

    public function test_the_transcript_and_the_progress_leave_the_closed_period_out(): void
    {
        $this->classRow('cls_gate', 'crs_IF101', self::PERIOD);
        $this->plan(self::STUDENT, self::PERIOD, 'cls_gate');
        $this->gradeRow('grd_gate', 'cls_gate', 'crs_IF101', 'A', 4.00, self::PERIOD);

        $token = $this->tokenOf(self::STUDENT);

        $transcript = $this->fetchAs($token, '/api/v1/transcript');

        $transcript->assertOk()
            ->assertJsonPath('data.totalCredits', 0)
            ->assertJsonCount(0, 'data.items');

        $this->assertEquals(0.0, $transcript->json('data.ipk'));

        $this->fetchAs($token, '/api/v1/progress')
            ->assertOk()
            ->assertJsonPath('data.sksLulus', 0)
            ->assertJsonPath('data.sksTempuh', 0);
    }

    public function test_another_students_answer_does_not_open_this_students_period(): void
    {
        $this->classRow('cls_gate', 'crs_IF101', self::PERIOD);
        $this->plan(self::STUDENT, self::PERIOD, 'cls_gate');
        $this->gradeRow('grd_gate', 'cls_gate', 'crs_IF101', 'A', 4.00, self::PERIOD);

        $this->plan(self::OTHER_STUDENT, self::PERIOD, 'cls_gate');
        $this->answer(self::OTHER_STUDENT);

        $this->fetchAs($this->tokenOf(self::STUDENT), '/api/v1/khs')
            ->assertOk()
            ->assertJsonPath('data.lockedByQuestionnaire', true)
            ->assertJsonPath('data.items.0.letter', null);
    }

    public function test_a_period_with_no_class_owes_no_questionnaire(): void
    {
        // A grade row with no plan behind it: nothing was answered, and nothing had to be.
        $this->classRow('cls_bebas', 'crs_IF101', self::PERIOD);

        $this->gradeRow('grd_bebas', 'cls_bebas', 'crs_IF101', 'A', 4.00, self::PERIOD);

        $this->fetchAs($this->tokenOf(self::STUDENT), '/api/v1/khs')
            ->assertOk()
            ->assertJsonPath('data.lockedByQuestionnaire', false)
            ->assertJsonPath('data.items.0.letter', 'A');
    }

    /**
     * One class in one period, taught by the demo lecturer.
     */
    private function classRow(string $classId, string $courseId, string $periodId): void
    {
        DB::table('classes')->insert([
            'class_id' => $classId,
            'class_course_id' => $courseId,
            'class_academic_period_id' => $periodId,
            'class_name' => $classId,
            'class_lecturer_id' => 'lec_'.self::LECTURER,
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.301',
            'class_system' => 'REGULER',
        ]);
    }

    /**
     * One student's plan in one period, holding one class.
     */
    private function plan(string $nim, string $periodId, string $classId): void
    {
        $krsId = 'krs_'.$nim.'_'.$periodId;

        DB::table('krs')->insert([
            'krs_id' => $krsId,
            'krs_student_id' => 'std_'.$nim,
            'krs_academic_period_id' => $periodId,
            'krs_total_sks' => 3,
            'krs_max_sks' => 20,
        ]);

        DB::table('krs_items')->insert([
            'krs_item_id' => 'kri_'.$nim.'_'.$classId,
            'krs_item_krs_id' => $krsId,
            'krs_item_class_id' => $classId,
            'krs_item_sks' => 3,
        ]);
    }

    private function gradeRow(
        string $gradeId,
        string $classId,
        string $courseId,
        string $letter,
        float $point,
        string $periodId,
        string $studentId = 'std_'.self::STUDENT,
    ): void {
        DB::table('grades')->insert([
            'grade_id' => $gradeId,
            'grade_student_id' => $studentId,
            'grade_class_id' => $classId,
            'grade_course_id' => $courseId,
            'grade_academic_period_id' => $periodId,
            'grade_attempt_number' => 1,
            'grade_letter' => $letter,
            'grade_point' => $point,
            'grade_weight' => round($point * 3, 2),
            'grade_publish_status' => 'LOCKED',
            'grade_updated_at' => now(),
        ]);
    }

    /**
     * Answer the questionnaires of one period, or of every period when none is named.
     */
    private function answer(string $nim, ?string $periodId = null): void
    {
        $token = $this->tokenOf($nim);
        $rows = $this->fetchAs($token, '/api/v1/questionnaires')->assertOk()->json('data');

        $answered = 0;

        foreach ($rows as $row) {
            if ($periodId !== null && $row['academicPeriodId'] !== $periodId) {
                continue;
            }

            $this->as($token)
                ->postJson('/api/v1/questionnaires/'.$row['questionnaireId'].'/submit', ['answers' => $this->answers()])
                ->assertOk();

            $answered++;
        }

        $this->assertGreaterThan(0, $answered, 'No questionnaire was open for '.$nim);
    }

    /**
     * Fifteen scale items at three.
     *
     * @return list<array{item: int, score: int}>
     */
    private function answers(): array
    {
        $answers = [];

        for ($item = 1; $item <= 15; $item++) {
            $answers[] = ['item' => $item, 'score' => 3];
        }

        return $answers;
    }

    private function tokenOf(string $identifier): string
    {
        return User::where('user_identifier', $identifier)->firstOrFail()
            ->createToken('api')->plainTextToken;
    }

    /**
     * A fresh guard for every token: the request guard caches the user it resolved, so a test
     * that switches accounts would otherwise keep answering as the first.
     */
    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    private function fetchAs(string $token, string $uri): TestResponse
    {
        return $this->as($token)->getJson($uri);
    }
}
