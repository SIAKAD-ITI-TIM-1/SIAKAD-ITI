<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\GradeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Grades (FR-T1-012). Reading only, for now.
 *
 * The contract gives this list three filters and no pagination, so the answer is the whole
 * set the caller may see: a lecturer's classes, every grade for the academic administrator,
 * and the published grades of one student.
 */
class GradeController extends Controller
{
    public function __construct(private readonly GradeService $grades) {}

    /**
     * GET /grades
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'academicPeriodId' => ['sometimes', 'string', 'max:2000'],
            'classId' => ['sometimes', 'string', 'max:2000'],
            'studentId' => ['sometimes', 'string', 'max:2000'],
        ]);

        $rows = $this->grades->listFor($request->user(), $filters);

        return ApiResponse::ok($rows, 'List retrieved successfully', 200, ['totalItems' => count($rows)]);
    }
}
