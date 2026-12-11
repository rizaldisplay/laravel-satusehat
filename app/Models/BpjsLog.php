<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['service', 'method', 'url', 'status', 'code', 'request', 'response', 'duration_ms', 'created_at'])]
class BpjsLog extends Model
{
    protected $table = 'bpjs_logs';

    public $timestamps = false;
}
