<div class="row g-2">
    <!-- LEFT: Product Search, Barcode, Categories, Grid -->
    <div class="col-lg-7 col-xl-8">
        <div class="card-clean p-2">
            <div class="row g-2 mb-2">
                <div class="col-md-7">
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="text" id="posSearch" class="form-control" placeholder="Search product name, SKU or barcode...">
                    </div>
                </div>
                <div class="col-md-5">
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="bi bi-upc-scan"></i></span>
                        <input type="text" id="barcodeInput" class="form-control" placeholder="Scan barcode & press Enter" autofocus>
                        <button class="btn btn-outline-primary" type="button" id="camScanBtn" title="Camera Scan"><i class="bi bi-camera"></i></button>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-1 flex-nowrap overflow-auto pb-2 mb-2" id="categoryFilters">
                <button class="btn btn-sm btn-primary text-nowrap" data-cat="0">All</button>
            </div>

            <div class="row g-2" id="productGrid" style="max-height:62vh;overflow-y:auto;">
                <div class="col-12 text-center text-muted py-5">Loading products...</div>
            </div>
        </div>
    </div>

    <!-- RIGHT: Cart & Payment -->
    <div class="col-lg-5 col-xl-4">
        <div class="card-clean p-2">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-semibold mb-0"><i class="bi bi-cart3 me-1"></i>Current Bill</h6>
                <div class="d-flex gap-1">
                    <button class="btn btn-sm btn-outline-primary py-0 px-2" id="resumeBtn" title="Resume Held Bill"><i class="bi bi-play-circle"></i></button>
                    <button class="btn btn-sm btn-outline-secondary py-0 px-2" id="holdBtn" title="Hold Bill"><i class="bi bi-pause-circle"></i></button>
                    <button class="btn btn-sm btn-outline-danger py-0 px-2" id="clearCartBtn" title="Clear Cart"><i class="bi bi-trash"></i></button>
                </div>
            </div>

            <select id="customerSelect" class="form-select form-select-sm mb-2"></select>

            <div id="cartItems" style="max-height:30vh;overflow-y:auto;" class="mb-2 border-top border-bottom py-2">
                <div class="text-muted text-center small py-4">Cart is empty. Click a product or scan a barcode.</div>
            </div>

            <div class="row g-2 mb-2 small">
                <div class="col-6">
                    <label class="form-label mb-1">Bill Discount</label>
                    <div class="input-group input-group-sm">
                        <input type="number" id="billDiscountVal" class="form-control" value="0" min="0" step="0.01">
                        <select id="billDiscountType" class="form-select" style="max-width:65px">
                            <option value="fixed">₹</option>
                            <option value="percent">%</option>
                        </select>
                    </div>
                </div>
                <div class="col-6">
                    <label class="form-label mb-1">Payment Method</label>
                    <select id="payMethod" class="form-select form-select-sm">
                        <option value="Cash">Cash</option>
                        <option value="UPI">UPI</option>
                        <option value="Card">Debit/Credit Card</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
            </div>

            <div class="small mb-2">
                <div class="d-flex justify-content-between"><span>Subtotal</span><strong id="sumSubtotal">₹0.00</strong></div>
                <div class="d-flex justify-content-between"><span>Discount</span><strong id="sumDiscount">₹0.00</strong></div>
                <div class="d-flex justify-content-between"><span>GST / Tax</span><strong id="sumTax">₹0.00</strong></div>
                <div class="d-flex justify-content-between fs-5 fw-bold border-top pt-1 mt-1 text-primary">
                    <span>Grand Total</span><span id="sumTotal">₹0.00</span>
                </div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-6">
                    <label class="form-label small mb-1">Paid Amount</label>
                    <input type="number" id="paidAmount" class="form-control form-control-sm" step="0.01" min="0">
                </div>
                <div class="col-6">
                    <label class="form-label small mb-1">Change / Due</label>
                    <input type="text" id="changeOrDue" class="form-control form-control-sm bg-light fw-semibold" readonly value="₹0.00">
                </div>
            </div>

            <button class="btn btn-primary w-100 py-2 fw-semibold" id="checkoutBtn">
                <i class="bi bi-check-circle me-1"></i> Complete & Print Invoice
            </button>
        </div>
    </div>
</div>

<div class="modal fade" id="camScanModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold small">Camera Barcode Scanner</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-2">
                <div id="qrReader" style="width:100%"></div>
            </div>
        </div>
    </div>
</div>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
let allProducts = [];
let cart = [];
let activeCategory = 0;

function renderCategories(cats) {
    const wrap = document.getElementById('categoryFilters');
    wrap.innerHTML = `<button class="btn btn-sm text-nowrap ${activeCategory === 0 ? 'btn-primary' : 'btn-outline-secondary'}" onclick="filterCat(0)">All</button>` +
        cats.map(c => `<button class="btn btn-sm text-nowrap ${activeCategory === Number(c.id) ? 'btn-primary' : 'btn-outline-secondary'}" onclick="filterCat(${c.id})">${c.name}</button>`).join('');
}

function filterCat(id) {
    activeCategory = id;
    document.querySelectorAll('#categoryFilters button').forEach(b => b.classList.remove('btn-primary', 'btn-outline-secondary'));
    renderProducts();
}

function renderProducts() {
    const q = document.getElementById('posSearch').value.trim().toLowerCase();
    const list = allProducts.filter(p => {
        const matchCat = activeCategory === 0 || Number(p.category_id) === activeCategory;
        const matchQ = !q || p.name.toLowerCase().includes(q) || p.sku.toLowerCase().includes(q) || (p.barcode || '').toLowerCase().includes(q);
        return matchCat && matchQ;
    });
    const grid = document.getElementById('productGrid');
    grid.innerHTML = list.length ? list.map(p => `
        <div class="col-6 col-md-4 col-xl-3">
            <div class="pos-product-card" onclick="addToCart(${p.id})">
                <div class="fw-semibold small text-truncate">${p.name}</div>
                <div class="text-muted" style="font-size:0.72rem">${p.sku}</div>
                <div class="d-flex justify-content-between align-items-center mt-2">
                    <span class="fw-bold text-primary">${fmtMoney(p.selling_price)}</span>
                    <span class="badge bg-${Number(p.stock_qty) <= 0 ? 'danger' : (Number(p.stock_qty) <= Number(p.min_stock_alert) ? 'warning' : 'success')}">${Number(p.stock_qty)}</span>
                </div>
            </div>
        </div>
    `).join('') : '<div class="col-12 text-center text-muted py-4">No matching products found.</div>';
}

function addToCart(productId) {
    const p = allProducts.find(x => Number(x.id) === Number(productId));
    if (!p) return;
    const existing = cart.find(c => c.product_id === Number(p.id));
    if (existing) {
        existing.quantity += 1;
    } else {
        cart.push({
            product_id: Number(p.id),
            name: p.name,
            unit_price: Number(p.selling_price),
            tax_rate: Number(p.is_taxable) === 1 ? Number(p.tax_rate) : 0,
            quantity: 1,
            discount_value: 0,
            discount_type: 'fixed',
        });
    }
    renderCart();
}

function updateQty(idx, delta) {
    cart[idx].quantity = Math.max(0, Number((cart[idx].quantity + delta).toFixed(3)));
    if (cart[idx].quantity <= 0) cart.splice(idx, 1);
    renderCart();
}

function calcTotals() {
    let subtotal = 0, tax = 0;
    cart.forEach(c => {
        const gross = c.unit_price * c.quantity;
        subtotal += gross;
        tax += gross * (c.tax_rate / 100);
    });
    const dVal = Number(document.getElementById('billDiscountVal').value || 0);
    const dType = document.getElementById('billDiscountType').value;
    const disc = dType === 'percent' ? subtotal * (Math.min(dVal, 100) / 100) : Math.min(subtotal, dVal);
    const total = Math.max(0, subtotal - disc + tax);
    return { subtotal, disc, tax, total };
}

function renderCart() {
    const wrap = document.getElementById('cartItems');
    if (!cart.length) {
        wrap.innerHTML = '<div class="text-muted text-center small py-4">Cart is empty. Click a product or scan a barcode.</div>';
    } else {
        wrap.innerHTML = cart.map((c, idx) => `
            <div class="d-flex justify-content-between align-items-center mb-2 small">
                <div class="flex-grow-1 pe-2">
                    <div class="fw-medium text-truncate" style="max-width:160px">${c.name}</div>
                    <div class="text-muted">${fmtMoney(c.unit_price)} × ${c.quantity}</div>
                </div>
                <div class="btn-group btn-group-sm">
                    <button class="btn btn-outline-secondary py-0 px-2" onclick="updateQty(${idx}, -1)">-</button>
                    <button class="btn btn-outline-secondary py-0 px-2" onclick="updateQty(${idx}, 1)">+</button>
                </div>
                <div class="fw-semibold text-end ms-2" style="min-width:65px">${fmtMoney(c.unit_price * c.quantity)}</div>
            </div>
        `).join('');
    }
    const t = calcTotals();
    document.getElementById('sumSubtotal').textContent = fmtMoney(t.subtotal);
    document.getElementById('sumDiscount').textContent = fmtMoney(t.disc);
    document.getElementById('sumTax').textContent = fmtMoney(t.tax);
    document.getElementById('sumTotal').textContent = fmtMoney(t.total);
    document.getElementById('paidAmount').value = t.total.toFixed(2);
    updateChangeDue();
}

function updateChangeDue() {
    const t = calcTotals();
    const paid = Number(document.getElementById('paidAmount').value || 0);
    const diff = paid - t.total;
    document.getElementById('changeOrDue').value = diff >= 0 ? `Change: ${fmtMoney(diff)}` : `Due: ${fmtMoney(Math.abs(diff))}`;
}

document.getElementById('posSearch').addEventListener('input', renderProducts);
document.getElementById('billDiscountVal').addEventListener('input', renderCart);
document.getElementById('billDiscountType').addEventListener('change', renderCart);
document.getElementById('paidAmount').addEventListener('input', updateChangeDue);
document.getElementById('clearCartBtn').addEventListener('click', () => { cart = []; renderCart(); });

document.getElementById('barcodeInput').addEventListener('keydown', async (e) => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const code = e.target.value.trim();
    if (!code) return;
    await lookupAndAddBarcode(code);
    e.target.value = '';
});

async function lookupAndAddBarcode(code) {
    try {
        const { data } = await apiFetch(`/api/v1/products/barcode/${encodeURIComponent(code)}`);
        addToCart(data.id);
        toast('success', `Added ${data.name}`);
    } catch (err) {
        toast('error', err.message);
    }
}

let html5Qr = null;
const camModalEl = document.getElementById('camScanModal');
document.getElementById('camScanBtn').addEventListener('click', () => {
    const modal = bootstrap.Modal.getOrCreateInstance(camModalEl);
    modal.show();
    if (!html5Qr) html5Qr = new Html5Qrcode('qrReader');
    html5Qr.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 220, height: 120 } },
        async (decodedText) => {
            await html5Qr.stop().catch(() => {});
            modal.hide();
            await lookupAndAddBarcode(decodedText.trim());
        }
    ).catch(err => toast('error', 'Camera unavailable: ' + err));
});
camModalEl.addEventListener('hidden.bs.modal', () => {
    if (html5Qr && html5Qr.isScanning) html5Qr.stop().catch(() => {});
});

document.getElementById('holdBtn').addEventListener('click', async () => {
    if (!cart.length) return toast('warning', 'Cart is empty');
    await apiFetch('/api/v1/pos/held', {
        method: 'POST',
        body: JSON.stringify({
            customer_id: Number(document.getElementById('customerSelect').value),
            payload: { cart },
        }),
    });
    cart = [];
    renderCart();
    toast('success', 'Bill held successfully');
});

document.getElementById('resumeBtn').addEventListener('click', async () => {
    const { data } = await apiFetch('/api/v1/pos/held');
    if (!data.length) return toast('info', 'No held bills');
    const opts = {};
    data.forEach(b => { opts[b.id] = `${b.reference_label} (${b.created_at})`; });
    const { value: id } = await Swal.fire({ title: 'Resume Held Bill', input: 'select', inputOptions: opts, showCancelButton: true });
    if (!id) return;
    const bill = data.find(b => String(b.id) === String(id));
    const parsed = JSON.parse(bill.payload_json || '{}');
    cart = parsed.cart || [];
    if (bill.customer_id) document.getElementById('customerSelect').value = bill.customer_id;
    await apiFetch('/api/v1/pos/held/' + id, { method: 'DELETE' });
    renderCart();
    toast('success', 'Bill resumed');
});

document.getElementById('checkoutBtn').addEventListener('click', async () => {
    if (!cart.length) return toast('warning', 'Please add products to cart');
    const btn = document.getElementById('checkoutBtn');
    btn.disabled = true;
    try {
        const paid = Number(document.getElementById('paidAmount').value || 0);
        const { data } = await apiFetch('/api/v1/sales', {
            method: 'POST',
            body: JSON.stringify({
                customer_id: Number(document.getElementById('customerSelect').value),
                discount_type: document.getElementById('billDiscountType').value,
                discount_value: Number(document.getElementById('billDiscountVal').value || 0),
                items: cart,
                payments: paid > 0 ? [{ method: document.getElementById('payMethod').value, amount: paid }] : [],
            }),
        });
        cart = [];
        renderCart();
        const res = await Swal.fire({
            icon: 'success',
            title: `Invoice ${data.invoice_number}`,
            text: `Total: ${fmtMoney(data.grand_total)} | Paid: ${fmtMoney(data.paid_amount)}`,
            showCancelButton: true,
            confirmButtonText: 'Print 80mm Receipt',
            cancelButtonText: 'New Bill',
        });
        if (res.isConfirmed) {
            window.open(`/sales/${data.id}/invoice?format=80mm`, '_blank');
        }
        const prodRes = await apiFetch('/api/v1/products?per_page=100&active=1');
        allProducts = prodRes.data;
        renderProducts();
    } catch (err) {
        toast('error', err.message);
    } finally {
        btn.disabled = false;
    }
});

document.addEventListener('DOMContentLoaded', async () => {
    try {
        const [pRes, cRes, custRes] = await Promise.all([
            apiFetch('/api/v1/products?per_page=100&active=1'),
            apiFetch('/api/v1/categories'),
            apiFetch('/api/v1/customers'),
        ]);
        allProducts = pRes.data;
        renderCategories(cRes.data);
        renderProducts();
        document.getElementById('customerSelect').innerHTML = custRes.data.map(c =>
            `<option value="${c.id}">${c.name}${c.phone ? ' (' + c.phone + ')' : ''}</option>`
        ).join('');
    } catch (err) {
        toast('error', err.message);
    }
});

// Auto-sync scans from Mobile Scanner (/scanner)
setInterval(async () => {
    try {
        const { data } = await apiFetch('/api/v1/pos/scan-poll');
        if (Array.isArray(data) && data.length) {
            data.forEach(p => {
                addToCart(p.id);
                toast('success', 'Mobile scan: ' + p.name);
            });
        }
    } catch (_) {}
}, 1500);
</script>
