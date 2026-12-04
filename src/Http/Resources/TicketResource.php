<?php

namespace Yeknava\SimpleTicketing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Yeknava\SimpleTicketing\SimpleTicket;

/** @mixin SimpleTicket */
class TicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'title' => $this->title,
            'status' => $this->status->value,
            'category' => $this->category,
            'priority' => $this->priority,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            $this->mergeWhen($request->routeIs('simple-tickets.staff.*'), fn () => [
                'contact' => ['name' => $this->name, 'email' => $this->email, 'phone' => $this->phone],
                'assignee_id' => $this->assignee_id,
            ]),
        ];
    }
}
