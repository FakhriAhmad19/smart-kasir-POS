<x-app-layout>
    <x-slot name="title">Tiket {{ $stationLabel }}</x-slot>
    <x-slot name="header">Tiket {{ $stationLabel }}</x-slot>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="flex-grow-1" style="min-width: 240px; flex-basis: 0;"><h5 class="fw-bold mb-1">Pesanan untuk {{ $stationLabel }}</h5><small class="text-muted">Pesanan 24 jam terakhir, termasuk open bill yang belum dibayar dan pesanan yang dibatalkan. Pesanan baru muncul otomatis.</small></div>
        {{-- Station switch only when the user may open both screens (admin); a barista or kitchen account would get a 403. --}}
        <div class="btn-group flex-shrink-0 text-nowrap">@if(auth()->user()->can('view-barista-tickets') && auth()->user()->can('view-kitchen-tickets'))<a class="btn btn-sm {{ $station === 'barista' ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('tickets.index', 'barista') }}">Barista</a><a class="btn btn-sm {{ $station === 'kitchen' ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('tickets.index', 'kitchen') }}">Kitchen</a>@endif<button class="btn btn-sm btn-outline-secondary" onclick="location.reload()" title="Muat ulang"><i class="bi bi-arrow-clockwise"></i></button><button type="button" class="btn btn-sm btn-outline-secondary" id="soundToggle" title="Bunyi saat ada pesanan baru / batal"><i class="bi bi-volume-mute"></i> <span>Suara mati</span></button></div>
    </div>
    @php
        // Fingerprints the live poller compares to decide when to chime.
        $activeIds = $tickets->where('status', '!=', \App\Models\Transaction::STATUS_CANCELLED)
            ->flatMap(fn ($t) => $t->details->where('quantity', '>', 0)->pluck('id'))->values();
        $cancelKeys = $tickets->flatMap(fn ($t) => $t->details
            ->filter(fn ($d) => $t->status === \App\Models\Transaction::STATUS_CANCELLED || $d->voided_quantity > 0)
            ->map(fn ($d) => $d->id . ':' . ($t->status === \App\Models\Transaction::STATUS_CANCELLED ? 'x' : $d->voided_quantity)))->values();
    @endphp
    <div class="row g-3" id="ticketBoard" data-active='@json($activeIds)' data-cancelled='@json($cancelKeys)'>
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
                        @if($ticket->notes)
                            <div class="alert alert-warning py-1 px-2 small mb-2"><i class="bi bi-chat-left-text me-1"></i><b>Catatan pesanan:</b> {!! nl2br(e($ticket->notes)) !!}</div>
                        @endif
                        @if($ticketCancelled && $ticket->cancel_reason)
                            <div class="alert alert-danger py-1 px-2 small mb-2">Jangan dibuat. Alasan: {{ $ticket->cancel_reason }}</div>
                        @endif
                        @foreach($ticket->details as $detail)
                            @php $lineCancelled = $ticketCancelled || $detail->quantity === 0; @endphp
                            <div class="border-top py-2 {{ ! $lineCancelled && $detail->isDone() ? 'opacity-50' : '' }}">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    @if($lineCancelled)
                                        <span class="fw-bold text-danger text-decoration-line-through">{{ $detail->quantity ?: $detail->voided_quantity }}× {{ $detail->product->name ?? 'Produk' }}</span>
                                        <span class="badge bg-danger">Dibatalkan</span>
                                    @else
                                        <span class="fw-bold">{{ $detail->quantity }}× {{ $detail->product->name ?? 'Produk' }}</span>
                                        <span class="badge {{ $detail->isDone() ? 'bg-success' : ($detail->ticket_status === 'preparing' ? 'bg-warning text-dark' : 'bg-secondary') }}">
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
                                    @elseif($detail->ticket_status === 'ready')
                                        <form method="POST" action="{{ route('tickets.status', [$station, $detail]) }}">@csrf @method('PATCH')<input type="hidden" name="ticket_status" value="pending"><button class="btn btn-sm btn-outline-secondary">Kembalikan</button></form>
                                    @else
                                        <small class="text-success"><i class="bi bi-check2-all me-1"></i>Sudah diantar ke meja</small>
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
    (() => {
        // Live board: re-fetch this page every few seconds, swap the cards
        // in place and chime when an order arrives or gets cancelled.
        const POLL_MS = 8000;
        const board = () => document.getElementById('ticketBoard');
        const toggle = document.getElementById('soundToggle');
        const baseTitle = document.title;
        let soundOn = localStorage.getItem('ticketSound') === '1';
        let audio = null;
        let busy = false;

        function renderToggle() {
            toggle.querySelector('i').className = soundOn ? 'bi bi-volume-up' : 'bi bi-volume-mute';
            toggle.querySelector('span').textContent = soundOn ? 'Suara aktif' : 'Suara mati';
            toggle.classList.toggle('btn-success', soundOn);
            toggle.classList.toggle('btn-outline-secondary', !soundOn);
        }

        // Browsers only allow audio after a click, so the toggle unlocks it.
        toggle.addEventListener('click', () => {
            soundOn = !soundOn;
            localStorage.setItem('ticketSound', soundOn ? '1' : '0');
            if (soundOn) { audio = audio || new AudioContext(); audio.resume(); chime([880]); }
            renderToggle();
        });

        function chime(freqs, type = 'sine') {
            if (!soundOn) return;
            audio = audio || new AudioContext();
            if (audio.state === 'suspended') audio.resume();
            freqs.forEach((f, i) => {
                const t = audio.currentTime + i * 0.22;
                const osc = audio.createOscillator();
                const gain = audio.createGain();
                osc.type = type;
                osc.frequency.value = f;
                gain.gain.setValueAtTime(0.0001, t);
                gain.gain.exponentialRampToValueAtTime(0.4, t + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.2);
                osc.connect(gain).connect(audio.destination);
                osc.start(t);
                osc.stop(t + 0.21);
            });
        }

        const parse = (el, key) => { try { return JSON.parse(el.dataset[key] || '[]'); } catch (_) { return []; } };

        // Swap in the board from a freshly rendered page; chime for new or cancelled orders.
        // Returns false when the page has no board (e.g. the login page after the session expired).
        function applyBoard(html) {
            const next = new DOMParser().parseFromString(html, 'text/html').getElementById('ticketBoard');
            if (!next) return false;

            const current = board();
            const oldActive = new Set(parse(current, 'active'));
            const oldCancelled = new Set(parse(current, 'cancelled'));
            const added = parse(next, 'active').filter(id => !oldActive.has(id));
            const cancelled = parse(next, 'cancelled').filter(k => !oldCancelled.has(k));

            if (current.innerHTML !== next.innerHTML) {
                current.replaceWith(next);
            }
            if (cancelled.length) {
                chime([392, 330, 262], 'square');
                document.title = '(Batal!) ' + baseTitle;
            } else if (added.length) {
                chime([660, 880]);
                document.title = '(Baru) ' + baseTitle;
            }
            return true;
        }

        async function poll() {
            if (busy || document.querySelector('form[data-submitting]')) return;
            busy = true;
            try {
                const res = await fetch(location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' });
                if (!res.ok || res.redirected) return; // e.g. session expired → leave the board as is
                applyBoard(await res.text());
            } catch (_) {
                // Network hiccup: try again on the next tick.
            } finally {
                busy = false;
            }
        }

        // Mulai / Siap / Kembalikan update in place: a full page reload would jump the
        // station back to the top of a long board after every tap.
        document.addEventListener('submit', async e => {
            const form = e.target;
            if (!board().contains(form)) return;
            e.preventDefault();
            if (form.hasAttribute('data-submitting')) return;
            form.setAttribute('data-submitting', '1');
            form.querySelector('button')?.setAttribute('disabled', 'disabled');
            try {
                // The server answers with a redirect back to this board, which fetch follows.
                const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (!res.ok || !applyBoard(await res.text())) throw new Error('fallback');
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Status tiket diperbarui.', showConfirmButton: false, timer: 1500, timerProgressBar: true });
            } catch (_) {
                // Expired session, CSRF mismatch or network trouble: reload so the page shows why.
                location.reload();
            }
        });
        document.addEventListener('click', () => { document.title = baseTitle; });
        renderToggle();
        setInterval(poll, POLL_MS);
    })();
    </script>
</x-app-layout>
