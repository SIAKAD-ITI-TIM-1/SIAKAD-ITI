<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M05 — the lecturer questionnaire (FR-T1-026, ERD T20).
 *
 * The contract has no endpoint that creates a questionnaire, so the first read opens the PENDING
 * rows for the classes on the caller's plans; the unique key makes the repeat harmless. These
 * tests hold that, the 15-item instrument, and the one-page answer the list gives an account
 * without a student record.
 */
class M05QuestionnaireTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    private const STUDENT = '1153000001';

    private const OTHER_STUDENT = '1153000002';

    private const ADMIN = '9000000001';

    private const LECTURER = '0415088501';

    private const PERIOD = 'prd_20261';

    private const COURSE = 'crs_IF101';

    private const CLASS_ID = 'cls_uji_kuesioner';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();

        $this->plan(self::STUDENT, self::CLASS_ID, 'IF101 KUESIONER');
    }

    public function test_the_first_read_opens_a_pending_questionnaire(): void
    {
        $response = $this->usingToken($this->tokenOf(self::STUDENT))
            ->getJson('/api/v1/questionnaires');

        $response->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.status', 'PENDING')
            ->assertJsonPath('data.0.studentId', 'std_'.self::STUDENT)
            ->assertJsonPath('data.0.lecturerId', 'lec_'.self::LECTURER)
            ->assertJsonPath('data.0.lecturerName', 'Ahmad Fauzi')
            ->assertJsonPath('data.0.courseCode', 'IF101')
            ->assertJsonPath('data.0.academicPeriodId', self::PERIOD)
            ->assertJsonPath('data.0.score', null)
            ->assertJsonPath('data.0.submittedAt', null);
    }

    public function test_a_second_read_does_not_open_a_second_questionnaire(): void
    {
        $token = $this->tokenOf(self::STUDENT);

        $this->usingToken($token)->getJson('/api/v1/questionnaires')->assertOk();
        $this->usingToken($token)->getJson('/api/v1/questionnaires')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1);

        $this->assertSame(
            1,
            DB::table('questionnaires')->where('questionnaire_student_id', 'std_'.self::STUDENT)->count(),
        );
    }

    public function test_fifteen_answers_mark_it_submitted_and_score_the_average(): void
    {
        $id = $this->firstId();

        // Fourteen items at 3 and one at 4: 46 / 15 = 3.0667, kept as 3.07 and answered as 3.
        $response = $this->usingToken($this->tokenOf(self::STUDENT))
            ->postJson('/api/v1/questionnaires/'.$id.'/submit', ['answers' => $this->answers(3, [1 => 4])]);

        $response->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED')
            ->assertJsonPath('data.score', 3)
            ->assertJsonPath('data.questionnaireId', $id);

        $row = DB::table('questionnaires')->where('questionnaire_id', $id)->first();

        $this->assertSame('3.07', $row->questionnaire_score);
        $this->assertCount(15, json_decode($row->questionnaire_answers, true));
        $this->assertNotNull($row->questionnaire_submitted_at);
    }

    public function test_fourteen_answers_are_refused(): void
    {
        $answers = $this->answers(3);
        array_pop($answers);

        $this->usingToken($this->tokenOf(self::STUDENT))
            ->postJson('/api/v1/questionnaires/'.$this->firstId().'/submit', ['answers' => $answers])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'answers');
    }

    public function test_one_item_answered_twice_is_refused(): void
    {
        $answers = $this->answers(3);
        $answers[14] = ['item' => 1, 'score' => 2];

        $this->usingToken($this->tokenOf(self::STUDENT))
            ->postJson('/api/v1/questionnaires/'.$this->firstId().'/submit', ['answers' => $answers])
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'answers');
    }

    public function test_a_score_outside_the_scale_is_refused_by_name(): void
    {
        $answers = $this->answers(3);
        $answers[2] = ['item' => 3, 'score' => 5];

        $this->usingToken($this->tokenOf(self::STUDENT))
            ->postJson('/api/v1/questionnaires/'.$this->firstId().'/submit', ['answers' => $answers])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'answers.2.score');
    }

    public function test_a_second_submission_is_refused(): void
    {
        $id = $this->firstId();
        $token = $this->tokenOf(self::STUDENT);

        $this->usingToken($token)
            ->postJson('/api/v1/questionnaires/'.$id.'/submit', ['answers' => $this->answers(4)])
            ->assertOk();

        $this->usingToken($token)
            ->postJson('/api/v1/questionnaires/'.$id.'/submit', ['answers' => $this->answers(2)])
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'questionnaireId');
    }

    public function test_another_students_questionnaire_is_not_found(): void
    {
        $this->plan(self::OTHER_STUDENT, 'cls_uji_kuesioner_lain', 'IF101 KUESIONER LAIN');

        $other = $this->firstId(self::OTHER_STUDENT);

        $this->usingToken($this->tokenOf(self::STUDENT))
            ->postJson('/api/v1/questionnaires/'.$other.'/submit', ['answers' => $this->answers(4)])
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_an_administrator_reads_only_their_own_data(): void
    {
        // The list is the caller's own; an administrator has no student record, so the page is
        // empty even though a student has a questionnaire waiting.
        $this->firstId();

        $this->usingToken($this->tokenOf(self::ADMIN))
            ->getJson('/api/v1/questionnaires')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_a_lecturer_cannot_reach_the_endpoint(): void
    {
        $this->usingToken($this->tokenOf(self::LECTURER))
            ->getJson('/api/v1/questionnaires')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    /**
     * A plan with one class, taught by the demo lecturer, in the running period.
     */
    private function plan(string $nim, string $classId, string $className): void
    {
        DB::table('classes')->insert([
            'class_id' => $classId,
            'class_course_id' => self::COURSE,
            'class_academic_period_id' => self::PERIOD,
            'class_name' => $className,
            'class_lecturer_id' => 'lec_'.self::LECTURER,
            'class_day' => 'SENIN',
            'class_start_time' => '07:00',
            'class_end_time' => '08:40',
            'class_room' => 'R.701',
            'class_system' => 'REGULER',
        ]);

        DB::table('krs')->insert([
            'krs_id' => 'krs_'.$nim,
            'krs_student_id' => 'std_'.$nim,
            'krs_academic_period_id' => self::PERIOD,
            'krs_total_sks' => 3,
            'krs_max_sks' => 20,
        ]);

        DB::table('krs_items')->insert([
            'krs_item_id' => 'kri_'.$nim,
            'krs_item_krs_id' => 'krs_'.$nim,
            'krs_item_class_id' => $classId,
            'krs_item_sks' => 3,
        ]);
    }

    /**
     * The id of the questionnaire the list opened for a student.
     */
    private function firstId(string $nim = self::STUDENT): string
    {
        $response = $this->usingToken($this->tokenOf($nim))->getJson('/api/v1/questionnaires');

        $response->assertOk();

        return $response->json('data.0.questionnaireId');
    }

    /**
     * Fifteen answers, all at one score unless an item is overridden.
     *
     * @param  array<int, int>  $override
     * @return list<array{item: int, score: int}>
     */
    private function answers(int $score, array $override = []): array
    {
        $answers = [];

        for ($item = 1; $item <= 15; $item++) {
            $answers[] = ['item' => $item, 'score' => $override[$item] ?? $score];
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
    private function usingToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }
}
