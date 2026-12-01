<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class M01AuthTest extends TestCase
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

    private function signIn(string $password = 'password'): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', [
            'username' => '1153000001',
            'password' => $password,
        ]);
    }

    public function test_a_user_signs_in_with_their_identifier_and_receives_a_bearer_token(): void
    {
        $user = $this->student();

        $response = $this->signIn();

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('code', 200)
            ->assertJsonPath('message', 'Authentication successful')
            ->assertJsonPath('data.tokenType', 'Bearer')
            ->assertJsonPath('data.expiresIn', 43200)
            ->assertJsonPath('data.user.userId', $user->user_id)
            ->assertJsonPath('data.user.identifier', '1153000001')
            ->assertJsonPath('data.user.fullName', $user->user_full_name)
            ->assertJsonPath('data.user.roles', ['STUDENT'])
            ->assertJsonPath('data.user.language', 'id')
            ->assertJsonPath('meta', null);

        $token = $response->json('data.accessToken');
        $this->assertMatchesRegularExpression('/^\d+\|.+/', $token);

        $stored = DB::table('personal_access_tokens')->find((int) explode('|', $token)[0]);
        $this->assertSame($user->user_id, $stored->tokenable_id);
        // expires_at is computed one statement before the row is inserted, so created_at can
        // land in the following second and the pair spans 43199 instead of 43200. Both columns
        // hold whole seconds, so allow that one-second difference.
        $ttl = strtotime($stored->expires_at) - strtotime($stored->created_at);
        $this->assertGreaterThanOrEqual(AuthService::TOKEN_TTL_SECONDS - 1, $ttl);
        $this->assertLessThanOrEqual(AuthService::TOKEN_TTL_SECONDS, $ttl);
    }

    public function test_a_wrong_password_and_an_unknown_identifier_answer_the_same_way(): void
    {
        $this->student();

        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'username' => '1153000001',
            'password' => 'not-the-password',
        ]);

        $unknown = $this->postJson('/api/v1/auth/login', [
            'username' => '1153009999',
            'password' => 'password',
        ]);

        foreach ([$wrongPassword, $unknown] as $response) {
            $response->assertStatus(401)
                ->assertJsonPath('success', false)
                ->assertJsonPath('code', 401)
                ->assertJsonPath('error.type', 'AUTHENTICATION_FAILED');
        }

        $this->assertSame($wrongPassword->json(), $unknown->json());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_an_inactive_account_cannot_sign_in(): void
    {
        $this->student(['user_status' => 'INACTIVE']);

        $this->signIn()
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'AUTHENTICATION_FAILED');
    }

    public function test_a_missing_password_is_a_validation_error_inside_the_envelope(): void
    {
        $this->student();

        $this->postJson('/api/v1/auth/login', ['username' => '1153000001'])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'password');
    }

    public function test_repeated_attempts_are_rate_limited_inside_the_envelope(): void
    {
        $this->student();

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->signIn('not-the-password')->assertStatus(401);
        }

        $this->signIn('not-the-password')
            ->assertStatus(429)
            ->assertJsonPath('error.type', 'RATE_LIMITED');
    }

    public function test_signing_out_revokes_the_token_that_was_used(): void
    {
        $this->student();
        $token = $this->signIn()->json('data.accessToken');
        $this->assertNotNull(PersonalAccessToken::findToken($token));

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertNull(PersonalAccessToken::findToken($token));
    }

    public function test_signing_out_without_a_token_is_unauthorized(): void
    {
        $this->postJson('/api/v1/auth/logout')
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_another_session_survives_a_sign_out(): void
    {
        $this->student();
        $phone = $this->signIn()->json('data.accessToken');
        $laptop = $this->signIn()->json('data.accessToken');

        $this->withHeader('Authorization', "Bearer {$phone}")
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $this->assertNull(PersonalAccessToken::findToken($phone));
        $this->assertNotNull(PersonalAccessToken::findToken($laptop));
    }

    public function test_changing_the_password_replaces_it_and_revokes_other_tokens(): void
    {
        $this->student();
        $phone = $this->signIn()->json('data.accessToken');
        $laptop = $this->signIn()->json('data.accessToken');

        $this->withHeader('Authorization', "Bearer {$phone}")
            ->postJson('/api/v1/auth/change-password', [
                'oldPassword' => 'password',
                'newPassword' => 'new-password',
                'confirmPassword' => 'new-password',
            ])
            ->assertNoContent();

        // The token that made the change keeps working, the other one is gone.
        $this->assertNotNull(PersonalAccessToken::findToken($phone));
        $this->assertNull(PersonalAccessToken::findToken($laptop));

        $this->signIn('password')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'AUTHENTICATION_FAILED');
        $this->signIn('new-password')->assertOk();
    }

    public function test_a_wrong_current_password_is_a_validation_error(): void
    {
        $this->student();
        $token = $this->signIn()->json('data.accessToken');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/change-password', [
                'oldPassword' => 'not-the-password',
                'newPassword' => 'new-password',
                'confirmPassword' => 'new-password',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'oldPassword');

        $this->signIn('password')->assertOk();
    }

    public function test_a_mismatched_confirmation_and_a_short_password_are_validation_errors(): void
    {
        $this->student();
        $token = $this->signIn()->json('data.accessToken');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/change-password', [
                'oldPassword' => 'password',
                'newPassword' => 'new-password',
                'confirmPassword' => 'something-else',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'confirmPassword');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/change-password', [
                'oldPassword' => 'password',
                'newPassword' => 'short',
                'confirmPassword' => 'short',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'newPassword');

        // bcrypt ignores everything past 72 bytes, so the request is refused instead.
        $long = str_repeat('a', 73);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/change-password', [
                'oldPassword' => 'password',
                'newPassword' => $long,
                'confirmPassword' => $long,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'newPassword');
    }

    public function test_repeated_change_password_attempts_are_rate_limited(): void
    {
        $this->student();
        $token = $this->signIn()->json('data.accessToken');

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson('/api/v1/auth/change-password', [
                    'oldPassword' => 'not-the-password',
                    'newPassword' => 'new-password',
                    'confirmPassword' => 'new-password',
                ])
                ->assertStatus(422);
        }

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/change-password', [
                'oldPassword' => 'not-the-password',
                'newPassword' => 'new-password',
                'confirmPassword' => 'new-password',
            ])
            ->assertStatus(429)
            ->assertJsonPath('error.type', 'RATE_LIMITED');
    }

    public function test_a_signed_in_user_reads_their_own_identity(): void
    {
        $user = $this->student();
        $token = $this->signIn()->json('data.accessToken');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('code', 200)
            ->assertJsonPath('data.userId', $user->user_id)
            ->assertJsonPath('data.identifier', '1153000001')
            ->assertJsonPath('data.fullName', $user->user_full_name)
            ->assertJsonPath('data.roles', ['STUDENT'])
            ->assertJsonPath('data.language', 'id')
            ->assertJsonPath('meta', null);
    }

    public function test_reading_the_identity_without_a_token_is_unauthorized(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_a_request_that_does_not_accept_json_is_still_unauthorized(): void
    {
        // curl and a browser tab send no JSON accept header; the auth middleware
        // must not build a redirect to a sign-in route that does not exist, which
        // used to answer 500 instead of the contract 401 (issue #88).
        $this->get('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }
}
