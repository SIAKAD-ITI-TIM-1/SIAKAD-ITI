<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * M01 student records — writing.
 *
 * Creating a student also creates the account behind it, so these tests care about
 * both sides: the record the contract shows, and whether the person can sign in. The
 * contract's StudentInput carries no password, so the optional one decides whether
 * the account is active or inactive.
 */
class M01StudentWriteTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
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
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function body(array $override = []): array
    {
        return $override + [
            'nim' => '1153000099',
            'fullName' => 'Mahasiswa Baru',
            'studyProgramId' => 'sp_teknik_informatika',
            'entryYear' => 2026,
            'curriculumId' => 'cur_ti_2025',
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function create(string $token, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/students', $body);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function update(string $token, string $studentId, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("/api/v1/students/{$studentId}", $body);
    }

    public function test_an_admin_creates_a_student_who_can_then_sign_in(): void
    {
        $this->create($this->tokenFor('role_admin_academic'), $this->body(['password' => 'rahasia-123']))
            ->assertStatus(201)
            ->assertJsonPath('message', 'Student created successfully')
            ->assertJsonPath('data.nim', '1153000099')
            ->assertJsonPath('data.fullName', 'Mahasiswa Baru')
            ->assertJsonPath('data.status', 'ACTIVE')
            ->assertJsonPath('data.studyProgramName', 'Teknik Informatika');

        $student = DB::table('students')->where('student_nim', '1153000099')->first();
        $account = DB::table('users')->where('user_identifier', '1153000099')->first();

        $this->assertNotNull($student);
        $this->assertSame($account->user_id, $student->student_user_id);
        $this->assertSame('ACTIVE', $account->user_status);
        $this->assertSame(
            'role_student',
            DB::table('role_user')->where('role_user_user_id', $account->user_id)->value('role_user_role_id'),
        );

        $this->postJson('/api/v1/auth/login', [
            'username' => '1153000099',
            'password' => 'rahasia-123',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.identifier', '1153000099')
            ->assertJsonPath('data.user.roles', ['STUDENT']);
    }

    public function test_without_a_password_the_account_is_created_inactive(): void
    {
        $this->create($this->tokenFor('role_admin_academic'), $this->body())->assertStatus(201);

        $this->assertSame(
            'INACTIVE',
            DB::table('users')->where('user_identifier', '1153000099')->value('user_status'),
        );

        // No password was chosen, so nobody holds one; the account cannot sign in.
        $this->postJson('/api/v1/auth/login', [
            'username' => '1153000099',
            'password' => 'apa-saja-yang-ditebak',
        ])->assertStatus(401);
    }

    public function test_a_duplicate_nim_is_a_conflict(): void
    {
        $token = $this->tokenFor('role_admin_academic');

        $this->create($token, $this->body(['password' => 'rahasia-123']))->assertStatus(201);

        $this->create($token, $this->body(['password' => 'rahasia-123']))
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'DUPLICATE_RESOURCE')
            ->assertJsonPath('message', 'NIM sudah dipakai');

        // A NIM that already belongs to a demo student is refused the same way.
        $this->create($token, $this->body(['nim' => '1153000001', 'password' => 'rahasia-123']))
            ->assertStatus(409);

        $this->assertSame(3, DB::table('students')->count());
    }

    public function test_an_unknown_programme_is_a_validation_error(): void
    {
        $this->create($this->tokenFor('role_admin_academic'), $this->body(['studyProgramId' => 'sp_tidak_ada']))
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'studyProgramId');
    }

    public function test_the_advisor_field_is_refused_until_the_relation_has_a_home(): void
    {
        $this->create($this->tokenFor('role_admin_academic'), $this->body([
            'advisorLecturerId' => 'lec_0415088501',
        ]))
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'advisorLecturerId');

        $this->assertSame(0, DB::table('students')->where('student_nim', '1153000099')->count());
    }

    public function test_a_lecturer_cannot_create_a_student(): void
    {
        $this->create($this->tokenFor('role_lecturer'), $this->body())
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_admin_updates_the_record_and_the_account_name(): void
    {
        $token = $this->tokenFor('role_admin_academic');

        $studentId = $this->create($token, $this->body(['password' => 'rahasia-123']))
            ->assertStatus(201)
            ->json('data.studentId');

        $this->update($token, $studentId, [
            'fullName' => 'Nama Diperbaiki',
            'studyProgramId' => 'sp_sistem_informasi',
            'entryYear' => 2025,
            'curriculumId' => 'cur_si_2025',
            'status' => 'NON_ACTIVE',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Student updated successfully')
            ->assertJsonPath('data.fullName', 'Nama Diperbaiki')
            ->assertJsonPath('data.studyProgramName', 'Sistem Informasi')
            ->assertJsonPath('data.status', 'NON_ACTIVE');

        $this->assertSame(
            'NON_AKTIF',
            DB::table('students')->where('student_id', $studentId)->value('student_status'),
        );

        $this->assertSame(
            'Nama Diperbaiki',
            DB::table('users')->where('user_identifier', '1153000099')->value('user_full_name'),
        );
    }

    public function test_updating_an_unknown_student_is_not_found(): void
    {
        $this->update($this->tokenFor('role_admin_academic'), 'std_tidak_ada', [
            'fullName' => 'Siapa',
            'studyProgramId' => 'sp_teknik_informatika',
            'entryYear' => 2025,
            'curriculumId' => 'cur_ti_2025',
            'status' => 'ACTIVE',
        ])
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_an_admin_deletes_the_record_and_the_account(): void
    {
        $token = $this->tokenFor('role_admin_academic');

        $studentId = $this->create($token, $this->body(['password' => 'rahasia-123']))
            ->assertStatus(201)
            ->json('data.studentId');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson("/api/v1/students/{$studentId}")
            ->assertNoContent();

        $this->assertSame(0, DB::table('students')->where('student_id', $studentId)->count());
        $this->assertSame(0, DB::table('users')->where('user_identifier', '1153000099')->count());
        $this->assertSame(2, DB::table('students')->count());
    }

    public function test_a_student_with_a_plan_cannot_be_deleted(): void
    {
        DB::table('krs')->insert([
            'krs_id' => 'krs_satu',
            'krs_student_id' => 'std_1153000001',
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => 0,
            'krs_max_sks' => 20,
            'krs_has_above_semester_item' => false,
            'krs_status' => 'DRAFT',
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->deleteJson('/api/v1/students/std_1153000001')
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'STATE_CONFLICT');
    }

    public function test_deleting_an_unknown_student_is_not_found(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->deleteJson('/api/v1/students/std_tidak_ada')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }
}
