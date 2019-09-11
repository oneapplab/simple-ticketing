<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Database\Eloquent\Model;

class SimpleTicket extends Model
{
    protected $fillable = [
        'title', 'description', 'email', 'phone'
    ];
}
