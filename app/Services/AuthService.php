<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    /**
     * The bearer token lives for 43,200 seconds (twelve hours), as the contract states.
     */
    public const TOKEN_TTL_SECONDS = 43200;

    /**
     * Resolve credentials to the user and a fresh API token.
     *
     * An unknown identifier, a wrong password, and an inactive account all return
     * null, so the endpoint cannot be used to find out which accounts exist
     * (docs/security.md). The caller turns null into one 401 response.
     *
     * @return array{user: User, token: string}|null
     */
    public function signIn(string $identifier, string $password): ?array
    {
        $user = User::query()->where('user_identifier', $identifier)->first();

        if ($user === null || $user->user_status !== 'ACTIVE') {
            return null;
        }

        if (! Hash::check($password, $user->user_password_hash)) {
            return null;
        }

        $token = $user->createToken('api', ['*'], now()->addSeconds(self::TOKEN_TTL_SECONDS));

        return ['user' => $user, 'token' => $token->plainTextToken];
    }
}
