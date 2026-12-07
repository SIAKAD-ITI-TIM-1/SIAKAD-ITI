<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\BillFromKrsRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\BillService;
use App\Support\AuditAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bills (FR-T1-028, FR-T1-059; ERD T22).
 *
 * A student reads their own bills; `ADMIN_PRODI` reads the bills of the programme it is
 * assigned to and `BAAK` reads every one. Narrowing lives in the service, driven by the
 * permission matrix rather than by a list of role names, so a role an admin creates
 * tomorrow behaves like the built-in one it copies.
 *
 * Issuing a bill is the academic administrator's action: the contract gives
 * `POST /bills/from-krs` to `ADMIN_PRODI` alone. The bill is issued for the student
 * behind the named KRS, not for the caller, so the endpoint takes the plan as its input.
 */
class BillController extends Controller
{
    public function __construct(
        private readonly BillService $bills,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /bills
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = $this->bills->listFor(
            $request->user(),
            (int) ($filters['page'] ?? 1),
            (int) ($filters['limit'] ?? 20),
        );

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->bills->present($row), $paginator->items()),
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
     * POST /bills/from-krs — issue the Uang SKS bill of a stored KRS.
     */
    public function storeFromKrs(BillFromKrsRequest $request): JsonResponse
    {
        $result = $this->bills->issueFromKrs($request->validated());

        // FR-T1-059 AC 6 refuses a request before the KRS is stored; the contract declares
        // 422 on this path and no 409, so the refusal is a validation error naming the plan.
        if ($result['status'] === 'not_stored') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'krsId', 'message' => 'Tagihan Uang SKS hanya terbit setelah KRS tersimpan.'],
            ]);
        }

        if ($result['status'] === 'duplicate') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'krsId', 'message' => 'Tagihan untuk KRS ini pada periode yang sama sudah ada.'],
            ]);
        }

        $this->audit->stateChanged($request, AuditAction::BILL_CREATED, $result['bill']->bill_id);

        return ApiResponse::ok($this->bills->present($result['bill']), 'Bill created successfully', 201);
    }
}
