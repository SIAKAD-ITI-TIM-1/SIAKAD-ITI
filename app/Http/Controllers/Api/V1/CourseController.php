<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CourseResource;
use App\Http\Responses\ApiResponse;
use App\Services\CourseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    /**
     * GET /courses — the catalogue, filtered and paged as the contract describes.
     */
    public function index(Request $request, CourseService $courses): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'curriculumId' => ['sometimes', 'string', 'max:64'],
            'studyProgramId' => ['sometimes', 'string', 'max:64'],
            'semester' => ['sometimes', 'integer', 'min:1', 'max:14'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 20);
        unset($filters['page'], $filters['limit']);

        $paginator = $courses->paginate($filters, $page, $limit);

        $data = array_map(
            fn ($course) => (new CourseResource($course))->resolve(),
            $paginator->items(),
        );

        return ApiResponse::ok($data, 'Daftar mata kuliah', 200, [
            'page' => $paginator->currentPage(),
            'limit' => $paginator->perPage(),
            'totalItems' => $paginator->total(),
            'totalPages' => $paginator->lastPage(),
        ]);
    }
}
