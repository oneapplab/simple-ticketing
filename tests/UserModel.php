<?php

namespace Tests;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User;

class UserModel extends User
{
    use SoftDeletes;

    protected $table = 'simple_ticket_test_users';
}
