<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The conversation inside one consultation session (ERD T55, CR-2026-10 Paket D).
 *
 * The student and the advisor write into the same table, so a row is a message and its sender
 * is an account, not a role — the same shape `krs_messages` took for the plan conversation.
 * Which account may reach a thread is decided by the controller; this class stores and reads,
 * and keeps `consultations.last_post_at` in step so the advisor's queue sorts by itself.
 */
class ConsultationMessageService
{
    /**
     * Longest body the table's check constraint accepts.
     */
    public const MAX_LENGTH = 2000;

    /**
     * The session, or null when the id names nothing.
     */
    public function consultation(string $consultationId): ?object
    {
        return DB::table('consultations')->where('consultation_id', $consultationId)->first();
    }

    /**
     * Every message in the session, oldest first.
     *
     * Two rows can share a second, so the id breaks the tie; it is a ULID and sorts by the
     * moment it was minted.
     *
     * @return list<object>
     */
    public function thread(string $consultationId): array
    {
        return $this->rows()
            ->where('consultation_message_consultation_id', $consultationId)
            ->orderBy('consultation_message_created_at')
            ->orderBy('consultation_message_id')
            ->get()
            ->all();
    }

    /**
     * Write one message, move the session's last-post time, and answer the stored row.
     */
    public function send(string $consultationId, string $senderUserId, string $body): object
    {
        $id = 'csm_'.Str::ulid();
        $sentAt = now();

        DB::table('consultation_messages')->insert([
            'consultation_message_id' => $id,
            'consultation_message_consultation_id' => $consultationId,
            'consultation_message_sender_user_id' => $senderUserId,
            'consultation_message_body' => $body,
            'consultation_message_created_at' => $sentAt,
        ]);

        DB::table('consultations')
            ->where('consultation_id', $consultationId)
            ->update(['consultation_last_post_at' => $sentAt]);

        return $this->rows()->where('consultation_message_id', $id)->first();
    }

    /**
     * The shape of `ConsultationMessage` in docs/openapi.yaml.
     *
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'consultationMessageId' => $row->consultation_message_id,
            'consultationId' => $row->consultation_message_consultation_id,
            'senderUserId' => $row->consultation_message_sender_user_id,
            'senderName' => $row->user_full_name,
            'body' => $row->consultation_message_body,
            'createdAt' => date(DATE_ATOM, strtotime((string) $row->consultation_message_created_at)),
        ];
    }

    /**
     * The row plus the sender's name, which the frontend shows beside every bubble.
     */
    private function rows(): Builder
    {
        return DB::table('consultation_messages')
            ->join('users', 'user_id', '=', 'consultation_message_sender_user_id')
            ->select([
                'consultation_message_id',
                'consultation_message_consultation_id',
                'consultation_message_sender_user_id',
                'consultation_message_body',
                'consultation_message_created_at',
                'user_full_name',
            ]);
    }
}
