<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'kfa_code', 'name', 'form_code', 'form_name', 'dosage_text',
    'frequency', 'period', 'period_unit', 'dose', 'dose_unit', 'quantity', 'quantity_unit',
    'satusehat_medication_id', 'satusehat_request_id',
])]
class VisitMedication extends Model
{
    protected function casts(): array
    {
        return ['dose' => 'float', 'quantity' => 'float'];
    }
}
