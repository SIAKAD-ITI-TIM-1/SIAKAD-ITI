<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AuditService $audit,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $identifier = $request->string('username')->toString();

        $result = $this->auth->signIn(
            $identifier,
            $request->string('password')->toString(),
        );

        if ($result === null) {
            // One row per failed attempt: no actor, the identifier only as a digest.
            $this->audit->loginFailed($identifier, $request->ip());

            // The contract names the field, not only the type: one sentence for every
            // wrong credential, so the answer never reveals whether the identifier exists.
            return ApiResponse::error('AUTHENTICATION_FAILED', 401, 'NIM/NIDN atau kata sandi salah', [
                ['field' => 'password', 'message' => 'Kombinasi NIM/NIDN dan kata sandi tidak valid.'],
            ]);
        }

        $this->audit->loginSucceeded($result['user'], $request->ip());

        return ApiResponse::ok([
            'tokenType' => 'Bearer',
            'accessToken' => $result['token'],
            'expiresIn' => AuthService::TOKEN_TTL_SECONDS,
            'user' => new UserResource($result['user']),
        ], 'Authentication successful');
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::ok(new UserResource($request->user()), 'Data retrieved successfully');
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();

        $this->auth->signOut($user);

        // The token is already gone, but the request that carried it still says who left.
        $this->audit->loggedOut($user, $request->ip());

        return response()->noContent();
    }

    public function changePassword(ChangePasswordRequest $request): Response|JsonResponse
    {
        $changed = $this->auth->changePassword(
            $request->user(),
            $request->string('oldPassword')->toString(),
            $request->string('newPassword')->toString(),
        );

        // A wrong current password is input that fails the rule, not a token
        // problem, so it answers 422 like every other rejected field.
        if (! $changed) {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'oldPassword', 'message' => 'Kata sandi lama tidak cocok.'],
            ]);
        }

        $this->audit->passwordChanged($request->user(), $request->ip());

        return response()->noContent();
    }
}
