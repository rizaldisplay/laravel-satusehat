@extends('tester.layout')
@section('title', 'Kunjungan')

@section('content')
    <div class="row" style="align-items:center; margin-bottom:18px">
        <div><h1>Daftar Kunjungan</h1></div>
        <div class="shrink"><a class="btn" href="{{ route('tester.visits.create') }}">+ Kunjungan Baru</a></div>
    </div>

    <div class="actions" style="margin-bottom:12px">
        @foreach (['' => 'Semua', 'success' => 'Terkirim', 'pending' => 'Belum dikirim', 'failed' => 'Gagal'] as $s => $label)
            <a class="btn btn-sm {{ request('status', '') === $s ? '' : 'btn-ghost' }}" href="{{ route('tester.visits.index', array_filter(['status' => $s])) }}">{{ $label }}</a>
        @endforeach
    </div>

    <div class="card">
        <table>
            <tr><th>No. Registrasi</th><th>Pasien</th><th>Dokter</th><th>Lokasi</th><th>Datang</th><th>Status</th><th>Encounter ID</th></tr>
            @forelse ($visits as $v)
                <tr>
                    <td><a href="{{ route('tester.visits.show', $v) }}">{{ $v->registration_number }}</a></td>
                    <td>{{ $v->patient->name }}</td>
                    <td>{{ $v->practitioner->name }}</td>
                    <td>{{ $v->location->name }}</td>
                    <td>{{ $v->arrived_at->format('d/m/Y H:i') }}</td>
                    <td>@include('tester.partials.sync-badge', ['status' => $v->sync_status])</td>
                    <td class="mono">{{ $v->satusehat_encounter_id ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Belum ada kunjungan.</td></tr>
            @endforelse
        </table>
        <div class="pagination">{{ $visits->links('tester.partials.pagination') }}</div>
    </div>
@endsection
