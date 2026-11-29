<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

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
}
