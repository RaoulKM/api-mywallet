<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class SavingsAccount extends Model
{
    public const TYPE_LIBRE = 'libre';
    public const TYPE_BLOQUEE = 'bloquee';

    protected $fillable = [
        'user_id', 'name', 'type', 'balance', 'currency', 'goal_amount', 'unlock_date',
        'auto_deposit_enabled', 'auto_deposit_amount', 'auto_deposit_day', 'next_auto_deposit_on', 'status', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'goal_amount' => 'decimal:2',
            'auto_deposit_amount' => 'decimal:2',
            'auto_deposit_enabled' => 'boolean',
            'unlock_date' => 'date',
            'next_auto_deposit_on' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (SavingsAccount $s) => $s->uuid ??= (string) Str::uuid());
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(SavingsTransaction::class);
    }

    public function isLocked(): bool
    {
        return $this->type === self::TYPE_BLOQUEE && $this->unlock_date && $this->unlock_date->isFuture();
    }

    public function progressPercent(): ?int
    {
        if (! $this->goal_amount || (float) $this->goal_amount <= 0) {
            return null;
        }

        return (int) min(100, floor((float) $this->balance * 100 / (float) $this->goal_amount));
    }
}
