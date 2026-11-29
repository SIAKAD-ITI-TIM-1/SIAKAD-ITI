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
     * A bcrypt hash of a value nobody knows, checked when the identifier does not
     * exist. Without it the endpoint answers faster for unknown accounts than for
     * wrong passwords, and that difference is enough to enumerate NIM/NIDN
     * (docs/security.md asks for one indistinguishable failure).
     */
    private const DUMMY_PASSWORD_HASH = '$2y$12$IEZX01RQe5nl56LQ0hYTf.pixCaOoT0DO.chYPO0TCNLe0KiXLPPW';

    /**
     * Resolve credentials to the user and a fresh API token.
     *
     * An unknown identifier, a wrong password, and an inactive account all return
     * null, and all three cost one password verification, so the endpoint cannot be
     * used to find out which accounts exist. The caller turns null into one 401.
     *
     * @return array{user: User, token: string}|null
     */
    public function signIn(string $identifier, string $password): ?array
    {
        $user = User::query()->where('user_identifier', $identifier)->first();

        $passwordMatches = Hash::check($password, $user?->user_password_hash ?? self::DUMMY_PASSWORD_HASH);

        if ($user === null || ! $passwordMatches || $user->user_status !== 'ACTIVE') {
            return null;
        }

        $token = $user->createToken('api', ['*'], now()->addSeconds(self::TOKEN_TTL_SECONDS));

        return ['user' => $user, 'token' => $token->plainTextToken];
    }

    /**
     * Revoke the token that carried this request. Other devices stay signed in.
     */
    public function signOut(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }

    /**
     * Replace the password and revoke every other token.
     *
     * The token that made this request keeps working, so the caller is not thrown
     * out of the session they just secured; a stolen token on another device stops
     * working. Returns false when the current password does not match.
     */
    public function changePassword(User $user, string $currentPassword, string $newPassword): bool
    {
        if (! Hash::check($currentPassword, $user->user_password_hash)) {
            return false;
        }

        $user->forceFill(['user_password_hash' => $newPassword])->save();

        $current = $user->currentAccessToken();
        $others = $user->tokens();

        if ($current !== null) {
            $others->whereKeyNot($current->getKey());
        }

        $others->delete();

        return true;
    }
}
