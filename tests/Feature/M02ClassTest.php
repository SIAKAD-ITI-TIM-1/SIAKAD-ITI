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
 * Classes: a course offered in an academic period, taught by one lecturer.
 * Only ADMIN_PRODI may create or delete; every contract role may read.
 */
class M02ClassTest extends TestCase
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

    private function tokenFor(string ...$roles): string
    {
        $user = User::factory()->create();

        foreach ($roles as $role) {
            $user->roles()->attach($role);
        }

        return $user->createToken('api')->plainTextToken;
    }

    private function admin(): string
    {
        return $this->tokenFor('role_admin_prodi');
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function body(array $override = []): array
    {
        return $override + [
            'courseId' => 'crs_IF101',
            'name' => 'IF101 A',
            'lecturerId' => 'lec_0415088501',
            'academicPeriodId' => 'prd_20261',
            'day' => 'SENIN',
            'startTime' => '08:00',
            'endTime' => '10:30',
            'room' => 'Ruang 301',
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function submit(string $token, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/classes', $body);
    }

    public function test_an_admin_opens_a_class_and_sees_the_joined_details(): void
    {
        $this->submit($this->admin(), $this->body())
            ->assertStatus(201)
            ->assertJsonPath('data.courseId', 'crs_IF101')
            ->assertJsonPath('data.courseCode', 'IF101')
            ->assertJsonPath('data.courseName', 'Algoritma dan Pemrograman')
            ->assertJsonPath('data.lecturerId', 'lec_0415088501')
            ->assertJsonPath('data.lecturerName', 'Ahmad Fauzi')
            ->assertJsonPath('data.academicPeriodId', 'prd_20261')
            ->assertJsonPath('data.day', 'SENIN')
            ->assertJsonPath('data.room', 'Ruang 301')
            ->assertJsonPath('data.credits', 3);

        $this->assertSame(1, DB::table('classes')->count());
    }

    public function test_the_same_class_name_in_one_period_is_a_conflict(): void
    {
        $token = $this->admin();

        $this->submit($token, $this->body())->assertStatus(201);

        $this->submit($token, $this->body())
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'DUPLICATE_RESOURCE');

        $this->assertSame(1, DB::table('classes')->count());
    }

    public function test_an_unknown_day_is_a_validation_error(): void
    {
        $this->submit($this->admin(), $this->body(['day' => 'MINGGU']))
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'day');
    }

    public function test_the_end_time_must_follow_the_start_time(): void
    {
        $this->submit($this->admin(), $this->body(['startTime' => '10:30', 'endTime' => '08:00']))
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'endTime');
    }

    public function test_an_unknown_lecturer_is_a_validation_error(): void
    {
        $this->submit($this->admin(), $this->body(['lecturerId' => 'lec_tidak_ada']))
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'lecturerId');
    }

    public function test_a_reading_role_cannot_open_a_class(): void
    {
        $this->submit($this->tokenFor('role_student'), $this->body())
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->getJson('/api/v1/classes')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_a_student_reads_the_class_list_and_can_filter_it(): void
    {
        $this->submit($this->admin(), $this->body());
        $this->submit($this->admin(), $this->body([
            'courseId' => 'crs_SI101',
            'name' => 'SI101 A',
            'day' => 'RABU',
        ]));

        $student = $this->tokenFor('role_student');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2)
            ->assertJsonCount(2, 'data');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?courseId=crs_SI101')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.name', 'SI101 A');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?academicPeriodId=prd_20252')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 0);
    }

    public function test_the_list_filters_by_total_credits(): void
    {
        $admin = $this->admin();

        // IF101 carries 3 credits, IF201 carries 4, so the filter has something to separate.
        $this->submit($admin, $this->body());
        $this->submit($admin, $this->body([
            'courseId' => 'crs_IF201',
            'name' => 'IF201 A',
            'day' => 'RABU',
        ]));

        $student = $this->tokenFor('role_student');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?totalCredits=4')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.courseCode', 'IF201');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?totalCredits=3,4')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);
    }

    public function test_the_list_accepts_comma_separated_values(): void
    {
        $admin = $this->admin();

        $this->submit($admin, $this->body());
        $this->submit($admin, $this->body([
            'courseId' => 'crs_IF201',
            'name' => 'IF201 A',
            'day' => 'RABU',
        ]));
        $this->submit($admin, $this->body([
            'courseId' => 'crs_SI101',
            'name' => 'SI101 A',
            'day' => 'KAMIS',
        ]));

        $student = $this->tokenFor('role_student');

        // IF101 and SI101 sit in semester 1, IF201 in semester 2.
        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?semester=1')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?semester=1,2')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 3);

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?courseId=crs_IF101,crs_IF201')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?academicPeriodId=prd_20261,prd_20252')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 3);
    }

    public function test_a_filter_value_outside_the_range_is_rejected(): void
    {
        $student = $this->tokenFor('role_student');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?semester=15')
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'semester');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?semester=1,sembilan')
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'semester');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?totalCredits=7')
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'totalCredits');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?semester=')
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'semester');
    }

    public function test_the_list_without_a_period_shows_the_active_period_only(): void
    {
        $admin = $this->admin();

        $this->submit($admin, $this->body());

        // A class from the closed period must not appear in the running-period list.
        $this->submit($admin, $this->body([
            'courseId' => 'crs_SI101',
            'name' => 'SI101 A',
            'academicPeriodId' => 'prd_20252',
            'day' => 'RABU',
        ]));

        $student = $this->tokenFor('role_student');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.academicPeriodId', 'prd_20261');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/classes?academicPeriodId=prd_20252')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.academicPeriodId', 'prd_20252');
    }

    public function test_an_admin_deletes_a_class(): void
    {
        $this->submit($this->admin(), $this->body());
        $classId = DB::table('classes')->value('class_id');

        $this->withHeader('Authorization', 'Bearer '.$this->admin())
            ->deleteJson("/api/v1/classes/{$classId}")
            ->assertNoContent();

        $this->assertSame(0, DB::table('classes')->count());

        $this->withHeader('Authorization', 'Bearer '.$this->admin())
            ->deleteJson("/api/v1/classes/{$classId}")
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_class_opened_for_employee_students_is_filtered_by_its_system(): void
    {
        // CR-2026-08.4: the column exists, so the contract's classSystem filter has
        // something to read. Without this the parameter was declared and ignored.
        $admin = $this->admin();

        $this->submit($admin, $this->body(['name' => 'IF101 K', 'classSystem' => 'KARYAWAN']))
            ->assertStatus(201)
            ->assertJsonPath('data.classSystem', 'KARYAWAN');

        $this->submit($admin, $this->body(['name' => 'IF101 A']))
            ->assertStatus(201)
            ->assertJsonPath('data.classSystem', 'REGULER');

        $this->withHeader('Authorization', 'Bearer '.$admin)
            ->getJson('/api/v1/classes?classSystem=KARYAWAN')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.name', 'IF101 K');

        $this->withHeader('Authorization', 'Bearer '.$admin)
            ->getJson('/api/v1/classes?classSystem=REGULER,KARYAWAN')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);

        $this->withHeader('Authorization', 'Bearer '.$admin)
            ->getJson('/api/v1/classes?classSystem=MBKM')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 0);
    }

    public function test_a_system_outside_the_enum_is_a_validation_error(): void
    {
        $this->submit($this->admin(), $this->body(['classSystem' => 'SORE']))
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'classSystem');

        $this->withHeader('Authorization', 'Bearer '.$this->admin())
            ->getJson('/api/v1/classes?classSystem=SORE')
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'classSystem');
    }

    public function test_a_class_records_the_parity_half_it_belongs_to(): void
    {
        // CR-2026-12, issue #176. BR-030 reads this column to decide whether a student may
        // take the class in their first four semesters, so the value has to reach the table
        // and come back out of the endpoint.
        $admin = $this->admin();

        $this->submit($admin, $this->body(['classParallelCode' => 'A']))
            ->assertStatus(201)
            ->assertJsonPath('data.classParallelCode', 'A');

        $this->submit($admin, $this->body(['name' => 'IF101 B']))
            ->assertStatus(201)
            ->assertJsonPath('data.classParallelCode', null);

        $this->withHeader('Authorization', 'Bearer '.$admin)
            ->getJson('/api/v1/classes')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2)
            ->assertJsonPath('data.0.classParallelCode', 'A')
            ->assertJsonPath('data.1.classParallelCode', null);
    }

    public function test_a_parallel_code_outside_the_enum_is_a_validation_error(): void
    {
        $this->submit($this->admin(), $this->body(['classParallelCode' => 'C']))
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'classParallelCode');
    }
}
