<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class TicketParticipant extends Model
{
    protected $table = 'simple_ticket_participants';

    protected $fillable = ['user_type', 'user_id'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SimpleTicket::class);
    }

    public function user(): MorphTo
    {
        return $this->morphTo();
    }
}
