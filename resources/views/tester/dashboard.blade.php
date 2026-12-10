@extends('tester.layout')
@section('title', 'Dashboard')

@section('content')
    <h1>Dashboard Integrasi</h1>
    <p class="sub">Status koneksi ke SatuSehat dan ringkasan data uji coba.</p>

    <div class="card">
        <h2>Koneksi SatuSehat</h2>
        @if ($connection['ok'])
            <dl class="kv">
                <dt>Status</dt><dd><span class="badge b-ok">Tersambung</span> token valid</dd>
                <dt>Environment</dt><dd>{{ config('satusehat.env') }}</dd>
                <dt>Server FHIR</dt><dd class="mono">{{ $fhirUrl }}</dd>
                <dt>Organisasi</dt><dd>{{ $connection['organization'] }}</dd>
                <dt>Organization ID</dt><dd class="mono">{{ $connection['organization_id'] }}</dd>
            </dl>
        @else
            <p><span class="badge b-err">Gagal tersambung</span></p>
            <p class="mono">{{ $connection['error'] }}</p>
            <p class="muted">Periksa SATUSEHAT_CLIENT_ID, SATUSEHAT_CLIENT_SECRET, SATUSEHAT_ORGANIZATION_ID dan SATUSEHAT_ENV di file .env.</p>
        @endif
    </div>

    <div class="grid g4">
        @foreach ($counts as $label => $num)
            <div class="card stat"><div class="num">{{ $num }}</div><div class="lbl">{{ $label }}</div></div>
        @endforeach
    </div>

    <div class="grid g2">
        <div class="card">
            <h2>Status pengiriman kunjungan</h2>
            <table>
                <tr><td>@include('tester.partials.sync-badge', ['status' => 'success'])</td><td><a href="{{ route('tester.visits.index', ['status' => 'success']) }}">{{ $syncCounts['success'] ?? 0 }}</a></td></tr>
                <tr><td>@include('tester.partials.sync-badge', ['status' => 'pending'])</td><td><a href="{{ route('tester.visits.index', ['status' => 'pending']) }}">{{ $syncCounts['pending'] ?? 0 }}</a></td></tr>
                <tr><td>@include('tester.partials.sync-badge', ['status' => 'failed'])</td><td><a href="{{ route('tester.visits.index', ['status' => 'failed']) }}">{{ $syncCounts['failed'] ?? 0 }}</a></td></tr>
            </table>
        </div>
        <div class="card">
            <h2>Langkah uji coba</h2>
            <ol style="margin:0; padding-left:18px">
                <li>Daftarkan ruang/poli di <a href="{{ route('tester.master') }}">Master Data</a>.</li>
                <li>Tambahkan pasien &amp; nakes (IHS dicari otomatis dari NIK).</li>
                <li>Buat <a href="{{ route('tester.visits.create') }}">kunjungan baru</a> dan kirim.</li>
                <li>Buka detail kunjungan, klik <b>Verifikasi</b> untuk membaca ulang data dari server SatuSehat.</li>
            </ol>
        </div>
    </div>

    <div class="card">
        <h2>Kunjungan terbaru</h2>
        @forelse ($recentVisits as $v)
            @if ($loop->first)<table><tr><th>No. Registrasi</th><th>Pasien</th><th>Selesai</th><th>Status</th></tr>@endif
            <tr>
                <td><a href="{{ route('tester.visits.show', $v) }}">{{ $v->registration_number }}</a></td>
                <td>{{ $v->patient->name }}</td>
                <td>{{ $v->finished_at?->format('d/m/Y H:i') ?? '-' }}</td>
                <td>@include('tester.partials.sync-badge', ['status' => $v->sync_status])</td>
            </tr>
            @if ($loop->last)</table>@endif
        @empty
            <p class="muted">Belum ada kunjungan.</p>
        @endforelse
    </div>
@endsection
