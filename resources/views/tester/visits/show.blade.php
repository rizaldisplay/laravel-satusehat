@extends('tester.layout')
@section('title', $visit->registration_number)

@section('content')
    <div class="row" style="align-items:center; margin-bottom:18px">
        <div>
            <h1>{{ $visit->registration_number }} @include('tester.partials.sync-badge', ['status' => $visit->sync_status])</h1>
            <span class="muted">{{ $visit->patient->name }} · {{ $visit->location->name }} · {{ $visit->arrived_at->format('d/m/Y H:i') }}</span>
        </div>
        <div class="shrink actions">
            @unless ($visit->isSynced())
                <form method="post" action="{{ route('tester.visits.sync', $visit) }}">@csrf<button class="btn">Kirim ke SatuSehat</button></form>
            @endunless
            @if ($visit->satusehat_resources)
                <form method="post" action="{{ route('tester.visits.verify', $visit) }}">@csrf<button class="btn btn-ghost">Verifikasi di server SatuSehat</button></form>
            @endif
        </div>
    </div>

    @if ($visit->sync_status === 'failed' && $visit->sync_error)
        <div class="alert alert-err"><b>Pengiriman terakhir gagal</b> (percobaan ke-{{ $visit->sync_attempts }}):<br>{{ $visit->sync_error }}</div>
    @endif

    @if ($verification)
        <div class="card">
            <h2>Hasil verifikasi (dibaca langsung dari server SatuSehat)</h2>
            <table>
                <tr><th>Resource</th><th>ID SatuSehat</th><th>Status</th><th>Isi di server</th></tr>
                @foreach ($verification as $r)
                    <tr>
                        <td>{{ $r['type'] }}</td>
                        <td class="mono">{{ $r['id'] }}</td>
                        <td><span class="badge {{ $r['found'] ? 'b-ok' : 'b-err' }}">{{ $r['found'] ? 'Ada' : 'Tidak ada' }}</span></td>
                        <td>{{ $r['summary'] }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    <div class="grid g2">
        <div class="card">
            <h2>Data kunjungan</h2>
            <dl class="kv">
                <dt>Pasien</dt><dd>{{ $visit->patient->name }} <span class="mono muted">{{ $visit->patient->ihs_number ?? 'IHS belum ada' }}</span></dd>
                <dt>Dokter</dt><dd>{{ $visit->practitioner->name }} <span class="mono muted">{{ $visit->practitioner->ihs_number ?? 'IHS belum ada' }}</span></dd>
                <dt>Lokasi</dt><dd>{{ $visit->location->name }}</dd>
                <dt>Datang</dt><dd>{{ $visit->arrived_at->format('d/m/Y H:i') }}</dd>
                <dt>Diperiksa</dt><dd>{{ $visit->in_progress_at?->format('d/m/Y H:i') ?? '-' }}</dd>
                <dt>Selesai</dt><dd>{{ $visit->finished_at?->format('d/m/Y H:i') ?? '-' }}</dd>
                <dt>Tanda vital</dt>
                <dd>
                    Nadi {{ $visit->heart_rate ?? '-' }} · Napas {{ $visit->respiratory_rate ?? '-' }} ·
                    TD {{ $visit->systolic ?? '-' }}/{{ $visit->diastolic ?? '-' }} · Suhu {{ $visit->temperature ?? '-' }} ·
                    BB {{ $visit->weight ?? '-' }} · TB {{ $visit->height ?? '-' }}
                </dd>
            </dl>
        </div>
        <div class="card">
            <h2>Status SatuSehat</h2>
            <dl class="kv">
                <dt>Status</dt><dd>@include('tester.partials.sync-badge', ['status' => $visit->sync_status])</dd>
                <dt>Encounter ID</dt><dd class="mono">{{ $visit->satusehat_encounter_id ?? '-' }}</dd>
                <dt>Terkirim</dt><dd>{{ $visit->synced_at?->format('d/m/Y H:i:s') ?? '-' }}</dd>
                <dt>Jumlah percobaan</dt><dd>{{ $visit->sync_attempts }}</dd>
                @foreach ($visit->satusehat_resources ?? [] as $type => $ids)
                    <dt>{{ $type }}</dt><dd>{{ count($ids) }}</dd>
                @endforeach
            </dl>
        </div>
    </div>

    <div class="grid g3">
        <div class="card">
            <h2>Diagnosis</h2>
            @forelse ($visit->diagnoses as $d)
                <div><span class="mono">{{ $d->code }}</span> {{ $d->display }}</div>
            @empty <span class="muted">-</span> @endforelse
        </div>
        <div class="card">
            <h2>Tindakan</h2>
            @forelse ($visit->procedures as $p)
                <div><span class="mono">{{ $p->code }}</span> {{ $p->display }}</div>
            @empty <span class="muted">-</span> @endforelse
        </div>
        <div class="card">
            <h2>Obat</h2>
            @forelse ($visit->medications as $m)
                <div><b>{{ $m->name }}</b><br><span class="muted">{{ $m->dosage_text }} · {{ $m->quantity }} {{ $m->quantity_unit }}</span></div>
            @empty <span class="muted">-</span> @endforelse
        </div>
    </div>

    <div class="card">
        <details>
            <summary>{{ $visit->isSynced() ? 'Bundle FHIR (pratinjau, disusun ulang dari data lokal)' : 'Bundle FHIR yang akan dikirim' }}</summary>
            <p class="muted">Referensi <span class="mono">urn:uuid:…</span> berganti setiap kali dibuka; ID final diberikan oleh SatuSehat.</p>
            <pre>{{ json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
        </details>
    </div>
@endsection
