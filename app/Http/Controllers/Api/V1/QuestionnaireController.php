<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuestionnaireSubmitRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\QuestionnaireService;
use App\Support\AuditAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The lecturer questionnaire (FR-T1-026, ERD T20).
 *
 * Both operations answer the caller's own data: the contract gives the list to STUDENT and
 * ADMIN_PRODI, and states "hanya data sendiri" for both. `QuestionnaireService` opens the PENDING
 * rows for the caller's classes on the first read, because the contract has no create endpoint.
 */
class QuestionnaireController extends Controller
{
    public function __construct(
        private readonly QuestionnaireService $questionnaires,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /questionnaires
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = $this->questionnaires->listFor(
            $request->user(),
            (int) ($filters['page'] ?? 1),
            (int) ($filters['limit'] ?? 20),
        );

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->questionnaires->present($row), $paginator->items()),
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
     * POST /questionnaires/{questionnaireId}/submit
     */
    public function submit(QuestionnaireSubmitRequest $request, string $questionnaireId): JsonResponse
    {
        $student = $this->questionnaires->student($request->user());

        if ($student === null) {
            // The permission reaches the endpoint; there is simply no questionnaire of this
            // account's own to name.
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $result = $this->questionnaires->submit(
            $student,
            $questionnaireId,
            $request->validated()['answers'],
        );

        if ($result['status'] === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result['status'] === 'already_submitted') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'questionnaireId', 'message' => 'Kuesioner ini sudah dikirim dan tidak dapat diubah.'],
            ]);
        }

        if ($result['status'] === 'incomplete') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'answers', 'message' => 'Ke-15 butir wajib dijawab satu kali dengan nilai 1 sampai 4.'],
            ]);
        }

        $this->audit->stateChanged(
            $request,
            AuditAction::QUESTIONNAIRE_SUBMITTED,
            $questionnaireId,
            ['score' => $result['row']->questionnaire_score],
        );

        return ApiResponse::ok(
            $this->questionnaires->present($result['row']),
            'Questionnaire submitted successfully',
        );
    }
}
