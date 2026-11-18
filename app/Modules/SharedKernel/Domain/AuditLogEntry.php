<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Domain;

use Illuminate\Database\Eloquent\Model;

final class AuditLogEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'audit_log';

    protected $fillable = [
        'actor_type',
        'actor_id',
        'action',
        'subject_type',
        'subject_id',
        'changes',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'actor_id' => 'integer',
            'subject_id' => 'integer',
            'changes' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
