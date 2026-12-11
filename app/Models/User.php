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

    /** Checks the PIN with the shared lockout (login, balance reveal): N failures lock it for X minutes. */
    public function attemptPin(string $pin): bool
    {
        if ($this->pin_locked_until?->isFuture()) {
            throw new \App\Exceptions\ApiException('PIN_LOCKED', ['time' => $this->pin_locked_until->format('H:i')]);
        }
        if (! $this->checkPin($pin)) {
            $attempts = $this->pin_failed_attempts + 1;
            $this->forceFill([
                'pin_failed_attempts' => $attempts,
                'pin_locked_until' => $attempts >= config('mywallet.pin.max_attempts') ? now()->addMinutes(config('mywallet.pin.lock_minutes')) : null,
            ])->save();

            return false;
        }
        $this->forceFill(['pin_failed_attempts' => 0, 'pin_locked_until' => null])->save();

        return true;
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

    public function appNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class);
    }

    public function biometricDevices(): HasMany
    {
        return $this->hasMany(BiometricDevice::class);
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
