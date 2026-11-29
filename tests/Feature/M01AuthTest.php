<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_a_user_signs_in_with_their_identifier_and_receives_a_bearer_token(): void
    {
        $user = $this->student();

        $response = $this->postJson('/api/v1/auth/login', [
            'username' => '1153000001',
            'password' => 'password',
        ]);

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
        $this->assertSame(43200, strtotime($stored->expires_at) - strtotime($stored->created_at));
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

        $this->postJson('/api/v1/auth/login', [
            'username' => '1153000001',
            'password' => 'password',
        ])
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
            $this->postJson('/api/v1/auth/login', [
                'username' => '1153000001',
                'password' => 'not-the-password',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', [
            'username' => '1153000001',
            'password' => 'not-the-password',
        ])
            ->assertStatus(429)
            ->assertJsonPath('error.type', 'RATE_LIMITED');
    }
}
