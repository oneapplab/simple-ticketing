<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Database\Eloquent\Model;

class SimpleTicket extends Model
{
    protected $fillable = [
        'title', 'body', 'name', 'email',
        'phone', 'priority', 'category',
        'file'
    ];

    public function referTicket() {
        return $this->hasOne(SimpleTicket::class, 'refer_ticket_id');
    }

    public function ticketReplies() {
        return $this->where('refer_ticket_id', $this->id);
    }

    public static function makeNew(array $data, $userId = null, $referId = null) {
        $st = new self($data);
        if(!empty($userId)) {
            $st->user_id = $userId;
        }

        if(!empty($referId)) {
            $st->referTicket()->associate($referId);
        }
        $st->save();
        return $st;
    }
}
