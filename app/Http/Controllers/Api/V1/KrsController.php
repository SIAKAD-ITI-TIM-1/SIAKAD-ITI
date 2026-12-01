<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\KrsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
    public function __construct(private readonly KrsService $krs) {}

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
}
