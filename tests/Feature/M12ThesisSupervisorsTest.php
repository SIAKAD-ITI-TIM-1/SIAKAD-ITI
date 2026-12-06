<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CR-2026-10 Paket D, issue #171 — who supervises and who examines one thesis (ERD T53).
 *
 * Further down the backlog `/theses` will write rows here through a service. These tests hold
 * the three boundaries the table exists for: the office assigns and withdraws, the three
 * accounts that may read it each reach it their own way, and no account reaches a thesis it
 * has nothing to do with.
 */
class M12ThesisSupervisorsTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    /** Budi Santoso, Teknik Informatika. */
    private const STUDENT = 'std_1153000001';

    private const STUDENT_IDENTIFIER = '1153000001';

    /** Siti Nurhaliza, Sistem Informasi — another programme. */
    private const OTHER_STUDENT = 'std_1153000002';

    private const OTHER_STUDENT_IDENTIFIER = '1153000002';

    /** Ahmad Fauzi, lecturer of 55201. */
    private const LECTURER = 'lec_0415088501';

    private const LECTURER_IDENTIFIER = '0415088501';

    /** Rina Kartika, ADMIN_PRODI of 55201 (Teknik Informatika). */
    private const ADMIN = '9000000001';

    /** Amir Mahmud, BAAK — holds no `thesis_supervisors.*` code at all. */
    private const BAAK = '9000000002';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
    }

    public function test_the_office_names_a_supervisor_and_the_row_says_which_thesis_it_belongs_to(): void
    {
        $thesisId = $this->thesis(self::STUDENT);

        $this->send("/api/v1/theses/{$thesisId}/supervisors", self::ADMIN, [
            'lecturerId' => self::LECTURER,
            'role' => 'PEMBIMBING_1',
        ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.thesisId', $thesisId)
            ->assertJsonPath('data.proposalId', null)
            ->assertJsonPath('data.lecturerId', self::LECTURER)
            ->assertJsonPath('data.lecturerName', 'Ahmad Fauzi')
            ->assertJsonPath('data.role', 'PEMBIMBING_1');

        $this->assertDatabaseHas('thesis_supervisors', [
            'thesis_supervisor_thesis_id' => $thesisId,
            'thesis_supervisor_lecturer_id' => self::LECTURER,
            'thesis_supervisor_role' => 'PEMBIMBING_1',
        ]);

        $this->assertSame(
            1,
            DB::table('audit_logs')->where('audit_log_action', 'thesis_supervisor.assigned')->count(),
        );
    }

    public function test_the_list_puts_the_two_supervisors_before_the_two_examiners(): void
    {
        $thesisId = $this->thesis(self::STUDENT);

        $this->assign($thesisId, self::LECTURER, 'PENGUJI_1');
        $this->assign($thesisId, self::LECTURER, 'PEMBIMBING_2');

        $this->fetch("/api/v1/theses/{$thesisId}/supervisors", self::ADMIN)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2)
            ->assertJsonPath('data.0.role', 'PEMBIMBING_2')
            ->assertJsonPath('data.1.role', 'PENGUJI_1');
    }

    public function test_a_supervisor_named_at_the_proposal_defence_is_listed_with_the_thesis(): void
    {
        $proposalId = $this->proposal(self::STUDENT);
        $thesisId = $this->thesis(self::STUDENT, $proposalId);

        $this->assign($thesisId, self::LECTURER, 'PEMBIMBING_1', $proposalId);

        $this->fetch("/api/v1/theses/{$thesisId}/supervisors", self::ADMIN)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.proposalId', $proposalId)
            ->assertJsonPath('data.0.thesisId', null);
    }

    public function test_the_student_reads_the_supervisors_of_their_own_work(): void
    {
        $thesisId = $this->thesis(self::STUDENT);
        $this->assign($thesisId, self::LECTURER, 'PEMBIMBING_1');

        $this->fetch("/api/v1/theses/{$thesisId}/supervisors", self::STUDENT_IDENTIFIER)
            ->assertOk()
            ->assertJsonPath('data.0.lecturerName', 'Ahmad Fauzi');
    }

    public function test_another_student_is_told_the_thesis_does_not_exist(): void
    {
        $thesisId = $this->thesis(self::STUDENT);

        $this->fetch("/api/v1/theses/{$thesisId}/supervisors", self::OTHER_STUDENT_IDENTIFIER)
            ->assertNotFound()
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_the_named_supervisor_reads_the_work_they_supervise(): void
    {
        $thesisId = $this->thesis(self::STUDENT);
        $this->assign($thesisId, self::LECTURER, 'PEMBIMBING_1');

        $this->fetch("/api/v1/theses/{$thesisId}/supervisors", self::LECTURER_IDENTIFIER)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1);
    }

    public function test_a_lecturer_the_thesis_does_not_name_is_refused(): void
    {
        $thesisId = $this->thesis(self::STUDENT);

        $this->fetch("/api/v1/theses/{$thesisId}/supervisors", self::LECTURER_IDENTIFIER)
            ->assertForbidden()
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_office_outside_the_students_programme_is_refused(): void
    {
        $thesisId = $this->thesis(self::STUDENT);

        $this->fetch("/api/v1/theses/{$thesisId}/supervisors", $this->adminOfAnotherProgramme())
            ->assertForbidden()
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_account_without_the_code_is_refused(): void
    {
        $thesisId = $this->thesis(self::STUDENT);

        $this->fetch("/api/v1/theses/{$thesisId}/supervisors", self::BAAK)
            ->assertForbidden();
    }

    public function test_the_same_lecturer_cannot_hold_the_same_role_twice(): void
    {
        $thesisId = $this->thesis(self::STUDENT);
        $this->assign($thesisId, self::LECTURER, 'PEMBIMBING_1');

        $this->send("/api/v1/theses/{$thesisId}/supervisors", self::ADMIN, [
            'lecturerId' => self::LECTURER,
            'role' => 'PEMBIMBING_1',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'role');

        $this->assertSame(1, DB::table('thesis_supervisors')->count());
    }

    public function test_a_lecturer_who_does_not_exist_is_named_in_the_answer(): void
    {
        $thesisId = $this->thesis(self::STUDENT);

        $this->send("/api/v1/theses/{$thesisId}/supervisors", self::ADMIN, [
            'lecturerId' => 'lec_tidak_ada',
            'role' => 'PEMBIMBING_1',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'lecturerId');
    }

    public function test_a_role_outside_the_four_is_refused(): void
    {
        $thesisId = $this->thesis(self::STUDENT);

        $this->send("/api/v1/theses/{$thesisId}/supervisors", self::ADMIN, [
            'lecturerId' => self::LECTURER,
            'role' => 'KETUA_PENGUJI',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'role');
    }

    public function test_the_office_withdraws_an_assignment(): void
    {
        $thesisId = $this->thesis(self::STUDENT);
        $supervisorId = $this->assign($thesisId, self::LECTURER, 'PEMBIMBING_1');

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor(self::ADMIN))
            ->deleteJson("/api/v1/theses/{$thesisId}/supervisors/{$supervisorId}")
            ->assertNoContent();

        $this->assertSame(0, DB::table('thesis_supervisors')->count());

        $this->assertSame(
            1,
            DB::table('audit_logs')->where('audit_log_action', 'thesis_supervisor.removed')->count(),
        );
    }

    public function test_an_assignment_of_another_thesis_cannot_be_deleted_through_this_one(): void
    {
        $thesisId = $this->thesis(self::STUDENT);
        $otherThesisId = $this->thesis(self::OTHER_STUDENT);
        $supervisorId = $this->assign($otherThesisId, self::LECTURER, 'PEMBIMBING_1');

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor(self::ADMIN))
            ->deleteJson("/api/v1/theses/{$thesisId}/supervisors/{$supervisorId}")
            ->assertNotFound();

        $this->assertSame(1, DB::table('thesis_supervisors')->count());
    }

    public function test_an_unknown_thesis_is_not_found(): void
    {
        $this->fetch('/api/v1/theses/ths_tidak_ada/supervisors', self::ADMIN)
            ->assertNotFound();
    }

    private function tokenFor(string $identifier): string
    {
        $user = User::where('user_identifier', $identifier)->firstOrFail();

        return $user->createToken('api')->plainTextToken;
    }

    private function fetch(string $uri, string $identifier): TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($identifier))
            ->getJson($uri);
    }

    private function send(string $uri, string $identifier, array $body): TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($identifier))
            ->postJson($uri, $body);
    }

    /**
     * A thesis written straight into the table: this file is about the assignment, and the
     * endpoint that creates a thesis is still owed by the contract.
     */
    private function thesis(string $studentId, ?string $proposalId = null): string
    {
        $thesisId = 'ths_'.Str::ulid();

        DB::table('theses')->insert([
            'thesis_id' => $thesisId,
            'thesis_source_proposal_id' => $proposalId,
            'thesis_student_id' => $studentId,
            'thesis_title' => 'Sistem informasi akademik berbasis web',
            'thesis_stage_code' => 'PROPOSAL',
            'thesis_status' => 'AKTIF',
        ]);

        return $thesisId;
    }

    private function proposal(string $studentId): string
    {
        $proposalId = 'thp_'.Str::ulid();

        DB::table('thesis_proposals')->insert([
            'thesis_proposal_id' => $proposalId,
            'thesis_proposal_student_id' => $studentId,
            'thesis_proposal_title_id' => 'Sistem informasi akademik berbasis web',
            'thesis_proposal_status' => 'DISETUJUI',
            'thesis_proposal_submitted_at' => now(),
        ]);

        return $proposalId;
    }

    private function assign(string $thesisId, string $lecturerId, string $role, ?string $proposalId = null): string
    {
        $supervisorId = 'tsv_'.Str::ulid();

        DB::table('thesis_supervisors')->insert([
            'thesis_supervisor_id' => $supervisorId,
            'thesis_supervisor_proposal_id' => $proposalId,
            'thesis_supervisor_thesis_id' => $proposalId === null ? $thesisId : null,
            'thesis_supervisor_lecturer_id' => $lecturerId,
            'thesis_supervisor_role' => $role,
            'thesis_supervisor_created_at' => now(),
        ]);

        return $supervisorId;
    }

    /**
     * A second ADMIN_PRODI, this one for Sistem Informasi (57201), so the programme narrowing
     * is decided by the matrix rather than by the role name.
     */
    private function adminOfAnotherProgramme(): string
    {
        $identifier = '9000000009';

        $userId = 'usr_'.$identifier;

        DB::table('users')->insert([
            'user_id' => $userId,
            'user_identifier' => $identifier,
            'user_password_hash' => bcrypt(self::DEMO_PASSWORD),
            'user_full_name' => 'Dewi Lestari',
            'user_email' => $identifier.'@demo.siakad.test',
            'user_language' => 'ID',
            'user_status' => 'ACTIVE',
        ]);

        DB::table('role_user')->insert([
            'role_user_id' => 'ru_'.$identifier,
            'role_user_user_id' => $userId,
            'role_user_role_id' => 'role_admin_prodi',
            'role_user_unit_id' => '57201',
        ]);

        return $identifier;
    }
}
