<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\KrsMessageService;
use App\Support\AuditAction;
use App\Support\Concerns\NarrowsByScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The conversation inside one KRS (CR-2026-10 §5, BR-T1-007, issue #170).
 *
 * Two accounts may reach a thread and nobody else: the student the plan belongs to, and the
 * advisor whose reach covers that student's study programme. The boundary is written as a
 * scope, not as a list of role names, so a role an admin builds tomorrow narrows exactly like
 * the built-in one it copies — and when `student_periods` arrives in M04 the advisor side
 * narrows from "the programme" to "this student's advisor" by changing one line here.
 *
 * A student asking for a plan that is not theirs is answered 404, the same as a plan that
 * does not exist: `KrsService::owned` already refuses to confirm another student's plan, and a
 * message thread is not the place to start telling them it is there.
 */
class KrsMessageController extends Controller
{
    use NarrowsByScope;

    public function __construct(
        private readonly KrsMessageService $messages,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /krs/{krsId}/messages — the whole thread, oldest first.
     */
    public function index(Request $request, string $krsId): JsonResponse
    {
        [$krs, $refusal] = $this->reachable($request, $krsId, 'krs.messages.view');

        if ($refusal !== null) {
            return $refusal;
        }

        $rows = $this->messages->thread($krs->krs_id);

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->messages->present($row), $rows),
            'List retrieved successfully',
            200,
            ['totalItems' => count($rows)],
        );
    }

    /**
     * POST /krs/{krsId}/messages — add one message to the thread.
     *
     * The contract answers 200 here, not 201: the body carries the stored message, and the
     * frontend re-renders the thread from it.
     */
    public function store(Request $request, string $krsId): JsonResponse
    {
        [$krs, $refusal] = $this->reachable($request, $krsId, 'krs.messages.send');

        if ($refusal !== null) {
            return $refusal;
        }

        $input = $request->validate([
            'body' => ['required', 'string', 'max:'.KrsMessageService::MAX_LENGTH],
        ]);

        $body = trim((string) $input['body']);

        // `required` accepts a line of spaces. The table refuses it as well, but that would
        // surface as a 500; this is the answer the contract names for a bad body.
        if ($body === '') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'body', 'message' => 'Pesan tidak boleh kosong'],
            ]);
        }

        $row = $this->messages->send($krs->krs_id, (string) $request->user()->user_id, $body);

        $this->audit->stateChanged($request, AuditAction::KRS_MESSAGE_SENT, $row->krs_message_id, [
            'krsId' => $krs->krs_id,
        ]);

        return ApiResponse::ok($this->messages->present($row), 'Message sent successfully', 200);
    }

    /**
     * The plan this call is about, or the answer to send instead.
     *
     * A caller holding a student record is treated as that student and nothing else: their
     * own plan, or 404. A caller without one is staff, and the matrix decides how far their
     * code reaches.
     *
     * @return array{0: object|null, 1: JsonResponse|null} plan, refusal
     */
    private function reachable(Request $request, string $krsId, string $code): array
    {
        $krs = DB::table('krs')->where('krs_id', $krsId)->first();

        if ($krs === null) {
            return [null, ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada')];
        }

        $own = DB::table('students')->where('student_user_id', $request->user()->user_id)->first();

        if ($own !== null) {
            return $own->student_id === $krs->krs_student_id
                ? [$krs, null]
                : [null, ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada')];
        }

        $student = DB::table('students')->where('student_id', $krs->krs_student_id)->first();

        if ($student === null) {
            return [null, ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada')];
        }

        if (! $this->reachesProgramme($request->user(), $code, $student->student_study_program_id)) {
            return [null, ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini')];
        }

        return [$krs, null];
    }
}
