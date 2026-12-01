@php
    $port = request()->getPort();
    $host = fn ($role) => "http://{$role}.restoku.localhost:{$port}";
    $panels = [
        ['key' => 'kasir', 'label' => 'Kasir', 'icon' => 'bi-cup-straw', 'url' => $host('kasir') . '/pos'],
        ['key' => 'waiter', 'label' => 'Waiter', 'icon' => 'bi-person-badge', 'url' => $host('waiter') . '/waiter'],
        ['key' => 'bar', 'label' => 'Bar (Barista)', 'icon' => 'bi-cup-hot', 'url' => $host('bar') . '/tickets/barista'],
        ['key' => 'kitchen', 'label' => 'Kitchen', 'icon' => 'bi-fire', 'url' => $host('kitchen') . '/tickets/kitchen'],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Simulasi · Restoku</title>
    @include('partials.head-assets')
    <style>
        html, body { height: 100%; margin: 0; background: var(--ink-900); }
        .sim-bar { height: 36px; color: #fff; display: flex; align-items: center; gap: 12px; padding: 0 12px; font-size: .85rem; }
        .sim-grid { height: calc(100% - 36px); display: grid; grid-template-columns: 1fr 1fr; grid-template-rows: 1fr 1fr; gap: 6px; padding: 0 6px 6px; }
        .sim-panel { background: #fff; border-radius: 10px; overflow: hidden; display: flex; flex-direction: column; min-height: 0; }
        .sim-head { background: var(--ink-800); color: #fff; font-size: .8rem; font-weight: 700; padding: 4px 10px; display: flex; justify-content: space-between; align-items: center; }
        .sim-head button { font-size: .7rem; padding: 0 6px; }
        .sim-frame { flex: 1; min-height: 0; position: relative; overflow: hidden; }
        /* Render each app at desktop size and scale it into the quarter. */
        .sim-frame iframe { border: 0; width: 160%; height: 160%; transform: scale(.625); transform-origin: 0 0; position: absolute; inset: 0; }
    </style>
</head>
<body>
    <div class="sim-bar">
        <strong>Simulasi Restoku</strong>
        <span class="opacity-75">Kamu = pelanggan. Pesan lewat chat ke waiter, atau scan QR meja:</span>
        <a class="text-warning" href="{{ $qrUrl }}" target="_blank">{{ $qrTable }} (QR)</a>
    </div>
    <div class="sim-grid">
        @foreach($panels as $p)
            <section class="sim-panel">
                <div class="sim-head">
                    <span><i class="bi {{ $p['icon'] }} me-1"></i>{{ $p['label'] }}</span>
                    <button type="button" class="btn btn-sm btn-outline-light" onclick="document.getElementById('f-{{ $p['key'] }}').src = document.getElementById('f-{{ $p['key'] }}').src">↻</button>
                </div>
                <div class="sim-frame"><iframe id="f-{{ $p['key'] }}" src="{{ $p['url'] }}" title="{{ $p['label'] }}"></iframe></div>
            </section>
        @endforeach
    </div>
</body>
</html>
