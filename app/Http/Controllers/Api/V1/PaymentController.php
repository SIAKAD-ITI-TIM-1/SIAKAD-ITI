<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\PaymentService;
use App\Support\AuditAction;
use App\Support\PaymentChannel;
use App\Support\QueryFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Payments (FR-T1-029, FR-T1-030; ERD T23).
 *
 * The channel catalogue is readable by every role the contract names; the history and the
 * act of paying belong to the student (the read also to `ADMIN_PRODI`, narrowed to its
 * programme). A payment is created in the waiting state and receives the invoice number
 * the student keeps.
 */
class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /payment-channels
     */
    public function channels(): JsonResponse
    {
        return ApiResponse::ok(
            $this->payments->channels(),
            'Payment channels retrieved successfully',
            200,
        );
    }

    /**
     * GET /payments
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'dateFrom' => ['sometimes', 'date'],
            'dateTo' => ['sometimes', 'date'],
            'channelCode' => ['sometimes', 'string'],
        ]);

        // The contract types channelCode as one of the four channels; a comma-separated
        // list is accepted too, and anything outside the four is answered 422 by name.
        $channel = QueryFilter::enums($filters, 'channelCode', PaymentChannel::codes());

        if ($channel !== null) {
            $filters['channelCode'] = $channel;
        }

        $paginator = $this->payments->listFor(
            $request->user(),
            $filters,
            (int) ($filters['page'] ?? 1),
            (int) ($filters['limit'] ?? 20),
        );

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->payments->present($row), $paginator->items()),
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
     * POST /payments — start a payment for one of the student's bills.
     */
    public function store(PaymentRequest $request): JsonResponse
    {
        $result = $this->payments->create($request->user(), $request->validated());

        if ($result['status'] === 'created' && $result['payment'] !== null) {
            return $this->created($request, $result['payment']);
        }

        return match ($result['status']) {
            'no_student' => ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'studentId', 'message' => 'Akun ini tidak memiliki data mahasiswa.'],
            ]),
            'unknown_channel' => ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'channelCode', 'message' => 'Kanal pembayaran tidak dikenal.'],
            ]),
            'bill_missing' => ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'billId', 'message' => 'Tagihan tidak ditemukan.'],
            ]),
            'not_owner' => ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini'),
            'settled' => ApiResponse::error('STATE_CONFLICT', 409, 'Tagihan sudah lunas'),
            // The service answers only the statuses above; a new one would be a bug, not a
            // client error, so it is answered as a server error rather than guessed.
            default => ApiResponse::error('INTERNAL_SERVER_ERROR', 500, 'Terjadi kesalahan pada server'),
        };
    }

    private function created(PaymentRequest $request, object $payment): JsonResponse
    {
        $this->audit->stateChanged($request, AuditAction::PAYMENT_RECORDED, $payment->payment_id);

        return ApiResponse::ok($this->payments->present($payment), 'Payment created successfully', 201);
    }
}
