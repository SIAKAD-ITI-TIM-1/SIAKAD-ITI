<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AttendanceUpdateRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AttendanceService;
use App\Services\AuditService;
use App\Support\AuditAction;
use App\Support\QueryFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Attendance per meeting (FR-T1-011, ERD T15).
 *
 * The contract declares no endpoint that creates a meeting or an attendance row, so the sheet is
 * opened from the read: a caller who may record asks for one meeting by `classId` and
 * `meetingNumber`, and the rows for the students on that class's plan appear. A caller who may
 * only read opens nothing — a student's list is what the lecturer has already opened.
 */
class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendances,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /attendances
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'classId' => ['sometimes', 'string', 'max:2000'],
            'studentId' => ['sometimes', 'string', 'max:2000'],
            'meetingNumber' => ['sometimes', 'integer', 'min:1'],
        ]);

        $classes = QueryFilter::ids($filters, 'classId');
        $meeting = isset($filters['meetingNumber']) ? (int) $filters['meetingNumber'] : null;

        // Opening the sheet needs a recorder and one meeting to open; a wide reader asking for a
        // whole period gets what exists rather than a row per student per meeting.
        if ($meeting !== null && $classes !== null && count($classes) === 1 && $request->user()->can('attendances.record')) {
            $this->attendances->openMeeting($classes[0], $meeting);
        }

        $paginator = $this->attendances->listFor(
            $request->user(),
            [
                'classId' => $classes,
                'studentId' => QueryFilter::ids($filters, 'studentId'),
                'meetingNumber' => $meeting,
            ],
            (int) ($filters['page'] ?? 1),
            (int) ($filters['limit'] ?? 20),
        );

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->attendances->present($row), $paginator->items()),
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
     * PUT /attendances/{attendanceId}
     */
    public function update(AttendanceUpdateRequest $request, string $attendanceId): JsonResponse
    {
        $input = $request->validated();

        $result = $this->attendances->record(
            $request->user(),
            $attendanceId,
            $input['status'],
            $input['note'] ?? null,
        );

        if ($result['status'] === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result['status'] === 'forbidden') {
            return ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini');
        }

        $this->audit->stateChanged($request, AuditAction::ATTENDANCE_RECORDED, $attendanceId, [
            'status' => $input['status'],
        ]);

        return ApiResponse::ok(
            $this->attendances->present($result['row']),
            'Attendance recorded successfully',
        );
    }
}
