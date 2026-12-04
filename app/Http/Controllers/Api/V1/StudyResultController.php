<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\ResultsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * KHS, transcript, and progress (FR-T1-013, FR-T1-027).
 *
 * The contract hands these three endpoints to four roles but gives none of them a way to
 * name a student, so every caller reads their own record. A staff account has no student
 * row and is answered 404, the same shape as the KRS list. The gap is worth a contract
 * change rather than a query parameter invented here.
 */
class StudyResultController extends Controller
{
    public function __construct(private readonly ResultsService $results) {}

    /**
     * GET /khs
     */
    public function khs(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'academicPeriodId' => ['sometimes', 'string', 'max:2000'],
        ]);

        $student = $this->results->student($request->user());

        if ($student === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $periodId = $filters['academicPeriodId'] ?? $this->results->activePeriodId();

        if ($periodId === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        return ApiResponse::ok($this->results->khs($student, $periodId), 'Data retrieved successfully');
    }

    /**
     * GET /transcript
     */
    public function transcript(Request $request): JsonResponse
    {
        $student = $this->results->student($request->user());

        if ($student === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        return ApiResponse::ok($this->results->transcript($student), 'Data retrieved successfully');
    }

    /**
     * GET /semester-status
     */
    public function semesterStatus(Request $request): JsonResponse
    {
        $student = $this->results->student($request->user());

        if ($student === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $status = $this->results->semesterStatus($student);

        if ($status === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        return ApiResponse::ok($status, 'Data retrieved successfully');
    }

    /**
     * GET /retakes
     */
    public function retakes(Request $request): JsonResponse
    {
        $student = $this->results->student($request->user());

        if ($student === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $rows = $this->results->retakes($student);

        return ApiResponse::ok($rows, 'List retrieved successfully', 200, ['totalItems' => count($rows)]);
    }

    /**
     * GET /progress
     */
    public function progress(Request $request): JsonResponse
    {
        $student = $this->results->student($request->user());

        if ($student === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        return ApiResponse::ok($this->results->progress($student), 'Data retrieved successfully');
    }
}
