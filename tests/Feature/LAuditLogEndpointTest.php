<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuditService;
use App\Support\AuditAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * GET /audit-logs (contract 6.16, CR-2026-07).
 *
 * Three things are worth testing beyond "it answers 200": who may read, that filters
 * really narrow the list, and that nothing secret comes back out.
 *
 * Ordering note: `audit_log_created_at` has second precision, so rows written in the
 * same second keep an arbitrary order (the id breaks the tie). The test therefore
 * checks that time never increases down the list instead of checking a fixed sequence.
 */
class LAuditLogEndpointTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $admin;

    private string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = $this->user('1153000001', 'role_student');
        $this->admin = $this->user('1153000002', 'role_admin_academic');
        $this->adminToken = $this->admin->createToken('api')->plainTextToken;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function user(string $identifier, string $role, array $attributes = []): User
    {
        $user = User::factory()->create(['user_identifier' => $identifier] + $attributes);
        $user->roles()->attach($role);

        return $user;
    }

    private function index(string $query = ''): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$this->adminToken}")
            ->getJson('/api/v1/audit-logs'.$query);
    }

    private function seedRows(): void
    {
        $audit = $this->app->make(AuditService::class);

        $audit->loginFailed('1153000001', '103.28.14.7');
        $audit->loginSucceeded($this->student, '103.28.14.7');
        $audit->passwordChanged($this->student, '103.28.14.7');
    }

    public function test_an_admin_reads_the_trail_with_pagination_meta(): void
    {
        $this->seedRows();

        $response = $this->index()->assertOk();

        $response->assertJsonPath('success', true)
            ->assertJsonPath('code', 200)
            ->assertJsonPath('meta.totalItems', 3)
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.limit', 20)
            ->assertJsonPath('meta.totalPages', 1)
            ->assertJsonStructure(['data' => [[
                'auditLogId', 'action', 'entity', 'entityId', 'actor', 'changes',
                'ipAddress', 'createdAt',
            ]]]);

        $actions = array_column($response->json('data'), 'action');
        sort($actions);
        $expected = [
            AuditAction::LOGIN_FAILED,
            AuditAction::LOGIN_SUCCEEDED,
            AuditAction::PASSWORD_CHANGED,
        ];
        sort($expected);
        $this->assertSame($expected, $actions);

        // Newest first: time must never go up as we walk the list.
        $times = array_map(fn (string $iso) => strtotime($iso), array_column($response->json('data'), 'createdAt'));
        $sorted = $times;
        rsort($sorted);
        $this->assertSame($sorted, $times);
    }

    public function test_a_student_and_a_lecturer_are_refused(): void
    {
        $this->seedRows();

        $lecturer = $this->user('1153000003', 'role_lecturer');
        $studentToken = $this->student->createToken('api')->plainTextToken;
        $lecturerToken = $lecturer->createToken('api')->plainTextToken;

        foreach ([$studentToken, $lecturerToken] as $token) {
            $this->withHeader('Authorization', "Bearer {$token}")
                ->getJson('/api/v1/audit-logs')
                ->assertStatus(403)
                ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
        }
    }

    public function test_a_request_without_a_token_is_unauthorized(): void
    {
        $this->getJson('/api/v1/audit-logs')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_the_list_can_be_filtered_by_action_and_by_actor(): void
    {
        $this->seedRows();

        $failed = $this->index('?action=auth.login_failed')->assertOk();
        $failed->assertJsonPath('meta.totalItems', 1);
        $this->assertSame(AuditAction::LOGIN_FAILED, $failed->json('data.0.action'));
        $this->assertNull($failed->json('data.0.actor'));

        $byActor = $this->index('?actorId='.$this->student->user_id)->assertOk();
        $byActor->assertJsonPath('meta.totalItems', 2);

        $byEntity = $this->index('?entity=auth')->assertOk();
        $byEntity->assertJsonPath('meta.totalItems', 3);
        $this->assertContains(
            AuditAction::PASSWORD_CHANGED,
            array_column($byEntity->json('data'), 'action'),
        );
    }

    public function test_a_backwards_date_range_is_a_validation_error_on_the_end_field(): void
    {
        $this->seedRows();

        $this->index('?dateFrom=2026-12-02T00:00:00Z&dateTo=2026-12-01T00:00:00Z')
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'dateTo');
    }

    public function test_a_limit_above_one_hundred_is_rejected(): void
    {
        $this->index('?limit=101')
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'limit');
    }

    public function test_the_response_does_not_carry_a_raw_identifier_or_a_token(): void
    {
        $this->seedRows();

        $body = $this->index()->assertOk()->getContent();

        $this->assertStringNotContainsString('1153000001', $body);
        $this->assertStringNotContainsString($this->adminToken, $body);

        $failed = collect($this->index()->json('data'))
            ->firstWhere('action', AuditAction::LOGIN_FAILED);
        $this->assertNull($failed['actor']);
        $this->assertSame(64, strlen($failed['changes']['identifierDigest']));
    }

    public function test_an_empty_changes_payload_stays_a_json_object(): void
    {
        $this->seedRows();

        // The contract declares `changes` as an object; an empty PHP array would be
        // encoded as [] and break a generated client, so the controller casts it.
        $this->assertStringContainsString('"changes":{}', $this->index()->getContent());
    }
}
