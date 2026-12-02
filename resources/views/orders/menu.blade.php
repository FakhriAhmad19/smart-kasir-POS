@php
    $storeName = \App\Models\Setting::get('store_name', 'Restoku');
    $isGuest = $mode === 'guest';
    $menuProducts = $products->map(fn ($p) => [
        'id' => $p->id,
        'name' => $p->name,
        'price' => (float) $p->selling_price,
        'category_id' => $p->app_category_id,
        'stock' => (int) $p->stock,
        'image' => $p->image_url,
        'station' => $p->station,
    ])->values();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $isGuest ? 'Pesan · ' . $fixedTable->name : 'Pesanan Waiter' }} · {{ $storeName }}</title>
    @include('partials.head-assets')
    <style>
        body.order-body { background: var(--surface-100); padding-bottom: 96px; }
        .order-header { background: var(--ink-800); color: #fff; position: sticky; top: 0; z-index: 1020; }
        .order-header .store { font-family: var(--font-display); font-weight: 600; font-size: 1.1rem; }
        .order-header .form-select { max-width: 220px; }
        .cat-chips { overflow-x: auto; white-space: nowrap; scrollbar-width: none; }
        .cat-chips::-webkit-scrollbar { display: none; }
        .cat-chips .btn { border-radius: var(--radius-pill); }
        /* A <button> centres its content vertically; keep the photo at the top when a neighbour's long name makes the row taller. */
        .menu-card { border: 1px solid var(--border-color); border-radius: var(--radius-md); background: var(--paper); overflow: hidden; height: 100%; text-align: left; width: 100%; padding: 0; display: flex; flex-direction: column; justify-content: flex-start; }
        .menu-card:disabled { opacity: .5; }
        .menu-thumb { aspect-ratio: 4 / 3; background: var(--surface-200); display: flex; align-items: center; justify-content: center; font-size: 2rem; color: var(--text-muted); }
        .menu-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .menu-card .qty-badge { position: absolute; top: 8px; right: 8px; }
        .cart-bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 1030; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); background: var(--paper); border-top: 1px solid var(--border-color); }
        /* Keep the guide button above the fixed cart bar. */
        .page-guide-trigger { bottom: calc(88px + env(safe-area-inset-bottom)); }
        .cart-line + .cart-line { border-top: 1px solid var(--border-color); }
        .table-card { border: 1px solid var(--border-color); border-radius: var(--radius-md); background: var(--paper); width: 100%; text-align: left; padding: 10px 12px; height: 100%; }
        .table-card.is-busy { border-color: #f59e0b; background: #fffbeb; }
        .table-card.is-selected { outline: 3px solid var(--brand-500); outline-offset: 1px; }
        .table-card .t-name { font-weight: 700; }
        .t-progress { height: 4px; border-radius: 4px; background: var(--surface-200); overflow: hidden; }
        .t-progress > span { display: block; height: 100%; background: var(--brand-success); }
        .item-status { font-size: .7rem; }
        .prog-steps { display: flex; gap: 4px; }
        .prog-steps span { flex: 1; height: 6px; border-radius: 6px; background: var(--surface-200); }
        .prog-steps span.on { background: var(--brand-success); }
        .prog-steps span.half { background: #f59e0b; }
        .delivery-card { border-left: 4px solid var(--brand-success); }
        .delivery-card + .delivery-card { margin-top: .5rem; }
        /* Sections we scroll to must land below the sticky header, not under it. */
        #deliveryPanel, #tableMap { scroll-margin-top: 76px; }
    </style>
</head>
<body class="order-body">
    <header class="order-header px-3 py-2 shadow-sm">
        <div class="d-flex align-items-center justify-content-between gap-2">
            <div class="min-w-0">
                <div class="store text-truncate">{{ $storeName }}</div>
                <small class="opacity-75">
                    @if($isGuest)
                        <i class="bi bi-grid-3x3-gap me-1"></i>{{ $fixedTable->name }} · Pesan dari meja
                    @else
                        <i class="bi bi-person-badge me-1"></i>{{ auth()->user()->name }}
                    @endif
                </small>
            </div>
            @unless($isGuest)
                <div class="d-flex align-items-center gap-2">
                    <button type="button" id="tableBtn" class="btn btn-sm btn-light fw-semibold text-nowrap" aria-label="Pilih meja">
                        <i class="bi bi-grid-3x3-gap me-1"></i><span id="tableBtnLabel">Pilih meja</span> <i class="bi bi-chevron-down small"></i>
                    </button>
                    @if(auth()->user()->can('view-dashboard'))
                        <a href="{{ route('dashboard') }}" class="btn btn-sm btn-outline-light" title="Kembali ke dashboard"><i class="bi bi-house"></i></a>
                    @else
                        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-sm btn-outline-light" title="Keluar"><i class="bi bi-box-arrow-right"></i></button></form>
                    @endif
                </div>
            @endunless
        </div>
    </header>

    <main class="container-fluid px-3 pt-3" style="max-width: 1100px;">
        @if($isGuest)
            <div class="alert alert-light border small mb-3">
                <i class="bi bi-info-circle me-1"></i>Pilih menu lalu tekan <b>Konfirmasi Pesanan</b>. Pesanan langsung dibuat oleh dapur &amp; bar, pembayaran dilakukan di kasir.
            </div>
            <section id="orderProgress" class="card border-0 shadow-sm mb-3 d-none" aria-live="polite">
                <div class="card-body p-3" id="orderProgressBody"></div>
            </section>
        @endif

        @unless($isGuest)
            <section id="deliveryPanel" class="mb-3 d-none" aria-live="polite">
                <div class="d-flex flex-wrap justify-content-between align-items-center column-gap-3 row-gap-1 mb-2">
                    <h6 class="fw-bold mb-0 text-nowrap"><i class="bi bi-bell-fill text-success me-1"></i>Siap diantar <span class="badge bg-success align-middle" id="deliveryCount">0</span></h6>
                    <small class="text-muted">Tekan <b>Sudah diantar</b> setelah sampai di meja</small>
                </div>
                <div id="deliveryBody"></div>
            </section>
            <section id="tableMap" class="mb-3">
                <div class="d-flex justify-content-between align-items-baseline mb-2">
                    <h6 class="fw-bold mb-0">Pilih meja</h6>
                    <small class="text-muted" id="tableSummary"></small>
                </div>
                <div id="tableMapBody"></div>
            </section>
            <section id="tableInfo" class="card border-0 shadow-sm mb-3 d-none">
                <div class="card-body p-3" id="tableInfoBody"></div>
            </section>
        @endunless

        <input type="search" id="searchInput" class="form-control mb-2" placeholder="Cari menu…" autocomplete="off">
        <div class="cat-chips d-flex gap-2 mb-3" id="catChips">
            <button type="button" class="btn btn-sm btn-primary" data-cat="">Semua</button>
            @foreach($categories as $category)
                <button type="button" class="btn btn-sm btn-outline-primary" data-cat="{{ $category->id }}">{{ $category->name }}</button>
            @endforeach
        </div>

        <div class="row g-2 g-md-3" id="menuGrid"></div>
        <div id="menuEmpty" class="text-center text-muted py-5 d-none">Menu tidak ditemukan.</div>
    </main>

    <div class="cart-bar d-flex align-items-center gap-3">
        <div class="flex-grow-1 min-w-0">
            <div class="small text-muted"><span id="cartCount">0</span> item</div>
            <div class="fw-bold">Rp<span id="cartTotal">0</span></div>
        </div>
        <button type="button" class="btn btn-primary btn-lg px-4" id="openCartBtn" disabled>
            <i class="bi bi-bag-check me-1"></i>Lihat Pesanan
        </button>
    </div>

    {{-- Modifier selection --}}
    <div class="modal fade" id="modifierModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="modifierTitle"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body" id="modifierBody"></div>
                <div class="modal-footer d-flex justify-content-between">
                    <div class="input-group" style="width: 140px;">
                        <button class="btn btn-outline-secondary" type="button" id="modQtyMinus">−</button>
                        <input type="text" class="form-control text-center" id="modQty" value="1" readonly>
                        <button class="btn btn-outline-secondary" type="button" id="modQtyPlus">+</button>
                    </div>
                    <button type="button" class="btn btn-primary" id="modAddBtn">Tambah · Rp<span id="modPrice">0</span></button>
                </div>
            </div>
        </div>
    </div>

    {{-- Cart review & confirm --}}
    <div class="modal fade" id="cartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Pesanan {{ $isGuest ? $fixedTable->name : '' }}<span id="cartTableLabel"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div id="cartLines"></div>
                    <div class="d-flex justify-content-between fw-bold border-top pt-3 mt-2">
                        <span>Perkiraan total</span><span>Rp<span id="cartModalTotal">0</span></span>
                    </div>
                    <small class="text-muted d-block mb-3">Pajak/service (jika ada) dihitung di kasir.</small>

                    <label class="form-label small fw-semibold" for="customerName">Nama pelanggan{{ $isGuest ? '' : ' (opsional)' }}</label>
                    <input type="text" id="customerName" class="form-control mb-2" maxlength="100" placeholder="Contoh: Andi" {{ $isGuest ? 'required' : '' }}>
                    <label class="form-label small fw-semibold" for="orderNotes">Catatan pesanan (opsional)</label>
                    <textarea id="orderNotes" class="form-control" rows="2" maxlength="255" placeholder="Contoh: datang bersama 2 orang lagi"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary btn-lg w-100" id="confirmBtn">
                        <i class="bi bi-send-check me-1"></i>Konfirmasi Pesanan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const isGuest = @json($isGuest);
        const submitUrl = @json($submitUrl);
        const products = @json($menuProducts);
        const modifiers = @json($productModifiers);
        const csrf = document.querySelector('meta[name="csrf-token"]').content;
        const Modal = window.bootstrap.Modal;
        const storageKey = 'table-order-cart:' + location.pathname;

        let activeCat = '';
        let cart = [];
        try { cart = JSON.parse(sessionStorage.getItem(storageKey) || '[]'); } catch (_) { cart = []; }

        const rupiah = n => Math.round(n).toLocaleString('id-ID');
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const byId = id => products.find(p => p.id === id);
        const qtyInCart = id => cart.filter(l => l.id === id).reduce((a, l) => a + l.quantity, 0);

        // ---- Menu grid ---------------------------------------------------
        function renderMenu() {
            const q = document.getElementById('searchInput').value.trim().toLowerCase();
            const list = products.filter(p => (!activeCat || String(p.category_id) === activeCat) && (!q || p.name.toLowerCase().includes(q)));
            document.getElementById('menuEmpty').classList.toggle('d-none', list.length > 0);
            document.getElementById('menuGrid').innerHTML = list.map(p => {
                const inCart = qtyInCart(p.id);
                const soldOut = p.stock <= 0;
                const icon = p.station === 'kitchen' ? 'bi-egg-fried' : 'bi-cup-hot';
                return `<div class="col-6 col-md-4 col-lg-3">
                    <button type="button" class="menu-card position-relative" data-id="${p.id}" ${soldOut ? 'disabled' : ''}>
                        <div class="menu-thumb">${p.image ? `<img src="${esc(p.image)}" alt="" loading="lazy">` : `<i class="bi ${icon}"></i>`}</div>
                        ${inCart ? `<span class="badge bg-primary rounded-pill qty-badge">${inCart}</span>` : ''}
                        <div class="p-2">
                            <div class="fw-semibold small lh-sm mb-1">${esc(p.name)}</div>
                            <div class="fw-bold text-primary small">${soldOut ? '<span class="text-danger">Habis</span>' : 'Rp' + rupiah(p.price)}</div>
                        </div>
                    </button>
                </div>`;
            }).join('');
        }

        document.getElementById('menuGrid').addEventListener('click', e => {
            const card = e.target.closest('.menu-card');
            if (!card) return;
            const product = byId(parseInt(card.dataset.id));
            if (modifiers[product.id]?.length) {
                openModifierModal(product);
            } else {
                addLine(product, [], [], 1, '');
            }
        });
        document.getElementById('searchInput').addEventListener('input', renderMenu);
        document.getElementById('catChips').addEventListener('click', e => {
            const btn = e.target.closest('[data-cat]');
            if (!btn) return;
            activeCat = btn.dataset.cat;
            document.querySelectorAll('#catChips [data-cat]').forEach(b => {
                b.classList.toggle('btn-primary', b === btn);
                b.classList.toggle('btn-outline-primary', b !== btn);
            });
            renderMenu();
        });

        // ---- Modifier modal ----------------------------------------------
        let modProduct = null;
        let modQty = 1;
        const modModal = () => Modal.getOrCreateInstance(document.getElementById('modifierModal'));

        function openModifierModal(product) {
            modProduct = product;
            modQty = 1;
            document.getElementById('modifierTitle').textContent = product.name;
            document.getElementById('modQty').value = 1;
            document.getElementById('modifierBody').innerHTML = modifiers[product.id].map(g => {
                const single = g.max === 1;
                return `<div class="mb-3" data-group="${g.id}" data-min="${g.min}" data-max="${g.max ?? ''}">
                    <div class="d-flex justify-content-between align-items-baseline mb-1">
                        <span class="fw-bold">${esc(g.name)}</span><small class="text-muted">${esc(g.label)}</small>
                    </div>
                    ${g.options.map(o => `<label class="d-flex align-items-center gap-2 border rounded-3 px-3 py-2 mb-1">
                        <input class="form-check-input m-0" type="${single ? 'radio' : 'checkbox'}" name="g${g.id}" value="${o.id}" data-price="${o.price}" data-name="${esc(o.name)}" ${o.is_default ? 'checked' : ''}>
                        <span class="flex-grow-1">${esc(o.name)}</span>
                        ${o.price ? `<small class="text-muted">+Rp${rupiah(o.price)}</small>` : ''}
                    </label>`).join('')}
                </div>`;
            }).join('') + `<label class="form-label small fw-semibold" for="modNote">Catatan item (opsional)</label>
                <input type="text" class="form-control" id="modNote" maxlength="255" placeholder="Contoh: tidak pedas">`;
            updateModPrice();
            modModal().show();
        }

        function selectedOptions() {
            return [...document.querySelectorAll('#modifierBody input:checked')];
        }

        function updateModPrice() {
            const extra = selectedOptions().reduce((a, i) => a + parseFloat(i.dataset.price), 0);
            document.getElementById('modPrice').textContent = rupiah((modProduct.price + extra) * modQty);
        }

        document.getElementById('modifierBody').addEventListener('change', e => {
            const group = e.target.closest('[data-group]');
            const max = parseInt(group?.dataset.max);
            if (group && e.target.type === 'checkbox' && max && group.querySelectorAll('input:checked').length > max) {
                e.target.checked = false;
                Swal.fire({ icon: 'info', text: `Maksimal ${max} pilihan.`, timer: 1500, showConfirmButton: false });
            }
            updateModPrice();
        });
        document.getElementById('modQtyMinus').addEventListener('click', () => { modQty = Math.max(1, modQty - 1); document.getElementById('modQty').value = modQty; updateModPrice(); });
        document.getElementById('modQtyPlus').addEventListener('click', () => { modQty = Math.min(50, modQty + 1); document.getElementById('modQty').value = modQty; updateModPrice(); });
        document.getElementById('modAddBtn').addEventListener('click', () => {
            for (const group of document.querySelectorAll('#modifierBody [data-group]')) {
                const min = parseInt(group.dataset.min) || 0;
                if (group.querySelectorAll('input:checked').length < min) {
                    const name = group.querySelector('.fw-bold').textContent;
                    Swal.fire({ icon: 'warning', text: `Pilih ${name} terlebih dahulu.` });
                    return;
                }
            }
            const opts = selectedOptions();
            addLine(modProduct, opts.map(i => parseInt(i.value)), opts.map(i => ({ name: i.dataset.name, price: parseFloat(i.dataset.price) })), modQty, document.getElementById('modNote').value.trim());
            modModal().hide();
        });

        // ---- Cart ----------------------------------------------------------
        function addLine(product, optionIds, options, quantity, notes) {
            const key = product.id + '|' + [...optionIds].sort((a, b) => a - b).join(',') + '|' + notes;
            const existing = cart.find(l => l.key === key);
            if (qtyInCart(product.id) + quantity > product.stock) {
                Swal.fire({ icon: 'warning', text: `Stok ${product.name} tinggal ${product.stock}.` });
                return;
            }
            if (existing) {
                existing.quantity += quantity;
            } else {
                const unit = product.price + options.reduce((a, o) => a + o.price, 0);
                cart.push({ key, id: product.id, name: product.name, optionIds, options, notes, unit, quantity });
            }
            saveCart();
            Swal.fire({ toast: true, position: 'top', icon: 'success', titleText: `${product.name} ditambahkan`, timer: 1000, showConfirmButton: false });
        }

        function saveCart() {
            sessionStorage.setItem(storageKey, JSON.stringify(cart));
            const count = cart.reduce((a, l) => a + l.quantity, 0);
            const total = cart.reduce((a, l) => a + l.unit * l.quantity, 0);
            document.getElementById('cartCount').textContent = count;
            document.getElementById('cartTotal').textContent = rupiah(total);
            document.getElementById('cartModalTotal').textContent = rupiah(total);
            document.getElementById('openCartBtn').disabled = count === 0;
            renderCartLines();
            renderMenu();
        }

        function renderCartLines() {
            document.getElementById('cartLines').innerHTML = cart.length ? cart.map((l, i) => `
                <div class="cart-line py-2 d-flex gap-2 align-items-start">
                    <div class="flex-grow-1 min-w-0">
                        <div class="fw-semibold">${esc(l.name)}</div>
                        ${l.options.length ? `<small class="text-muted d-block">${l.options.map(o => esc(o.name)).join(', ')}</small>` : ''}
                        ${l.notes ? `<small class="fst-italic text-warning-emphasis d-block">* ${esc(l.notes)}</small>` : ''}
                        <small class="fw-bold">Rp${rupiah(l.unit * l.quantity)}</small>
                    </div>
                    <div class="input-group input-group-sm flex-nowrap" style="width: 112px;">
                        <button class="btn btn-outline-secondary" type="button" data-dec="${i}">${l.quantity === 1 ? '<i class="bi bi-trash"></i>' : '−'}</button>
                        <span class="form-control text-center">${l.quantity}</span>
                        <button class="btn btn-outline-secondary" type="button" data-inc="${i}">+</button>
                    </div>
                </div>`).join('') : '<div class="text-center text-muted py-4">Belum ada menu dipilih.</div>';
        }

        document.getElementById('cartLines').addEventListener('click', e => {
            const dec = e.target.closest('[data-dec]');
            const inc = e.target.closest('[data-inc]');
            if (dec) {
                const line = cart[parseInt(dec.dataset.dec)];
                line.quantity -= 1;
                if (line.quantity <= 0) cart.splice(parseInt(dec.dataset.dec), 1);
            } else if (inc) {
                const line = cart[parseInt(inc.dataset.inc)];
                if (qtyInCart(line.id) + 1 > byId(line.id).stock) {
                    Swal.fire({ icon: 'warning', text: `Stok ${line.name} tinggal ${byId(line.id).stock}.` });
                    return;
                }
                line.quantity = Math.min(50, line.quantity + 1);
            } else {
                return;
            }
            saveCart();
            if (!cart.length) Modal.getOrCreateInstance(document.getElementById('cartModal')).hide();
        });

        // ---- Order progress (guest only) ----------------------------------
        const statusUrl = @json($isGuest ? route('table-order.status', $fixedTable->qr_token) : null);
        const GUEST_STATUS = {
            pending: ['Menunggu', 'bg-secondary', 'bi-hourglass-split'],
            preparing: ['Sedang dibuat', 'bg-warning text-dark', 'bi-fire'],
            ready: ['Siap diantar', 'bg-success', 'bi-check-circle'],
            served: ['Sudah diantar', 'bg-success', 'bi-check2-all'],
        };
        const isDone = i => i.status === 'ready' || i.status === 'served';

        let shownOrder = null;

        function renderProgress(order) {
            const box = document.getElementById('orderProgress');
            if (!box) return;
            // The status endpoint stops returning a bill once the cashier closes it; tell the
            // guest still on this page instead of silently dropping the tracker.
            // (A paid bill drops off once its items are ready; an open one once the cashier closes it.)
            if (!order && shownOrder) {
                const queue = shownOrder.queue_number ?? '-';
                document.getElementById('orderProgressBody').innerHTML = `
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-check-circle-fill text-success fs-4"></i>
                        <div><div class="fw-bold">${shownOrder.paid ? `Pesanan antrean #${queue} sudah siap & lunas.` : `Bill antrean #${queue} sudah ditutup kasir.`}</div>
                        <small class="text-muted">Terima kasih! Mau pesan lagi? Pilih menu di bawah.</small></div>
                    </div>`;
                shownOrder = null;
                return;
            }
            if (!order) {
                // Keep a closed-bill note on screen; hide only when nothing was ever shown.
                if (!document.getElementById('orderProgressBody').innerHTML.trim()) box.classList.add('d-none');
                return;
            }
            shownOrder = order;
            box.classList.remove('d-none');
            const total = order.items.length;
            const ready = order.items.filter(isDone).length;
            const cooking = order.items.filter(i => i.status === 'preparing').length;
            const allReady = total > 0 && ready === total;
            const allServed = total > 0 && order.items.every(i => i.status === 'served');
            const headline = allServed ? 'Semua pesanan sudah diantar. Selamat menikmati!'
                : allReady ? 'Semua pesanan siap diantar 🎉'
                : cooking || ready ? `${ready} dari ${total} item siap` : 'Pesanan diterima, menunggu diproses';
            document.getElementById('orderProgressBody').innerHTML = `
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <div class="fw-bold">Pesanan Anda${order.customer_name ? ' · ' + esc(order.customer_name) : ''}</div>
                        <small class="text-muted">Antrean #${order.queue_number ?? '-'} · dipesan ${esc(order.opened_at)}</small>
                    </div>
                    <span class="badge ${order.paid ? 'bg-success' : 'bg-light text-dark border'}">${order.paid ? 'Lunas' : 'Bayar di kasir'}</span>
                </div>
                <div class="fw-semibold small mb-1">${headline}</div>
                <div class="prog-steps mb-2">${order.items.map(i => `<span class="${isDone(i) ? 'on' : i.status === 'preparing' ? 'half' : ''}"></span>`).join('')}</div>
                ${order.items.map(i => {
                    const [label, cls, icon] = GUEST_STATUS[i.status] || GUEST_STATUS.pending;
                    return `<div class="d-flex justify-content-between align-items-start border-top py-2 gap-2">
                        <div class="small">${i.quantity}× ${esc(i.name)}${i.options ? `<div class="text-muted">${esc(i.options)}</div>` : ''}</div>
                        <span class="badge ${cls} item-status text-nowrap"><i class="bi ${icon} me-1"></i>${label}</span>
                    </div>`;
                }).join('')}
                <small class="text-muted d-block mt-1"><i class="bi bi-arrow-repeat me-1"></i>Diperbarui otomatis</small>`;
        }

        async function refreshProgress() {
            if (!statusUrl) return;
            try {
                const res = await fetch(statusUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
                if (res.ok) renderProgress((await res.json()).order);
            } catch (_) { /* next poll retries */ }
        }

        if (statusUrl) {
            refreshProgress();
            setInterval(refreshProgress, 8000);
        }

        // ---- Table map (waiter only) -------------------------------------
        const tablesUrl = @json($isGuest ? null : route('waiter.tables'));
        const serveUrl = @json($isGuest ? null : route('waiter.served'));
        let tables = @json($tableBoard);
        let deliveries = @json($deliveries);
        let selectedTableId = null;
        const STATUS = {
            pending: ['Menunggu', 'bg-secondary'],
            preparing: ['Dikerjakan', 'bg-warning text-dark'],
            ready: ['Siap diantar', 'bg-success'],
            served: ['Diantar', 'bg-light text-success border border-success'],
        };
        const selectedTable = () => tables.find(t => t.id === selectedTableId) || null;

        function renderTableMap() {
            const body = document.getElementById('tableMapBody');
            if (!body) return;
            const busy = tables.filter(t => t.bill || t.reservation?.seated).length;
            document.getElementById('tableSummary').textContent = `${busy} terisi · ${tables.length - busy} kosong`;
            const areas = [...new Set(tables.map(t => t.area))];
            body.innerHTML = areas.map(area => `
                <div class="small text-uppercase text-muted fw-bold mt-2 mb-1">${esc(area)}</div>
                <div class="row g-2">${tables.filter(t => t.area === area).map(t => {
                    const b = t.bill;
                    const count = b ? b.items.reduce((a, i) => a + i.quantity, 0) : 0;
                    const ready = b ? b.items.filter(isDone).length : 0;
                    const toServe = b ? b.items.filter(i => i.status === 'ready').length : 0;
                    const pct = b && b.items.length ? Math.round(ready / b.items.length * 100) : 0;
                    const seated = !b && t.reservation?.seated; // reservation guest arrived, nothing ordered yet
                    return `<div class="col-6 col-md-4 col-lg-3">
                        <button type="button" class="table-card ${b || seated ? 'is-busy' : ''} ${t.id === selectedTableId ? 'is-selected' : ''}" data-table-id="${t.id}">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="t-name">${esc(t.name)}</span>
                                ${tableBadge(t)}
                            </div>
                            ${b ? `<div class="small text-truncate mt-1"><i class="bi bi-person me-1"></i>${esc(b.customer_name || 'Tamu')} · #${b.queue_number ?? '-'}</div>
                                   <div class="small text-muted">${count} item · Rp${rupiah(b.total)} · sejak ${esc(b.opened_at)}</div>
                                   ${toServe ? `<div class="small fw-semibold text-success mt-1"><i class="bi bi-bell-fill me-1"></i>${toServe} item siap diantar</div>` : ''}
                                   <div class="t-progress mt-1" title="Siap ${ready}/${b.items.length}"><span style="width:${pct}%"></span></div>`
                                : `<div class="small text-muted mt-1">${t.capacity ? t.capacity + ' kursi' : 'Siap dipakai'}</div>`}
                            ${t.reservation ? `<div class="small fw-semibold text-primary mt-1 text-truncate"><i class="bi bi-bookmark-star me-1"></i>${t.reservation.seated ? 'Tamu reservasi' : 'Reservasi ' + esc(t.reservation.time)} · ${esc(t.reservation.name)} (${t.reservation.party_size} org)</div>` : ''}
                        </button>
                    </div>`;
                }).join('')}</div>`).join('');
        }

        function tableBadge(t) {
            if (t.bill) return '<span class="badge bg-warning text-dark">Terisi</span>';
            if (t.reservation?.seated) return '<span class="badge bg-primary">Tamu datang</span>';
            return '<span class="badge bg-success">Kosong</span>';
        }

        function renderTableInfo() {
            const info = document.getElementById('tableInfo');
            if (!info) return;
            const t = selectedTable();
            info.classList.toggle('d-none', !t);
            if (!t) return;
            const b = t.bill;
            document.getElementById('tableInfoBody').innerHTML = `
                ${t.reservation && !b ? `<div class="alert alert-primary py-1 px-2 small mb-2"><i class="bi bi-bookmark-star me-1"></i>${t.reservation.seated
                    ? `Tamu reservasi <b>${esc(t.reservation.name)}</b> (${t.reservation.party_size} orang) sudah datang. Catat pesanannya di meja ini; DP memotong tagihan di kasir.`
                    : `Meja ini direservasi <b>${esc(t.reservation.name)}</b> jam ${esc(t.reservation.time)} (${t.reservation.party_size} orang).`}</div>` : ''}
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <div class="fw-bold fs-5">${esc(t.name)} ${tableBadge(t).replace('class="badge', 'class="align-middle badge')}</div>
                        <small class="text-muted">${b ? `${esc(b.customer_name || 'Tamu')} · Antrean #${b.queue_number ?? '-'} · ${esc(b.source)} · sejak ${esc(b.opened_at)}` : 'Belum ada pesanan. Pesanan baru akan membuka bill meja ini.'}</small>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="changeTableBtn">Ganti meja</button>
                </div>
                ${b && b.notes ? `<div class="alert alert-warning py-1 px-2 small mb-2"><i class="bi bi-chat-left-text me-1"></i>${esc(b.notes).replace(/\n/g, '<br>')}</div>` : ''}
                ${b ? `<div class="small fw-semibold mb-1">Sudah dipesan (pesanan baru ditambahkan ke bill ini):</div>
                    ${b.items.map(i => `<div class="d-flex justify-content-between align-items-start border-top py-1 gap-2">
                        <div class="small">${i.quantity}× ${esc(i.name)}
                            <i class="bi ${i.station === 'kitchen' ? 'bi-fire' : 'bi-cup-hot'} text-muted ms-1"></i>
                            ${i.options ? `<div class="text-muted">${esc(i.options)}</div>` : ''}
                            ${i.notes ? `<div class="fst-italic text-warning-emphasis">* ${esc(i.notes)}</div>` : ''}
                        </div>
                        <span class="badge item-status ${(STATUS[i.status] || STATUS.pending)[1]}">${(STATUS[i.status] || STATUS.pending)[0]}</span>
                    </div>`).join('')}
                    <div class="d-flex justify-content-between fw-bold border-top pt-2 small"><span>Total sementara</span><span>Rp${rupiah(b.total)}</span></div>` : ''}`;
        }

        function renderDeliveries() {
            const panel = document.getElementById('deliveryPanel');
            if (!panel) return;
            const count = deliveries.reduce((a, d) => a + d.items.length, 0);
            panel.classList.toggle('d-none', !count);
            document.getElementById('deliveryCount').textContent = count;
            document.getElementById('deliveryBody').innerHTML = deliveries.map(d => `
                <div class="card border-0 shadow-sm delivery-card">
                    <div class="card-body p-2 px-3">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <div class="min-w-0">
                                <span class="fw-bold fs-6"><i class="bi bi-grid-3x3-gap me-1"></i>${esc(d.table_name || '-')}</span>
                                <small class="text-muted">${d.customer_name ? ' · ' + esc(d.customer_name) : ''} · #${d.queue_number ?? '-'}</small>
                            </div>
                            ${d.items.length > 1 ? `<button type="button" class="btn btn-sm btn-success text-nowrap" data-serve="${d.items.map(i => i.id).join(',')}"><i class="bi bi-check2-all me-1"></i>Semua diantar</button>` : ''}
                        </div>
                        ${d.items.map(i => `<div class="d-flex justify-content-between align-items-center border-top py-1 gap-2">
                            <div class="small">${i.quantity}× ${esc(i.name)}
                                <i class="bi ${i.station === 'kitchen' ? 'bi-fire' : 'bi-cup-hot'} text-muted ms-1"></i>
                                ${i.options ? `<div class="text-muted">${esc(i.options)}</div>` : ''}
                                ${i.notes ? `<div class="fst-italic text-warning-emphasis">* ${esc(i.notes)}</div>` : ''}
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-success text-nowrap" data-serve="${i.id}"><i class="bi bi-check2 me-1"></i>Sudah diantar</button>
                        </div>`).join('')}
                    </div>
                </div>`).join('');
        }

        async function markServed(ids, btn) {
            btn.disabled = true;
            try {
                const res = await fetch(serveUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ detail_ids: ids }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal menandai pesanan. Coba lagi.');
                tables = data.tables;
                deliveries = data.deliveries;
                renderDeliveries();
                renderTableMap();
                renderTableInfo();
            } catch (err) {
                btn.disabled = false;
                Swal.fire({ icon: 'error', text: err.message });
            }
        }

        function selectTable(id) {
            selectedTableId = id;
            const t = selectedTable();
            document.getElementById('tableBtnLabel').textContent = t ? t.name : 'Pilih meja';
            document.getElementById('tableMap').classList.toggle('d-none', !!t);
            const nameInput = document.getElementById('customerName');
            if (t && t.bill && t.bill.customer_name && !nameInput.value) nameInput.value = t.bill.customer_name;
            renderTableMap();
            renderTableInfo();
        }

        // Ready-to-serve item ids already shown, so the poll can tell the waiter
        // (toast + vibration) when the bar or kitchen finishes something new.
        let seenReady = null;

        function announceReady(list) {
            const fresh = seenReady ? list.filter(d => d.items.some(i => !seenReady.has(i.id))) : [];
            seenReady = new Set(list.flatMap(d => d.items.map(i => i.id)));
            if (!fresh.length) return;
            if (navigator.vibrate) navigator.vibrate([200, 100, 200]);
            Swal.fire({
                toast: true, position: 'top', icon: 'success', timer: 6000, timerProgressBar: true, showConfirmButton: false,
                // titleText, not title: names typed by guests must not be parsed as HTML.
                titleText: 'Siap diantar: ' + fresh.map(d => d.table_name || ('#' + d.queue_number)).join(', '),
                text: 'Ketuk untuk melihat daftar antar.',
                didOpen: el => {
                    el.style.cursor = 'pointer';
                    el.addEventListener('click', () => {
                        Swal.close();
                        document.getElementById('deliveryPanel')?.scrollIntoView({ behavior: 'smooth' });
                    });
                },
            });
        }

        async function refreshTables() {
            if (!tablesUrl) return;
            try {
                const res = await fetch(tablesUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
                if (!res.ok) return;
                const data = await res.json();
                tables = data.tables;
                deliveries = data.deliveries || [];
                announceReady(deliveries);
                if (selectedTableId && !selectedTable()) selectedTableId = null;
                renderDeliveries();
                renderTableMap();
                renderTableInfo();
            } catch (_) { /* next poll retries */ }
        }

        if (tablesUrl) {
            document.getElementById('tableMapBody').addEventListener('click', e => {
                const card = e.target.closest('[data-table-id]');
                if (card) selectTable(parseInt(card.dataset.tableId));
            });
            document.getElementById('tableInfo').addEventListener('click', e => {
                if (e.target.closest('#changeTableBtn')) {
                    document.getElementById('tableMap').classList.remove('d-none');
                    document.getElementById('tableMap').scrollIntoView({ behavior: 'smooth' });
                }
            });
            document.getElementById('tableBtn').addEventListener('click', () => {
                document.getElementById('tableMap').classList.toggle('d-none');
            });
            document.getElementById('deliveryBody').addEventListener('click', e => {
                const btn = e.target.closest('[data-serve]');
                if (btn) markServed(btn.dataset.serve.split(',').map(Number), btn);
            });
            announceReady(deliveries); // baseline: what is already on screen is not "new"
            renderDeliveries();
            renderTableMap();
            setInterval(refreshTables, 10000);
        }

        document.getElementById('openCartBtn').addEventListener('click', () => {
            if (tablesUrl) {
                const t = selectedTable();
                document.getElementById('cartTableLabel').textContent = t ? t.name + (t.bill ? ' (tambah ke bill)' : '') : '';
            }
            Modal.getOrCreateInstance(document.getElementById('cartModal')).show();
        });

        // ---- Confirm order -------------------------------------------------
        document.getElementById('confirmBtn').addEventListener('click', async () => {
            const customerName = document.getElementById('customerName').value.trim();
            if (tablesUrl && !selectedTable()) {
                Swal.fire({ icon: 'warning', text: 'Pilih meja terlebih dahulu (di bagian atas).' });
                return;
            }
            if (isGuest && !customerName) {
                Swal.fire({ icon: 'warning', text: 'Isi nama Anda agar pesanan mudah dikenali.' });
                document.getElementById('customerName').focus();
                return;
            }

            const tableName = isGuest ? @json($fixedTable?->name) : selectedTable().name;
            const confirm = await Swal.fire({
                icon: 'question',
                title: 'Kirim pesanan?',
                html: `Pesanan untuk <b>${esc(tableName)}</b> langsung diteruskan ke dapur &amp; bar.<br>Pembayaran dilakukan di kasir.`,
                showCancelButton: true,
                confirmButtonText: 'Ya, kirim',
                cancelButtonText: 'Periksa lagi',
                reverseButtons: true,
            });
            if (!confirm.isConfirmed) return;

            const btn = document.getElementById('confirmBtn');
            btn.disabled = true;
            try {
                const res = await fetch(submitUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({
                        table_id: tablesUrl ? selectedTableId : undefined,
                        customer_name: customerName || null,
                        notes: document.getElementById('orderNotes').value.trim() || null,
                        items: cart.map(l => ({ id: l.id, quantity: l.quantity, modifier_option_ids: l.optionIds, notes: l.notes || null })),
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success) {
                    const msg = data.message || (data.errors ? Object.values(data.errors).flat()[0] : null) || (res.status === 429 ? 'Terlalu banyak pesanan. Tunggu sebentar lalu coba lagi.' : 'Pesanan gagal dikirim.');
                    throw new Error(msg);
                }

                cart = [];
                saveCart();
                document.getElementById('orderNotes').value = '';
                if (!isGuest) {
                    document.getElementById('customerName').value = '';
                    refreshTables();
                }
                if (isGuest) {
                    refreshProgress().then(() => document.getElementById('orderProgress').scrollIntoView({ behavior: 'smooth' }));
                }
                Modal.getOrCreateInstance(document.getElementById('cartModal')).hide();
                Swal.fire({
                    icon: 'success',
                    title: 'Pesanan terkirim!',
                    html: `${esc(data.order.table_name)} · Antrean <b>#${data.order.queue_number ?? '-'}</b><br>${esc(data.message)}`,
                });
            } catch (err) {
                Swal.fire({ icon: 'error', title: 'Gagal', text: err.message });
            } finally {
                btn.disabled = false;
            }
        });

        saveCart();
    });
    </script>
    @unless($isGuest)
        @include('partials.page-guide')
    @endunless
</body>
</html>
