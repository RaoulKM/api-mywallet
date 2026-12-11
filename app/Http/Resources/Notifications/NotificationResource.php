<?php

namespace App\Http\Resources\Notifications;

use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $meta = Notifier::TYPES[$this->type] ?? ['icon' => 'bell', 'tone' => 'info'];

        return [
            'id' => $this->id,
            'type' => $this->type,
            'category' => $this->category,
            'icon' => $meta['icon'],
            'tone' => $meta['tone'],
            ...Notifier::render($this->resource),
            'reference' => $this->reference,
            'params' => $this->data,
            'read' => $this->read_at !== null,
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}
