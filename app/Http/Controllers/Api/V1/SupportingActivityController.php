<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SupportingActivityRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\SupportingActivityService;
use App\Support\AuditAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Supporting activities (FR-T1-035, ERD T30-T31).
 *
 * A student records and reads their own; `ADMIN_PRODI` reads every row. The contract gives
 * the endpoint no `studentId` parameter, so an administrator who posts has no student to
 * file against and is answered 422 naming the field — the same answer the leave endpoint
 * gives for the same reason.
 */
class SupportingActivityController extends Controller
{
    public function __construct(
        private readonly SupportingActivityService $activities,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /supporting-activities
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = $this->activities->listFor(
            $request->user(),
            (int) ($filters['page'] ?? 1),
            (int) ($filters['limit'] ?? 20),
        );

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->activities->present($row), $paginator->items()),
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
     * POST /supporting-activities
     */
    public function store(SupportingActivityRequest $request): JsonResponse
    {
        $student = $this->activities->student($request->user());

        if ($student === null) {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'studentId', 'message' => 'Akun ini tidak memiliki data mahasiswa.'],
            ]);
        }

        $result = $this->activities->create($student, $request->validated());

        if ($result['status'] === 'duplicate') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'decreeNumber', 'message' => 'Kegiatan dengan nomor SK ini sudah tercatat pada periode dan jenis yang sama.'],
            ]);
        }

        $this->audit->stateChanged($request, AuditAction::SUPPORTING_ACTIVITY_CREATED, $result['activity']->supporting_activity_id);

        return ApiResponse::ok($this->activities->present($result['activity']), 'Supporting activity recorded successfully', 201);
    }
}
