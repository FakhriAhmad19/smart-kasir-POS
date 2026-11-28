@php
    $storeName = \App\Models\Setting::get('store_name', 'Smart Kasir');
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
        .menu-card { border: 1px solid var(--border-color); border-radius: var(--radius-md); background: var(--paper); overflow: hidden; height: 100%; text-align: left; width: 100%; padding: 0; }
        .menu-card:disabled { opacity: .5; }
        .menu-thumb { aspect-ratio: 4 / 3; background: var(--surface-200); display: flex; align-items: center; justify-content: center; font-size: 2rem; color: var(--text-muted); }
        .menu-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .menu-card .qty-badge { position: absolute; top: 8px; right: 8px; }
        .cart-bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 1030; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); background: var(--paper); border-top: 1px solid var(--border-color); }
        .cart-line + .cart-line { border-top: 1px solid var(--border-color); }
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
                    <select id="tableSelect" class="form-select form-select-sm" aria-label="Pilih meja">
                        <option value="">Pilih meja…</option>
                        @foreach($tables->groupBy(fn ($t) => $t->area ?: 'Lainnya') as $area => $areaTables)
                            <optgroup label="{{ $area }}">
                                @foreach($areaTables as $table)
                                    <option value="{{ $table->id }}">{{ $table->name }}{{ in_array($table->id, $occupied) ? ' • terisi' : '' }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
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
        @endif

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
            Swal.fire({ toast: true, position: 'top', icon: 'success', title: `${product.name} ditambahkan`, timer: 1000, showConfirmButton: false });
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

        const tableSelect = document.getElementById('tableSelect');
        document.getElementById('openCartBtn').addEventListener('click', () => {
            if (tableSelect) {
                const opt = tableSelect.selectedOptions[0];
                document.getElementById('cartTableLabel').textContent = tableSelect.value ? ' · ' + opt.textContent.replace(' • terisi', '') : '';
            }
            Modal.getOrCreateInstance(document.getElementById('cartModal')).show();
        });

        // ---- Confirm order -------------------------------------------------
        document.getElementById('confirmBtn').addEventListener('click', async () => {
            const customerName = document.getElementById('customerName').value.trim();
            if (tableSelect && !tableSelect.value) {
                Swal.fire({ icon: 'warning', text: 'Pilih meja terlebih dahulu (di bagian atas).' });
                return;
            }
            if (isGuest && !customerName) {
                Swal.fire({ icon: 'warning', text: 'Isi nama Anda agar pesanan mudah dikenali.' });
                document.getElementById('customerName').focus();
                return;
            }

            const tableName = isGuest ? @json($fixedTable?->name) : tableSelect.selectedOptions[0].textContent.replace(' • terisi', '');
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
                        table_id: tableSelect ? parseInt(tableSelect.value) : undefined,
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
                    const opt = tableSelect.selectedOptions[0];
                    if (!opt.textContent.includes('• terisi')) opt.textContent += ' • terisi';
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
</body>
</html>
