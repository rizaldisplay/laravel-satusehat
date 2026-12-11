<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nik', 'name', 'ihs_number', 'bpjs_doctor_code'])]
class Practitioner extends Model
{
    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }
}
