<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['medical_record_number', 'nik', 'name', 'gender', 'birth_date', 'ihs_number', 'bpjs_number', 'phone'])]
class Patient extends Model
{
    protected function casts(): array
    {
        return ['birth_date' => 'date'];
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }
}
