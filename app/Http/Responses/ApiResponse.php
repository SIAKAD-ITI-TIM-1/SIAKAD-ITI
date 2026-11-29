<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;

/**
 * The one response envelope from docs/openapi.yaml: a success body carries
 * `data` and `meta`, an error body carries `error.type` and `error.details`.
 */
class ApiResponse
{
    public static function ok(mixed $data = null, string $message = 'OK', int $code = 200, ?array $meta = null): JsonResponse
    {
        return response()->json([
            'success' => true,
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'meta' => $meta,
        ], $code);
    }

    /**
     * @param  array<int, array{field: string, message: string}>  $details
     */
    public static function error(string $type, int $code, string $message, array $details = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => $code,
            'message' => $message,
            'error' => [
                'type' => $type,
                'details' => $details,
            ],
        ], $code);
    }
}
