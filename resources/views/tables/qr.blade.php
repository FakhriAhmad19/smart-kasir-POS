@php $storeName = \App\Models\Setting::get('store_name', 'Restoku'); @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR Meja · {{ $storeName }}</title>
    @include('partials.head-assets')
    <style>
        body { background: var(--surface-100); }
        .qr-card { background: #fff; border: 1px dashed var(--border-strong); border-radius: var(--radius-md); padding: 20px; text-align: center; break-inside: avoid; }
        .qr-card svg { width: 180px; height: 180px; }
        .qr-card .table-name { font-family: var(--font-display); font-size: 1.6rem; font-weight: 700; }
        .qr-url { font-size: .7rem; word-break: break-all; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .qr-card { border-style: solid; }
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 no-print">
            <div>
                <h4 class="fw-bold mb-1">QR Pesan dari Meja</h4>
                <small class="text-muted">Tempel di meja. Pelanggan scan, pilih menu, dan pesanan langsung masuk dapur &amp; bar sebagai open bill.</small>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('tables.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
                <button type="button" class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success no-print">{{ session('success') }}</div>
        @endif

        @if($cards->isEmpty())
            <div class="alert alert-light border text-center text-muted py-5">Belum ada meja aktif.</div>
        @endif

        <div class="row g-3">
            @foreach($cards as $card)
                <div class="col-sm-6 col-lg-4">
                    <div class="qr-card">
                        <div class="small text-muted fw-semibold">{{ $storeName }}</div>
                        <div class="table-name mb-2">{{ $card['table']->name }}</div>
                        {!! $card['svg'] !!}
                        <div class="fw-bold mt-2">Scan untuk pesan</div>
                        <small class="text-muted d-block">Bayar di kasir setelah pesan</small>
                        <div class="qr-url text-muted mt-2 no-print"><a href="{{ $card['url'] }}" target="_blank">{{ $card['url'] }}</a></div>
                        <form method="POST" action="{{ route('tables.qr.regenerate', $card['table']) }}" class="mt-2 no-print"
                              data-msg="Buat QR baru untuk {{ $card['table']->name }}? QR lama di meja tidak bisa dipakai lagi."
                              onsubmit="return confirm(this.dataset.msg)">
                            @csrf
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-arrow-repeat me-1"></i>Ganti QR</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    <div class="no-print">
        @include('partials.page-guide')
    </div>
</body>
</html>
