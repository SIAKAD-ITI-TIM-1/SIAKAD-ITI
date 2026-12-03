<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CoursePrerequisiteRequest;
use App\Http\Resources\CoursePrerequisiteResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\CoursePrerequisiteService;
use App\Support\AuditAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The prerequisites of one course (T49, CR-2026-09).
 *
 * Reading is master data, so every contract role may call it; writing stays with
 * ADMIN_ACADEMIC, the same split as the rest of M02. A course cannot require itself
 * and a pair cannot close a one-step loop: both are answered 422 naming the field
 * the caller sent, because they are mistakes in the body, not missing records.
 */
class CoursePrerequisiteController extends Controller
{
    /**
     * GET /courses/{courseId}/prerequisites — the pairs of one course, by course code.
     */
    public function index(string $courseId, CoursePrerequisiteService $prerequisites): JsonResponse
    {
        $rows = $prerequisites->listForCourse($courseId);

        if ($rows === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        return ApiResponse::ok(
            array_map(fn (object $row) => (new CoursePrerequisiteResource($row))->resolve(), $rows),
            'List retrieved successfully',
            200,
            ['totalItems' => count($rows)],
        );
    }

    /**
     * POST /courses/{courseId}/prerequisites — record one rule.
     */
    public function store(
        CoursePrerequisiteRequest $request,
        string $courseId,
        CoursePrerequisiteService $prerequisites,
        AuditService $audit,
    ): JsonResponse {
        $result = $prerequisites->create($courseId, $request->validated());

        if ($result['status'] === 'missing_course') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result['status'] === 'duplicate') {
            return ApiResponse::error('DUPLICATE_RESOURCE', 409, 'Prasyarat itu sudah tercatat untuk mata kuliah ini');
        }

        if ($result['status'] === 'self' || $result['status'] === 'cycle') {
            $message = $result['status'] === 'self'
                ? 'Mata kuliah tidak boleh menjadi prasyarat dirinya sendiri.'
                : 'Prasyarat itu sudah menjadikan mata kuliah ini syaratnya, jadi pasangan ini membentuk lingkaran.';

            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'requiredCourseId', 'message' => $message],
            ]);
        }

        $audit->stateChanged($request, AuditAction::COURSE_PREREQUISITE_CREATED, $result['row']->course_prerequisite_id);

        return ApiResponse::ok(
            (new CoursePrerequisiteResource($result['row']))->resolve(),
            'Prerequisite created successfully',
            201,
        );
    }

    /**
     * DELETE /courses/{courseId}/prerequisites/{coursePrerequisiteId} — drop one rule.
     *
     * The row must belong to the course in the path, so an id copied from another
     * course is a 404 rather than a delete that looks successful.
     */
    public function destroy(
        Request $request,
        string $courseId,
        string $coursePrerequisiteId,
        CoursePrerequisiteService $prerequisites,
        AuditService $audit,
    ): JsonResponse {
        if (! $prerequisites->delete($courseId, $coursePrerequisiteId)) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $audit->stateChanged($request, AuditAction::COURSE_PREREQUISITE_DELETED, $coursePrerequisiteId);

        return response()->json(null, 204);
    }
}
