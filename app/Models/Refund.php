<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Refund extends Model
{
    protected $fillable = [
        'reference', 'transfer_id', 'user_id', 'msisdn', 'amount', 'currency', 'status',
        'attempts', 'reason', 'initiated_by_admin_id', 'completed_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'completed_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function momoOperations(): MorphMany
    {
        return $this->morphMany(MoMoOperation::class, 'operable');
    }
}
