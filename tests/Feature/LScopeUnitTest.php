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
 * The unit an assignment carries, and what it narrows (CR-2026-10 Paket A, issue #168).
 *
 * `LScopeNarrowingTest` proves that a code reaches differently at SELF and at STUDY_PROGRAM.
 * This one proves the next step: a STUDY_PROGRAM or FACULTY scope is turned into study
 * programmes through `role_user_unit_id`, and the list endpoints filter on them. The demo
 * data makes that visible — one student in Teknik Informatika, one in Sistem Informasi, six
 * courses per programme — so a narrowed list can be counted rather than described.
 *
 * One case guards the decision taken on 4 Dec 2026: an assignment without a unit keeps
 * reading every row. The write path refuses such an assignment (`422 unit_required`), so what
 * is left in the database is legacy data from before that rule, and emptying those accounts
 * would look like a broken login rather than a narrowed scope.
 */
class LScopeUnitTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    /** The faculty every programme in the demo data sits under. */
    private const FACULTY_UNIT = '55101';

    /** Teknik Informatika: `sp_teknik_informatika` and NIM 1153000001. */
    private const INFORMATIKA_UNIT = '55201';

    /** Teknik Elektro: a programme with a catalogue and no students. */
    private const ELEKTRO_UNIT = '20201';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
    }

    public function test_a_programme_scope_lists_only_that_programmes_students(): void
    {
        $token = $this->customRole('ADMIN_TI', 'prm_students_view', 'STUDY_PROGRAM', self::INFORMATIKA_UNIT);

        $nims = $this->nims($token);

        $this->assertContains('1153000001', $nims, 'the Teknik Informatika student is inside the scope');
        $this->assertNotContains('1153000002', $nims, 'the Sistem Informasi student is outside it');
    }

    public function test_a_faculty_scope_reaches_every_programme_under_it(): void
    {
        $token = $this->customRole('ADMIN_FTI', 'prm_students_view', 'FACULTY', self::FACULTY_UNIT);

        $nims = $this->nims($token);

        $this->assertContains('1153000001', $nims);
        $this->assertContains('1153000002', $nims);
    }

    public function test_a_programme_with_no_rows_answers_an_empty_page_not_every_row(): void
    {
        $token = $this->customRole('ADMIN_TE', 'prm_students_view', 'STUDY_PROGRAM', self::ELEKTRO_UNIT);

        $this->usingToken($token)
            ->getJson('/api/v1/students?limit=100')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_an_assignment_without_a_unit_still_reads_every_row(): void
    {
        $token = $this->customRole('ADMIN_TANPA_UNIT', 'prm_students_view', 'STUDY_PROGRAM', null);

        $nims = $this->nims($token);

        $this->assertContains('1153000001', $nims);
        $this->assertContains('1153000002', $nims);
    }

    public function test_the_course_catalogue_is_narrowed_to_the_programme(): void
    {
        $token = $this->customRole('KATALOG_TI', 'prm_courses_view', 'STUDY_PROGRAM', self::INFORMATIKA_UNIT);

        $codes = array_column(
            $this->usingToken($token)->getJson('/api/v1/courses?limit=100')->json('data'),
            'code',
        );

        $this->assertContains('IF101', $codes);
        $this->assertNotContains('SI101', $codes, 'another programme\'s catalogue is out of reach');
        $this->assertNotContains('TE101', $codes);
    }

    public function test_the_class_list_is_narrowed_to_the_programme(): void
    {
        $this->classFor('cls_uji_if', 'crs_IF101', 'IF101 A');
        $this->classFor('cls_uji_si', 'crs_SI101', 'SI101 A');

        $token = $this->customRole('KELAS_TI', 'prm_classes_view', 'STUDY_PROGRAM', self::INFORMATIKA_UNIT);

        $ids = array_column(
            $this->usingToken($token)->getJson('/api/v1/classes?limit=100')->json('data'),
            'classId',
        );

        $this->assertContains('cls_uji_if', $ids);
        $this->assertNotContains('cls_uji_si', $ids);
    }

    public function test_a_lecturer_at_self_lists_the_students_of_their_own_classes_only(): void
    {
        $lecturer = User::factory()->create();
        $lecturer->roles()->attach('role_lecturer');

        DB::table('lecturers')->insert([
            'lecturer_id' => 'lec_9000000020',
            'lecturer_user_id' => $lecturer->user_id,
            'lecturer_nidn' => '9000000020',
            'lecturer_full_name' => 'Dosen Uji Daftar',
            'lecturer_unit_id' => self::INFORMATIKA_UNIT,
            'lecturer_status' => 'AKTIF',
        ]);

        $this->classFor('cls_uji_daftar', 'crs_IF101', 'IF101 DAFTAR', 'lec_9000000020');

        // The student in their class carries a plan; the other one does not, so SELF reaches
        // one record and the list has to answer the same way the detail does.
        DB::table('krs')->insert([
            'krs_id' => 'krs_uji_daftar',
            'krs_student_id' => 'std_1153000001',
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => 3,
            'krs_max_sks' => 20,
        ]);

        DB::table('krs_items')->insert([
            'krs_item_id' => 'kri_uji_daftar',
            'krs_item_krs_id' => 'krs_uji_daftar',
            'krs_item_class_id' => 'cls_uji_daftar',
            'krs_item_sks' => 3,
        ]);

        $nims = $this->nims($lecturer->createToken('api')->plainTextToken);

        $this->assertSame(['1153000001'], $nims);
    }

    public function test_a_programme_scope_reads_one_record_of_that_programme_only(): void
    {
        $token = $this->customRole('PENGAWAS_TI', 'prm_students_view_record', 'STUDY_PROGRAM', self::INFORMATIKA_UNIT);

        $this->usingToken($token)->getJson('/api/v1/students/std_1153000001')->assertOk();

        $this->usingToken($token)
            ->getJson('/api/v1/students/std_1153000002')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_a_programme_scope_cannot_name_a_plan_of_another_programme(): void
    {
        DB::table('krs')->insert([
            'krs_id' => 'krs_uji_scope',
            'krs_student_id' => 'std_1153000001',
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => 3,
            'krs_max_sks' => 20,
        ]);

        $token = $this->customRole('PEMBACA_KRS_TI', 'prm_krs_view', 'STUDY_PROGRAM', self::INFORMATIKA_UNIT);

        $this->usingToken($token)->getJson('/api/v1/krs?studentId=std_1153000001')->assertOk();

        $this->usingToken($token)
            ->getJson('/api/v1/krs?studentId=std_1153000002')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    /**
     * The seeder is the first place a reader meets the rule: a role whose codes reach a programme
     * is held for one programme, so the demo administrator narrows like one an admin assigned.
     */
    public function test_the_demo_administrator_is_assigned_to_one_programme(): void
    {
        $unit = $this->demoUnit('usr_9000000001');

        $this->assertSame(self::INFORMATIKA_UNIT, $unit);

        $token = User::where('user_identifier', '9000000001')->firstOrFail()->createToken('api')->plainTextToken;

        $this->assertSame(['1153000001'], $this->nims($token));
    }

    public function test_the_demo_baak_is_assigned_to_the_whole_institute(): void
    {
        $this->assertNull($this->demoUnit('usr_9000000002'));

        $token = User::where('user_identifier', '9000000002')->firstOrFail()->createToken('api')->plainTextToken;

        // BAAK holds `courses.view`, not `students.view`, so the catalogue is what it can read:
        // a university scope narrows nothing, and both programmes are in the answer.
        $codes = array_column(
            $this->usingToken($token)->getJson('/api/v1/courses?limit=100')->json('data'),
            'code',
        );

        $this->assertContains('IF101', $codes);
        $this->assertContains('SI101', $codes);
    }

    public function test_the_grade_list_is_narrowed_to_the_programme(): void
    {
        $this->twoProgrammeRows();

        $token = $this->customRole('NILAI_TI', 'prm_grades_view', 'STUDY_PROGRAM', self::INFORMATIKA_UNIT);

        $ids = array_column(
            $this->usingToken($token)->getJson('/api/v1/grades')->json('data'),
            'gradeId',
        );

        $this->assertContains('grd_uji_if', $ids);
        $this->assertNotContains('grd_uji_si', $ids);
    }

    public function test_the_leave_list_is_narrowed_to_the_programme(): void
    {
        $this->twoProgrammeRows();

        $token = $this->customRole('CUTI_TI', 'prm_leaves_view', 'STUDY_PROGRAM', self::INFORMATIKA_UNIT);

        $ids = array_column(
            $this->usingToken($token)->getJson('/api/v1/leaves?limit=100')->json('data'),
            'leaveId',
        );

        $this->assertContains('lve_uji_if', $ids);
        $this->assertNotContains('lve_uji_si', $ids);
    }

    public function test_the_supporting_activity_list_is_narrowed_to_the_programme(): void
    {
        $this->twoProgrammeRows();

        $token = $this->customRole('SKPI_TI', 'prm_supporting_activities_view', 'STUDY_PROGRAM', self::INFORMATIKA_UNIT);

        $ids = array_column(
            $this->usingToken($token)->getJson('/api/v1/supporting-activities?limit=100')->json('data'),
            'supportingId',
        );

        $this->assertContains('sup_uji_if', $ids);
        $this->assertNotContains('sup_uji_si', $ids);
    }

    public function test_the_schedule_list_is_narrowed_to_the_programme(): void
    {
        $this->twoProgrammeRows();

        $token = $this->customRole('JADWAL_TI', 'prm_schedules_view', 'STUDY_PROGRAM', self::INFORMATIKA_UNIT);

        $ids = array_column(
            $this->usingToken($token)->getJson('/api/v1/schedules')->json('data'),
            'scheduleId',
        );

        $this->assertContains('sch_uji_if', $ids);
        $this->assertNotContains('sch_uji_si', $ids);
    }

    /**
     * One row of every list that can be narrowed by programme, for two programmes: a grade, a
     * leave request, a supporting activity, and a meeting of the running period.
     */
    private function twoProgrammeRows(): void
    {
        $this->classFor('cls_uji_if_list', 'crs_IF101', 'IF101 LIST');
        $this->classFor('cls_uji_si_list', 'crs_SI101', 'SI101 LIST');

        DB::table('grades')->insert([
            [
                'grade_id' => 'grd_uji_if',
                'grade_student_id' => 'std_1153000001',
                'grade_class_id' => 'cls_uji_if_list',
                'grade_course_id' => 'crs_IF101',
                'grade_academic_period_id' => 'prd_20261',
                'grade_attempt_number' => 1,
                'grade_publish_status' => 'PUBLISHED',
                'grade_updated_at' => now(),
            ],
            [
                'grade_id' => 'grd_uji_si',
                'grade_student_id' => 'std_1153000002',
                'grade_class_id' => 'cls_uji_si_list',
                'grade_course_id' => 'crs_SI101',
                'grade_academic_period_id' => 'prd_20261',
                'grade_attempt_number' => 1,
                'grade_publish_status' => 'PUBLISHED',
                'grade_updated_at' => now(),
            ],
        ]);

        DB::table('leave_requests')->insert([
            [
                'leave_request_id' => 'lve_uji_if',
                'leave_request_student_id' => 'std_1153000001',
                'leave_request_academic_period_id' => 'prd_20261',
                'leave_request_start_semester' => 3,
                'leave_request_reason' => 'Alasan uji cakupan.',
                'leave_request_status' => 'DIAJUKAN',
            ],
            [
                'leave_request_id' => 'lve_uji_si',
                'leave_request_student_id' => 'std_1153000002',
                'leave_request_academic_period_id' => 'prd_20261',
                'leave_request_start_semester' => 3,
                'leave_request_reason' => 'Alasan uji cakupan.',
                'leave_request_status' => 'DIAJUKAN',
            ],
        ]);

        DB::table('supporting_activities')->insert([
            [
                'supporting_activity_id' => 'sup_uji_if',
                'supporting_activity_student_id' => 'std_1153000001',
                'supporting_activity_unit_id' => self::INFORMATIKA_UNIT,
                'supporting_activity_academic_period_id' => 'prd_20261',
                'supporting_activity_type_id' => 'A01',
                'supporting_activity_department_id' => 'Departemen Uji',
                'supporting_activity_department_en' => 'Test Department',
                'supporting_activity_start_date' => '2026-08-01',
                'supporting_activity_end_date' => '2026-08-31',
                'supporting_activity_decree_number' => 'SK/UJI/IF',
                'supporting_activity_decree_date' => '2026-08-01',
            ],
            [
                'supporting_activity_id' => 'sup_uji_si',
                'supporting_activity_student_id' => 'std_1153000002',
                'supporting_activity_unit_id' => '57201',
                'supporting_activity_academic_period_id' => 'prd_20261',
                'supporting_activity_type_id' => 'A01',
                'supporting_activity_department_id' => 'Departemen Uji',
                'supporting_activity_department_en' => 'Test Department',
                'supporting_activity_start_date' => '2026-08-01',
                'supporting_activity_end_date' => '2026-08-31',
                'supporting_activity_decree_number' => 'SK/UJI/SI',
                'supporting_activity_decree_date' => '2026-08-01',
            ],
        ]);

        DB::table('schedules')->insert([
            [
                'schedule_id' => 'sch_uji_if',
                'schedule_class_id' => 'cls_uji_if_list',
                'schedule_meeting_number' => 1,
                'schedule_date' => '2026-09-07',
                'schedule_start' => '07:00',
                'schedule_end' => '08:40',
                'schedule_type' => 'KULIAH',
                'schedule_topic' => 'Kontrak kuliah',
                'schedule_room' => 'R.901',
            ],
            [
                'schedule_id' => 'sch_uji_si',
                'schedule_class_id' => 'cls_uji_si_list',
                'schedule_meeting_number' => 1,
                'schedule_date' => '2026-09-08',
                'schedule_start' => '07:00',
                'schedule_end' => '08:40',
                'schedule_type' => 'KULIAH',
                'schedule_topic' => 'Kontrak kuliah',
                'schedule_room' => 'R.902',
            ],
        ]);
    }

    /**
     * The seeder runs against environments that already hold the accounts. The shape staging had
     * after #207 is the worst one: the old assignment, unit-less and with a generated id, sitting
     * beside the seeded one. It does not collide — the unit is part of the key — and a unit-less
     * programme row is the legacy case that reaches every row, so the account read the whole
     * institute while looking narrowed.
     */
    public function test_re_seeding_replaces_every_row_of_the_same_role(): void
    {
        DB::table('role_user')->insert([
            'role_user_id' => 'ru_lama_9000000001',
            'role_user_user_id' => 'usr_9000000001',
            'role_user_role_id' => 'role_admin_prodi',
            'role_user_unit_id' => null,
            'role_user_created_at' => now(),
        ]);

        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();

        $rows = DB::table('role_user')->where('role_user_user_id', 'usr_9000000001')->get();

        $this->assertCount(1, $rows);
        $this->assertSame(self::INFORMATIKA_UNIT, $rows[0]->role_user_unit_id);
    }

    /**
     * The unit a demo account holds its single role for, or null when it holds none.
     *
     * Only the accounts with one role are asked here; the demo lecturer holds two, and this
     * helper would not say which row it answered.
     */
    private function demoUnit(string $userId): ?string
    {
        $unit = DB::table('role_user')
            ->where('role_user_user_id', $userId)
            ->value('role_user_unit_id');

        return $unit === null ? null : (string) $unit;
    }

    /**
     * @return list<string>
     */
    private function nims(string $token): array
    {
        return array_column(
            $this->usingToken($token)->getJson('/api/v1/students?limit=100')->json('data'),
            'nim',
        );
    }

    private function classFor(string $classId, string $courseId, string $name, string $lecturerId = 'lec_0415088501'): void
    {
        DB::table('classes')->insert([
            'class_id' => $classId,
            'class_course_id' => $courseId,
            'class_academic_period_id' => 'prd_20261',
            'class_name' => $name,
            'class_lecturer_id' => $lecturerId,
            'class_day' => 'SENIN',
            'class_start_time' => '07:00',
            'class_end_time' => '08:40',
            'class_room' => 'R.901',
            'class_system' => 'REGULER',
        ]);
    }

    /**
     * A role that did not exist before, holding one code at one scope, for one unit, and a
     * token for it. A null unit is a legacy assignment: the write path no longer creates one.
     */
    private function customRole(string $name, string $permissionId, string $scope, ?string $unitId): string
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

        DB::table('role_permission')->insert([
            'role_permission_id' => 'rpm_'.$roleId.'_'.substr($permissionId, 4),
            'role_permission_role_id' => $roleId,
            'role_permission_permission_id' => $permissionId,
            'role_permission_data_scope' => $scope,
            'role_permission_created_at' => now(),
        ]);

        $user = User::factory()->create();

        DB::table('role_user')->insert([
            'role_user_user_id' => $user->user_id,
            'role_user_role_id' => $roleId,
            'role_user_unit_id' => $unitId,
            'role_user_created_at' => now(),
        ]);

        return $user->createToken('api')->plainTextToken;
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
