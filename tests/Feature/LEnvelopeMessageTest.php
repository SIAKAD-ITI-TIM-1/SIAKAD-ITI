<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * One message vocabulary across the API.
 *
 * Success messages are English and follow the contract wording: "Data retrieved
 * successfully" for one object (4.1), "List retrieved successfully" for a list
 * (4.2), and the sentence an endpoint example gives. Error messages stay
 * Indonesian with a type from 4.4, and the 401 for a bad sign-in names the field
 * the contract example names.
 */
class LEnvelopeMessageTest extends TestCase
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

    private function fetch(string $uri, string $token): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson($uri);
    }

    public function test_every_list_endpoint_answers_with_the_contract_list_message(): void
    {
        $student = $this->tokenFor('role_student');

        foreach ([
            '/api/v1/study-programs',
            '/api/v1/curricula',
            '/api/v1/courses',
            '/api/v1/classes',
            '/api/v1/academic-periods',
        ] as $uri) {
            $this->fetch($uri, $student)
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('code', 200)
                ->assertJsonPath('message', 'List retrieved successfully');
        }
    }

    public function test_a_written_record_answers_with_the_noun_it_touched(): void
    {
        $admin = $this->tokenFor('role_admin_academic');

        $this->withHeader('Authorization', "Bearer {$admin}")
            ->postJson('/api/v1/courses', [
                'code' => 'IF999',
                'name' => 'Kapita Selekta',
                'credits' => 2,
                'semester' => 4,
                'type' => 'PILIHAN',
                'curriculumId' => 'cur_ti_2025',
            ])
            ->assertStatus(201)
            ->assertJsonPath('message', 'Course created successfully');

        $this->withHeader('Authorization', "Bearer {$admin}")
            ->putJson('/api/v1/courses/crs_IF101', [
                'code' => 'IF101',
                'name' => 'Algoritma dan Pemrograman',
                'credits' => 3,
                'semester' => 1,
                'type' => 'WAJIB',
                'curriculumId' => 'cur_ti_2025',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Course updated successfully');

        $this->withHeader('Authorization', "Bearer {$admin}")
            ->postJson('/api/v1/classes', [
                'courseId' => 'crs_IF101',
                'name' => 'IF101 A',
                'lecturerId' => 'lec_0415088501',
                'academicPeriodId' => 'prd_20261',
                'day' => 'SENIN',
                'startTime' => '08:00',
                'endTime' => '10:30',
                'room' => 'Ruang 301',
            ])
            ->assertStatus(201)
            ->assertJsonPath('message', 'Class created successfully');
    }

    public function test_a_single_object_answers_with_the_data_message(): void
    {
        $student = $this->tokenFor('role_student');

        $this->fetch('/api/v1/auth/me', $student)
            ->assertOk()
            ->assertJsonPath('message', 'Data retrieved successfully');
    }

    public function test_the_active_period_and_the_audit_trail_keep_their_own_wording(): void
    {
        $admin = $this->tokenFor('role_admin_academic');

        $this->fetch('/api/v1/academic-periods/active', $admin)
            ->assertOk()
            ->assertJsonPath('message', 'Active academic period retrieved');

        // The contract example for this endpoint says "OK", so it stays "OK".
        $this->fetch('/api/v1/audit-logs', $admin)
            ->assertOk()
            ->assertJsonPath('message', 'OK');
    }

    public function test_a_failed_sign_in_answers_in_indonesian_and_names_the_password_field(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'username' => '1153000001',
            'password' => 'not-the-password',
        ])
            ->assertStatus(401)
            ->assertJsonPath('message', 'NIM/NIDN atau kata sandi salah')
            ->assertJsonPath('error.type', 'AUTHENTICATION_FAILED')
            ->assertJsonPath('error.details.0.field', 'password')
            ->assertJsonPath('error.details.0.message', 'Kombinasi NIM/NIDN dan kata sandi tidak valid.');
    }

    public function test_a_role_without_the_permission_is_refused_in_indonesian(): void
    {
        $student = $this->tokenFor('role_student');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->postJson('/api/v1/classes', [])
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS')
            ->assertJsonPath('message', 'Role tidak berhak atas data atau aksi ini');
    }

    public function test_a_missing_record_answers_not_found(): void
    {
        // One identity per test method: the guards keep the user they resolved first,
        // so a second token in the same method is still read as the first account.
        $admin = $this->tokenFor('role_admin_academic');

        $this->withHeader('Authorization', "Bearer {$admin}")
            ->deleteJson('/api/v1/classes/cls_tidak_ada')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND')
            ->assertJsonPath('message', 'Data yang diminta tidak ada');
    }

    public function test_a_guest_calling_the_api_is_unauthorized(): void
    {
        $this->getJson('/api/v1/classes')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN')
            ->assertJsonPath('message', 'Token tidak ada, kedaluwarsa, atau sudah dicabut');
    }
}
