@extends('layouts.bootstrap')
@section('title', 'Exchange')

@section('content')
<style>
    /* Matching POS Brand Colors */
    :root {
        --brand-red: #B5483F;
        --brand-red-hover: #9c3c34;
        --brand-red-focus: rgba(181, 72, 63, 0.25);
    }

    .exchange-card {
        border: 1px solid rgba(0,0,0,.05);
        transition: transform .15s, box-shadow .15s;
        cursor: pointer;
    }
    .exchange-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,.1);
    }
    .exchange-card .img-wrap {
        height: 100px;
        overflow: hidden;
        border-top-left-radius: .375rem;
        border-top-right-radius: .375rem;
        background: var(--bs-secondary-bg);
        display: flex;
        align-items: center;
        justify-content: center;
        position: relative;
    }
    .exchange-card .img-wrap img { width: 100%; height: 100%; object-fit: cover; }
    .exchange-card .img-wrap .initial { font-size: 2rem; font-weight: bold; color: var(--bs-secondary-color); }

    .btn-brand {
        background-color: var(--brand-red);
        color: white;
        border: none;
        font-weight: 600;
    }
    .btn-brand:hover, .btn-brand:focus {
        background-color: var(--brand-red-hover);
        color: white;
    }

    .form-control:focus, .form-select:focus {
        border-color: var(--brand-red);
        box-shadow: 0 0 0 0.25rem var(--brand-red-focus);
    }

    .chip-btn { border-radius: 50rem !important; padding: 0.4rem 1rem; font-size: 0.85rem; font-weight: 600; }

    .table-return th { font-size: 0.8rem; text-transform: uppercase; color: var(--bs-secondary-color); font-weight: 600; border-bottom-width: 1px; }
    .table-return td { vertical-align: middle; }

    .sticky-summary { position: sticky; top: 20px; z-index: 10; }

    .cart-list { max-height: 200px; overflow-y: auto; }
    .cart-list li { padding: 8px 12px; }

    .table-actions { white-space: nowrap; }
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="mb-1 fw-bold">Exchange</h2>
        <p class="text-muted mb-0">Exchange several items from one receipt at once. The replacement total must equal the returned items total. No refunds.</p>
    </div>
</div>

@if ($errors->any())
    <div class="alert alert-danger shadow-sm"><ul class="mb-0">
        @foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach
    </ul></div>
@endif
@if ($error)
    <div class="alert alert-warning shadow-sm">{{ $error }}</div>
@endif

<form method="GET" action="{{ route('exchange.index') }}" class="row g-2 mb-4" style="max-width: 600px;" id="lookupForm">
    <div class="col-12 col-sm">
        <input type="text" name="receipt" id="receiptBox" class="form-control form-control-lg" value="{{ $receipt }}"
               placeholder="Receipt number (e.g. R-000012 or 12)" autocomplete="off" @if (! $sale) autofocus @endif>
    </div>
    <div class="col-12 col-sm-auto d-flex gap-2">
        <button type="button" class="btn btn-dark btn-lg d-inline-flex align-items-center gap-2" id="scanReceipt" aria-label="Scan the receipt QR code">
            @include('partials.qr-icon') Scan
        </button>
        <button class="btn btn-outline-dark btn-lg">Find</button>
    </div>
</form>

<script>
    (function () {
        const box = document.getElementById('receiptBox');
        const form = document.getElementById('lookupForm');
        box.addEventListener('input', () => { if (/^R-\d{6}$/i.test(box.value.trim())) form.submit(); });
        document.getElementById('scanReceipt').addEventListener('click', () => {
            InvenScan.open('Scan the receipt QR code', code => { box.value = code; form.submit(); });
        });
    })();
</script>

@if ($sale)
<form method="POST" action="{{ route('exchange.store') }}" id="exchangeForm">
    @csrf
    <input type="hidden" name="original_sale_id" value="{{ $sale->id }}">

    <div class="alert alert-info d-flex justify-content-between align-items-center mb-4 shadow-sm border-0">
        <div>
            <strong>Receipt: {{ $sale->receipt_no }}</strong><br>
            <span class="text-muted small">{{ $sale->created_at->format('M d, Y h:i A') }} &middot; Cashier: {{ $sale->cashier->name ?? '-' }}</span>
        </div>
        <span class="badge bg-dark">Original Sale</span>
    </div>

    <div class="row g-4">
        <!-- LEFT COLUMN: Items to Return & Summary -->
        <div class="col-lg-5">

            <div class="card shadow-sm border-0 mb-3">
                <div class="card-header bg-white border-bottom-0 pt-3 pb-0 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold">1. Items being returned</h5>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="selectAllReturns" style="cursor: pointer;">
                        <label class="form-check-label small fw-bold text-danger" for="selectAllReturns" style="cursor: pointer;">Return All</label>
                    </div>
                </div>
                <div class="card-body p-0">
                    <table class="table table-return mb-0">
                        <thead>
                            <tr>
                                <th class="ps-3">Item</th>
                                <th>Paid</th>
                                <th class="text-center" style="width: 120px;">Return Qty</th>
                                <th class="pe-3">Condition</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach ($lines as $l)
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-bold text-dark">{{ $l['item']->p_name }}</div>
                                    <div class="small text-muted">{{ $l['left'] }} available</div>
                                </td>
                                <td>₱{{ number_format($l['unit_credit'], 2) }}</td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <input type="checkbox" class="form-check-input mt-0 ret-chk" style="width: 20px; height: 20px; cursor: pointer;">
                                        <input type="number" class="form-control form-control-sm text-center fw-bold ret-qty"
                                               min="1" max="{{ $l['left'] }}" value="{{ old('returns.'.$l['item']->id.'.quantity', '') }}"
                                               name="returns[{{ $l['item']->id }}][quantity]"
                                               data-credit="{{ $l['unit_credit'] }}" data-total="{{ $l['credit_total'] }}" data-sold="{{ $l['item']->quantity }}" data-max="{{ $l['left'] }}"
                                               data-product-id="{{ $l['item']->product_id }}" placeholder="0">
                                    </div>
                                </td>
                                <td class="pe-3">
                                    <select name="returns[{{ $l['item']->id }}][condition]" class="form-select form-select-sm">
                                        <option value="good" @selected(old('returns.'.$l['item']->id.'.condition', 'good') === 'good')>Good</option>
                                        <option value="damaged" @selected(old('returns.'.$l['item']->id.'.condition') === 'damaged')>Damaged</option>
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- REPLACEMENT CART -->
            <div class="card shadow-sm border-0 mb-3 d-none" id="replacementCartContainer">
                <div class="card-header bg-white border-bottom-0 pt-3 pb-0">
                    <h6 class="mb-0 fw-bold">Selected Replacements</h6>
                </div>
                <ul class="list-group list-group-flush cart-list" id="replacementCartList">
                    <!-- Cart items injected via JS -->
                </ul>
            </div>

            <!-- SUMMARY BOX -->
            <div class="card shadow-sm border-0 sticky-summary">
                <div class="card-body bg-light rounded">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Returned items credit</span>
                        <span class="fw-bold" id="sumCredit">-₱0.00</span>
                    </div>
                    <div class="d-flex justify-content-between mb-3">
                        <span class="text-muted">Replacement items</span>
                        <span class="fw-bold" id="sumTaken">₱0.00</span>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="fs-6 fw-bold">Difference</span>
                        <span class="fs-5 fw-bold text-danger" id="sumMatch">Select items...</span>
                    </div>
                    <div id="warn" class="alert alert-danger py-2 small mt-2 d-none"></div>

                    <label for="exchangeReason" class="form-label">Reason (optional)</label>
                    <input id="exchangeReason" type="text" name="reason" class="form-control mb-3" maxlength="255" value="{{ old('reason') }}" placeholder="Wrong size, changed mind...">
                    <button type="submit" id="submitBtn" class="btn btn-danger btn-lg w-100 fw-bold" disabled>Complete exchange</button>
                    <a href="{{ route('exchange.index') }}" class="btn btn-outline-secondary w-100 mt-2" id="cancelExchangeBtn">Cancel</a>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: Replacement Grid -->
        <div class="col-lg-7">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white border-bottom-0 pt-3 pb-0">
                    <h5 class="mb-0 fw-bold">2. Replacement items</h5>
                    <p class="text-muted small mb-3" id="gridHint">Select returned items, then combine any replacement items to match their total.</p>
                </div>
                <div class="card-body">

                    <div class="input-group mb-3 shadow-sm">
                        <input type="text" id="pSearch" class="form-control" placeholder="Search by name or SKU" autocomplete="off">
                        <button type="button" class="btn btn-dark px-3" id="scanItem" aria-label="Scan the item QR code">
                            @include('partials.qr-icon')
                        </button>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mb-4" id="catChips">
                        <button type="button" class="btn btn-sm btn-danger chip-btn chip" data-cat="">All</button>
                        @foreach ($categories as $c)
                            <button type="button" class="btn btn-sm btn-outline-secondary chip-btn chip" data-cat="{{ $c->id }}">{{ $c->category_name }}</button>
                        @endforeach
                    </div>

                    <div class="row g-3" id="grid" style="max-height: 500px; overflow-y: auto; padding-bottom: 20px;">
                        <!-- Grid items injected via JS -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Hidden Cart Table (Kept for form submission and logic) -->
    <div class="d-none">
        <table>
            <tbody id="newRows"></tbody>
        </table>

    </div>
</form>

<!-- CUSTOM ABANDON MODAL (Floating Window) -->
<div class="modal fade" id="leaveWarningModal" tabindex="-1" data-bs-theme="{{ auth()->user()->theme ?: 'light' }}">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-danger text-white border-0">
                <h5 class="modal-title fw-bold">Leave Exchange?</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <div class="mb-3">
                    <span class="fs-1 text-danger">⚠</span>
                </div>
                <h5 class="fw-bold">You have unsaved changes.</h5>
                <p class="text-muted">If you leave now, your return and replacement selections will be lost.</p>
            </div>
            <div class="modal-footer border-0 pt-0 d-flex justify-content-center gap-2 pb-4">
                <!-- RENAMED BUTTONS -->
                <button type="button" class="btn btn-outline-secondary px-4 fw-bold" data-bs-dismiss="modal">Continue Exchange</button>
                <button type="button" class="btn btn-danger px-4 fw-bold" id="confirmLeaveBtn">Leave & Lose Changes</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    try {
        const products = @json($products);
        const byId = Object.fromEntries(products.map(p => [p.id, p]));
        const cart = {};
        const previousItems = @json(old('items', []));
        Object.values(previousItems).forEach(item => {
            if (byId[item.product_id]) cart[item.product_id] = Math.min(byId[item.product_id].stock, Math.max(1, parseInt(item.quantity, 10) || 1));
        });
        let activeCat = '';
        let isSubmitting = false;
        let targetUrl = null;

        const $ = id => document.getElementById(id);
        const money = n => '₱' + Number(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

        let leaveModal = null;
        if ($('leaveWarningModal')) {
            leaveModal = new bootstrap.Modal($('leaveWarningModal'));
        }

        function hasChanges() {
            const hasReturns = Array.from(document.querySelectorAll('.ret-qty')).some(i => (parseFloat(i.value) || 0) > 0);
            const hasReplacements = Object.keys(cart).length > 0;
            return hasReturns || hasReplacements;
        }

        // 1. Native browser warning (unavoidable for tab close / refresh)
        window.addEventListener('beforeunload', function (e) {
            if (!window.invenSessionExpired && !isSubmitting && hasChanges()) {
                e.preventDefault();
                e.returnValue = '';
                return '';
            }
        });

        // 2. Intercept internal link clicks
        document.addEventListener('click', function(e) {
            const anchor = e.target.closest('a');
            if (!anchor) return;
            if (anchor.target === '_blank' || anchor.href.startsWith('javascript:') || anchor.getAttribute('href') === '#') return;

            if (anchor.hostname === window.location.hostname && !isSubmitting && hasChanges()) {
                e.preventDefault();
                targetUrl = anchor.href;
                if (leaveModal) leaveModal.show();
            }
        });

        // 3. Handle "Cancel" button on the page
        if ($('cancelExchangeBtn')) {
            $('cancelExchangeBtn').addEventListener('click', function(e) {
                if (hasChanges()) {
                    e.preventDefault();
                    targetUrl = this.href;
                    if (leaveModal) leaveModal.show();
                }
            });
        }

        // 4. Handle the "Leave & Lose Changes" button in the modal
        if ($('confirmLeaveBtn')) {
            $('confirmLeaveBtn').addEventListener('click', function() {
                isSubmitting = true;
                if (leaveModal) leaveModal.hide();
                setTimeout(() => {
                    window.location.href = targetUrl;
                }, 150);
            });
        }

        // --- CALCULATION ENGINE ---
        function recalc() {
            let credit = 0;
            document.querySelectorAll('.ret-qty').forEach(input => {
                let val = parseFloat(input.value);
                if (!isNaN(val) && val > 0) {
                    credit += Math.round(Number(input.dataset.total) * val / Number(input.dataset.sold) * 100) / 100;
                }
            });

            let taken = 0;
            for (let id in cart) {
                if (byId[id]) {
                    taken += parseFloat(byId[id].price) * cart[id];
                }
            }

            credit = Math.round(credit * 100) / 100;
            taken = Math.round(taken * 100) / 100;
            let diff = Math.round((taken - credit) * 100) / 100;

            if ($('sumTaken')) $('sumTaken').textContent = '₱' + taken.toFixed(2);
            if ($('sumCredit')) $('sumCredit').textContent = '-₱' + credit.toFixed(2);

            let diffEl = $('sumMatch');
            if (diffEl) {
                if (Math.abs(diff) < 0.01 && taken > 0 && credit > 0) {
                    diffEl.textContent = 'Exact Match';
                    diffEl.className = 'fs-4 fw-bold text-success';
                    if ($('submitBtn')) $('submitBtn').disabled = false;
                } else {
                    if (diff > 0) {
                        diffEl.textContent = `Remove ₱${diff.toFixed(2)} from replacements`;
                    } else if (diff < 0) {
                        diffEl.textContent = `Select ₱${Math.abs(diff).toFixed(2)} more`;
                    } else {
                        diffEl.textContent = 'Select items...';
                    }
                    diffEl.className = 'fs-5 fw-bold text-danger';
                    if ($('submitBtn')) $('submitBtn').disabled = true;
                }
            }

            if ($('warn')) {
                const bad = taken > 0 && credit > 0 && Math.abs(diff) >= 0.01;
                $('warn').classList.toggle('d-none', !bad);
                if (bad) $('warn').textContent = 'Exchanges are only allowed for the exact same price. Please adjust the items.';
            }

            renderGrid(credit);
        }

        function renderGrid(credit) {
            let search = $('pSearch').value.trim().toLowerCase();

            if (credit === 0) {
                if ($('grid')) $('grid').innerHTML = `<div class="col-12 text-muted p-4 text-center border rounded bg-light">Please select an item to return on the left.</div>`;
                if ($('gridHint')) {
                    $('gridHint').textContent = 'Select returned items, then combine any replacement items to match their total.';
                    $('gridHint').className = 'text-muted small mb-3';
                }
                return;
            }

            let list = products.filter(p => {
                if (activeCat !== '' && String(p.category) !== String(activeCat)) return false;
                if (search && !p.name.toLowerCase().includes(search) && !(p.sku || '').toLowerCase().includes(search)) return false;
                return true;
            });

            if ($('gridHint')) {
                $('gridHint').textContent = `Combine replacement items to match ₱${credit.toFixed(2)}.`;
                $('gridHint').className = 'text-success small mb-3 fw-bold';
            }

            if (!list.length) {
                if ($('grid')) $('grid').innerHTML = `<div class="col-12 text-muted p-4 text-center border rounded bg-light">No replacement items found.</div>`;
                return;
            }

            if ($('grid')) {
                $('grid').innerHTML = list.map(p => {
                    const pic = p.image
                        ? `<img loading="lazy" decoding="async" src="${esc(p.image)}" alt="">`
                        : `<div class="initial">${esc(p.name.charAt(0).toUpperCase())}</div>`;

                    const inCartQty = cart[p.id] || 0;
                    const cartBadge = inCartQty > 0 ? `<span class="position-absolute top-0 end-0 badge bg-danger m-2 rounded-pill shadow-sm">${inCartQty}</span>` : '';
                    const addIcon = `<span class="position-absolute bottom-0 end-0 m-2 bg-danger text-white rounded-circle shadow d-flex align-items-center justify-content-center" style="width: 28px; height: 28px; font-weight: bold;">+</span>`;

                    return `<div class="col-6 col-md-4">
                        <div class="card exchange-card h-100 border-0 shadow-sm" data-id="${p.id}">
                            <div class="img-wrap position-relative">
                                ${pic}
                                ${cartBadge}
                                ${addIcon}
                            </div>
                            <div class="card-body p-2">
                                <div class="fw-bold text-dark text-truncate" style="font-size: 0.9rem;">${esc(p.name)}</div>
                                <div class="d-flex justify-content-between align-items-center mt-1">
                                    <span class="fw-bold" style="color: var(--brand-red);">${money(p.price)}</span>
                                    <span class="badge bg-light text-dark border">${p.stock} left</span>
                                </div>
                            </div>
                        </div>
                    </div>`;
                }).join('');
            }
        }

        function renderCart() {
            const ids = Object.keys(cart);
            const container = $('replacementCartContainer');
            const list = $('replacementCartList');

            if ($('newRows')) $('newRows').innerHTML = '';

            if (!ids.length) {
                if (container) container.classList.add('d-none');
                recalc();
                return;
            }

            if (container) container.classList.remove('d-none');

            let html = '';
            ids.forEach((id, i) => {
                const p = byId[id];
                html += `<li class="list-group-item d-flex justify-content-between align-items-center">
                    <div>
                        <div class="fw-bold text-dark">${esc(p.name)}</div>
                        <div class="text-muted small">${money(p.price)}</div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary px-2" onclick="changeCartQty(${p.id}, -1)">-</button>
                        <input type="number" class="form-control form-control-sm text-center" style="width:70px" aria-label="Replacement quantity" min="1" max="${p.stock}" value="${cart[id]}" onfocus="this.select()" onchange="setCartQty(${p.id}, this.value)">
                        <button type="button" class="btn btn-sm btn-outline-secondary px-2" onclick="changeCartQty(${p.id}, 1)">+</button>
                        <button type="button" class="btn btn-sm btn-outline-danger px-2 ms-2" onclick="removeCartItem(${p.id})">X</button>
                    </div>
                </li>`;

                if ($('newRows')) {
                    $('newRows').innerHTML += `<tr>
                        <td><input type="hidden" name="items[${i}][product_id]" value="${p.id}"></td>
                        <td><input type="hidden" name="items[${i}][quantity]" value="${cart[id]}"></td>
                    </tr>`;
                }
            });

            if (list) list.innerHTML = html;
            recalc();
        }

        window.changeCartQty = function(id, change) {
            cart[id] = Math.min(byId[id].stock, (cart[id] || 0) + change);
            if (cart[id] <= 0) delete cart[id];
            renderCart();
        };

        window.setCartQty = function(id, value) {
            cart[id] = Math.min(byId[id].stock, Math.max(1, parseInt(value, 10) || 1));
            renderCart();
        };

        window.removeCartItem = function(id) {
            delete cart[id];
            renderCart();
        };

        function addProduct(id) {
            if (cart[id] >= byId[id].stock) return;
            cart[id] = (cart[id] || 0) + 1;
            renderCart();
        }

        if ($('grid')) {
            $('grid').addEventListener('click', e => {
                const card = e.target.closest('.exchange-card');
                if (!card) return;
                const id = card.dataset.id;
                if (id) addProduct(id);
            });
        }

        function addByCode(raw, allowSingle) {
            const q = String(raw).trim().toLowerCase();
            if (!q) return false;
            const exact = products.find(p => (p.barcode || '').toLowerCase() === q || (p.sku || '').toLowerCase() === q);
            let hit = exact || null;
            if (!hit && allowSingle) {
                const search = $('pSearch').value.trim().toLowerCase();
                const list = products.filter(p => p.name.toLowerCase().includes(search));
                if (list.length === 1) hit = list[0];
            }
            if (!hit) return false;
            addProduct(hit.id);
            return true;
        }

        if ($('catChips')) {
            $('catChips').addEventListener('click', e => {
                const b = e.target.closest('.chip'); if (!b) return;
                activeCat = b.dataset.cat;
                document.querySelectorAll('.chip').forEach(c => {
                    const on = c === b;
                    c.classList.toggle('btn-danger', on);
                    c.classList.toggle('btn-outline-secondary', !on);
                });
                recalc();
            });
        }

        if ($('pSearch')) {
            $('pSearch').addEventListener('input', recalc);
            $('pSearch').addEventListener('keydown', e => {
                if (e.key !== 'Enter') return; e.preventDefault();
                if (addByCode($('pSearch').value, true)) { $('pSearch').value = ''; recalc(); }
            });
        }

        if ($('scanItem')) {
            $('scanItem').addEventListener('click', () => {
                InvenScan.open('Scan the item QR code', code => {
                    if (!addByCode(code, false)) { $('pSearch').value = code; recalc(); }
                });
            });
        }

        if ($('selectAllReturns')) {
            $('selectAllReturns').addEventListener('change', function(e) {
                const isChecked = e.target.checked;
                document.querySelectorAll('.ret-qty').forEach(input => {
                    if (isChecked) {
                        input.value = input.dataset.max;
                    } else {
                        input.value = '';
                    }
                });
                document.querySelectorAll('.ret-chk').forEach(chk => {
                    chk.checked = isChecked;
                });
                recalc();
            });
        }

        document.querySelectorAll('.ret-qty').forEach(i => {
            i.addEventListener('input', () => {
                const max = parseInt(i.dataset.max);
                let v = parseInt(i.value);

                if (isNaN(v)) {
                    i.value = '';
                    v = 0;
                } else if (v > max) {
                    i.value = max;
                    v = max;
                } else if (v < 1) {
                    i.value = '';
                    v = 0;
                }
                i.closest('tr').querySelector('.ret-chk').checked = v > 0;
                recalc();
            });
        });

        document.querySelectorAll('.ret-chk').forEach(c => c.addEventListener('change', () => {
            const row = c.closest('tr');
            const input = row.querySelector('.ret-qty');
            if (input) {
                input.value = c.checked ? input.dataset.max : '';
                recalc();
            }
        }));

        if ($('exchangeForm')) {
            $('exchangeForm').addEventListener('submit', () => {
                isSubmitting = true;
                if ($('submitBtn')) $('submitBtn').disabled = true;
            });
        }

        // Initial render
        document.querySelectorAll('.ret-qty').forEach(input => {
            input.closest('tr').querySelector('.ret-chk').checked = Number(input.value) > 0;
        });
        recalc();
        renderCart();

    } catch (error) {
        console.error("Exchange script error:", error);
    }
});
</script>
@endif

<div class="mt-5">
    <h5 class="fw-bold mb-3">{{ auth()->user()->hasRole('admin') ? 'Recent exchanges' : 'My recent exchanges' }}</h5>
    <div class="card shadow-sm border-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>When</th>
                        <th>Original Receipt</th>
                        <th>By</th>
                        <th>Reason</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($recent as $x)
                    <tr>
                        <td>{{ $x->created_at->format('M d, h:i A') }}</td>
                        <td class="fw-bold">{{ $x->sale->receipt_no ?? '-' }}</td>
                        <td>{{ $x->user->name ?? '-' }}</td>
                        <td>{{ $x->reason }}</td>
                        <td class="text-end table-actions">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="printSilently('{{ route('exchange.memo', $x->id) }}')">Print Memo</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted text-center py-4">No exchanges yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    function printSilently(url) {
        const iframe = document.createElement('iframe');
        iframe.style.position = 'absolute';
        iframe.style.width = '0px';
        iframe.style.height = '0px';
        iframe.style.border = 'none';
        iframe.src = url;
        document.body.appendChild(iframe);
        iframe.onload = function() {
            setTimeout(() => {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
                setTimeout(() => document.body.removeChild(iframe), 2000);
            }, 500);
        };
    }

    @if(session('print_memo_url'))
        window.addEventListener('DOMContentLoaded', () => {
            printSilently('{{ session('print_memo_url') }}');
        });
    @endif
</script>
@endsection
