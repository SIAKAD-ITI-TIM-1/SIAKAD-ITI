<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\StudentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Student records.
 *
 * Reading the list belongs to the staff roles the contract names. Reading one
 * record adds the student role, and the contract then says "own data only", so a
 * student who names somebody else's id is refused with 403 instead of being shown
 * the row.
 */
class StudentController extends Controller
{
    /**
     * The staff roles that may read every record.
     */
    private const STAFF_ROLES = ['ADMIN_ACADEMIC', 'LECTURER', 'ACADEMIC_ADVISOR'];

    public function __construct(private readonly StudentService $students) {}

    /**
     * GET /students
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'studyProgramId' => ['sometimes', 'string', 'max:64'],
            'entryYear' => ['sometimes', 'integer', 'min:1900', 'max:2200'],
            'academicStatus' => ['sometimes', 'string', 'in:ACTIVE,CUTI,NON_ACTIVE'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 20);
        unset($filters['page'], $filters['limit']);

        $paginator = $this->students->paginate($filters, $page, $limit);

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->students->present($row), $paginator->items()),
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
     * GET /students/{studentId}
     */
    public function show(Request $request, string $studentId): JsonResponse
    {
        $row = $this->students->find($studentId);

        if ($row === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if (! $this->mayRead($request, $row)) {
            return ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini');
        }

        return ApiResponse::ok($this->students->present($row), 'Data retrieved successfully', 200);
    }

    private function mayRead(Request $request, object $row): bool
    {
        $user = $request->user();

        $held = $user->roles()->pluck('role_name')->all();

        if (array_intersect(self::STAFF_ROLES, $held) !== []) {
            return true;
        }

        return $row->student_user_id === $user->user_id;
    }
}
