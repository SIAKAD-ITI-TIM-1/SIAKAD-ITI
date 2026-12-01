<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;

/**
 * Writes the audit trail (FR-014, SEC-007).
 *
 * Only three sign-in related events exist so far; the KRS and grade events
 * (`krs.submitted`, `krs.validated`, `grade.updated`) arrive with their modules and
 * call the same `record()` method.
 *
 * Two rules the methods below enforce, so no caller has to remember them:
 *
 * 1. A password or a token never reaches the table. The payload only says that a
 *    password changed, not what it was.
 * 2. A failed sign-in has no proven actor, so the row keeps `audit_log_user_id` empty
 *    and stores a keyed hash of the identifier instead of the NIM or NIDN itself.
 */
class AuditService
{
    public const ACTION_LOGIN_SUCCEEDED = 'auth.login_succeeded';

    public const ACTION_LOGIN_FAILED = 'auth.login_failed';

    public const ACTION_PASSWORD_CHANGED = 'auth.password_changed';

    /** IPv6 needs up to 45 characters; the column is sized for that. */
    private const MAX_IP_LENGTH = 45;

    /**
     * Record a sign-in that passed the credential check.
     */
    public function loginSucceeded(User $user, ?string $ip): void
    {
        $this->record(
            action: self::ACTION_LOGIN_SUCCEEDED,
            entity: 'auth',
            entityId: $user->user_id,
            actorId: $user->user_id,
            changes: [],
            ip: $ip,
        );
    }

    /**
     * Record a sign-in that failed. The identifier is hashed with the application key,
     * so the same attempt can be spotted twice without storing who it was.
     */
    public function loginFailed(string $identifier, ?string $ip): void
    {
        $this->record(
            action: self::ACTION_LOGIN_FAILED,
            entity: 'auth',
            entityId: null,
            actorId: null,
            changes: [
                'reason' => 'AUTHENTICATION_FAILED',
                'identifierDigest' => $this->digest($identifier),
            ],
            ip: $ip,
        );
    }

    /**
     * Record a password change. The payload deliberately holds no password, old or new.
     */
    public function passwordChanged(User $user, ?string $ip): void
    {
        $this->record(
            action: self::ACTION_PASSWORD_CHANGED,
            entity: 'user',
            entityId: $user->user_id,
            actorId: $user->user_id,
            changes: ['field' => 'user_password_hash', 'changed' => true],
            ip: $ip,
        );
    }

    /**
     * Keyed hash of a login identifier. The application key is the salt, so the digest
     * cannot be reversed by hashing a list of NIMs from another machine.
     */
    public function digest(string $identifier): string
    {
        return hash_hmac('sha256', $identifier, (string) config('app.key'));
    }

    /**
     * Insert one row. `audit_log_id` and `audit_log_created_at` come from the database
     * defaults, so a row always carries the time the database saw it.
     *
     * @param  array<string, mixed>  $changes
     */
    private function record(
        string $action,
        string $entity,
        ?string $entityId,
        ?string $actorId,
        array $changes,
        ?string $ip,
    ): void {
        $log = new AuditLog;
        $log->forceFill([
            'audit_log_user_id' => $actorId,
            'audit_log_action' => $action,
            'audit_log_entity' => $entity,
            'audit_log_entity_id' => $entityId,
            'audit_log_changes' => $changes,
            'audit_log_ip' => $ip === null ? null : substr($ip, 0, self::MAX_IP_LENGTH),
        ]);

        $log->save();
    }
}
