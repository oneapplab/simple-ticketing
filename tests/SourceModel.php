<?php

namespace Tests;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SourceModel extends Model
{
    use HasUuids;

    protected $table = 'simple_ticket_test_sources';
}
