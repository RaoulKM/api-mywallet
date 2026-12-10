<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'first_name', 'last_name', 'phone', 'email', 'birth_date', 'id_document_type',
        'id_document_number', 'avatar_path', 'pin', 'status', 'phone_verified_at', 'locale',
    ];

    protected $hidden = ['pin', 'id_document_number'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'pin' => 'hashed',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'pin_locked_until' => 'datetime',
            'sensitive_ops_locked_until' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (User $u) => $u->uuid ??= (string) Str::uuid());
    }

    public function getAuthPassword(): string
    {
        return $this->pin;
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function checkPin(string $pin): bool
    {
        return Hash::check($pin, $this->pin);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function sensitiveOpsLocked(): bool
    {
        return $this->sensitive_ops_locked_until && $this->sensitive_ops_locked_until->isFuture();
    }

    public function savingsAccounts(): HasMany
    {
        return $this->hasMany(SavingsAccount::class);
    }

    public function savingsTransactions(): HasMany
    {
        return $this->hasMany(SavingsTransaction::class);
    }

    public function sentTransfers(): HasMany
    {
        return $this->hasMany(Transfer::class, 'sender_id');
    }

    public function receivedTransfers(): HasMany
    {
        return $this->hasMany(Transfer::class, 'recipient_id');
    }
}
