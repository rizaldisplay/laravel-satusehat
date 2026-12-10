<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'registration_number', 'patient_id', 'practitioner_id', 'location_id',
    'arrived_at', 'in_progress_at', 'finished_at',
    'heart_rate', 'respiratory_rate', 'systolic', 'diastolic', 'temperature', 'weight', 'height',
    'satusehat_encounter_id', 'satusehat_resources', 'sync_status', 'sync_attempts', 'sync_error', 'synced_at',
])]
class Visit extends Model
{
    protected function casts(): array
    {
        return [
            'arrived_at' => 'datetime',
            'in_progress_at' => 'datetime',
            'finished_at' => 'datetime',
            'synced_at' => 'datetime',
            'temperature' => 'float',
            'weight' => 'float',
            'height' => 'float',
            'satusehat_resources' => 'array',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function practitioner(): BelongsTo
    {
        return $this->belongsTo(Practitioner::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(VisitDiagnosis::class)->orderBy('rank');
    }

    public function procedures(): HasMany
    {
        return $this->hasMany(VisitProcedure::class);
    }

    public function medications(): HasMany
    {
        return $this->hasMany(VisitMedication::class);
    }

    public function isSynced(): bool
    {
        return $this->sync_status === 'success' && $this->satusehat_encounter_id !== null;
    }
}
