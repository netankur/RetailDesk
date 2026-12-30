<div class="kpi-scroll-row mb-2">
    <div><div class="stat-card"><div class="stat-label">Total Received (In)</div><div class="stat-value text-success" id="payIn">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Paid (Out)</div><div class="stat-value text-danger" id="payOut">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Transactions</div><div class="stat-value text-primary" id="payCount">—</div></div></div>
</div>

<div class="card-clean p-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="d-flex gap-2">
            <input type="text" id="paySearch" class="form-control form-control-sm" style="max-width:220px" placeholder="Search receipt or party...">
            <select id="payMethodFilter" class="form-select form-select-sm" style="width:auto">
                <option value="">All Methods</option>
                <option value="Cash">Cash</option>
                <option value="UPI">UPI</option>
                <option value="Card">Card</option>
                <option value="Bank Transfer">Bank Transfer</option>
                <option value="Other">Other</option>
            </select>
        </div>
        <?php if (\App\Services\AuthService::hasPermission('payments.manage', $user)): ?>
        <button class="btn btn-sm btn-primary" onclick="openPayModal()"><i class="bi bi-plus-lg me-1"></i>Record Payment</button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Receipt #</th><th>Date</th><th>Party</th><th>Type</th><th>Method</th><th>Notes</th><th class="text-end">Amount</th></tr>
            </thead>
            <tbody id="payBody"><tr><td colspan="7" class="text-center py-4 text-muted">Loading...</td></tr></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="payModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="payForm">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Record Payment</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <div class="col-md-6">
                    <label class="form-label small">Party Type *</label>
                    <select name="party_type" id="pType" class="form-select form-select-sm" onchange="loadParties()" required>
                        <option value="customer">Customer (Receive)</option>
                        <option value="supplier">Supplier (Pay)</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Party *</label>
                    <select name="party_id" id="pParty" class="form-select form-select-sm" required></select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Amount *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Payment Method *</label>
                    <select name="payment_method" class="form-select form-select-sm">
                        <option value="Cash">Cash</option>
                        <option value="UPI">UPI</option>
                        <option value="Card">Card</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small">Transaction Ref</label>
                    <input name="transaction_ref" class="form-control form-control-sm" placeholder="UPI / Cheque / Ref #">
                </div>
                <div class="col-12">
                    <label class="form-label small">Notes</label>
                    <input name="notes" class="form-control form-control-sm">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-sm btn-primary">Save Payment</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="payDetailModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold" id="payDetailTitle">Payment Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="payDetailBody"></div>
        </div>
    </div>
</div>

<script>
let payCache = [];
let customersList = [], suppliersList = [];
let payModal;

function renderPayments() {
    const q = document.getElementById('paySearch').value.trim().toLowerCase();
    const method = document.getElementById('payMethodFilter').value;
    const filtered = payCache.filter(p => {
        const matchM = !method || p.payment_method === method;
        const matchQ = !q || p.receipt_number.toLowerCase().includes(q) || (p.party_name || '').toLowerCase().includes(q);
        return matchM && matchQ;
    });

    let totalIn = 0, totalOut = 0;
    payCache.forEach(p => {
        if (p.direction === 'in') totalIn += Number(p.amount);
        else totalOut += Number(p.amount);
    });
    document.getElementById('payIn').textContent = fmtMoney(totalIn);
    document.getElementById('payOut').textContent = fmtMoney(totalOut);
    document.getElementById('payCount').textContent = payCache.length;

    document.getElementById('payBody').innerHTML = filtered.length ? filtered.map(p => `
        <tr style="cursor:pointer" onclick="viewPayment(${p.id})">
            <td class="fw-semibold text-primary">${p.receipt_number}</td>
            <td>${p.payment_date}</td>
            <td>${p.party_name || '—'}</td>
            <td><span class="badge bg-light text-dark border">${p.payment_type}</span></td>
            <td>${p.payment_method}</td>
            <td class="text-muted">${p.notes || '—'}</td>
            <td class="text-end fw-semibold text-${p.direction === 'in' ? 'success' : 'danger'}">${p.direction === 'in' ? '+' : '-'}${fmtMoney(p.amount)}</td>
        </tr>
    `).join('') : '<tr><td colspan="7" class="text-center py-4 text-muted">No payments found.</td></tr>';
}

function viewPayment(id) {
    const p = payCache.find(x => Number(x.id) === Number(id));
    if (!p) return;
    document.getElementById('payDetailTitle').textContent = p.receipt_number;
    document.getElementById('payDetailBody').innerHTML = `
        <div class="row g-2">
            <div class="col-6"><strong>Date:</strong> ${p.payment_date}</div>
            <div class="col-6"><strong>Party:</strong> ${p.party_name || '—'} (${p.party_type})</div>
            <div class="col-6"><strong>Type:</strong> ${p.payment_type} (${p.direction})</div>
            <div class="col-6"><strong>Method:</strong> ${p.payment_method}</div>
            <div class="col-6"><strong>Transaction Ref:</strong> ${p.transaction_ref || '—'}</div>
            <div class="col-6"><strong>Amount:</strong> <span class="fw-bold text-${p.direction === 'in' ? 'success' : 'danger'}">${fmtMoney(p.amount)}</span></div>
            <div class="col-12"><strong>Notes:</strong> ${p.notes || '—'}</div>
        </div>
    `;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('payDetailModal')).show();
}

async function loadPayments() {
    const { data } = await apiFetch('/api/v1/payments');
    payCache = data;
    renderPayments();
}

function loadParties() {
    const type = document.getElementById('pType').value;
    const list = type === 'supplier' ? suppliersList : customersList;
    document.getElementById('pParty').innerHTML = list.map(x => `<option value="${x.id}">${x.name}</option>`).join('');
}

function openPayModal() {
    document.getElementById('payForm').reset();
    loadParties();
    payModal.show();
}

document.getElementById('payForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(e.target).entries());
    try {
        await apiFetch('/api/v1/payments', { method: 'POST', body: JSON.stringify(fd) });
        payModal.hide();
        toast('success', 'Payment recorded');
        loadPayments();
    } catch (err) { toast('error', err.message); }
});

document.getElementById('paySearch').addEventListener('input', renderPayments);
document.getElementById('payMethodFilter').addEventListener('change', renderPayments);

document.addEventListener('DOMContentLoaded', async () => {
    payModal = new bootstrap.Modal(document.getElementById('payModal'));
    loadPayments();
    if (can('customers.view')) {
        apiFetch('/api/v1/customers').then(r => { customersList = r.data; }).catch(() => {});
    }
    if (can('suppliers.view')) {
        apiFetch('/api/v1/suppliers').then(r => { suppliersList = r.data; }).catch(() => {});
    }
});
</script>
