<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * M02 lecturer records — reading.
 *
 * Every contract role may read, because a plan, a class, and a letter all print the
 * name of a lecturer. The status filter is written as "aktif atau non_aktif" in the
 * contract table while the database stores AKTIF and NON_AKTIF, so both spellings are
 * asserted here.
 */
class M02LecturerReadTest extends TestCase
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

    private function fetch(string $uri, string $token): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")->getJson($uri);
    }

    public function test_a_student_reads_the_list_in_the_contract_shape(): void
    {
        $this->fetch('/api/v1/lecturers', $this->tokenFor('role_student'))
            ->assertOk()
            ->assertJsonPath('message', 'List retrieved successfully')
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.nidn', '0415088501')
            ->assertJsonPath('data.0.fullName', 'Ahmad Fauzi')
            ->assertJsonPath('data.0.unitId', '55201')
            ->assertJsonPath('data.0.unitName', 'Teknik Informatika')
            ->assertJsonPath('data.0.status', 'AKTIF')
            ->assertJsonPath('data.0.userId', 'usr_0415088501');
    }

    public function test_the_list_filters_and_searches(): void
    {
        $token = $this->tokenFor('role_student');

        $this->fetch('/api/v1/lecturers?unitId=55201', $token)
            ->assertJsonPath('meta.totalItems', 1);

        $this->fetch('/api/v1/lecturers?unitId=57201', $token)
            ->assertJsonPath('meta.totalItems', 0);

        // The contract table writes the status as "aktif atau non_aktif".
        $this->fetch('/api/v1/lecturers?status=aktif', $token)
            ->assertJsonPath('meta.totalItems', 1);

        $this->fetch('/api/v1/lecturers?status=non_aktif', $token)
            ->assertJsonPath('meta.totalItems', 0);

        $this->fetch('/api/v1/lecturers?search=fauzi', $token)
            ->assertJsonPath('meta.totalItems', 1);

        $this->fetch('/api/v1/lecturers?status=mungkin', $token)
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'status');
    }

    public function test_two_values_in_one_filter_return_the_union(): void
    {
        $token = $this->tokenFor('role_student');

        $this->fetch('/api/v1/lecturers?unitId=55201,57201', $token)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1);

        // The list mixes the two spellings the campus tables use.
        $this->fetch('/api/v1/lecturers?status=aktif,non_aktif', $token)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1);

        $this->fetch('/api/v1/lecturers?status=non_aktif', $token)
            ->assertJsonPath('meta.totalItems', 0);
    }

    public function test_a_value_outside_the_set_inside_a_list_names_the_field(): void
    {
        $this->fetch('/api/v1/lecturers?status=AKTIF,mungkin', $this->tokenFor('role_student'))
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'status');
    }

    public function test_one_record_is_read_by_its_id(): void
    {
        $token = $this->tokenFor('role_student');

        $this->fetch('/api/v1/lecturers/lec_0415088501', $token)
            ->assertOk()
            ->assertJsonPath('message', 'Data retrieved successfully')
            ->assertJsonPath('data.lecturerId', 'lec_0415088501');

        $this->fetch('/api/v1/lecturers/lec_tidak_ada', $token)
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_every_staff_role_may_read(): void
    {
        foreach (['role_lecturer', 'role_academic_advisor', 'role_kaprodi', 'role_baak', 'role_mbkm_advisor'] as $role) {
            $this->fetch('/api/v1/lecturers', $this->tokenFor($role))
                ->assertOk()
                ->assertJsonPath('meta.totalItems', 1);
        }
    }

    public function test_a_guest_reads_nothing(): void
    {
        $this->getJson('/api/v1/lecturers')->assertStatus(401);
    }
}
