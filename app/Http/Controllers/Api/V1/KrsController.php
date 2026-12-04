<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\KrsService;
use App\Support\AuditAction;
use App\Support\Concerns\NarrowsByScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * KRS: the study plan of one student in the running period.
 *
 * A student reads their own plan: the account carries the student record, so the read
 * resolves that record. A staff account has no plan of its own, and since CR-2026-08.3 it
 * names the student it wants with `studentId`. Who may name somebody else is decided by the
 * matrix — a scope wider than SELF for `krs.view` — not by a list of role names, so a role an
 * admin creates tomorrow behaves like the built-in one it copies. Reading someone else's plan
 * never opens a draft: only the student's own first read does that, so a staff read cannot
 * change the data it is looking at.
 */
class KrsController extends Controller
{
    use NarrowsByScope;

    public function __construct(
        private readonly KrsService $krs,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /krs — the plan for the running period, opened as a draft on the first read.
     */
    public function current(Request $request): JsonResponse
    {
        [$student, $refusal, $own] = $this->target($request);

        if ($refusal !== null) {
            return $refusal;
        }

        $period = $this->krs->activePeriod();

        if ($period === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Belum ada periode akademik yang aktif');
        }

        $row = $own
            ? $this->krs->currentOrCreate($student, $period)
            : $this->krs->find($student, $period);

        if ($row === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        return ApiResponse::ok($this->krs->present($row), 'Data retrieved successfully', 200);
    }

    /**
     * GET /krs/history — every period this student has a plan for, newest first.
     */
    public function history(Request $request): JsonResponse
    {
        [$student, $refusal] = $this->target($request);

        if ($refusal !== null) {
            return $refusal;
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
     * Which student record this read is about, or the answer to send instead.
     *
     * CR-2026-08.3: a staff caller names the student with `studentId`. Omitting it is not
     * "read my own" for an account that has no student record — that would answer 404 and
     * leave the caller guessing — so a staff-only account without the parameter is told 422
     * and the field name. A student is refused 403 when they try to name somebody else: the
     * "own data only" rule has no exception.
     *
     * @return array{0: object|null, 1: JsonResponse|null, 2: bool} student, refusal, own
     */
    private function target(Request $request): array
    {
        $user = $request->user();
        $mayName = $this->reachesEveryRow($user, 'krs.view');
        $wanted = $request->query('studentId');

        if (! is_string($wanted) || $wanted === '') {
            $own = $this->krs->student($user);

            if ($own !== null) {
                return [$own, null, true];
            }

            if ($mayName) {
                return [null, ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                    ['field' => 'studentId', 'message' => 'Parameter studentId wajib untuk role ini.'],
                ]), false];
            }

            return [null, ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada'), false];
        }

        if (! $mayName) {
            return [null, ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini'), false];
        }

        $student = DB::table('students')->where('student_id', $wanted)->first();

        if ($student === null) {
            return [null, ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada'), false];
        }

        // Naming another student is one thing; naming one outside the programmes the caller's
        // `krs.view` reaches is another, and the answer is a refusal rather than an empty plan.
        if (! $this->reachesProgramme($user, 'krs.view', $student->student_study_program_id)) {
            return [null, ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini'), false];
        }

        return [$student, null, false];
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
            'parity' => ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'classId', 'message' => 'Kelas ini di luar paritas NRP untuk semester ini; pemilihannya perlu persetujuan pembimbing akademik.'],
            ]),
            'prerequisite' => ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                [
                    'field' => 'classId',
                    'message' => 'Mata kuliah prasyarat '.$result['required']['courseCode']
                        .' (minimal '.$result['required']['minGradeLetter'].') belum lulus.',
                ],
            ]),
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

        if ($result['status'] === 'empty') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'items', 'message' => 'KRS belum berisi mata kuliah.'],
            ]);
        }

        // CR-2026-10 Paket B: a class whose seats are gone refuses the whole plan, and
        // the answer names the courses so the student knows what to drop.
        if ($result['status'] === 'full') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'items', 'message' => 'Kelas sudah penuh: '.implode(', ', $result['full']).'.'],
            ]);
        }

        if ($result['status'] === 'locked') {
            return ApiResponse::error('STATE_CONFLICT', 409, 'KRS tidak dapat diubah pada status saat ini');
        }

        if ($result['status'] === 'not_approved') {
            return ApiResponse::error('STATE_CONFLICT', 409, 'KRS memuat mata kuliah semester atas yang belum disetujui pembimbing akademik');
        }

        if ($result['status'] === 'window_closed') {
            return ApiResponse::error('STATE_CONFLICT', 409, 'Jendela pengisian KRS sudah ditutup');
        }

        $fresh = DB::table('krs')->where('krs_id', $krs->krs_id)->first();

        $this->audit->stateChanged($request, AuditAction::KRS_SUBMITTED, $krs->krs_id);

        return ApiResponse::ok($this->krs->present($fresh), 'KRS submitted successfully', 200);
    }

    /**
     * POST /krs/{krsId}/advisor-approval — the advisor decides on the plan that needs
     * permission: a course from a semester above the student's own (BR-031) and a class
     * outside the NRP parity in the first four semesters (BR-030).
     *
     * The contract gives this action to ACADEMIC_ADVISOR alone, so an administrator who
     * validates plans has no approval of their own. A validated plan is answered 422: the
     * contract declares no 409 for this endpoint, and the decision belongs to a plan that
     * is still on its way to validation.
     */
    public function advisorApproval(Request $request, string $krsId): JsonResponse
    {
        $input = $request->validate([
            'decision' => ['required', 'string', Rule::in([KrsService::DECISION_APPROVED, KrsService::DECISION_REJECTED])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        // The approval records a lecturer, so an advisor account without a lecturer record
        // has nothing to write and is answered like a missing record (same as validate()).
        $lecturerId = DB::table('lecturers')
            ->where('lecturer_user_id', $request->user()->user_id)
            ->value('lecturer_id');

        if ($lecturerId === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $result = $this->krs->decide($krsId, $lecturerId, $input['decision'], $input['note'] ?? null);

        if ($result === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result === 'locked') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'krsId', 'message' => 'KRS sudah divalidasi sehingga persetujuan tidak dapat diberikan.'],
            ]);
        }

        $fresh = DB::table('krs')->where('krs_id', $krsId)->first();

        $this->audit->stateChanged(
            $request,
            $input['decision'] === KrsService::DECISION_APPROVED
                ? AuditAction::KRS_ADVISOR_APPROVED
                : AuditAction::KRS_ADVISOR_REJECTED,
            $krsId,
            ['decision' => $input['decision']],
        );

        return ApiResponse::ok($this->krs->present($fresh), 'KRS advisor approval recorded successfully', 200);
    }

    /**
     * POST /krs/{krsId}/validate — the advisor approves a submitted plan.
     */
    public function validate(Request $request, string $krsId): JsonResponse
    {
        $lecturerId = DB::table('lecturers')
            ->where('lecturer_user_id', $request->user()->user_id)
            ->value('lecturer_id');

        if ($lecturerId === null && ! $this->reachesEveryRow($request->user(), 'krs.validate')) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $result = $this->krs->validate($krsId, $lecturerId);

        if ($result === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result === 'locked') {
            return ApiResponse::error('STATE_CONFLICT', 409, 'KRS tidak dapat diubah pada status saat ini');
        }

        $fresh = DB::table('krs')->where('krs_id', $krsId)->first();

        $this->audit->stateChanged($request, AuditAction::KRS_VALIDATED, $krsId);

        return ApiResponse::ok($this->krs->present($fresh), 'KRS validated successfully', 200);
    }

    /**
     * POST /krs/{krsId}/unvalidate — the validation is cancelled and the plan returns
     * to its owner, which also gives the seats back (CR-2026-10 Paket B).
     */
    public function unvalidate(Request $request, string $krsId): JsonResponse
    {
        $result = $this->krs->unvalidate($krsId);

        if ($result === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result === 'locked') {
            return ApiResponse::error('STATE_CONFLICT', 409, 'KRS tidak dapat diubah pada status saat ini');
        }

        $fresh = DB::table('krs')->where('krs_id', $krsId)->first();

        $this->audit->stateChanged($request, AuditAction::KRS_UNVALIDATED, $krsId);

        return ApiResponse::ok($this->krs->present($fresh), 'KRS validation cancelled successfully', 200);
    }
}
