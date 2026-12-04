<?php

namespace Yeknava\SimpleTicketing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Yeknava\SimpleTicketing\SimpleTicketMessage;

/** @mixin SimpleTicketMessage */
class TicketMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'body' => $this->body,
            'type' => $this->type,
            'role' => $this->role,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
