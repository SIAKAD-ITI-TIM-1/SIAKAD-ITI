<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Module L — the audit trail (FR-014, FR-T1-017).
 *
 * The tests do not check "a row exists" only; they check what the row is not allowed
 * to contain, because that is the part an implementation gets wrong.
 */
class LAuditLogTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function student(array $attributes = []): User
    {
        $user = User::factory()->create(['user_identifier' => '1153000001'] + $attributes);
        $user->roles()->attach('role_student');

        return $user;
    }

    private function signIn(string $identifier = '1153000001', string $password = 'password'): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', [
            'username' => $identifier,
            'password' => $password,
        ]);
    }

    public function test_a_successful_sign_in_is_recorded_with_the_actor(): void
    {
        $user = $this->student();

        $this->signIn()->assertOk();

        $row = DB::table('audit_logs')->where('audit_log_action', AuditService::ACTION_LOGIN_SUCCEEDED)->first();

        $this->assertNotNull($row);
        $this->assertSame($user->user_id, $row->audit_log_user_id);
        $this->assertSame('auth', $row->audit_log_entity);
        $this->assertSame($user->user_id, $row->audit_log_entity_id);
        $this->assertNotNull($row->audit_log_ip);
        $this->assertSame([], json_decode($row->audit_log_changes, true));
    }

    public function test_a_failed_sign_in_keeps_no_actor_and_hashes_the_identifier(): void
    {
        $this->student();

        $this->signIn(password: 'not-the-password')->assertStatus(401);

        $row = DB::table('audit_logs')->where('audit_log_action', AuditService::ACTION_LOGIN_FAILED)->first();
        $this->assertNotNull($row);
        $this->assertNull($row->audit_log_user_id);

        $changes = json_decode($row->audit_log_changes, true);
        $this->assertSame('AUTHENTICATION_FAILED', $changes['reason']);
        $this->assertArrayNotHasKey('username', $changes);
        $this->assertSame(64, strlen($changes['identifierDigest']));

        // The raw NIM must not survive anywhere in the row, not just in the json column.
        $this->assertStringNotContainsString('1153000001', $row->audit_log_changes);
        $this->assertStringNotContainsString('not-the-password', $row->audit_log_changes);
    }

    public function test_an_unknown_identifier_is_recorded_the_same_way(): void
    {
        $this->signIn(identifier: '1153009999')->assertStatus(401);

        $row = DB::table('audit_logs')->where('audit_log_action', AuditService::ACTION_LOGIN_FAILED)->first();
        $this->assertNotNull($row);
        $this->assertNull($row->audit_log_user_id);
        $this->assertStringNotContainsString('1153009999', $row->audit_log_changes);
    }

    public function test_the_same_identifier_always_produces_the_same_digest(): void
    {
        $this->student();

        $this->signIn(password: 'first-wrong-password')->assertStatus(401);
        $this->signIn(password: 'second-wrong-password')->assertStatus(401);

        $digests = DB::table('audit_logs')
            ->where('audit_log_action', AuditService::ACTION_LOGIN_FAILED)
            ->pluck('audit_log_changes')
            ->map(fn (string $changes) => json_decode($changes, true)['identifierDigest']);

        $this->assertCount(2, $digests);
        $this->assertCount(1, $digests->unique());
    }

    public function test_a_password_change_is_recorded_without_either_password(): void
    {
        $user = $this->student();
        $token = $this->signIn()->json('data.accessToken');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/change-password', [
                'oldPassword' => 'password',
                'newPassword' => 'new-password',
                'confirmPassword' => 'new-password',
            ])
            ->assertNoContent();

        $row = DB::table('audit_logs')->where('audit_log_action', AuditService::ACTION_PASSWORD_CHANGED)->first();
        $this->assertNotNull($row);
        $this->assertSame($user->user_id, $row->audit_log_user_id);
        $this->assertStringNotContainsString('new-password', $row->audit_log_changes);
        $this->assertStringNotContainsString('"password"', $row->audit_log_changes);
    }

    public function test_no_token_ever_reaches_the_table(): void
    {
        $this->student();
        $token = $this->signIn()->json('data.accessToken');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/change-password', [
                'oldPassword' => 'password',
                'newPassword' => 'new-password',
                'confirmPassword' => 'new-password',
            ])
            ->assertNoContent();

        $everything = DB::table('audit_logs')->get()->map(fn ($row) => json_encode($row))->implode(' ');

        // The token is "<id>|<plain text>"; neither half may be written to the log.
        [$id, $plain] = explode('|', $token, 2);
        $this->assertStringNotContainsString($plain, $everything);
        $this->assertStringNotContainsString('"audit_log_changes":"'.substr($id, 0, 8), $everything);
    }

    public function test_every_event_writes_exactly_one_row(): void
    {
        $this->student();

        $token = $this->signIn()->json('data.accessToken');
        $this->signIn(password: 'not-the-password')->assertStatus(401);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/change-password', [
                'oldPassword' => 'password',
                'newPassword' => 'new-password',
                'confirmPassword' => 'new-password',
            ])
            ->assertNoContent();

        $this->assertSame(3, DB::table('audit_logs')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', AuditService::ACTION_LOGIN_SUCCEEDED)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', AuditService::ACTION_LOGIN_FAILED)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', AuditService::ACTION_PASSWORD_CHANGED)->count());
    }
}
