<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AcademicPeriodRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Support\AuditAction;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Academic periods and the KRS phase.
 *
 * The database keeps at most one active period through a partial unique index.
 * Switching the active period therefore deactivates the previous one in the same
 * transaction — that is what the "open / close KRS" button means — and if two
 * requests race, the index rejects the loser and it is answered as 409 instead of
 * a 500.
 */
class AcademicPeriodController extends Controller
{
    /**
     * GET /academic-periods
     */
    public function index(): JsonResponse
    {
        $rows = DB::table('academic_periods')
            ->orderByDesc('academic_period_start')
            ->get()
            ->map(fn (object $row) => $this->present($row))
            ->all();

        return ApiResponse::ok($rows, 'List retrieved successfully', 200, ['totalItems' => count($rows)]);
    }

    /**
     * GET /academic-periods/active — the period and its KRS phase.
     */
    public function active(): JsonResponse
    {
        $row = DB::table('academic_periods')->where('academic_period_is_active', true)->first();

        if ($row === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Belum ada periode akademik yang aktif');
        }

        return ApiResponse::ok($this->present($row), 'Active academic period retrieved', 200);
    }

    /**
     * PUT /academic-periods/{academicPeriodId}
     */
    public function update(AcademicPeriodRequest $request, string $academicPeriodId, AuditService $audit): JsonResponse
    {
        $exists = DB::table('academic_periods')
            ->where('academic_period_id', $academicPeriodId)
            ->exists();

        if (! $exists) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $input = $request->validated();

        try {
            DB::transaction(function () use ($academicPeriodId, $input) {
                if ($input['isActive']) {
                    DB::table('academic_periods')
                        ->where('academic_period_id', '!=', $academicPeriodId)
                        ->where('academic_period_is_active', true)
                        ->update(['academic_period_is_active' => false]);
                }

                DB::table('academic_periods')
                    ->where('academic_period_id', $academicPeriodId)
                    ->update([
                        'academic_period_name' => $input['name'],
                        'academic_period_type' => $input['type'],
                        'academic_period_is_active' => $input['isActive'],
                        'academic_period_is_krs_phase' => $input['isKrsPhase'],
                        'academic_period_krs_regular_deadline' => $input['krsRegularDeadline'],
                        'academic_period_krs_mbkm_deadline' => $input['krsMbkmDeadline'],
                        'academic_period_start' => $input['startDate'],
                        'academic_period_end' => $input['endDate'],
                    ]);
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'academic_periods_single_active')) {
                return ApiResponse::error('STATE_CONFLICT', 409, 'Aksi tidak sah untuk status data saat ini');
            }

            throw $e;
        }

        $row = DB::table('academic_periods')->where('academic_period_id', $academicPeriodId)->first();

        $audit->stateChanged($request, AuditAction::ACADEMIC_PERIOD_UPDATED, $academicPeriodId);

        return ApiResponse::ok($this->present($row), 'Academic period updated successfully', 200);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(object $row): array
    {
        return [
            'academicPeriodId' => $row->academic_period_id,
            'name' => $row->academic_period_name,
            'type' => $row->academic_period_type,
            'isActive' => (bool) $row->academic_period_is_active,
            'isKrsPhase' => (bool) $row->academic_period_is_krs_phase,
            'krsRegularDeadline' => $this->moment($row->academic_period_krs_regular_deadline),
            'krsMbkmDeadline' => $this->moment($row->academic_period_krs_mbkm_deadline),
            'startDate' => $row->academic_period_start,
            'endDate' => $row->academic_period_end,
        ];
    }

    private function moment(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toIso8601ZuluString();
    }
}
