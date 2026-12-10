<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Transfer extends Model
{
    public const PENDING = 'pending';
    public const COLLECTED = 'collected';
    public const DISBURSING = 'disbursing';
    public const SUCCESSFUL = 'successful';
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';
    public const REFUND_PENDING = 'refund_pending';
    public const REFUNDED = 'refunded';
    public const REFUND_FAILED = 'refund_failed';

    protected $fillable = [
        'reference', 'sender_id', 'recipient_id', 'sender_msisdn', 'recipient_msisdn', 'recipient_name',
        'amount', 'fee', 'currency', 'note', 'status', 'disbursement_attempts', 'failure_reason',
        'collected_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'fee' => 'decimal:2',
            'collected_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function momoOperations(): MorphMany
    {
        return $this->morphMany(MoMoOperation::class, 'operable');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function totalDebited(): string
    {
        return number_format((float) $this->amount + (float) $this->fee, 2, ".", "");
    }
}
