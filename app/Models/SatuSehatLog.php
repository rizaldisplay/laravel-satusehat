<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['method', 'url', 'status', 'request', 'response', 'duration_ms', 'created_at'])]
class SatuSehatLog extends Model
{
    protected $table = 'satusehat_logs';

    public $timestamps = false;
}
