<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BiometricDevice extends Model
{
    protected $fillable = ['user_id', 'device_id', 'device_name', 'secret_hash', 'last_used_at'];

    protected $hidden = ['secret_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /** Issues a new random secret (64 hex chars) for this device and returns it in clear, once. */
    public function rotate(): string
    {
        $secret = bin2hex(random_bytes(32));
        $this->forceFill(['secret_hash' => self::hash($secret)])->save();

        return $secret;
    }

    public function matches(string $secret): bool
    {
        return hash_equals($this->secret_hash, self::hash($secret));
    }

    public static function newSecret(): string
    {
        return Str::lower(bin2hex(random_bytes(32)));
    }
}
