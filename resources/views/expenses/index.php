<div class="kpi-scroll-row mb-2">
    <div><div class="stat-card"><div class="stat-label">Total Active Expenses</div><div class="stat-value text-danger" id="expTotal">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">This Month</div><div class="stat-value text-primary" id="expMonth">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Entries</div><div class="stat-value" id="expCount">—</div></div></div>
</div>

<div class="card-clean p-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="d-flex gap-2">
            <input type="text" id="expSearch" class="form-control form-control-sm" style="max-width:220px" placeholder="Search description or ref...">
            <select id="expCatFilter" class="form-select form-select-sm" style="width:auto">
                <option value="0">All Categories</option>
            </select>
        </div>
        <?php if (\App\Services\AuthService::hasPermission('expenses.create', $user)): ?>
        <button class="btn btn-sm btn-primary" onclick="openExpModal()"><i class="bi bi-plus-lg me-1"></i>Add Expense</button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Date</th><th>Category</th><th>Description</th><th>Ref #</th><th>Method</th><th class="text-end">Amount</th><th>Status</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody id="expBody"><tr><td colspan="8" class="text-center py-4 text-muted">Loading...</td></tr></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="expModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="expForm">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="expModalTitle">Add Expense</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <input type="hidden" name="id" id="expId">
                <div class="col-md-6">
                    <label class="form-label small">Category *</label>
                    <select name="expense_category_id" id="expCat" class="form-select form-select-sm" required></select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Date *</label>
                    <input type="date" name="expense_date" id="expDate" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Amount *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" id="expAmt" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Payment Method</label>
                    <select name="payment_method" id="expMethod" class="form-select form-select-sm">
                        <option value="Cash">Cash</option>
                        <option value="UPI">UPI</option>
                        <option value="Card">Card</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small">Reference No</label>
                    <input name="reference_no" id="expRef" class="form-control form-control-sm" placeholder="Bill / Receipt #">
                </div>
                <div class="col-12">
                    <label class="form-label small">Description</label>
                    <textarea name="description" id="expDesc" rows="2" class="form-control form-control-sm"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-sm btn-primary">Save Expense</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="expDetailModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold" id="expDetailTitle">Expense Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="expDetailBody"></div>
        </div>
    </div>
</div>

<script>
let expCats = [];
let expCache = [];
let expModal;

function renderExpenses() {
    const q = document.getElementById('expSearch').value.trim().toLowerCase();
    const catId = Number(document.getElementById('expCatFilter').value);
    const filtered = expCache.filter(e => {
        const matchCat = catId === 0 || Number(e.expense_category_id) === catId;
        const matchQ = !q || (e.description || '').toLowerCase().includes(q) || (e.reference_no || '').toLowerCase().includes(q) || e.category_name.toLowerCase().includes(q);
        return matchCat && matchQ;
    });

    const ym = new Date().toISOString().slice(0, 7);
    let total = 0, monthTotal = 0;
    expCache.forEach(e => {
        if (e.status === 'active') {
            total += Number(e.amount);
            if ((e.expense_date || '').startsWith(ym)) monthTotal += Number(e.amount);
        }
    });
    document.getElementById('expTotal').textContent = fmtMoney(total);
    document.getElementById('expMonth').textContent = fmtMoney(monthTotal);
    document.getElementById('expCount').textContent = expCache.length;

    document.getElementById('expBody').innerHTML = filtered.length ? filtered.map(e => `
        <tr style="cursor:pointer" onclick="viewExpense(${e.id})">
            <td>${e.expense_date}</td>
            <td><span class="badge bg-light text-dark border">${e.category_name}</span></td>
            <td>${e.description || '—'}</td>
            <td class="text-muted">${e.reference_no || '—'}</td>
            <td>${e.payment_method}</td>
            <td class="text-end text-danger fw-semibold">${fmtMoney(e.amount)}</td>
            <td><span class="badge bg-${e.status === 'active' ? 'success' : 'secondary'}">${e.status}</span></td>
            <td class="text-end" onclick="event.stopPropagation()">
                ${e.status === 'active' && can('expenses.edit') ? `<button class="btn btn-sm btn-outline-primary py-0 px-2" onclick="openExpModal(${e.id})"><i class="bi bi-pencil"></i></button>` : ''}
                ${e.status === 'active' && can('expenses.delete') ? `<button class="btn btn-sm btn-outline-danger py-0 px-2" onclick="reverseExpense(${e.id})" title="Reverse"><i class="bi bi-arrow-counterclockwise"></i></button>` : ''}
            </td>
        </tr>
    `).join('') : '<tr><td colspan="8" class="text-center py-4 text-muted">No expenses found.</td></tr>';
}

function viewExpense(id) {
    const e = expCache.find(x => Number(x.id) === Number(id));
    if (!e) return;
    document.getElementById('expDetailTitle').textContent = e.category_name;
    document.getElementById('expDetailBody').innerHTML = `
        <div class="row g-2">
            <div class="col-6"><strong>Date:</strong> ${e.expense_date}</div>
            <div class="col-6"><strong>Amount:</strong> <span class="text-danger fw-bold">${fmtMoney(e.amount)}</span></div>
            <div class="col-6"><strong>Method:</strong> ${e.payment_method}</div>
            <div class="col-6"><strong>Reference #:</strong> ${e.reference_no || '—'}</div>
            <div class="col-6"><strong>Status:</strong> <span class="badge bg-${e.status === 'active' ? 'success' : 'secondary'}">${e.status}</span></div>
            <div class="col-12"><strong>Description:</strong> ${e.description || '—'}</div>
        </div>
    `;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('expDetailModal')).show();
}

async function loadExpenses() {
    const { data } = await apiFetch('/api/v1/expenses');
    expCache = data;
    renderExpenses();
}

function openExpModal(id = null) {
    const f = document.getElementById('expForm');
    f.reset();
    document.getElementById('expId').value = id || '';
    if (id) {
        const e = expCache.find(x => Number(x.id) === Number(id));
        document.getElementById('expModalTitle').textContent = 'Edit Expense';
        document.getElementById('expCat').value = e.expense_category_id;
        document.getElementById('expDate').value = e.expense_date;
        document.getElementById('expAmt').value = e.amount;
        document.getElementById('expMethod').value = e.payment_method;
        document.getElementById('expRef').value = e.reference_no || '';
        document.getElementById('expDesc').value = e.description || '';
    } else {
        document.getElementById('expModalTitle').textContent = 'Add Expense';
        document.getElementById('expDate').value = new Date().toISOString().slice(0, 10);
    }
    expModal.show();
}

document.getElementById('expForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(e.target).entries());
    const id = fd.id; delete fd.id;
    try {
        if (id) {
            await apiFetch('/api/v1/expenses/' + id, { method: 'PUT', body: JSON.stringify(fd) });
            toast('success', 'Expense updated');
        } else {
            await apiFetch('/api/v1/expenses', { method: 'POST', body: JSON.stringify(fd) });
            toast('success', 'Expense added');
        }
        expModal.hide();
        loadExpenses();
    } catch (err) { toast('error', err.message); }
});

async function reverseExpense(id) {
    const r = await Swal.fire({ title: 'Reverse this expense?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Reverse' });
    if (!r.isConfirmed) return;
    await apiFetch('/api/v1/expenses/' + id + '/reverse', { method: 'POST', body: JSON.stringify({ reason: 'Reversed by admin' }) });
    toast('success', 'Expense reversed'); loadExpenses();
}

document.getElementById('expSearch').addEventListener('input', renderExpenses);
document.getElementById('expCatFilter').addEventListener('change', renderExpenses);

document.addEventListener('DOMContentLoaded', async () => {
    expModal = new bootstrap.Modal(document.getElementById('expModal'));
    const c = await apiFetch('/api/v1/expense-categories');
    expCats = c.data;
    document.getElementById('expCat').innerHTML = expCats.map(x => `<option value="${x.id}">${x.name}</option>`).join('');
    document.getElementById('expCatFilter').innerHTML = '<option value="0">All Categories</option>' + expCats.map(x => `<option value="${x.id}">${x.name}</option>`).join('');
    loadExpenses();
});
</script>
