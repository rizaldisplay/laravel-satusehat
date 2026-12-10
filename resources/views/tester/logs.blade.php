@extends('tester.layout')
@section('title', 'Log Request')

@section('content')
    <h1>Log Request SatuSehat</h1>
    <p class="sub">Setiap request ke SatuSehat beserta balasan aslinya. Klik baris untuk melihat isi.</p>

    <div class="card">
        @forelse ($logs as $log)
            @php($ok = $log->status && $log->status < 400)
            <details style="border-bottom:1px solid var(--line); padding:8px 0">
                <summary>
                    <span class="badge {{ $ok ? 'b-ok' : 'b-err' }}">{{ $log->status ?? 'ERR' }}</span>
                    <span class="mono">{{ $log->method }}</span>
                    <span class="mono">{{ \Illuminate\Support\Str::limit($log->url, 110) }}</span>
                    <span class="muted"> · {{ $log->duration_ms }} ms · {{ \Illuminate\Support\Carbon::parse($log->created_at)->format('d/m/Y H:i:s') }}</span>
                </summary>
                <div class="grid g2" style="margin-top:10px">
                    <div><label>Request</label><pre>{{ $log->request ? json_encode(json_decode($log->request), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '(tanpa body)' }}</pre></div>
                    <div><label>Response</label><pre>{{ ($j = json_decode((string) $log->response)) !== null ? json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $log->response }}</pre></div>
                </div>
            </details>
        @empty
            <p class="muted">Belum ada log.</p>
        @endforelse
        <div class="pagination">{{ $logs->links('tester.partials.pagination') }}</div>
    </div>
@endsection
