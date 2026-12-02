<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\KrsService;
use App\Support\AuditAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * KRS: the study plan of one student in the running period.
 *
 * The contract says "own data only". A student account carries the student record,
 * so the read resolves that record; an account that holds only a staff role has no
 * plan of its own and is answered 404 instead of someone else's plan. An advisor
 * reaches a student's plan through the validate endpoints, which take a krsId.
 */
class KrsController extends Controller
{
    public function __construct(
        private readonly KrsService $krs,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /krs — the plan for the running period, opened as a draft on the first read.
     */
    public function current(Request $request): JsonResponse
    {
        $student = $this->krs->student($request->user());

        if ($student === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $period = $this->krs->activePeriod();

        if ($period === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Belum ada periode akademik yang aktif');
        }

        $row = $this->krs->currentOrCreate($student, $period);

        return ApiResponse::ok($this->krs->present($row), 'Data retrieved successfully', 200);
    }

    /**
     * GET /krs/history — every period this student has a plan for, newest first.
     */
    public function history(Request $request): JsonResponse
    {
        $student = $this->krs->student($request->user());

        if ($student === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $rows = $this->krs->history($student);

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->krs->present($row), $rows),
            'List retrieved successfully',
            200,
            ['totalItems' => count($rows)],
        );
    }

    /**
     * POST /krs/{krsId}/items — put one class into the plan.
     */
    public function addItem(Request $request, string $krsId): JsonResponse
    {
        $input = $request->validate([
            'classId' => ['required', 'string', 'max:64'],
        ]);

        $student = $this->krs->student($request->user());

        if ($student === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $krs = $this->krs->owned($student, $krsId);

        if ($krs === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $result = $this->krs->addItem($krs, $input['classId']);

        if ($result['result'] === 'added') {
            $this->audit->stateChanged($request, AuditAction::KRS_ITEM_ADDED, $krsId, [
                'krsItemId' => $result['itemId'],
                'classId' => $input['classId'],
            ]);

            return ApiResponse::ok([
                'krsItemId' => $result['itemId'],
                'totalCredits' => $result['total'],
                'maxCredits' => $result['max'],
            ], 'KRS item added successfully', 201);
        }

        return match ($result['result']) {
            'class_missing' => ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada'),
            'other_period' => ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'classId', 'message' => 'Kelas itu bukan bagian dari periode akademik KRS ini.'],
            ]),
            'duplicate' => ApiResponse::error('DUPLICATE_RESOURCE', 409, 'Kelas itu sudah ada di KRS'),
            'over_limit' => ApiResponse::error('VALIDATION_ERROR', 422, 'Batas SKS terlampaui', [
                [
                    'field' => 'totalCredits',
                    'message' => "Total SKS yang diajukan ({$result['requested']}) melebihi batas {$result['max']} SKS.",
                ],
            ]),
            'locked' => ApiResponse::error('STATE_CONFLICT', 409, 'KRS tidak dapat diubah pada status saat ini'),
        };
    }

    /**
     * DELETE /krs/{krsId}/items/{krsItemId} — take one class out of the plan.
     */
    public function removeItem(Request $request, string $krsId, string $krsItemId): Response|JsonResponse
    {
        $student = $this->krs->student($request->user());

        if ($student === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $krs = $this->krs->owned($student, $krsId);

        if ($krs === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($krs->krs_status !== 'DRAFT') {
            return ApiResponse::error('STATE_CONFLICT', 409, 'KRS tidak dapat diubah pada status saat ini');
        }

        if (! $this->krs->removeItem($krs, $krsItemId)) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $this->audit->stateChanged($request, AuditAction::KRS_ITEM_REMOVED, $krsId, [
            'krsItemId' => $krsItemId,
        ]);

        return response()->noContent();
    }

    /**
     * POST /krs/submit — hand the draft to the advisor.
     */
    public function submit(Request $request): JsonResponse
    {
        $student = $this->krs->student($request->user());

        if ($student === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $period = $this->krs->activePeriod();

        if ($period === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Belum ada periode akademik yang aktif');
        }

        $krs = $this->krs->currentOrCreate($student, $period);

        $result = $this->krs->submit($krs, $period);

        if ($result === 'empty') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'items', 'message' => 'KRS belum berisi mata kuliah.'],
            ]);
        }

        if ($result === 'locked') {
            return ApiResponse::error('STATE_CONFLICT', 409, 'KRS tidak dapat diubah pada status saat ini');
        }

        if ($result === 'window_closed') {
            return ApiResponse::error('STATE_CONFLICT', 409, 'Jendela pengisian KRS sudah ditutup');
        }

        $fresh = DB::table('krs')->where('krs_id', $krs->krs_id)->first();

        $this->audit->stateChanged($request, AuditAction::KRS_SUBMITTED, $krs->krs_id);

        return ApiResponse::ok($this->krs->present($fresh), 'KRS submitted successfully', 200);
    }
}
