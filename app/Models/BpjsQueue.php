<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'kodebooking', 'channel', 'faskes_type', 'jenispasien', 'patient_id', 'visit_id',
    'nomorkartu', 'nik', 'nohp', 'norm', 'tanggalperiksa', 'kodepoli', 'namapoli', 'kodedokter', 'namadokter',
    'jampraktek', 'jeniskunjungan', 'nomorreferensi', 'keluhan', 'nomorantrean', 'angkaantrean', 'estimasidilayani',
    'status', 'last_taskid', 'checked_in_at', 'called_at', 'served_at', 'cancelled_at', 'cancel_reason',
    'bpjs_sync_status', 'bpjs_sync_error',
])]
class BpjsQueue extends Model
{
    protected $table = 'bpjs_queues';

    public const ACTIVE = ['waiting', 'checked_in', 'called'];

    protected function casts(): array
    {
        return [
            'tanggalperiksa' => 'date:Y-m-d',
            'angkaantrean' => 'integer',
            'estimasidilayani' => 'integer',
            'jeniskunjungan' => 'integer',
            'last_taskid' => 'integer',
            'checked_in_at' => 'datetime',
            'called_at' => 'datetime',
            'served_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function scopeForSlot(Builder $query, string $tanggal, string $kodePoli, ?string $kodeDokter = null): Builder
    {
        return $query->whereDate('tanggalperiksa', $tanggal)
            ->where('kodepoli', $kodePoli)
            ->when($kodeDokter !== null && $kodeDokter !== '', fn ($q) => $q->where('kodedokter', $kodeDokter));
    }

    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->where('status', '!=', 'cancelled');
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }
}
