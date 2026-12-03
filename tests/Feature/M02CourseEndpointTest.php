<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * GET /courses. Every contract role may read the catalogue; a guest or a token
 * without a role may not. The filters and the pagination are the ones the
 * contract declares on the operation.
 */
class M02CourseEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const CONTRACT_ROLES = [
        'role_student',
        'role_lecturer',
        'role_academic_advisor',
        'role_mbkm_advisor',
        'role_admin_academic',
        'role_kaprodi',
        'role_baak',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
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
     * @param  array<string, mixed>  $query
     */
    private function fetch(string $token, array $query = []): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/courses'.($query === [] ? '' : '?'.http_build_query($query)));
    }

    public function test_every_contract_role_may_read_the_catalogue(): void
    {
        foreach (self::CONTRACT_ROLES as $role) {
            $this->fetch($this->tokenFor($role))
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('code', 200)
                ->assertJsonPath('meta.totalItems', 18)
                ->assertJsonStructure([
                    'data' => [['courseId', 'code', 'name', 'credits', 'semester', 'type', 'curriculumId', 'studyProgramId']],
                ]);
        }
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->getJson('/api/v1/courses')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_a_token_without_a_role_is_forbidden(): void
    {
        $this->fetch($this->tokenFor())
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_a_course_carries_the_fields_the_contract_names(): void
    {
        $response = $this->fetch($this->tokenFor('role_student'), ['search' => 'IF101'])->assertOk();

        $response->assertJsonPath('data.0.courseId', 'crs_IF101')
            ->assertJsonPath('data.0.code', 'IF101')
            ->assertJsonPath('data.0.name', 'Algoritma dan Pemrograman')
            ->assertJsonPath('data.0.credits', 3)
            ->assertJsonPath('data.0.semester', 1)
            ->assertJsonPath('data.0.type', 'WAJIB')
            ->assertJsonPath('data.0.curriculumId', 'cur_ti_2025')
            ->assertJsonPath('data.0.studyProgramId', 'sp_teknik_informatika')
            ->assertJsonPath('data.0.replacesCourseId', null);
    }

    public function test_the_page_and_the_limit_narrow_the_list(): void
    {
        $token = $this->tokenFor('role_admin_academic');

        $this->fetch($token, ['limit' => 5, 'page' => 4])
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.page', 4)
            ->assertJsonPath('meta.limit', 5)
            ->assertJsonPath('meta.totalItems', 18)
            ->assertJsonPath('meta.totalPages', 4);
    }

    public function test_a_limit_above_one_hundred_is_a_validation_error(): void
    {
        $this->fetch($this->tokenFor('role_admin_academic'), ['limit' => 101])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'limit');
    }

    public function test_a_semester_above_fourteen_is_a_validation_error(): void
    {
        $this->fetch($this->tokenFor('role_admin_academic'), ['semester' => 15])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'semester');
    }

    public function test_semester_fourteen_is_accepted_with_an_empty_page(): void
    {
        $this->fetch($this->tokenFor('role_baak'), ['semester' => 14])
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 0);
    }

    public function test_two_semesters_in_one_request_return_the_union(): void
    {
        // The seeder places two courses per curriculum in semester 1 and one in
        // semester 3, so the union of 1 and 3 is 3 per curriculum: 9 rows.
        $this->fetch($this->tokenFor('role_admin_academic'), ['semester' => '1,3'])
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 9);
    }

    public function test_two_curricula_in_one_request_return_the_union(): void
    {
        $this->fetch($this->tokenFor('role_baak'), ['curriculumId' => 'cur_ti_2025,cur_si_2025'])
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 12);
    }

    public function test_two_study_programmes_in_one_request_return_the_union(): void
    {
        $this->fetch($this->tokenFor('role_kaprodi'), ['studyProgramId' => 'sp_teknik_informatika,sp_sistem_informasi'])
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 12);
    }

    public function test_a_semester_outside_the_range_inside_a_list_names_the_field(): void
    {
        $this->fetch($this->tokenFor('role_admin_academic'), ['semester' => '1,15'])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'semester');
    }

    public function test_a_list_without_any_value_is_a_validation_error(): void
    {
        $this->fetch($this->tokenFor('role_admin_academic'), ['semester' => ','])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'semester');
    }

    public function test_the_list_can_be_filtered_by_curriculum_programme_and_semester(): void
    {
        $token = $this->tokenFor('role_kaprodi');

        $this->fetch($token, ['curriculumId' => 'cur_ti_2025'])
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 6);

        $this->fetch($token, ['studyProgramId' => 'sp_sistem_informasi'])
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 6);

        $this->fetch($token, ['semester' => 4])
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 6);
    }

    public function test_search_matches_the_code_and_the_name(): void
    {
        $token = $this->tokenFor('role_baak');

        $this->fetch($token, ['search' => 'basis data'])
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);

        $this->fetch($token, ['search' => 'IF1'])
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);

        $this->fetch($token, ['search' => 'tidak-ada-yang-cocok'])
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 0)
            ->assertJsonCount(0, 'data');
    }
}
