<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\LecturerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lecturer records.
 *
 * Every contract role may read them, because a study plan, a class, and a letter all
 * need to print the name of a lecturer. Writing them belongs to the academic admin and
 * arrives in its own pull request.
 */
class LecturerController extends Controller
{
    public function __construct(private readonly LecturerService $lecturers) {}

    /**
     * GET /lecturers
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'unitId' => ['sometimes', 'string', 'max:32'],
            'status' => ['sometimes', 'string', 'in:AKTIF,NON_AKTIF,aktif,non_aktif'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 20);
        unset($filters['page'], $filters['limit']);

        $paginator = $this->lecturers->paginate($filters, $page, $limit);

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->lecturers->present($row), $paginator->items()),
            'List retrieved successfully',
            200,
            [
                'page' => $paginator->currentPage(),
                'limit' => $paginator->perPage(),
                'totalItems' => $paginator->total(),
                'totalPages' => $paginator->lastPage(),
            ],
        );
    }

    /**
     * GET /lecturers/{lecturerId}
     */
    public function show(string $lecturerId): JsonResponse
    {
        $row = $this->lecturers->find($lecturerId);

        if ($row === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        return ApiResponse::ok($this->lecturers->present($row), 'Data retrieved successfully', 200);
    }
}
