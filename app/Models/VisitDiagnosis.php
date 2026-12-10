<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'display', 'rank', 'satusehat_id'])]
class VisitDiagnosis extends Model
{
    protected $table = 'visit_diagnoses';
}
