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
 * How far a permission reaches, and who gets narrowed (CR-2026-10 Paket A, issue #168).
 *
 * The gate decides whether a caller may enter; this decides which rows they see once inside.
 * Every case here creates a role that did not exist before, so what is proved is that the
 * narrowing follows the matrix rather than a list of role names: the same code answers
 * differently at SELF and at STUDY_PROGRAM, for a role the code never heard of.
 */
class LScopeNarrowingTest extends TestCase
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

    public function test_a_code_that_reaches_beyond_the_caller_opens_any_student_record(): void
    {
        $token = $this->customRole('PENGAWAS_MUTU', 'prm_students_view_record', 'STUDY_PROGRAM');

        $this->usingToken($token)->getJson('/api/v1/students/std_1153000002')
            ->assertStatus(200)
            ->assertJsonPath('data.studentId', 'std_1153000002');
    }

    public function test_the_same_code_at_self_refuses_a_record_that_is_not_theirs(): void
    {
        // The demo student already holds students.view_record at SELF through STUDENT; the
        // custom role adds nothing wider, which is the point: another record is refused.
        $user = User::where('user_identifier', '1153000002')->firstOrFail();
        $roleId = $this->role('PENGAWAS_MUTU');
        $this->grant($roleId, 'prm_students_view_record', 'SELF');
        $this->attach($user->user_id, $roleId);

        $token = $user->createToken('api')->plainTextToken;

        $this->usingToken($token)->getJson('/api/v1/students/std_1153000001')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->usingToken($token)->getJson('/api/v1/students/std_1153000002')->assertStatus(200);
    }

    public function test_a_lecturer_at_self_reads_the_students_in_their_classes_only(): void
    {
        $lecturer = User::factory()->create();
        $lecturer->roles()->attach('role_lecturer');

        DB::table('lecturers')->insert([
            'lecturer_id' => 'lec_9000000010',
            'lecturer_user_id' => $lecturer->user_id,
            'lecturer_nidn' => '9000000010',
            'lecturer_full_name' => 'Dosen Uji Cakupan',
            'lecturer_unit_id' => '55201',
            'lecturer_status' => 'AKTIF',
        ]);

        DB::table('classes')->insert([
            'class_id' => 'cls_uji_cakupan',
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF101 UJI',
            'class_lecturer_id' => 'lec_9000000010',
            'class_day' => 'SENIN',
            'class_start_time' => '07:00',
            'class_end_time' => '08:40',
            'class_room' => 'R.901',
            'class_system' => 'REGULER',
        ]);

        DB::table('krs')->insert([
            'krs_id' => 'krs_uji_cakupan',
            'krs_student_id' => 'std_1153000001',
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => 3,
            'krs_max_sks' => 20,
        ]);

        DB::table('krs_items')->insert([
            'krs_item_id' => 'kri_uji_cakupan',
            'krs_item_krs_id' => 'krs_uji_cakupan',
            'krs_item_class_id' => 'cls_uji_cakupan',
            'krs_item_sks' => 3,
        ]);

        $token = $this->usingToken($lecturer->createToken('api')->plainTextToken);

        // The student in their class: assigned to them, so SELF reaches it.
        $token->getJson('/api/v1/students/std_1153000001')->assertStatus(200);

        // A student they do not teach: SELF does not reach it.
        $this->usingToken($lecturer->createToken('api')->plainTextToken)
            ->getJson('/api/v1/students/std_1153000002')
            ->assertStatus(403);
    }

    public function test_only_a_wide_krs_view_may_name_another_student(): void
    {
        $narrow = $this->usingToken(
            User::where('user_identifier', '1153000001')->first()->createToken('api')->plainTextToken,
        );

        $narrow->getJson('/api/v1/krs?studentId=std_1153000002')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        // The wide caller reads somebody else's plan, so the plan has to exist: a staff read
        // never opens a draft.
        DB::table('krs')->insert([
            'krs_id' => 'krs_uji_wide',
            'krs_student_id' => 'std_1153000002',
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => 0,
            'krs_max_sks' => 20,
        ]);

        $wide = $this->customRole('PENGAWAS_MUTU', 'prm_krs_view', 'STUDY_PROGRAM');

        $this->usingToken($wide)->getJson('/api/v1/krs?studentId=std_1153000002')
            ->assertStatus(200)
            ->assertJsonPath('data.studentId', 'std_1153000002');
    }

    public function test_a_wide_schedule_view_reads_a_class_outside_the_callers_own_plan(): void
    {
        DB::table('classes')->insert([
            'class_id' => 'cls_jadwal_uji',
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF101 JADWAL',
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SELASA',
            'class_start_time' => '09:00',
            'class_end_time' => '10:40',
            'class_room' => 'R.902',
            'class_system' => 'REGULER',
        ]);

        DB::table('schedules')->insert([
            'schedule_id' => 'sch_jadwal_uji',
            'schedule_class_id' => 'cls_jadwal_uji',
            'schedule_date' => '2026-09-08',
            'schedule_meeting_number' => 1,
            'schedule_start' => '09:00',
            'schedule_end' => '10:40',
            'schedule_room' => 'R.902',
            'schedule_type' => 'KULIAH',
        ]);

        // A student's own plan does not contain it.
        $student = $this->usingToken(
            User::where('user_identifier', '1153000001')->first()->createToken('api')->plainTextToken,
        );

        $this->assertNotContains(
            'sch_jadwal_uji',
            array_column($student->getJson('/api/v1/schedules')->json('data') ?? [], 'scheduleId'),
        );

        // The same code, wider, reads the whole running period.
        $wide = $this->customRole('PENGAWAS_JADWAL', 'prm_schedules_view', 'UNIVERSITY');

        $this->assertContains(
            'sch_jadwal_uji',
            array_column($this->usingToken($wide)->getJson('/api/v1/schedules')->json('data') ?? [], 'scheduleId'),
        );
    }

    public function test_a_wide_supporting_view_reads_another_students_activity(): void
    {
        DB::table('supporting_activities')->insert([
            'supporting_activity_id' => 'sup_uji_cakupan',
            'supporting_activity_student_id' => 'std_1153000002',
            'supporting_activity_unit_id' => '55201',
            'supporting_activity_academic_period_id' => 'prd_20261',
            'supporting_activity_type_id' => 'A01',
            'supporting_activity_department_id' => 'Departemen Uji',
            'supporting_activity_department_en' => 'Test Department',
            'supporting_activity_start_date' => '2026-08-01',
            'supporting_activity_end_date' => '2026-08-31',
            'supporting_activity_decree_number' => 'SK/UJI/01',
            'supporting_activity_decree_date' => '2026-08-01',
        ]);

        $owner = $this->usingToken($this->tokenOf('1153000002'));
        $this->assertContains('sup_uji_cakupan', array_column($owner->getJson('/api/v1/supporting-activities')->json('data') ?? [], 'supportingId'));

        $other = $this->usingToken($this->tokenOf('1153000001'));
        $this->assertNotContains('sup_uji_cakupan', array_column($other->getJson('/api/v1/supporting-activities')->json('data') ?? [], 'supportingId'));

        $wide = $this->customRole('PENGAWAS_SKPI', 'prm_supporting_activities_view', 'STUDY_PROGRAM');
        $this->assertContains('sup_uji_cakupan', array_column($this->usingToken($wide)->getJson('/api/v1/supporting-activities')->json('data') ?? [], 'supportingId'));
    }

    public function test_a_wide_leave_view_reads_another_students_request(): void
    {
        DB::table('leave_requests')->insert([
            'leave_request_id' => 'lve_uji_cakupan',
            'leave_request_student_id' => 'std_1153000002',
            'leave_request_academic_period_id' => 'prd_20261',
            'leave_request_start_semester' => 3,
            'leave_request_reason' => 'Alasan uji cakupan.',
            'leave_request_status' => 'DIAJUKAN',
        ]);

        $other = $this->usingToken($this->tokenOf('1153000001'));
        $this->assertNotContains('lve_uji_cakupan', array_column($other->getJson('/api/v1/leaves')->json('data') ?? [], 'leaveId'));

        $wide = $this->customRole('PENGAWAS_CUTI', 'prm_leaves_view', 'STUDY_PROGRAM');
        $this->assertContains('lve_uji_cakupan', array_column($this->usingToken($wide)->getJson('/api/v1/leaves')->json('data') ?? [], 'leaveId'));
    }

    private function tokenOf(string $identifier): string
    {
        return User::where('user_identifier', $identifier)->firstOrFail()->createToken('api')->plainTextToken;
    }

    /**
     * A role that did not exist before, holding one code at one scope, and a token for it.
     */
    private function customRole(string $name, string $permissionId, string $scope): string
    {
        $roleId = $this->role($name);
        $this->grant($roleId, $permissionId, $scope);

        $user = User::factory()->create();
        $this->attach($user->user_id, $roleId);

        return $user->createToken('api')->plainTextToken;
    }

    private function role(string $name): string
    {
        $roleId = 'role_'.strtolower($name);

        DB::table('roles')->insert([
            'role_id' => $roleId,
            'role_name' => $name,
            'role_display_name' => $name,
            'role_is_system' => false,
            'role_is_preset' => false,
            'role_created_at' => now(),
            'role_updated_at' => now(),
        ]);

        return $roleId;
    }

    private function grant(string $roleId, string $permissionId, string $scope): void
    {
        DB::table('role_permission')->insert([
            'role_permission_id' => 'rpm_'.$roleId.'_'.substr($permissionId, 4),
            'role_permission_role_id' => $roleId,
            'role_permission_permission_id' => $permissionId,
            'role_permission_data_scope' => $scope,
            'role_permission_created_at' => now(),
        ]);
    }

    private function attach(string $userId, string $roleId): void
    {
        DB::table('role_user')->insert([
            'role_user_user_id' => $userId,
            'role_user_role_id' => $roleId,
            'role_user_created_at' => now(),
        ]);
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
