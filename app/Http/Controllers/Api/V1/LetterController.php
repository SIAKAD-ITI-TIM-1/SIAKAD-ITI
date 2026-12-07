<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LetterRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\LetterService;
use App\Support\AuditAction;
use App\Support\QueryFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Letters (FR-T1-031; ERD T24/T25).
 *
 * A student files and reads their own requests; BAAK reads every one. Filling `studentId` is
 * not part of the input, so a BAAK account that submits has no student to file against and is
 * answered 422 naming the field — the same answer the supporting-activity and leave endpoints
 * give for the same reason.
 */
class LetterController extends Controller
{
    public function __construct(
        private readonly LetterService $letters,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /letters
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'string'],
            'letterTypeId' => ['sometimes', 'string'],
            'academicPeriodId' => ['sometimes', 'string'],
        ]);

        $status = QueryFilter::enums($filters, 'status', LetterService::STATUSES);
        $type = QueryFilter::ids($filters, 'letterTypeId');
        $period = QueryFilter::ids($filters, 'academicPeriodId');

        if ($status !== null) {
            $filters['status'] = $status;
        }

        if ($type !== null) {
            $filters['letterTypeId'] = $type;
        }

        if ($period !== null) {
            $filters['academicPeriodId'] = $period;
        }

        $paginator = $this->letters->listFor(
            $request->user(),
            $filters,
            (int) ($filters['page'] ?? 1),
            (int) ($filters['limit'] ?? 20),
        );

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->letters->present($row), $paginator->items()),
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
     * POST /letters — file a request for the signed-in student.
     */
    public function store(LetterRequest $request): JsonResponse
    {
        $student = $this->letters->student($request->user());

        if ($student === null) {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'studentId', 'message' => 'Akun ini tidak memiliki data mahasiswa.'],
            ]);
        }

        $result = $this->letters->create($student, $request->validated());

        if ($result['status'] === 'no_unit') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'academicPeriodId', 'message' => 'Program studi akun ini tidak memiliki unit kerja.'],
            ]);
        }

        $this->audit->stateChanged($request, AuditAction::LETTER_REQUESTED, $result['letter']->letter_id);

        return ApiResponse::ok($this->letters->present($result['letter']), 'Letter requested successfully', 201);
    }
}
