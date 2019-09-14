<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Database\Eloquent\Model;

class SimpleTicket extends Model
{
    protected $fillable = [
        'title', 'body', 'email', 'phone',
        'priority', 'category'
    ];

    public static function makeNew(array $data, $userId = null, $refer = null) {
        $st = new self($data);
        if(!empty($user)) {
            $st->user_id = $userId;
        }

        if(!empty($refer)) {
            $st->refer_ticket_id = $refer;
        }
        $st->save();
        return $st;
    }
}
