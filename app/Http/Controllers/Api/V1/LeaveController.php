<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeaveApprovalRequest;
use App\Http\Requests\LeaveRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\LeaveService;
use App\Support\AuditAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Leave requests, in three levels (FR-T1-060, SRS FR-053).
 *
 * The contract gives the three approving roles the same endpoint and names the stage in
 * the body, so this controller checks that the caller holds the role that owns the stage
 * it is deciding. A stage that arrives out of turn answers 422 with the field named: the
 * contract declares no 409 here, and the request itself is fine — only its turn is not.
 */
class LeaveController extends Controller
{
    public function __construct(
        private readonly LeaveService $leaves,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /leaves — a student reads their own, the approving roles read every request.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'string', 'max:200'],
            'academicPeriodId' => ['sometimes', 'string', 'max:2000'],
        ]);

        $paginator = $this->leaves->listFor(
            $request->user(),
            $filters,
            (int) ($filters['page'] ?? 1),
            (int) ($filters['limit'] ?? 20),
        );

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->leaves->present($row), $paginator->items()),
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
     * POST /leaves — the student files one request for a period.
     */
    public function store(LeaveRequest $request): JsonResponse
    {
        $student = $this->leaves->student($request->user());

        if ($student === null) {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'studentId', 'message' => 'Akun ini tidak memiliki data mahasiswa.'],
            ]);
        }

        $result = $this->leaves->create($student, $request->validated());

        if ($result['status'] === 'open_request_exists') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'academicPeriodId', 'message' => 'Sudah ada pengajuan cuti yang belum selesai pada periode itu.'],
            ]);
        }

        $this->audit->stateChanged($request, AuditAction::LEAVE_REQUESTED, $result['leave']->leave_request_id);

        return ApiResponse::ok($this->leaves->present($result['leave']), 'Leave request submitted successfully', 201);
    }

    /**
     * POST /leaves/{leaveId}/approvals — one stage decides.
     *
     * Which role may decide which stage is the one authority rule that is not written as a
     * permission code, and it is not RBAC drift: the catalogue gives `leaves.approve` to the
     * three approving roles as one code, while the contract's three-stage chain (FR-T1-060)
     * makes the stage decide whose turn it is. Expressing that as codes needs three of them
     * (`leaves.approve_advisor`, `approve_kaprodi`, `approve_baak`), which changes the catalogue
     * and therefore the contract — a change request, not a refactor.
     */
    public function approve(LeaveApprovalRequest $request, string $leaveId): JsonResponse
    {
        $input = $request->validated();
        $stage = $input['stage'];

        if (! $request->user()->roles()->where('role_name', LeaveService::STAGE_ROLE[$stage])->exists()) {
            return ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Anda tidak berwenang atas tahap ini');
        }

        $result = $this->leaves->decide(
            $request->user(),
            $leaveId,
            $stage,
            $input['decision'],
            $input['note'] ?? null,
        );

        if ($result['status'] === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result['status'] === 'finished') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'stage', 'message' => 'Pengajuan cuti ini sudah selesai diproses.'],
            ]);
        }

        if ($result['status'] === 'out_of_order') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'stage', 'message' => 'Tahap ini belum dapat memutuskan karena tahap sebelumnya belum disetujui.'],
            ]);
        }

        $approved = $input['decision'] === LeaveService::DECISION_APPROVED;

        $this->audit->stateChanged(
            $request,
            $approved ? AuditAction::LEAVE_APPROVED : AuditAction::LEAVE_REJECTED,
            $leaveId,
            ['stage' => $stage, 'decision' => $input['decision']],
        );

        return ApiResponse::ok(
            $this->leaves->present($result['leave']),
            $approved ? 'Leave request approved successfully' : 'Leave request rejected successfully',
            200,
        );
    }
}
