<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MoMoApiLog extends Model
{
    protected $table = 'momo_api_logs';
    public $timestamps = false;

    protected $fillable = [
        'momo_operation_id', 'product', 'method', 'endpoint', 'request_body',
        'response_status', 'response_body', 'duration_ms', 'direction',
    ];

    protected function casts(): array
    {
        return ['request_body' => 'array', 'response_body' => 'array', 'created_at' => 'datetime'];
    }

    public function operation()
    {
        return $this->belongsTo(MoMoOperation::class, 'momo_operation_id');
    }
}
