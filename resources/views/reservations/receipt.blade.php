@php
    $store = fn ($key, $default = '') => \App\Models\Setting::get($key, $default);
    $rp = fn ($v) => 'Rp' . number_format((float) $v, 0, ',', '.');
    $r = $reservation;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti DP {{ $r->code }}</title>
    <style>
        body { font-family: 'Courier New', Courier, monospace; background: #f8f9fa; margin: 0; padding: 20px; display: flex; flex-direction: column; align-items: center; color: #000; }
        .receipt { background: #fff; width: 58mm; max-width: 300px; padding: 12px; box-shadow: 0 4px 10px rgba(0,0,0,.1); border-radius: 4px; font-size: 12px; }
        .c { text-align: center; }
        .row { display: flex; justify-content: space-between; gap: 8px; }
        .row span:last-child { text-align: right; }
        .b { font-weight: bold; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        button { margin-top: 15px; padding: 8px 20px; background: #0d6efd; color: #fff; border: 0; border-radius: 6px; font-size: 14px; font-weight: bold; cursor: pointer; }
        .actions { display: flex; gap: 10px; align-items: center; margin-top: 15px; }
        .actions button { margin-top: 0; }
        .back { padding: 8px 16px; border: 1px solid #ced4da; border-radius: 6px; color: #212529; background: #fff; text-decoration: none; font: bold 14px system-ui, sans-serif; }
        @media print { body { background: none; padding: 0; } .actions { display: none; } .receipt { width: 100%; box-shadow: none; padding: 0; } }
    </style>
</head>
<body>
    <div class="receipt">
        <div class="c b" style="font-size: 14px;">{{ $store('store_name', 'Restoku') }}</div>
        <div class="c">{{ $store('store_address') }}</div>
        <div class="c">{{ $store('store_phone') }}</div>
        <hr>
        <div class="c b">BUKTI DP RESERVASI</div>
        <div class="c">{{ $r->code }}</div>
        <hr>
        <div class="row"><span>Nama</span><span>{{ $r->customer_name }}</span></div>
        <div class="row"><span>No. HP</span><span>{{ $r->customer_phone }}</span></div>
        <div class="row"><span>Tanggal</span><span>{{ $r->reserved_at->isoFormat('D MMM Y') }}</span></div>
        <div class="row"><span>Jam</span><span>{{ $r->reserved_at->format('H:i') }}</span></div>
        <div class="row"><span>Meja</span><span>{{ $r->table_name }}</span></div>
        <div class="row"><span>Jumlah</span><span>{{ $r->party_size }} orang</span></div>
        @if($r->notes)<div>Catatan: {{ $r->notes }}</div>@endif
        <hr>
        <div class="row b"><span>DP</span><span>{{ $rp($r->deposit_amount) }}</span></div>
        <div class="row"><span>Metode</span><span>{{ strtoupper($r->depositMethodLabel()) }}</span></div>
        <div class="row"><span>Status</span><span>{{ $r->statusLabel() }} · {{ $r->depositLabel() }}</span></div>
        <div class="row"><span>Dicatat</span><span>{{ $r->created_at->format('d/m/Y H:i') }}</span></div>
        <div class="row"><span>Petugas</span><span>{{ $r->creator->name ?? '-' }}</span></div>
        <hr>
        <div class="c">DP memotong tagihan saat Anda makan di tempat. Tunjukkan bukti ini saat datang.</div>
    </div>
    <div class="actions">
        <button type="button" onclick="window.print()">Cetak</button>
        {{-- Opened in a new tab: close it. Opened in place (tablet app mode): go back to the list. --}}
        <a class="back" href="{{ route('reservations.index', ['date' => $r->reserved_at->toDateString()]) }}" onclick="if (window.opener) { window.close(); return false; }">Kembali ke Reservasi</a>
    </div>
</body>
</html>
