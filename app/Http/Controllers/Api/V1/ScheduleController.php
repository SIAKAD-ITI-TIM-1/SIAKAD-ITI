<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The timetable (T-18).
 *
 * The contract declares no query parameter for GET /schedules, so this controller
 * passes nothing on: which rows come back depends on the roles the caller holds, and
 * that decision lives in ScheduleService where its tests can reach it.
 */
class ScheduleController extends Controller
{
    public function __construct(private readonly ScheduleService $schedules) {}

    /**
     * GET /schedules
     */
    public function index(Request $request): JsonResponse
    {
        $rows = $this->schedules->forUser($request->user());

        return ApiResponse::ok($rows, 'List retrieved successfully', 200, ['totalItems' => count($rows)]);
    }
}
