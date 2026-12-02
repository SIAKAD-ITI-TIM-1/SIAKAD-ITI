<?php

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

class VersionController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::ok([
            'commit' => config('app.commit') ?: null,
            'builtAt' => config('app.built_at') ?: null,
            'environment' => config('app.env'),
        ], 'Data retrieved successfully');
    }
}
