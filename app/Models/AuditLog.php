<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line in the audit trail. Rows are only ever inserted, never updated.
 *
 * There is no `updated_at` column because nothing is supposed to change a row after
 * it is written; `audit_log_created_at` carries the database default.
 */
#[Fillable(['audit_log_user_id', 'audit_log_action', 'audit_log_entity',
    'audit_log_entity_id', 'audit_log_changes', 'audit_log_ip'])]
class AuditLog extends Model
{
    protected $table = 'audit_logs';

    protected $primaryKey = 'audit_log_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /**
     * The user who did the action, or null when the action has no proven actor
     * (a failed sign-in, for example).
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'audit_log_user_id', 'user_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audit_log_changes' => 'array',
            'audit_log_created_at' => 'datetime',
        ];
    }
}
