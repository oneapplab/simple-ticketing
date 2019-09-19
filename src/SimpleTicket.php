<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Database\Eloquent\Model;

class SimpleTicket extends Model
{
    protected $fillable = [
        'title', 'body', 'name', 'email',
        'phone', 'priority', 'category'
    ];

    public static function makeNew(array $data, $userId = null, $referId = null) {
        $st = new self($data);
        if(!empty($user)) {
            $st->user_id = $userId;
        }

        if(!empty($referId)) {
            $st->refer_ticket_id = $referId;
        }
        $st->save();
        return $st;
    }
}
