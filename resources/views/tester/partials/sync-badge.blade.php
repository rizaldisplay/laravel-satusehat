@php($map = ['success' => ['b-ok', 'Terkirim'], 'failed' => ['b-err', 'Gagal'], 'pending' => ['b-warn', 'Belum dikirim']])
@php([$cls, $label] = $map[$status] ?? ['b-info', $status])
<span class="badge {{ $cls }}">{{ $label }}</span>
