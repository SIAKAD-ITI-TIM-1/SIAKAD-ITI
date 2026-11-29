<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->signIn(
            $request->string('username')->toString(),
            $request->string('password')->toString(),
        );

        if ($result === null) {
            return ApiResponse::error('AUTHENTICATION_FAILED', 401, 'NIM/NIDN atau kata sandi salah');
        }

        return ApiResponse::ok([
            'tokenType' => 'Bearer',
            'accessToken' => $result['token'],
            'expiresIn' => AuthService::TOKEN_TTL_SECONDS,
            'user' => new UserResource($result['user']),
        ], 'Authentication successful');
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::ok(new UserResource($request->user()), 'OK');
    }

    public function logout(Request $request): Response
    {
        $this->auth->signOut($request->user());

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

        return response()->noContent();
    }
}
