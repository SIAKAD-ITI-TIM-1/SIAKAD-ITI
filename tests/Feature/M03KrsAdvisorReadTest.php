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
 * CR-2026-08.3 — reading a KRS that belongs to somebody else.
 *
 * The contract has always listed `ACADEMIC_ADVISOR` on `GET /krs`, but until v1.7 there was no
 * way to say whose plan was wanted, so the endpoint answered 404 for every advisor: the role was
 * declared without a door. These tests hold the rule that replaced it — the staff caller names
 * the student, a student may not name anybody, and a staff read never opens a draft.
 */
class M03KrsAdvisorReadTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    private const STUDENT = 'std_1153000001';

    private const OTHER_STUDENT = 'std_1153000002';

    private const PERIOD = 'prd_20261';

    private const ADVISOR = '0415088501';

    private const ADMIN = '9000000001';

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

    private function fetch(string $uri, string $identifier): TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier($identifier))
            ->getJson($uri);
    }

    /**
     * A plan written straight into the table: these tests are about reading, and the draft the
     * student's own read would open is the behaviour of the other test file.
     */
    private function plan(string $studentId): string
    {
        $krsId = 'krs_'.strtoupper(substr(md5($studentId), 0, 20));

        DB::table('krs')->insert([
            'krs_id' => $krsId,
            'krs_student_id' => $studentId,
            'krs_academic_period_id' => self::PERIOD,
            'krs_total_sks' => 0,
            'krs_max_sks' => 20,
            'krs_status' => 'DRAFT',
        ]);

        return $krsId;
    }

    public function test_an_advisor_reads_the_plan_of_the_student_they_name(): void
    {
        $krsId = $this->plan(self::STUDENT);

        $this->fetch('/api/v1/krs?studentId='.self::STUDENT, self::ADVISOR)
            ->assertOk()
            ->assertJsonPath('data.krsId', $krsId)
            ->assertJsonPath('data.studentId', self::STUDENT);
    }

    public function test_the_history_of_the_named_student_is_returned(): void
    {
        $this->plan(self::STUDENT);

        $this->fetch('/api/v1/krs/history?studentId='.self::STUDENT, self::ADVISOR)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.studentId', self::STUDENT);
    }

    public function test_an_administrator_reads_a_plan_of_their_programme(): void
    {
        $krsId = $this->plan(self::STUDENT);

        $this->fetch('/api/v1/krs?studentId='.self::STUDENT, self::ADMIN)
            ->assertOk()
            ->assertJsonPath('data.krsId', $krsId);
    }

    /**
     * The demo administrator is assigned to Teknik Informatika (CR-2026-10), so a plan of the
     * Sistem Informasi student is out of reach — the refusal naming the same type the rest of the
     * contract uses.
     */
    public function test_an_administrator_is_refused_outside_their_programme(): void
    {
        $this->plan(self::OTHER_STUDENT);

        $this->fetch('/api/v1/krs?studentId='.self::OTHER_STUDENT, self::ADMIN)
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_advisor_who_names_nobody_is_told_which_parameter_is_missing(): void
    {
        $this->fetch('/api/v1/krs', self::ADVISOR)
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'studentId');
    }

    public function test_a_student_cannot_name_another_student(): void
    {
        $this->fetch('/api/v1/krs?studentId='.self::OTHER_STUDENT, '1153000001')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->fetch('/api/v1/krs/history?studentId='.self::OTHER_STUDENT, '1153000001')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_unknown_student_is_not_found(): void
    {
        $this->fetch('/api/v1/krs?studentId=std_tidak_ada', self::ADVISOR)
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_staff_read_does_not_open_a_draft(): void
    {
        $this->fetch('/api/v1/krs?studentId='.self::STUDENT, self::ADVISOR)
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');

        $this->assertSame(0, DB::table('krs')->count());
    }

    public function test_a_student_still_reads_their_own_plan_without_the_parameter(): void
    {
        $this->fetch('/api/v1/krs', '1153000001')
            ->assertOk()
            ->assertJsonPath('data.studentId', self::STUDENT);
    }
}
