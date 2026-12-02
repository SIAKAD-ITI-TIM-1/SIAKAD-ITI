<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Writes the audit trail (FR-014, SEC-007).
 *
 * Every write endpoint records one row here, and nothing else writes to `audit_logs`:
 *
 *   auth.login_succeeded, auth.login_failed   a sign-in, and a refused one
 *   auth.logged_out                           the token was revoked
 *   auth.password_changed                     a password was replaced
 *   student.created|updated|deleted           student records
 *   lecturer.created|updated|deleted          lecturer records
 *   course.created|updated|deleted            courses
 *   class.created|deleted                     classes
 *   academic_period.updated                   the running academic period
 *   krs.item_added|item_removed|submitted     the study plan
 *
 * A role change has no endpoint in the contract, so it has no action yet.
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

    public const ACTION_LOGGED_OUT = 'auth.logged_out';

    public const ACTION_STUDENT_CREATED = 'student.created';

    public const ACTION_STUDENT_UPDATED = 'student.updated';

    public const ACTION_STUDENT_DELETED = 'student.deleted';

    public const ACTION_LECTURER_CREATED = 'lecturer.created';

    public const ACTION_LECTURER_UPDATED = 'lecturer.updated';

    public const ACTION_LECTURER_DELETED = 'lecturer.deleted';

    public const ACTION_COURSE_CREATED = 'course.created';

    public const ACTION_COURSE_UPDATED = 'course.updated';

    public const ACTION_COURSE_DELETED = 'course.deleted';

    public const ACTION_CLASS_CREATED = 'class.created';

    public const ACTION_CLASS_DELETED = 'class.deleted';

    public const ACTION_PERIOD_UPDATED = 'academic_period.updated';

    public const ACTION_KRS_ITEM_ADDED = 'krs.item_added';

    public const ACTION_KRS_ITEM_REMOVED = 'krs.item_removed';

    public const ACTION_KRS_SUBMITTED = 'krs.submitted';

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
     * Record a sign-out. The token is revoked first, so the actor comes from the
     * request that still carried it.
     */
    public function loggedOut(User $user, ?string $ip): void
    {
        $this->record(
            action: self::ACTION_LOGGED_OUT,
            entity: 'auth',
            entityId: $user->user_id,
            actorId: $user->user_id,
            changes: [],
            ip: $ip,
        );
    }

    /**
     * Record one change to a stored record: a create, an update, or a delete.
     *
     * The caller hands over the request, so every row gets the actor and the IP without
     * each controller repeating it. Only the field *names* travel into the payload — a
     * name can sit in a report, while the NIM, the address, or the password behind it
     * cannot. `entity` follows the first word of the action, so `student.created` is
     * filed under `student`.
     *
     * @param  array<string, string>  $details  facts that are not in the body, e.g. which item was removed
     */
    public function stateChanged(Request $request, string $action, ?string $entityId, array $details = []): void
    {
        $changes = ['fields' => array_keys($request->all())];

        if ($details !== []) {
            $changes['details'] = $details;
        }

        $this->record(
            action: $action,
            entity: explode('.', $action)[0],
            entityId: $entityId,
            actorId: $request->user()?->user_id,
            changes: $changes,
            ip: $request->ip(),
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
