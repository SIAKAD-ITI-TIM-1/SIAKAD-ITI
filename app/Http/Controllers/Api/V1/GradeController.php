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
 * The list answers the whole set the caller may see, because the contract gives it three
 * filters and no pagination. Writing goes through one endpoint whose body carries the
 * component scores only: the letter, the point, and the weight come back computed.
 *
 * The two batch steps sit on the class, not on one row: announce the components to the
 * students, then lock the finals so KHS and the transcript start using them. Unlocking is
 * the administrator's alone, and every one of the four writes leaves an audit row.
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
        $lecturerId = $this->lecturerId($request);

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

    /**
     * POST /classes/{classId}/grades/publish
     */
    public function publish(Request $request, string $classId): JsonResponse
    {
        return $this->batch($request, $classId, publish: true);
    }

    /**
     * POST /classes/{classId}/grades/lock
     */
    public function lock(Request $request, string $classId): JsonResponse
    {
        return $this->batch($request, $classId, publish: false);
    }

    /**
     * POST /grades/{gradeId}/unlock
     */
    public function unlock(Request $request, string $gradeId): JsonResponse
    {
        $result = $this->grades->unlock($request->user(), $gradeId);

        if ($result['status'] === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $this->audit->stateChanged($request, AuditAction::GRADE_UNLOCKED, $gradeId);

        return ApiResponse::ok($result['grade'], 'Grade unlocked successfully', 200);
    }

    private function batch(Request $request, string $classId, bool $publish): JsonResponse
    {
        $lecturerId = $this->lecturerId($request);

        $result = $publish
            ? $this->grades->publishClass($request->user(), $classId, $lecturerId)
            : $this->grades->lockClass($request->user(), $classId, $lecturerId);

        if ($result['status'] === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result['status'] === 'forbidden') {
            return ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Anda tidak mengampu kelas ini');
        }

        $this->audit->stateChanged(
            $request,
            $publish ? AuditAction::GRADE_PUBLISHED : AuditAction::GRADE_LOCKED,
            $classId,
            ['affected' => (string) $result['batch']['affected']],
        );

        return ApiResponse::ok(
            $result['batch'],
            $publish ? 'Grades published successfully' : 'Grades locked successfully',
            200,
        );
    }

    private function lecturerId(Request $request): ?string
    {
        return DB::table('lecturers')
            ->where('lecturer_user_id', $request->user()->user_id)
            ->value('lecturer_id');
    }
}
