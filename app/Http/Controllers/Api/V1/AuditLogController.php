<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /audit-logs — read the audit trail (contract 6.16, CR-2026-07).
 *
 * The controller only reads. Rows arrive from App\Services\AuditService at the moment
 * an event happens, so there is no store, update, or destroy method here on purpose.
 */
class AuditLogController extends Controller
{
    /**
     * GET /audit-logs
     *
     * Newest first, because the reader is following an incident, not printing a report.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'action' => ['sometimes', 'string', 'max:64'],
            'entity' => ['sometimes', 'string', 'max:32'],
            'entityId' => ['sometimes', 'string', 'max:64'],
            'actorId' => ['sometimes', 'string', 'max:64'],
            'dateFrom' => ['sometimes', 'date'],
            // A range that ends before it starts is a mistake in the request, so it
            // answers 422 with the field named instead of quietly returning nothing.
            'dateTo' => ['sometimes', 'date', 'after_or_equal:dateFrom'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 20);

        $query = AuditLog::query()->with('actor:user_id,user_full_name');

        foreach ([
            'action' => 'audit_log_action',
            'entity' => 'audit_log_entity',
            'entityId' => 'audit_log_entity_id',
            'actorId' => 'audit_log_user_id',
        ] as $param => $column) {
            if (isset($filters[$param])) {
                $query->where($column, $filters[$param]);
            }
        }

        if (isset($filters['dateFrom'])) {
            $query->where('audit_log_created_at', '>=', $filters['dateFrom']);
        }

        if (isset($filters['dateTo'])) {
            $query->where('audit_log_created_at', '<=', $filters['dateTo']);
        }

        $paginator = $query
            ->orderByDesc('audit_log_created_at')
            ->orderByDesc('audit_log_id')
            ->paginate(perPage: $limit, page: $page);

        return ApiResponse::ok(
            array_map(fn (AuditLog $row) => $this->present($row), $paginator->items()),
            'Daftar jejak audit',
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
     * The shape from contract 6.16. `changes` is cast to an object so an empty payload
     * is `{}` and not `[]`; the contract declares it as an object.
     *
     * @return array<string, mixed>
     */
    private function present(AuditLog $row): array
    {
        return [
            'auditLogId' => $row->audit_log_id,
            'action' => $row->audit_log_action,
            'entity' => $row->audit_log_entity,
            'entityId' => $row->audit_log_entity_id,
            'actor' => $row->actor === null ? null : [
                'userId' => $row->actor->user_id,
                'fullName' => $row->actor->user_full_name,
            ],
            'changes' => (object) ($row->audit_log_changes ?? []),
            'ipAddress' => $row->audit_log_ip,
            'createdAt' => $row->audit_log_created_at?->toIso8601String(),
        ];
    }
}
