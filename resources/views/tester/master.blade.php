@extends('tester.layout')
@section('title', 'Master Data')

@section('content')
    <h1>Master Data</h1>
    <p class="sub">Lokasi didaftarkan ke SatuSehat; pasien dan nakes dicocokkan ke IHS number berdasarkan NIK.</p>

    {{-- Lokasi --}}
    <div class="card">
        <h2>Lokasi (ruang / poli)</h2>
        <form method="post" action="{{ route('tester.locations.store') }}" class="row" style="margin-bottom:14px">
            @csrf
            <div><label>Kode</label><input name="code" placeholder="POLI-GIGI" value="{{ old('code') }}" required></div>
            <div><label>Nama</label><input name="name" placeholder="Poli Gigi" value="{{ old('name') }}" required></div>
            <div><label>Keterangan</label><input name="description" value="{{ old('description') }}"></div>
            <div class="shrink"><button class="btn">Daftarkan ke SatuSehat</button></div>
        </form>
        <table>
            <tr><th>Kode</th><th>Nama</th><th>ID SatuSehat</th><th></th></tr>
            @forelse ($locations as $l)
                <tr>
                    <td class="mono">{{ $l->code }}</td>
                    <td>{{ $l->name }}</td>
                    <td class="mono">{!! $l->satusehat_id ? e($l->satusehat_id) : '<span class="badge b-warn">Belum terdaftar</span>' !!}</td>
                    <td>
                        @unless ($l->satusehat_id)
                            <form method="post" action="{{ route('tester.locations.register', $l) }}">@csrf<button class="btn btn-sm btn-ghost">Daftarkan</button></form>
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">Belum ada lokasi.</td></tr>
            @endforelse
        </table>
    </div>

    <div class="grid g2">
        {{-- Pasien --}}
        <div class="card">
            <h2>Pasien</h2>
            <form method="post" action="{{ route('tester.patients.store') }}" style="margin-bottom:14px">
                @csrf
                <div class="row">
                    <div><label>NIK</label><input name="nik" maxlength="16" placeholder="9271060312000001" required></div>
                    <div><label>Nama</label><input name="name" required></div>
                </div>
                <div class="row" style="margin-top:10px">
                    <div><label>No. RM</label><input name="medical_record_number"></div>
                    <div><label>Jenis kelamin</label>
                        <select name="gender"><option value="">-</option><option value="male">Laki-laki</option><option value="female">Perempuan</option></select>
                    </div>
                    <div><label>Tgl lahir</label><input type="date" name="birth_date"></div>
                </div>
                <button class="btn" style="margin-top:10px">Simpan &amp; cari IHS</button>
            </form>
            <table>
                <tr><th>Nama / NIK</th><th>IHS</th><th></th></tr>
                @forelse ($patients as $p)
                    <tr>
                        <td>{{ $p->name }}<br><span class="mono muted">{{ $p->nik }}</span></td>
                        <td class="mono">{!! $p->ihs_number ? e($p->ihs_number) : '<span class="badge b-warn">Belum ada</span>' !!}</td>
                        <td>@unless ($p->ihs_number)<form method="post" action="{{ route('tester.patients.resolve', $p) }}">@csrf<button class="btn btn-sm btn-ghost">Cari IHS</button></form>@endunless</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="muted">Belum ada pasien.</td></tr>
                @endforelse
            </table>
        </div>

        {{-- Nakes --}}
        <div class="card">
            <h2>Tenaga kesehatan</h2>
            <form method="post" action="{{ route('tester.practitioners.store') }}" style="margin-bottom:14px">
                @csrf
                <div class="row">
                    <div><label>NIK</label><input name="nik" maxlength="16" placeholder="7209061211900001" required></div>
                    <div><label>Nama</label><input name="name" required></div>
                </div>
                <button class="btn" style="margin-top:10px">Simpan &amp; cari IHS</button>
            </form>
            <table>
                <tr><th>Nama / NIK</th><th>IHS</th><th></th></tr>
                @forelse ($practitioners as $p)
                    <tr>
                        <td>{{ $p->name }}<br><span class="mono muted">{{ $p->nik }}</span></td>
                        <td class="mono">{!! $p->ihs_number ? e($p->ihs_number) : '<span class="badge b-warn">Belum ada</span>' !!}</td>
                        <td>@unless ($p->ihs_number)<form method="post" action="{{ route('tester.practitioners.resolve', $p) }}">@csrf<button class="btn btn-sm btn-ghost">Cari IHS</button></form>@endunless</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="muted">Belum ada nakes.</td></tr>
                @endforelse
            </table>
        </div>
    </div>
@endsection
