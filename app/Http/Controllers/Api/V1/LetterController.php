<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LetterRequest;
use App\Http\Requests\LetterValidationRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\LetterService;
use App\Support\AuditAction;
use App\Support\QueryFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Letters (FR-T1-031, FR-T1-032; ERD T24/T25).
 *
 * A student files and reads their own requests; BAAK reads every one and signs the dean
 * level. Filling `studentId` is not part of the input, so a BAAK account that submits has no
 * student to file against and is answered 422 naming the field — the same answer the
 * supporting-activity and leave endpoints give for the same reason.
 *
 * The validate endpoint is given to both ACADEMIC_ADVISOR and BAAK, and the level in the
 * body names the one that may decide it. The controller checks that the caller really holds
 * that role, because the route admits both.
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

    /**
     * POST /letters/{letterId}/validate — one validation level decides.
     */
    public function validate(LetterValidationRequest $request, string $letterId): JsonResponse
    {
        $input = $request->validated();
        $level = $input['level'];

        // The route admits both roles; the level names the one that owns the stage.
        if (! $request->user()->roles()->where('role_name', LetterService::LEVEL_ROLE[$level])->exists()) {
            return ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Anda tidak berwenang atas tahap ini');
        }

        $result = $this->letters->decide(
            $letterId,
            $request->user(),
            $level,
            $input['decision'],
            $input['note'] ?? null,
        );

        if ($result['status'] === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $conflict = [
            'closed' => 'Surat ini sudah selesai diproses.',
            'already' => 'Tahap ini sudah pernah diputuskan.',
            'out_of_turn' => 'Tahap dekan belum dapat diputuskan karena tahap dosen belum disetujui.',
        ];

        if (isset($conflict[$result['status']])) {
            return ApiResponse::error('STATE_CONFLICT', 409, $conflict[$result['status']]);
        }

        $fresh = $this->letters->find($letterId);

        $this->audit->stateChanged(
            $request,
            $input['decision'] === LetterService::DECISION_REJECTED
                ? AuditAction::LETTER_REJECTED
                : AuditAction::LETTER_VALIDATED,
            $letterId,
            ['level' => $level, 'decision' => $input['decision']],
        );

        return ApiResponse::ok($this->letters->present($fresh), 'Letter validation recorded successfully', 200);
    }
}
