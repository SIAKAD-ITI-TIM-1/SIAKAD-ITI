<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\GradeUpdateRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\GradeService;
use App\Support\AuditAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Grades (FR-T1-012, FR-T1-058).
 *
 * The contract gives this list three filters and no pagination, so the answer is the whole
 * set the caller may see: a lecturer's classes, every grade for the academic administrator,
 * and the published grades of one student.
 *
 * Writing goes through one endpoint. The body carries the component scores; the letter, the
 * point, and the weight come back computed, because FR-T1-012 AC 4 says the server decides
 * them and AC 5 says each change leaves the old and the new number in the audit trail.
 */
class GradeController extends Controller
{
    public function __construct(
        private readonly GradeService $grades,
        private readonly AuditService $audit,
    ) {}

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

    /**
     * PUT /grades/{gradeId}
     */
    public function update(GradeUpdateRequest $request, string $gradeId): JsonResponse
    {
        // An administrator writes any class and has no lecturer record; the service tells the
        // two apart, so the lookup may answer null without blocking the request.
        $lecturerId = DB::table('lecturers')
            ->where('lecturer_user_id', $request->user()->user_id)
            ->value('lecturer_id');

        $result = $this->grades->write($request->user(), $gradeId, $request->validated(), $lecturerId);

        if ($result['status'] === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result['status'] === 'forbidden') {
            return ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Anda tidak mengampu kelas ini');
        }

        if ($result['status'] === 'locked') {
            return ApiResponse::error('STATE_CONFLICT', 409, 'Nilai sudah dikunci sehingga tidak dapat diubah');
        }

        $this->audit->stateChanged($request, AuditAction::GRADE_UPDATED, $gradeId, [
            'before' => $result['before'],
            'after' => $result['after'],
        ]);

        return ApiResponse::ok($result['grade'], 'Grade updated successfully', 200);
    }
}
