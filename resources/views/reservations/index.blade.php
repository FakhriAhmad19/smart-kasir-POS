<x-app-layout>
    <x-slot name="title">Reservasi</x-slot>
    <x-slot name="header">Reservasi Meja</x-slot>

    @php
        $rp = fn ($v) => 'Rp' . number_format((float) $v, 0, ',', '.');
        $day = \Illuminate\Support\Carbon::parse($date);
        $statusClass = [
            'booked' => 'bg-primary',
            'seated' => 'bg-success',
            'completed' => 'bg-secondary',
            'cancelled' => 'bg-danger',
            'no_show' => 'bg-dark',
        ];
    @endphp

    @if($errors->any())
        <div class="alert alert-danger small">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-3">
        <form method="GET" action="{{ route('reservations.index') }}" class="d-flex align-items-center gap-2">
            <a href="{{ route('reservations.index', ['date' => $day->copy()->subDay()->toDateString()]) }}" class="btn btn-outline-secondary btn-sm" title="Hari sebelumnya"><i class="bi bi-chevron-left"></i></a>
            <input type="date" name="date" value="{{ $date }}" class="form-control form-control-sm" style="width: 160px;" onchange="this.form.submit()" aria-label="Tanggal reservasi">
            <a href="{{ route('reservations.index', ['date' => $day->copy()->addDay()->toDateString()]) }}" class="btn btn-outline-secondary btn-sm" title="Hari berikutnya"><i class="bi bi-chevron-right"></i></a>
            @unless($day->isToday())
                <a href="{{ route('reservations.index') }}" class="btn btn-link btn-sm">Hari ini</a>
            @endunless
        </form>
        @if($canManage)
            <button type="button" class="btn btn-primary btn-touch fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalReservation" data-mode="create">
                <i class="bi bi-plus-lg me-1"></i> Reservasi Baru
            </button>
        @endif
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card card-glass border-0 shadow-sm">
                <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold m-0">{{ $day->isoFormat('dddd, D MMMM Y') }}</h5>
                    <small class="text-muted">{{ $reservations->count() }} reservasi</small>
                </div>
                <div class="card-body pt-0">
                    @forelse($reservations as $r)
                        <div class="border rounded-3 p-3 mb-2 {{ $r->isActive() ? 'bg-white' : 'bg-light' }}">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                <div class="min-w-0">
                                    <div class="fw-bold fs-5">
                                        {{ $r->reserved_at->format('H:i') }} · {{ $r->customer_name }}
                                        <span class="badge {{ $statusClass[$r->status] ?? 'bg-secondary' }} align-middle fs-6 fw-semibold">{{ $r->statusLabel() }}</span>
                                    </div>
                                    <div class="small text-muted">
                                        <i class="bi bi-grid-3x3-gap me-1"></i>{{ $r->table_name }}
                                        · <i class="bi bi-people me-1"></i>{{ $r->party_size }} orang
                                        · <i class="bi bi-telephone me-1"></i>{{ $r->customer_phone }}
                                        · {{ $r->code }}
                                    </div>
                                    @if($r->notes)
                                        <div class="small fst-italic text-warning-emphasis mt-1">* {{ $r->notes }}</div>
                                    @endif
                                    <div class="small mt-1">
                                        DP <b>{{ $rp($r->deposit_amount) }}</b> ({{ strtoupper($r->deposit_method) }})
                                        · <span class="{{ $r->deposit_status === 'held' ? 'text-primary' : ($r->deposit_status === 'applied' ? 'text-success' : 'text-danger') }}">{{ $r->depositLabel() }}</span>
                                        @if($r->transaction) · bill {{ $r->transaction->invoice_number }} @endif
                                        @if($r->cancel_reason) · alasan: {{ $r->cancel_reason }} @endif
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <a href="{{ route('reservations.receipt', $r) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Cetak bukti DP"><i class="bi bi-printer"></i></a>
                                    @if($canManage && $r->status === 'booked')
                                        <form method="POST" action="{{ route('reservations.seat', $r) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-success fw-semibold"><i class="bi bi-person-check me-1"></i>Tamu Datang</button>
                                        </form>
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalReservation" data-mode="edit"
                                                data-action="{{ route('reservations.update', $r) }}"
                                                data-name="{{ $r->customer_name }}" data-phone="{{ $r->customer_phone }}" data-party="{{ $r->party_size }}"
                                                data-at="{{ $r->reserved_at->format('Y-m-d\TH:i') }}" data-table="{{ $r->app_table_id }}" data-notes="{{ $r->notes }}">
                                            <i class="bi bi-pencil"></i> Ubah
                                        </button>
                                        @if($r->reserved_at->isPast())
                                            <form method="POST" action="{{ route('reservations.no_show', $r) }}" class="js-confirm-delete"
                                                  data-confirm-title="Tamu tidak datang?" data-confirm-text="DP {{ $rp($r->deposit_amount) }} akan hangus dan dicatat sebagai pendapatan lain.">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-dark">Tidak Datang</button>
                                            </form>
                                        @endif
                                    @endif
                                    @if($canManage && $r->isActive())
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modalCancel"
                                                data-action="{{ route('reservations.cancel', $r) }}" data-label="{{ $r->code }} · {{ $r->customer_name }}"
                                                data-deposit="{{ $rp($r->deposit_amount) }}" data-method="{{ $r->deposit_method }}">
                                            <i class="bi bi-x-circle"></i> Batalkan
                                        </button>
                                    @endif
                                </div>
                            </div>
                            @if($r->status === 'seated')
                                <div class="alert alert-success py-1 px-2 small mt-2 mb-0">
                                    <i class="bi bi-info-circle me-1"></i>DP otomatis memotong bill {{ $r->table_name }} saat dibayar di kasir. Catat pesanan tamu dengan <b>Bayar Nanti</b> atau lewat waiter.
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="text-center py-5 text-muted">
                            <i class="bi bi-calendar-x display-5 opacity-50 d-block mb-2"></i>
                            Belum ada reservasi pada tanggal ini.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card card-stat bg-white p-4 border-0 shadow-sm mb-4">
                <small class="text-muted fw-semibold d-block mb-1">DP ditahan (reservasi aktif)</small>
                <h3 class="fw-extrabold text-primary m-0">{{ $rp($heldDeposit) }}</h3>
                <small class="text-muted">Dipakai saat bill dibayar, dikembalikan, atau hangus.</small>
            </div>
            <div class="card card-glass border-0 shadow-sm">
                <div class="card-header bg-white border-0 py-3"><h6 class="fw-bold m-0">Reservasi berikutnya</h6></div>
                <div class="card-body pt-0">
                    @forelse($upcoming as $u)
                        <a href="{{ route('reservations.index', ['date' => $u->reserved_at->toDateString()]) }}" class="d-block border-top py-2 text-decoration-none text-dark">
                            <div class="fw-semibold">{{ $u->reserved_at->isoFormat('ddd, D MMM · HH:mm') }}</div>
                            <small class="text-muted">{{ $u->customer_name }} · {{ $u->table_name }} · {{ $u->party_size }} orang</small>
                        </a>
                    @empty
                        <small class="text-muted">Tidak ada reservasi setelah tanggal ini.</small>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @if($canManage)
    <div class="modal fade" id="modalReservation" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form method="POST" action="{{ route('reservations.store') }}" class="modal-content border-0 rounded-4" id="reservationForm">
                @csrf
                <input type="hidden" name="_method" value="POST" id="rMethod">
                <div class="modal-header border-0">
                    <h5 class="modal-title fw-bold" id="rTitle">Reservasi Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body pt-0">
                    <div class="row g-3">
                        <div class="col-sm-7">
                            <label class="form-label" for="rName">Nama pemesan <span class="text-danger">*</span></label>
                            <input type="text" name="customer_name" id="rName" class="form-control" maxlength="100" required value="{{ old('customer_name') }}">
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label" for="rPhone">No. HP <span class="text-danger">*</span></label>
                            <input type="tel" name="customer_phone" id="rPhone" class="form-control" maxlength="20" placeholder="0812-…" required value="{{ old('customer_phone') }}">
                        </div>
                        <div class="col-sm-7">
                            <label class="form-label" for="rAt">Tanggal & jam <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="reserved_at" id="rAt" class="form-control" required value="{{ old('reserved_at', $day->isToday() ? now()->addHour()->format('Y-m-d\TH:00') : $date . 'T19:00') }}">
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label" for="rParty">Jumlah orang <span class="text-danger">*</span></label>
                            <input type="number" name="party_size" id="rParty" class="form-control" min="1" max="100" required value="{{ old('party_size', 2) }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="rTable">Meja <span class="text-danger">*</span></label>
                            <select name="table_id" id="rTable" class="form-select" required>
                                <option value="">Pilih meja…</option>
                                @foreach($tables->groupBy(fn ($t) => $t->area ?: 'Lainnya') as $area => $areaTables)
                                    <optgroup label="{{ $area }}">
                                        @foreach($areaTables as $table)
                                            <option value="{{ $table->id }}" @selected(old('table_id') == $table->id)>{{ $table->name }}{{ $table->capacity ? ' (' . $table->capacity . ' kursi)' : '' }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <small class="text-muted">Satu meja tidak bisa dipesan dua kali dalam rentang {{ \App\Models\Reservation::SLOT_HOURS }} jam.</small>
                        </div>
                        <div class="col-12" id="rDepositFields">
                            <div class="border rounded-3 p-3 bg-light">
                                <label class="form-label fw-semibold" for="rDeposit">DP (wajib) <span class="text-danger">*</span></label>
                                <div class="input-group mb-2">
                                    <span class="input-group-text">Rp</span>
                                    <input type="number" name="deposit_amount" id="rDeposit" class="form-control fw-bold" min="1000" step="1000" placeholder="Contoh: 100000" value="{{ old('deposit_amount') }}">
                                </div>
                                <div class="btn-group w-100" role="group" aria-label="Metode DP">
                                    <input type="radio" class="btn-check" name="deposit_method" id="rCash" value="cash" @checked(old('deposit_method', 'cash') === 'cash')>
                                    <label class="btn btn-outline-primary btn-sm" for="rCash"><i class="bi bi-cash-stack me-1"></i>Tunai</label>
                                    <input type="radio" class="btn-check" name="deposit_method" id="rQris" value="qris" @checked(old('deposit_method') === 'qris')>
                                    <label class="btn btn-outline-primary btn-sm" for="rQris"><i class="bi bi-qr-code me-1"></i>QRIS</label>
                                </div>
                                <small class="text-muted d-block mt-2">DP masuk ke laci/QRIS shift Anda dan memotong bill tamu saat dibayar. Shift kasir harus sudah dibuka.</small>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="rNotes">Catatan</label>
                            <input type="text" name="notes" id="rNotes" class="form-control" maxlength="255" placeholder="Contoh: ulang tahun, minta dekat jendela" value="{{ old('notes') }}">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-bold" id="rSubmit">Simpan Reservasi</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="modalCancel" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="#" class="modal-content border-0 rounded-4" id="cancelForm">
                @csrf
                <div class="modal-header border-0">
                    <div>
                        <h5 class="modal-title fw-bold">Batalkan Reservasi</h5>
                        <small class="text-muted" id="cLabel"></small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body pt-0">
                    <div class="mb-3">
                        <label class="form-label" for="cReason">Alasan <span class="text-danger">*</span></label>
                        <input type="text" name="reason" id="cReason" class="form-control" minlength="3" maxlength="255" required placeholder="Contoh: tamu membatalkan via WhatsApp">
                    </div>
                    <label class="form-label">DP <b id="cDeposit"></b></label>
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="radio" name="deposit_action" id="cForfeit" value="forfeit" checked>
                        <label class="form-check-label" for="cForfeit">DP hangus <small class="text-muted">(dicatat sebagai pendapatan lain)</small></label>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="deposit_action" id="cRefund" value="refund">
                        <label class="form-check-label" for="cRefund">DP dikembalikan ke tamu <small class="text-muted" id="cRefundHint"></small></label>
                    </div>
                    <div class="d-none" id="cPinWrap">
                        <label class="form-label" for="cPin">PIN supervisor <span class="text-danger">*</span></label>
                        <input type="password" name="supervisor_pin" id="cPin" class="form-control" inputmode="numeric" autocomplete="off" maxlength="8">
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Kembali</button>
                    <button type="submit" class="btn btn-danger fw-bold">Batalkan Reservasi</button>
                </div>
            </form>
        </div>
    </div>
    @endif

    @push('scripts')
    <script>
    (() => {
        const printId = @json(session('print_reservation'));
        if (printId) window.open(@json(url('/reservations')) + '/' + printId + '/receipt', '_blank');

        const modal = document.getElementById('modalReservation');
        if (!modal) return;

        modal.addEventListener('show.bs.modal', e => {
            const btn = e.relatedTarget;
            if (!btn) return; // reopened after a validation error: keep old input
            const edit = btn.dataset.mode === 'edit';
            const form = document.getElementById('reservationForm');
            form.action = edit ? btn.dataset.action : @json(route('reservations.store'));
            document.getElementById('rMethod').value = edit ? 'PUT' : 'POST';
            document.getElementById('rTitle').innerText = edit ? 'Ubah Reservasi' : 'Reservasi Baru';
            document.getElementById('rSubmit').innerText = edit ? 'Simpan Perubahan' : 'Simpan Reservasi';
            document.getElementById('rDepositFields').classList.toggle('d-none', edit);
            document.getElementById('rDeposit').required = !edit;
            if (edit) {
                document.getElementById('rName').value = btn.dataset.name;
                document.getElementById('rPhone').value = btn.dataset.phone;
                document.getElementById('rParty').value = btn.dataset.party;
                document.getElementById('rAt').value = btn.dataset.at;
                document.getElementById('rTable').value = btn.dataset.table || '';
                document.getElementById('rNotes').value = btn.dataset.notes || '';
            }
        });

        const cancel = document.getElementById('modalCancel');
        const syncPin = () => {
            const refund = document.getElementById('cRefund').checked;
            document.getElementById('cPinWrap').classList.toggle('d-none', !refund);
            document.getElementById('cPin').required = refund;
        };
        cancel.addEventListener('show.bs.modal', e => {
            const btn = e.relatedTarget;
            document.getElementById('cancelForm').action = btn.dataset.action;
            document.getElementById('cLabel').innerText = btn.dataset.label;
            document.getElementById('cDeposit').innerText = btn.dataset.deposit;
            document.getElementById('cRefundHint').innerText = btn.dataset.method === 'cash' ? '(tunai dari laci shift Anda)' : '(transfer balik QRIS secara manual)';
            document.getElementById('cReason').value = '';
            document.getElementById('cPin').value = '';
            document.getElementById('cForfeit').checked = true;
            syncPin();
        });
        document.querySelectorAll('input[name="deposit_action"]').forEach(r => r.addEventListener('change', syncPin));

        // A failed "Reservasi Baru" keeps its input: show the form again.
        @if(old('deposit_amount') !== null)
            document.addEventListener('DOMContentLoaded', () => window.bootstrap.Modal.getOrCreateInstance(modal).show());
        @endif
    })();
    </script>
    @endpush
</x-app-layout>
