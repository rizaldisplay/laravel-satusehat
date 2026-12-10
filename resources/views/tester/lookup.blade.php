@extends('tester.layout')
@section('title', 'Pencarian')

@section('content')
    <h1>Pencarian NIK &amp; KFA</h1>
    <p class="sub">Cek langsung ke server SatuSehat. Di sandbox, nama ditampilkan tersamar (mis. <i>Ar** Pu**</i>).</p>

    <div class="grid g3">
        @foreach (['patient' => ['Pasien (NIK)', '9271060312000001'], 'practitioner' => ['Nakes (NIK)', '7209061211900001'], 'kfa' => ['Obat KFA (nama obat)', 'paracetamol']] as $t => [$label, $example])
            <form class="card" method="get" action="{{ route('tester.lookup') }}">
                <input type="hidden" name="type" value="{{ $t }}">
                <div class="field">
                    <label>{{ $label }}</label>
                    <input name="q" value="{{ $type === $t ? $query : '' }}" placeholder="contoh: {{ $example }}" required>
                </div>
                <button class="btn">Cari</button>
            </form>
        @endforeach
    </div>

    @if ($error)
        <div class="alert alert-err">{{ $error }}</div>
    @elseif ($result && $type === 'kfa')
        <div class="card">
            <h2>Hasil KFA untuk "{{ $query }}"</h2>
            <table>
                <tr><th>Kode KFA</th><th>Nama</th><th>Bentuk</th><th>Produsen</th></tr>
                @foreach ($result as $item)
                    <tr>
                        <td class="mono">{{ $item['kfa_code'] }}</td>
                        <td>{{ $item['name'] }}</td>
                        <td>{{ $item['dosage_form']['name'] ?? '-' }} <span class="mono muted">{{ $item['dosage_form']['code'] ?? '' }}</span></td>
                        <td>{{ $item['manufacturer'] ?? '-' }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @elseif ($result)
        <div class="card">
            <h2>Ditemukan</h2>
            <dl class="kv">
                <dt>IHS number</dt><dd class="mono"><b>{{ $result['id'] }}</b></dd>
                <dt>Nama</dt><dd>{{ $result['name'][0]['text'] ?? '-' }}</dd>
                @isset($result['gender'])<dt>Jenis kelamin</dt><dd>{{ $result['gender'] }}</dd>@endisset
                @isset($result['birthDate'])<dt>Tanggal lahir</dt><dd>{{ $result['birthDate'] }}</dd>@endisset
            </dl>
            <details style="margin-top:12px"><summary>Resource FHIR lengkap</summary>
                <pre>{{ json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
            </details>
        </div>
    @endif
@endsection
