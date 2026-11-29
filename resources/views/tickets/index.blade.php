<x-app-layout>
    <x-slot name="title">Tiket {{ $stationLabel }} - Smart Kasir</x-slot>
    <x-slot name="header">Tiket {{ $stationLabel }}</x-slot>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div><h5 class="fw-bold mb-1">Pesanan untuk {{ $stationLabel }}</h5><small class="text-muted">Pesanan 24 jam terakhir, termasuk open bill yang belum dibayar dan pesanan yang dibatalkan. Halaman diperbarui otomatis tiap 20 detik.</small></div>
        <div class="btn-group"><a class="btn btn-sm {{ $station === 'barista' ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('tickets.index', 'barista') }}">Barista</a><a class="btn btn-sm {{ $station === 'kitchen' ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('tickets.index', 'kitchen') }}">Kitchen</a><button class="btn btn-sm btn-outline-secondary" onclick="location.reload()"><i class="bi bi-arrow-clockwise"></i></button></div>
    </div>
    <div class="row g-3">
        @forelse($tickets as $ticket)
            @php $ticketCancelled = $ticket->status === \App\Models\Transaction::STATUS_CANCELLED; @endphp
            <div class="col-md-6 col-xl-4">
                <div class="card border-0 shadow-sm h-100 {{ $ticketCancelled ? 'border border-danger' : '' }}">
                    <div class="card-header {{ $ticketCancelled ? 'bg-danger' : 'bg-dark' }} text-white d-flex justify-content-between align-items-center gap-2">
                        <span class="fw-bold">#{{ $ticket->queue_number }} · {{ $ticket->orderTypeLabel() }}</span>
                        <span class="d-flex align-items-center gap-2">
                            <span class="badge bg-light text-dark">{{ $ticket->sourceLabel() }}</span>
                            @if($ticketCancelled)
                                <span class="badge bg-white text-danger">DIBATALKAN</span>
                            @elseif($ticket->isOpen())
                                <span class="badge bg-warning text-dark">Belum bayar</span>
                            @endif
                            <small>{{ $ticket->created_at->format('H:i') }}</small>
                        </span>
                    </div>
                    <div class="card-body">
                        <div class="fw-bold mb-2">
                            @if($ticket->table_name)<i class="bi bi-grid-3x3-gap me-1"></i>{{ $ticket->table_name }}@if($ticket->customer_name) · @endif @endif{{ $ticket->customer_name ?: ($ticket->table_name ? '' : 'Pelanggan') }}
                        </div>
                        @if($ticketCancelled && $ticket->cancel_reason)
                            <div class="alert alert-danger py-1 px-2 small mb-2">Jangan dibuat. Alasan: {{ $ticket->cancel_reason }}</div>
                        @endif
                        @foreach($ticket->details as $detail)
                            @php $lineCancelled = $ticketCancelled || $detail->quantity === 0; @endphp
                            <div class="border-top py-2 {{ ! $lineCancelled && $detail->ticket_status === 'ready' ? 'opacity-50' : '' }}">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    @if($lineCancelled)
                                        <span class="fw-bold text-danger text-decoration-line-through">{{ $detail->quantity ?: $detail->voided_quantity }}× {{ $detail->product->name ?? 'Produk' }}</span>
                                        <span class="badge bg-danger">Dibatalkan</span>
                                    @else
                                        <span class="fw-bold">{{ $detail->quantity }}× {{ $detail->product->name ?? 'Produk' }}</span>
                                        <span class="badge {{ $detail->ticket_status === 'ready' ? 'bg-success' : ($detail->ticket_status === 'preparing' ? 'bg-warning text-dark' : 'bg-secondary') }}">
                                            {{ \App\Models\TransactionDetail::TICKET_STATUSES[$detail->ticket_status] ?? 'Menunggu' }}
                                        </span>
                                    @endif
                                </div>
                                @if(! $lineCancelled && $detail->voided_quantity > 0)
                                    <small class="text-danger d-block">−{{ $detail->voided_quantity }} dibatalkan{{ $detail->void_reason ? ' (' . $detail->void_reason . ')' : '' }}</small>
                                @elseif($detail->quantity === 0 && $detail->void_reason)
                                    <small class="text-danger d-block">{{ $detail->void_reason }}</small>
                                @endif
                                @if($detail->modifiers)<small class="text-muted">{{ collect($detail->modifiers)->pluck('option')->join(', ') }}</small>@endif
                                @if($detail->notes)<div class="small text-warning-emphasis fst-italic">* {{ $detail->notes }}</div>@endif
                                <small class="text-muted d-block">Masuk {{ $detail->created_at->format('H:i') }}</small>
                                @unless($lineCancelled)
                                <div class="mt-2 d-flex gap-1">
                                    @if($detail->ticket_status === 'pending')
                                        <form method="POST" action="{{ route('tickets.status', [$station, $detail]) }}">@csrf @method('PATCH')<input type="hidden" name="ticket_status" value="preparing"><button class="btn btn-sm btn-outline-warning">Mulai</button></form>
                                    @elseif($detail->ticket_status === 'preparing')
                                        <form method="POST" action="{{ route('tickets.status', [$station, $detail]) }}">@csrf @method('PATCH')<input type="hidden" name="ticket_status" value="ready"><button class="btn btn-sm btn-success">Siap</button></form>
                                    @else
                                        <form method="POST" action="{{ route('tickets.status', [$station, $detail]) }}">@csrf @method('PATCH')<input type="hidden" name="ticket_status" value="pending"><button class="btn btn-sm btn-outline-secondary">Kembalikan</button></form>
                                    @endif
                                </div>
                                @endunless
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12"><div class="alert alert-light border text-center text-muted py-5">Belum ada tiket {{ strtolower($stationLabel) }}.</div></div>
        @endforelse
    </div>
    <script>
        // Keep the board live without a manual reload.
        setTimeout(() => location.reload(), 20000);
    </script>
</x-app-layout>
