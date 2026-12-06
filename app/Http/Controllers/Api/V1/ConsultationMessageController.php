<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\ConsultationMessageService;
use App\Support\AuditAction;
use App\Support\Concerns\NarrowsByScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The conversation inside one consultation session (ERD T55, CR-2026-10 Paket D, issue #171).
 *
 * Two accounts reach a thread and nobody else: the student the session belongs to, and the
 * advisor the session names. The row already names the advisor, so the programme a
 * `SELF`-scoped `consultations.messages.*` grant covers adds nothing here — a lecturer who
 * merely shares the programme is refused, which is what SEC-004 asks of a private
 * conversation.
 *
 * A student asking for a session that is not theirs is answered 404, the same as a session
 * that does not exist, so the question "did I write to my advisor" cannot be used to find out
 * whether someone else wrote to theirs.
 */
class ConsultationMessageController extends Controller
{
    use NarrowsByScope;

    public function __construct(
        private readonly ConsultationMessageService $messages,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /consultations/{consultationId}/messages — the whole thread, oldest first.
     */
    public function index(Request $request, string $consultationId): JsonResponse
    {
        [$consultation, $refusal] = $this->reachable($request, $consultationId, 'consultations.messages.view');

        if ($refusal !== null) {
            return $refusal;
        }

        $rows = $this->messages->thread($consultation->consultation_id);

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->messages->present($row), $rows),
            'List retrieved successfully',
            200,
            ['totalItems' => count($rows)],
        );
    }

    /**
     * POST /consultations/{consultationId}/messages — write one message into the thread.
     *
     * The contract answers 200 here, not 201: the body carries the stored message and the
     * frontend re-renders the thread from it, exactly as the KRS conversation does.
     */
    public function store(Request $request, string $consultationId): JsonResponse
    {
        [$consultation, $refusal] = $this->reachable($request, $consultationId, 'consultations.messages.send');

        if ($refusal !== null) {
            return $refusal;
        }

        $input = $request->validate([
            'body' => ['required', 'string', 'max:'.ConsultationMessageService::MAX_LENGTH],
        ]);

        $body = trim((string) $input['body']);

        // `required` accepts a line of spaces. The table refuses it too, but that would surface
        // as a 500; this is the answer the contract names for a bad body.
        if ($body === '') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'body', 'message' => 'Pesan tidak boleh kosong'],
            ]);
        }

        $row = $this->messages->send(
            $consultation->consultation_id,
            (string) $request->user()->user_id,
            $body,
        );

        $this->audit->stateChanged($request, AuditAction::CONSULTATION_MESSAGE_SENT, $row->consultation_message_id, [
            'consultationId' => $consultation->consultation_id,
        ]);

        return ApiResponse::ok($this->messages->present($row), 'Message sent successfully', 200);
    }

    /**
     * The session this call is about, or the answer to send instead.
     *
     * @return array{0: object|null, 1: JsonResponse|null} session, refusal
     */
    private function reachable(Request $request, string $consultationId, string $code): array
    {
        $consultation = $this->messages->consultation($consultationId);

        if ($consultation === null) {
            return [null, ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada')];
        }

        $userId = (string) $request->user()->user_id;

        $student = DB::table('students')->where('student_user_id', $userId)->first();

        if ($student !== null) {
            return $student->student_id === $consultation->consultation_student_id
                ? [$consultation, null]
                : [null, ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada')];
        }

        $lecturer = DB::table('lecturers')->where('lecturer_user_id', $userId)->first();

        if ($lecturer !== null) {
            return $lecturer->lecturer_id === $consultation->consultation_advisor_lecturer_id
                ? [$consultation, null]
                : [null, ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini')];
        }

        // Nobody without a student or a lecturer record holds these two codes, but a role an
        // admin builds tomorrow may; `reachesProgramme` is what answers for them.
        $programId = DB::table('students')
            ->where('student_id', $consultation->consultation_student_id)
            ->value('student_study_program_id');

        return $this->reachesProgramme($request->user(), $code, $programId === null ? null : (string) $programId)
            ? [$consultation, null]
            : [null, ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini')];
    }
}
