<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Database\Eloquent\Model;

class SimpleTicket extends Model
{
    const STATUS_OPEN = 'open';
    const STATUS_IN_PROGRESS = 'in_progress';
    const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'title', 'body', 'name', 'email',
        'phone', 'priority', 'category',
        'file'
    ];

    public function referTicket() {
        return $this->belongsTo(SimpleTicket::class, 'refer_ticket_id');
    }

    public function ticketReplies() {
        return $this->where('refer_ticket_id', $this->id);
    }

    public static function makeNew(array $data, $userId = null, $referId = null) {
        $st = new self($data);
        $st->status = self::STATUS_OPEN;

        if(!empty($userId)) {
            $st->user_id = $userId;
        }

        if(!empty($referId)) {
            $st->referTicket()->associate($referId);
            $st->status = self::STATUS_IN_PROGRESS;
        }
        
        $st->save();

        return $st;
    }

    public function close() :self {
        $this->status = self::STATUS_CLOSED;
        $this->save();

        return $this;
    }
}
