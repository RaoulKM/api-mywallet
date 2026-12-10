<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['admin_id', 'action', 'target_type', 'target_id', 'data', 'ip_address'];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    public static function record(?Admin $admin, string $action, ?Model $target = null, array $data = []): void
    {
        static::create([
            'admin_id' => $admin?->id,
            'action' => $action,
            'target_type' => $target?->getMorphClass(),
            'target_id' => $target?->getKey(),
            'data' => $data,
            'ip_address' => request()?->ip(),
        ]);
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class);
    }
}
