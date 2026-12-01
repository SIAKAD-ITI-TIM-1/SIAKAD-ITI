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
 * M02 lecturer records — writing.
 *
 * Creating a lecturer also creates the account behind it, so these tests check both
 * sides: the record the contract shows, and whether the person can sign in. Only the
 * academic admin writes.
 */
class M02LecturerWriteTest extends TestCase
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

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function body(array $override = []): array
    {
        return $override + [
            'nidn' => '0415088599',
            'fullName' => 'Dosen Baru',
            'unitId' => '55201',
            'status' => 'AKTIF',
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function create(string $token, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/lecturers', $body);
    }

    public function test_an_admin_creates_a_lecturer_who_can_then_sign_in(): void
    {
        $this->create($this->tokenFor('role_admin_academic'), $this->body(['password' => 'rahasia-123']))
            ->assertStatus(201)
            ->assertJsonPath('message', 'Lecturer created successfully')
            ->assertJsonPath('data.nidn', '0415088599')
            ->assertJsonPath('data.unitName', 'Teknik Informatika')
            ->assertJsonPath('data.status', 'AKTIF');

        $account = DB::table('users')->where('user_identifier', '0415088599')->first();
        $this->assertSame('ACTIVE', $account->user_status);
        $this->assertSame(
            'role_lecturer',
            DB::table('role_user')->where('role_user_user_id', $account->user_id)->value('role_user_role_id'),
        );

        $this->postJson('/api/v1/auth/login', [
            'username' => '0415088599',
            'password' => 'rahasia-123',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.roles', ['LECTURER']);
    }

    public function test_without_a_password_the_account_is_inactive(): void
    {
        $this->create($this->tokenFor('role_admin_academic'), $this->body())->assertStatus(201);

        $this->assertSame(
            'INACTIVE',
            DB::table('users')->where('user_identifier', '0415088599')->value('user_status'),
        );
    }

    public function test_a_duplicate_nidn_is_a_conflict(): void
    {
        $token = $this->tokenFor('role_admin_academic');

        $this->create($token, $this->body(['password' => 'rahasia-123']))->assertStatus(201);

        $this->create($token, $this->body(['password' => 'rahasia-123']))
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'DUPLICATE_RESOURCE')
            ->assertJsonPath('message', 'NIDN sudah dipakai');

        // The demo lecturer already holds this NIDN.
        $this->create($token, $this->body(['nidn' => '0415088501']))
            ->assertStatus(409);
    }

    public function test_an_unknown_unit_is_a_validation_error(): void
    {
        $this->create($this->tokenFor('role_admin_academic'), $this->body(['unitId' => '00000']))
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'unitId');
    }

    public function test_a_lecturer_cannot_create_another_lecturer(): void
    {
        $this->create($this->tokenFor('role_lecturer'), $this->body())
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_admin_updates_the_record_and_the_account(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->putJson('/api/v1/lecturers/lec_0415088501', [
                'nidn' => '0415088501',
                'fullName' => 'Ahmad Fauzi, M.Kom.',
                'unitId' => '57201',
                'status' => 'non_aktif',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Lecturer updated successfully')
            ->assertJsonPath('data.fullName', 'Ahmad Fauzi, M.Kom.')
            ->assertJsonPath('data.unitName', 'Sistem Informasi')
            ->assertJsonPath('data.status', 'NON_AKTIF');

        $this->assertSame(
            'Ahmad Fauzi, M.Kom.',
            DB::table('users')->where('user_identifier', '0415088501')->value('user_full_name'),
        );
    }

    public function test_updating_an_unknown_lecturer_is_not_found(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->putJson('/api/v1/lecturers/lec_tidak_ada', $this->body())
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_an_admin_deletes_the_record_and_the_account(): void
    {
        $token = $this->tokenFor('role_admin_academic');

        $lecturerId = $this->create($token, $this->body(['password' => 'rahasia-123']))
            ->assertStatus(201)
            ->json('data.lecturerId');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson("/api/v1/lecturers/{$lecturerId}")
            ->assertNoContent();

        $this->assertSame(0, DB::table('lecturers')->where('lecturer_id', $lecturerId)->count());
        $this->assertSame(0, DB::table('users')->where('user_identifier', '0415088599')->count());
    }

    public function test_a_lecturer_who_teaches_a_class_cannot_be_deleted(): void
    {
        DB::table('classes')->insert([
            'class_id' => 'cls_satu',
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF101 A',
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'Ruang 301',
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->deleteJson('/api/v1/lecturers/lec_0415088501')
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'STATE_CONFLICT')
            ->assertJsonPath('message', 'Dosen masih mengampu kelas, hapus kelasnya dulu');
    }

    public function test_a_guest_writes_nothing(): void
    {
        $this->postJson('/api/v1/lecturers', $this->body())->assertStatus(401);
    }
}
