<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The conversation inside one KRS (ERD T18, CR-2026-10 §5).
 *
 * The student and their academic advisor write into the same table, so a row is a message
 * and its sender is an account, not a role. Which account may reach a thread is decided by
 * the controller from the permission matrix; this class only stores and reads rows.
 */
class KrsMessageService
{
    /**
     * Longest body the table's check constraint accepts. Stated once here so the rule the
     * form shows, the validator enforces, and the constraint keeps cannot drift apart.
     */
    public const MAX_LENGTH = 2000;

    /**
     * Every message in the plan, oldest first.
     *
     * Two rows can share a second, so the id breaks the tie. The id is a ULID, which sorts by
     * the moment it was minted, so the answer stays the order the messages were written.
     *
     * @return list<object>
     */
    public function thread(string $krsId): array
    {
        return $this->rows()
            ->where('krs_message_krs_id', $krsId)
            ->orderBy('krs_message_created_at')
            ->orderBy('krs_message_id')
            ->get()
            ->all();
    }

    /**
     * Write one message and answer the stored row, with the sender's name already joined.
     */
    public function send(string $krsId, string $senderUserId, string $body): object
    {
        $id = 'krm_'.Str::ulid();

        DB::table('krs_messages')->insert([
            'krs_message_id' => $id,
            'krs_message_krs_id' => $krsId,
            'krs_message_sender_user_id' => $senderUserId,
            'krs_message_body' => $body,
            'krs_message_created_at' => now(),
        ]);

        return $this->rows()->where('krs_message_id', $id)->first();
    }

    /**
     * The shape of `KrsMessage` in docs/openapi.yaml.
     */
    public function present(object $row): array
    {
        return [
            'krsMessageId' => $row->krs_message_id,
            'krsId' => $row->krs_message_krs_id,
            'senderUserId' => $row->krs_message_sender_user_id,
            'senderName' => $row->user_full_name,
            'body' => $row->krs_message_body,
            'createdAt' => date(DATE_ATOM, strtotime((string) $row->krs_message_created_at)),
        ];
    }

    /**
     * The row plus the sender's name, which the frontend shows beside every bubble.
     */
    private function rows(): Builder
    {
        return DB::table('krs_messages')
            ->join('users', 'user_id', '=', 'krs_message_sender_user_id')
            ->select([
                'krs_message_id',
                'krs_message_krs_id',
                'krs_message_sender_user_id',
                'krs_message_body',
                'krs_message_created_at',
                'user_full_name',
            ]);
    }
}
