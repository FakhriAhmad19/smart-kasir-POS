@php
    $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
    $store = fn ($key, $default = null) => \App\Models\Setting::get($key, $default);
    $isPaid = $transaction->status === \App\Models\Transaction::STATUS_PAID;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Struk {{ $transaction->invoice_number }}</title>
    <style>
        @page { margin: 8pt 6pt; }
        body { margin: 0; font-family: 'Courier', monospace; font-size: {{ $fontSize }}pt; color: #000; }
        .c { text-align: center; }
        .r { text-align: right; }
        .b { font-weight: bold; }
        .sep { border-top: 1px dashed #000; margin: 4pt 0; height: 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 0; vertical-align: top; }
        .store { font-size: {{ $fontSize + 3 }}pt; font-weight: bold; }
        .queue { font-size: {{ $fontSize + 14 }}pt; font-weight: bold; line-height: 1; }
        .indent { padding-left: 6pt; }
        .small { font-size: {{ $fontSize - 1 }}pt; }
    </style>
</head>
<body>
    <div class="c">
        <div class="store">{{ $store('store_name', 'Restoku') }}</div>
        @if($store('store_address'))<div class="small">{{ $store('store_address') }}</div>@endif
        @if($store('store_phone'))<div class="small">Telp/WA: {{ $store('store_phone') }}</div>@endif
    </div>
    <div class="sep"></div>

    @if($transaction->queue_number)
        <div class="c small">NO. ANTREAN</div>
        <div class="c queue">{{ $transaction->queue_number }}</div>
    @endif

    <div class="b">{{ $transaction->orderTypeLabel() }}@if($transaction->table_name) - {{ $transaction->table_name }}@endif</div>
    <table>
        @if($transaction->customer_name)<tr><td>Nama</td><td class="r">{{ $transaction->customer_name }}</td></tr>@endif
        <tr><td>No. Trx</td><td class="r">{{ $transaction->invoice_number }}</td></tr>
        <tr><td>Tanggal</td><td class="r">{{ ($transaction->paid_at ?? $transaction->created_at)->format('d/m/Y H:i') }}</td></tr>
        <tr><td>{{ $transaction->user ? 'Kasir' : 'Dibuka' }}</td><td class="r">{{ $transaction->user->name ?? $transaction->opener->name ?? $transaction->sourceLabel() }}</td></tr>
    </table>
    <div class="sep"></div>

    <table>
        @foreach($transaction->details->where('quantity', '>', 0) as $detail)
            <tr><td colspan="2" class="b">{{ $detail->product->name ?? 'Produk' }}</td></tr>
            @foreach($detail->modifiers ?? [] as $mod)
                <tr><td colspan="2" class="indent small">+ {{ $mod['option'] }}@if(($mod['price'] ?? 0) > 0) ({{ number_format($mod['price'], 0, ',', '.') }})@endif</td></tr>
            @endforeach
            @if($detail->notes)
                <tr><td colspan="2" class="indent small"><i>* {{ $detail->notes }}</i></td></tr>
            @endif
            <tr>
                <td>{{ $detail->quantity }} x {{ number_format($detail->selling_price, 0, ',', '.') }}</td>
                <td class="r">{{ $rp($detail->subtotal) }}</td>
            </tr>
        @endforeach
    </table>
    <div class="sep"></div>

    <table>
        <tr><td>Subtotal</td><td class="r">{{ $rp($transaction->total_amount) }}</td></tr>
        @if($transaction->discount_amount > 0)<tr><td>Diskon</td><td class="r">-{{ $rp($transaction->discount_amount) }}</td></tr>@endif
        @if($transaction->service_charge_amount > 0)<tr><td>Service</td><td class="r">{{ $rp($transaction->service_charge_amount) }}</td></tr>@endif
        @if($transaction->tax_amount > 0)<tr><td>Pajak</td><td class="r">{{ $rp($transaction->tax_amount) }}</td></tr>@endif
        <tr class="b"><td>TOTAL</td><td class="r">{{ $rp($transaction->final_amount) }}</td></tr>
        @if($isPaid)
            @if($transaction->deposit_amount > 0)
                <tr><td>DP Reservasi</td><td class="r">-{{ $rp($transaction->deposit_amount) }}</td></tr>
                <tr class="b"><td>Sisa Tagihan</td><td class="r">{{ $rp(max(0, $transaction->amountDue())) }}</td></tr>
            @endif
            <tr><td>Metode</td><td class="r">{{ strtoupper($transaction->payment_method) }}</td></tr>
            <tr><td>Bayar</td><td class="r">{{ $rp($transaction->paid_amount) }}</td></tr>
            <tr><td>Kembali</td><td class="r">{{ $rp($transaction->change_amount) }}</td></tr>
        @endif
    </table>
    @if($transaction->status === \App\Models\Transaction::STATUS_OPEN)
        <div class="c b" style="margin-top: 4pt;">*** BILL SEMENTARA ***<br>BELUM DIBAYAR</div>
    @elseif($transaction->status === \App\Models\Transaction::STATUS_CANCELLED)
        <div class="c b" style="margin-top: 4pt;">*** DIBATALKAN ***</div>
    @endif
    <div class="sep"></div>

    <div class="c small">{!! nl2br(e($store('receipt_footer_note', '*** TERIMA KASIH ***'))) !!}</div>
</body>
</html>
