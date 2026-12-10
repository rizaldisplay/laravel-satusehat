@extends('tester.layout')
@section('title', 'Kunjungan Baru')

@php
    $fmt = fn ($c) => $c->format('Y-m-d\TH:i');
    $diagnoses = old('diagnoses', [['code' => 'J06.9', 'display' => 'Acute upper respiratory infection, unspecified'], [], []]);
    $procedures = old('procedures', [['code' => '89.7', 'display' => 'General physical examination'], []]);
    $medications = old('medications', [[
        'kfa_code' => '93015366', 'name' => 'Paracetamol 500 mg Tablet (PARACETAMOL TABLET 500 MG, STRIP)',
        'form_code' => 'BS066', 'form_name' => 'Tablet', 'dosage_text' => '3 x 1 tablet sesudah makan',
        'frequency' => 3, 'period' => 1, 'period_unit' => 'd', 'dose' => 1, 'dose_unit' => 'TAB', 'quantity' => 10, 'quantity_unit' => 'TAB',
    ], []]);
    $vs = old('vital_signs', ['heart_rate' => 82, 'respiratory_rate' => 20, 'systolic' => 120, 'diastolic' => 80, 'temperature' => 36.8, 'weight' => 65, 'height' => 170]);
@endphp

@section('content')
    <h1>Kunjungan Rawat Jalan Baru</h1>
    <p class="sub">Form sudah terisi contoh data. Ubah seperlunya, lalu simpan. Waktu dalam {{ config('app.timezone') }}.</p>

    @if ($patients->isEmpty() || $practitioners->isEmpty() || $locations->isEmpty())
        <div class="alert alert-err">Lengkapi dulu <a href="{{ route('tester.master') }}">Master Data</a>: minimal 1 pasien, 1 nakes, dan 1 lokasi yang sudah terdaftar di SatuSehat.</div>
    @endif

    <form method="post" action="{{ route('tester.visits.store') }}">
        @csrf
        <div class="card">
            <h2>Pendaftaran</h2>
            <div class="row">
                <div><label>No. registrasi</label><input name="registration_number" value="{{ old('registration_number', $nextRegistration) }}" required></div>
                <div><label>Pasien</label>
                    <select name="patient_id" required>
                        @foreach ($patients as $p)
                            <option value="{{ $p->id }}" @selected(old('patient_id') == $p->id)>{{ $p->name }} — {{ $p->ihs_number ?? 'IHS belum ada' }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label>Dokter / nakes</label>
                    <select name="practitioner_id" required>
                        @foreach ($practitioners as $p)
                            <option value="{{ $p->id }}" @selected(old('practitioner_id') == $p->id)>{{ $p->name }} — {{ $p->ihs_number ?? 'IHS belum ada' }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label>Lokasi</label>
                    <select name="location_id" required>
                        @foreach ($locations as $l)
                            <option value="{{ $l->id }}" @selected(old('location_id') == $l->id)>{{ $l->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="row" style="margin-top:10px">
                <div><label>Datang (arrived)</label><input type="datetime-local" name="arrived_at" value="{{ old('arrived_at', $fmt(now()->subMinutes(60))) }}" required></div>
                <div><label>Mulai diperiksa (in-progress)</label><input type="datetime-local" name="in_progress_at" value="{{ old('in_progress_at', $fmt(now()->subMinutes(45))) }}"></div>
                <div><label>Selesai (finished)</label><input type="datetime-local" name="finished_at" value="{{ old('finished_at', $fmt(now()->subMinutes(10))) }}"></div>
            </div>
        </div>

        <div class="card">
            <h2>Tanda vital</h2>
            <div class="row">
                @foreach (['heart_rate' => 'Nadi (x/mnt)', 'respiratory_rate' => 'Napas (x/mnt)', 'systolic' => 'Sistol (mmHg)', 'diastolic' => 'Diastol (mmHg)', 'temperature' => 'Suhu (°C)', 'weight' => 'BB (kg)', 'height' => 'TB (cm)'] as $f => $label)
                    <div><label>{{ $label }}</label><input type="number" step="any" name="vital_signs[{{ $f }}]" value="{{ $vs[$f] ?? '' }}"></div>
                @endforeach
            </div>
        </div>

        <div class="grid g2">
            <div class="card">
                <h2>Diagnosis ICD-10 <span class="muted" style="font-weight:400">(baris 1 = utama)</span></h2>
                @foreach ($diagnoses as $i => $d)
                    <div class="row" style="margin-bottom:8px">
                        <div style="flex:0 0 100px"><input name="diagnoses[{{ $i }}][code]" placeholder="Kode" value="{{ $d['code'] ?? '' }}"></div>
                        <div><input name="diagnoses[{{ $i }}][display]" placeholder="Nama diagnosis" value="{{ $d['display'] ?? '' }}"></div>
                    </div>
                @endforeach
            </div>
            <div class="card">
                <h2>Tindakan ICD-9-CM</h2>
                @foreach ($procedures as $i => $p)
                    <div class="row" style="margin-bottom:8px">
                        <div style="flex:0 0 100px"><input name="procedures[{{ $i }}][code]" placeholder="Kode" value="{{ $p['code'] ?? '' }}"></div>
                        <div><input name="procedures[{{ $i }}][display]" placeholder="Nama tindakan" value="{{ $p['display'] ?? '' }}"></div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card">
            <h2>Resep obat (KFA)</h2>
            <p class="muted" style="margin-top:-6px">Ketik nama obat di kolom "Cari obat KFA", lalu pilih dari daftar. Baris yang kosong diabaikan.</p>
            @foreach ($medications as $i => $m)
                <fieldset class="med-row">
                    <legend>Obat {{ $i + 1 }}</legend>
                    <div class="field" style="position:relative">
                        <label>Cari obat KFA</label>
                        <input class="kfa-search" placeholder="mis. amoxicillin" autocomplete="off">
                        <div class="kfa-results"></div>
                    </div>
                    <div class="row">
                        <div style="flex:0 0 120px"><label>Kode KFA</label><input name="medications[{{ $i }}][kfa_code]" data-k="kfa_code" value="{{ $m['kfa_code'] ?? '' }}"></div>
                        <div style="flex:3"><label>Nama obat</label><input name="medications[{{ $i }}][name]" data-k="name" value="{{ $m['name'] ?? '' }}"></div>
                        <div style="flex:0 0 90px"><label>Kode bentuk</label><input name="medications[{{ $i }}][form_code]" data-k="form_code" value="{{ $m['form_code'] ?? '' }}"></div>
                        <div style="flex:0 0 110px"><label>Bentuk</label><input name="medications[{{ $i }}][form_name]" data-k="form_name" value="{{ $m['form_name'] ?? '' }}"></div>
                    </div>
                    <div class="row" style="margin-top:8px">
                        <div style="flex:3"><label>Aturan pakai</label><input name="medications[{{ $i }}][dosage_text]" value="{{ $m['dosage_text'] ?? '' }}" placeholder="3 x 1 tablet sesudah makan"></div>
                        <div><label>Frekuensi</label><input type="number" name="medications[{{ $i }}][frequency]" value="{{ $m['frequency'] ?? '' }}"></div>
                        <div><label>Per</label><input type="number" name="medications[{{ $i }}][period]" value="{{ $m['period'] ?? 1 }}"></div>
                        <div><label>Satuan</label>
                            <select name="medications[{{ $i }}][period_unit]">
                                @foreach (['d' => 'hari', 'h' => 'jam', 'wk' => 'minggu', 'mo' => 'bulan'] as $u => $ul)
                                    <option value="{{ $u }}" @selected(($m['period_unit'] ?? 'd') === $u)>{{ $ul }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div><label>Dosis</label><input type="number" step="any" name="medications[{{ $i }}][dose]" value="{{ $m['dose'] ?? '' }}"></div>
                        <div><label>Sat. dosis</label><input name="medications[{{ $i }}][dose_unit]" value="{{ $m['dose_unit'] ?? 'TAB' }}"></div>
                        <div><label>Jumlah</label><input type="number" step="any" name="medications[{{ $i }}][quantity]" value="{{ $m['quantity'] ?? '' }}"></div>
                        <div><label>Sat. jumlah</label><input name="medications[{{ $i }}][quantity_unit]" value="{{ $m['quantity_unit'] ?? 'TAB' }}"></div>
                    </div>
                </fieldset>
            @endforeach
            <p class="muted" style="margin:0">Satuan dosis/jumlah memakai kode HL7 orderableDrugForm, mis. <span class="mono">TAB</span>, <span class="mono">CAP</span>, <span class="mono">BOTTLE</span>.</p>
        </div>

        <div class="card">
            <label style="display:flex; gap:8px; align-items:center; font-weight:400; margin-bottom:12px">
                <input type="checkbox" name="send_now" value="1" style="width:auto" checked>
                Langsung kirim ke SatuSehat setelah disimpan (butuh waktu "Selesai" dan minimal 1 diagnosis)
            </label>
            <button class="btn">Simpan kunjungan</button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.med-row').forEach(row => {
    const input = row.querySelector('.kfa-search');
    const box = row.querySelector('.kfa-results');
    let timer;
    input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 3) { box.style.display = 'none'; return; }
        timer = setTimeout(async () => {
            box.style.display = 'block';
            box.innerHTML = '<div class="muted">Mencari…</div>';
            try {
                const res = await fetch('{{ route('tester.kfa') }}?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
                const items = await res.json();
                box.innerHTML = '';
                if (!res.ok || !items.length) { box.innerHTML = '<div class="muted">Tidak ditemukan.</div>'; return; }
                items.forEach(it => {
                    const el = document.createElement('div');
                    el.textContent = it.kfa_code + ' — ' + it.name;
                    el.addEventListener('click', () => {
                        for (const k of ['kfa_code', 'name', 'form_code', 'form_name']) {
                            row.querySelector('[data-k="' + k + '"]').value = it[k] ?? '';
                        }
                        box.style.display = 'none';
                        input.value = '';
                    });
                    box.appendChild(el);
                });
            } catch (e) {
                box.innerHTML = '<div class="muted">Gagal mencari: ' + e.message + '</div>';
            }
        }, 350);
    });
});
</script>
@endpush
