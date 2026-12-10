<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Uji Coba') · SatuSehat Tester</title>
    <style>
        :root {
            --bg: #f5f6f8; --panel: #fff; --ink: #1d2433; --muted: #667085; --line: #e3e6eb;
            --brand: #0f766e; --brand-soft: #e6f4f2; --ok: #15803d; --ok-soft: #e8f6ed;
            --warn: #b45309; --warn-soft: #fdf3e4; --err: #b42318; --err-soft: #fdecea;
            --radius: 8px; --mono: ui-monospace, SFMono-Regular, Consolas, monospace;
        }
        * { box-sizing: border-box; }
        body { margin: 0; font: 14px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink); background: var(--bg); }
        a { color: var(--brand); text-decoration: none; }
        a:hover { text-decoration: underline; }
        .shell { display: grid; grid-template-columns: 220px 1fr; min-height: 100vh; }
        nav { background: #12312e; color: #cfe3e0; padding: 20px 14px; }
        nav .brand { color: #fff; font-weight: 700; font-size: 16px; margin: 0 8px 4px; }
        nav .env { margin: 0 8px 20px; font-size: 12px; }
        nav a { display: block; padding: 8px 10px; border-radius: 6px; color: #cfe3e0; margin-bottom: 2px; }
        nav a:hover { background: rgba(255,255,255,.08); text-decoration: none; }
        nav a.active { background: rgba(255,255,255,.14); color: #fff; font-weight: 600; }
        main { padding: 28px 32px; max-width: 1200px; width: 100%; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        h2 { font-size: 16px; margin: 0 0 12px; }
        .sub { color: var(--muted); margin: 0 0 22px; }
        .card { background: var(--panel); border: 1px solid var(--line); border-radius: var(--radius); padding: 18px 20px; margin-bottom: 18px; }
        .grid { display: grid; gap: 18px; }
        .g2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .g3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .g4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        @media (max-width: 900px) { .shell { grid-template-columns: 1fr; } .g2, .g3, .g4 { grid-template-columns: 1fr; } }
        .stat .num { font-size: 26px; font-weight: 700; }
        .stat .lbl { color: var(--muted); font-size: 13px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: var(--muted); font-weight: 600; }
        tr:last-child td { border-bottom: 0; }
        .mono { font-family: var(--mono); font-size: 12.5px; }
        .muted { color: var(--muted); }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; }
        .b-ok { background: var(--ok-soft); color: var(--ok); }
        .b-warn { background: var(--warn-soft); color: var(--warn); }
        .b-err { background: var(--err-soft); color: var(--err); }
        .b-info { background: var(--brand-soft); color: var(--brand); }
        .alert { padding: 12px 14px; border-radius: var(--radius); margin-bottom: 18px; border: 1px solid; }
        .alert-ok { background: var(--ok-soft); color: var(--ok); border-color: #bfe5cb; }
        .alert-err { background: var(--err-soft); color: var(--err); border-color: #f5c2bd; }
        .alert ul { margin: 6px 0 0; padding-left: 18px; }
        label { display: block; font-size: 12.5px; font-weight: 600; margin-bottom: 4px; }
        input, select, textarea { width: 100%; padding: 8px 10px; border: 1px solid #cfd4dc; border-radius: 6px; font: inherit; background: #fff; }
        input:focus, select:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }
        .field { margin-bottom: 12px; }
        .row { display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap; }
        .row > * { flex: 1; min-width: 120px; }
        .row > .shrink { flex: 0 0 auto; min-width: 0; }
        .btn { display: inline-block; padding: 8px 14px; border-radius: 6px; border: 1px solid var(--brand); background: var(--brand); color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .btn:hover { filter: brightness(1.08); text-decoration: none; }
        .btn-ghost { background: #fff; color: var(--brand); }
        .btn-sm { padding: 4px 10px; font-size: 12.5px; }
        .btn-danger { background: #fff; color: var(--err); border-color: #f5c2bd; }
        pre { background: #0f1720; color: #d7e2ee; padding: 14px; border-radius: var(--radius); overflow: auto; max-height: 520px; font-family: var(--mono); font-size: 12px; margin: 0; }
        details summary { cursor: pointer; font-weight: 600; }
        .actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .kv { display: grid; grid-template-columns: 170px 1fr; gap: 6px 12px; }
        .kv dt { color: var(--muted); }
        .kv dd { margin: 0; }
        .pagination { margin-top: 12px; }
        .pagination nav { background: none; padding: 0; }
        .kfa-results { border: 1px solid var(--line); border-radius: 6px; max-height: 220px; overflow: auto; margin-top: 4px; display: none; background: #fff; }
        .kfa-results div { padding: 6px 10px; cursor: pointer; border-bottom: 1px solid var(--line); }
        .kfa-results div:hover { background: var(--brand-soft); }
        fieldset { border: 1px solid var(--line); border-radius: var(--radius); padding: 12px 14px; margin: 0 0 12px; }
        legend { font-weight: 600; padding: 0 6px; }
    </style>
</head>
<body>
<div class="shell">
    <nav>
        <div class="brand">SatuSehat Tester</div>
        <div class="env">
            @php($env = config('satusehat.env'))
            <span class="badge {{ $env === 'production' ? 'b-err' : 'b-warn' }}">{{ strtoupper($env) }}</span>
        </div>
        <a href="{{ route('tester.dashboard') }}" class="{{ request()->routeIs('tester.dashboard') ? 'active' : '' }}">Dashboard</a>
        <a href="{{ route('tester.lookup') }}" class="{{ request()->routeIs('tester.lookup') ? 'active' : '' }}">Pencarian NIK &amp; KFA</a>
        <a href="{{ route('tester.master') }}" class="{{ request()->routeIs('tester.master') ? 'active' : '' }}">Master Data</a>
        <a href="{{ route('tester.visits.create') }}" class="{{ request()->routeIs('tester.visits.create') ? 'active' : '' }}">+ Kunjungan Baru</a>
        <a href="{{ route('tester.visits.index') }}" class="{{ request()->routeIs('tester.visits.index', 'tester.visits.show') ? 'active' : '' }}">Daftar Kunjungan</a>
        <a href="{{ route('tester.logs') }}" class="{{ request()->routeIs('tester.logs') ? 'active' : '' }}">Log Request</a>
    </nav>
    <main>
        @if (session('success'))
            <div class="alert alert-ok">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-err">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-err">Periksa kembali isian:
                <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        @yield('content')
    </main>
</div>
@stack('scripts')
</body>
</html>
