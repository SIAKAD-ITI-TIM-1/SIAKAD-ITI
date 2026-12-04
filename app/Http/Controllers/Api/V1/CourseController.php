<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CourseRequest;
use App\Http\Resources\CourseResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\CourseService;
use App\Support\AuditAction;
use App\Support\Concerns\NarrowsByScope;
use App\Support\QueryFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    use NarrowsByScope;

    /**
     * GET /courses — the catalogue, filtered and paged as the contract describes.
     *
     * Every filter accepts a comma list (contract §6.17). `semester` is held to the
     * same 1–14 window `POST /courses` accepts, so a course the write path allows can
     * always be listed back by its own filter. A value outside the window is answered
     * 422 rather than an empty page the caller would read as "no courses in that
     * semester".
     */
    public function index(Request $request, CourseService $courses): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'curriculumId' => ['sometimes', 'string', 'max:2000'],
            'studyProgramId' => ['sometimes', 'string', 'max:2000'],
            'semester' => ['sometimes', 'string', 'max:200'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 20);

        // Contract §6.17: more than one value for the same filter arrives as a comma
        // list (`?semester=3,5`). The split lives in one helper so every filter of
        // this endpoint behaves the same way, and a bad value is a 422 naming it.
        //
        // How far `courses.view` reaches narrows the catalogue by study programme
        // (CR-2026-10 Paket A); a SELF scope is left alone on purpose, because this is
        // the catalogue a KRS is filled from.
        $reach = $this->rowReach($request->user(), 'courses.view');

        $paginator = $courses->paginate(
            [
                'curriculumId' => QueryFilter::ids($filters, 'curriculumId'),
                'studyProgramId' => QueryFilter::ids($filters, 'studyProgramId'),
                'semester' => QueryFilter::numbers($filters, 'semester', 1, 14),
                'search' => $filters['search'] ?? null,
            ],
            $page,
            $limit,
            $reach->reachesAll() || $reach->reachesOwnRowsOnly() ? null : $reach->studyProgramsOrNothing(),
        );

        $data = array_map(
            fn ($course) => (new CourseResource($course))->resolve(),
            $paginator->items(),
        );

        return ApiResponse::ok($data, 'List retrieved successfully', 200, [
            'page' => $paginator->currentPage(),
            'limit' => $paginator->perPage(),
            'totalItems' => $paginator->total(),
            'totalPages' => $paginator->lastPage(),
        ]);
    }

    /**
     * POST /courses — a new course, placed in the curriculum the body names.
     */
    public function store(CourseRequest $request, CourseService $courses, AuditService $audit): JsonResponse
    {
        $result = $courses->create($request->validated());

        if (! $result['created']) {
            return ApiResponse::error('DUPLICATE_RESOURCE', 409, 'Kode mata kuliah sudah dipakai');
        }

        $audit->stateChanged($request, AuditAction::COURSE_CREATED, $result['course']->course_id);

        return ApiResponse::ok(
            (new CourseResource($result['course']))->resolve(),
            'Course created successfully',
            201,
        );
    }

    /**
     * PUT /courses/{courseId} — replace the editable fields of one course.
     */
    public function update(CourseRequest $request, string $courseId, CourseService $courses, AuditService $audit): JsonResponse
    {
        $result = $courses->update($courseId, $request->validated());

        if (! $result['found']) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result['duplicate']) {
            return ApiResponse::error('DUPLICATE_RESOURCE', 409, 'Kode mata kuliah sudah dipakai');
        }

        $audit->stateChanged($request, AuditAction::COURSE_UPDATED, $courseId);

        return ApiResponse::ok(
            (new CourseResource($result['course']))->resolve(),
            'Course updated successfully',
            200,
        );
    }

    /**
     * DELETE /courses/{courseId} — remove the course and its curriculum placement.
     */
    public function destroy(Request $request, string $courseId, CourseService $courses, AuditService $audit): JsonResponse
    {
        $result = $courses->delete($courseId);

        if ($result === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result === 'in_use') {
            return ApiResponse::error('STATE_CONFLICT', 409, 'Mata kuliah sudah dipakai kelas, hapus kelasnya dulu');
        }

        $audit->stateChanged($request, AuditAction::COURSE_DELETED, $courseId);

        return response()->json(null, 204);
    }
}
