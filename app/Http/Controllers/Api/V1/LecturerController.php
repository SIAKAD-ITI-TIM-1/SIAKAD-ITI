<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LecturerRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\LecturerService;
use App\Support\AuditAction;
use App\Support\QueryFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Lecturer records.
 *
 * Every contract role may read them, because a study plan, a class, and a letter all
 * need to print the name of a lecturer. Writing them belongs to the academic admin.
 */
class LecturerController extends Controller
{
    public function __construct(
        private readonly LecturerService $lecturers,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /lecturers
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'unitId' => ['sometimes', 'string', 'max:2000'],
            'status' => ['sometimes', 'string', 'max:200'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 20);

        // Contract §6.17: more than one value for the same filter arrives as a comma
        // list (`?status=AKTIF,NON_AKTIF`). Splitting and checking happen here, so the
        // service receives lists and a bad value is a 422 naming the parameter.
        $paginator = $this->lecturers->paginate(
            [
                'unitId' => QueryFilter::ids($filters, 'unitId'),
                'status' => QueryFilter::enums($filters, 'status', ['AKTIF', 'NON_AKTIF']),
                'search' => $filters['search'] ?? null,
            ],
            $page,
            $limit,
        );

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

    /**
     * POST /lecturers — the record and the account behind it, in one transaction.
     */
    public function store(LecturerRequest $request): JsonResponse
    {
        $input = $request->validated();

        $result = $this->lecturers->create($input, $input['password'] ?? null);

        if ($result['result'] === 'duplicate_nidn') {
            return ApiResponse::error('DUPLICATE_RESOURCE', 409, 'NIDN sudah dipakai');
        }

        $this->audit->stateChanged($request, AuditAction::LECTURER_CREATED, $result['row']->lecturer_id);

        return ApiResponse::ok($this->lecturers->present($result['row']), 'Lecturer created successfully', 201);
    }

    /**
     * PUT /lecturers/{lecturerId}
     */
    public function update(LecturerRequest $request, string $lecturerId): JsonResponse
    {
        $input = $request->validated();

        $result = $this->lecturers->update($lecturerId, $input);

        if ($result['result'] === 'updated') {
            $this->audit->stateChanged($request, AuditAction::LECTURER_UPDATED, $lecturerId);
        }

        return match ($result['result']) {
            'updated' => ApiResponse::ok($this->lecturers->present($result['row']), 'Lecturer updated successfully', 200),
            'missing' => ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada'),
            'duplicate_nidn' => ApiResponse::error('DUPLICATE_RESOURCE', 409, 'NIDN sudah dipakai'),
        };
    }

    /**
     * DELETE /lecturers/{lecturerId}
     */
    public function destroy(Request $request, string $lecturerId): Response|JsonResponse
    {
        $result = $this->lecturers->delete($lecturerId);

        if ($result === 'deleted') {
            $this->audit->stateChanged($request, AuditAction::LECTURER_DELETED, $lecturerId);

            return response()->noContent();
        }

        return match ($result) {
            'missing' => ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada'),
            'in_use' => ApiResponse::error('STATE_CONFLICT', 409, 'Dosen masih mengampu kelas, hapus kelasnya dulu'),
        };
    }
}
