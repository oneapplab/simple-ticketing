<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SimpleTicketMessage extends Model
{
    public const ROLE_CUSTOMER = 'customer';
    public const ROLE_STAFF = 'staff';

    public const TYPE_IMAGE = 'image';
    public const TYPE_FILE = 'file';

    protected $fillable = ['body', 'role', 'type'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SimpleTicket::class);
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }
}
