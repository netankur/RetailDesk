<div class="kpi-scroll-row mb-2">
    <div><div class="stat-card"><div class="stat-label">Total Customers</div><div class="stat-value text-primary" id="custTotal">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Purchases</div><div class="stat-value text-success" id="custPurchases">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Outstanding</div><div class="stat-value text-warning" id="custDue">—</div></div></div>
</div>

<div class="card-clean p-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <input type="text" id="custSearch" class="form-control form-control-sm" style="max-width:240px" placeholder="Search name, phone or GSTIN...">
        <?php if (\App\Services\AuthService::hasPermission('customers.create', $user)): ?>
        <button class="btn btn-sm btn-primary" onclick="openCustModal()"><i class="bi bi-plus-lg me-1"></i>Add Customer</button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Name</th><th>Phone</th><th>Email</th><th>GSTIN</th><th class="text-end">Total Purchases</th><th class="text-end">Outstanding</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody id="custBody"><tr><td colspan="7" class="text-center py-4 text-muted">Loading...</td></tr></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="custModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="custForm">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="custModalTitle">Add Customer</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <input type="hidden" name="id" id="cId">
                <div class="col-md-6"><label class="form-label small">Customer Name *</label><input name="name" id="cName" class="form-control form-control-sm" required></div>
                <div class="col-md-6"><label class="form-label small">Phone</label><input name="phone" id="cPhone" class="form-control form-control-sm"></div>
                <div class="col-md-6"><label class="form-label small">Email</label><input name="email" id="cEmail" type="email" class="form-control form-control-sm"></div>
                <div class="col-md-6"><label class="form-label small">GSTIN</label><input name="gstin" id="cGstin" class="form-control form-control-sm"></div>
                <div class="col-md-6"><label class="form-label small">Opening Balance</label><input name="opening_balance" id="cOpen" type="number" step="0.01" class="form-control form-control-sm" value="0"></div>
                <div class="col-12"><label class="form-label small">Address</label><textarea name="address" id="cAddr" rows="2" class="form-control form-control-sm"></textarea></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-sm btn-primary">Save Customer</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="custDetailModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold" id="custDetailTitle">Customer Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="custDetailBody"></div>
        </div>
    </div>
</div>

<script>
let custCache = [];
let custModal;

function renderCustomers() {
    const q = document.getElementById('custSearch').value.trim().toLowerCase();
    const filtered = custCache.filter(c =>
        !q || c.name.toLowerCase().includes(q) || (c.phone || '').toLowerCase().includes(q) || (c.gstin || '').toLowerCase().includes(q)
    );

    let sumPur = 0, sumDue = 0;
    custCache.forEach(c => {
        sumPur += Number(c.total_purchases || 0);
        sumDue += Number(c.total_outstanding || 0);
    });
    document.getElementById('custTotal').textContent = custCache.length;
    document.getElementById('custPurchases').textContent = fmtMoney(sumPur);
    document.getElementById('custDue').textContent = fmtMoney(sumDue);

    document.getElementById('custBody').innerHTML = filtered.length ? filtered.map(c => `
        <tr style="cursor:pointer" onclick="viewCustomer(${c.id})">
            <td class="fw-semibold text-primary">${c.name} ${Number(c.is_walk_in) ? '<span class="badge bg-light text-dark border">Default</span>' : ''}</td>
            <td>${c.phone || '—'}</td>
            <td class="text-muted">${c.email || '—'}</td>
            <td>${c.gstin || '—'}</td>
            <td class="text-end">${fmtMoney(c.total_purchases)}</td>
            <td class="text-end text-warning fw-semibold">${fmtMoney(c.total_outstanding)}</td>
            <td class="text-end" onclick="event.stopPropagation()">
                ${can('customers.edit') ? `<button class="btn btn-sm btn-outline-primary py-0 px-2" onclick="openCustModal(${c.id})"><i class="bi bi-pencil"></i></button>` : ''}
                ${can('customers.delete') && !Number(c.is_walk_in) ? `<button class="btn btn-sm btn-outline-danger py-0 px-2" onclick="delCustomer(${c.id})"><i class="bi bi-trash"></i></button>` : ''}
            </td>
        </tr>
    `).join('') : '<tr><td colspan="7" class="text-center py-4 text-muted">No customers found.</td></tr>';
}

function viewCustomer(id) {
    const c = custCache.find(x => Number(x.id) === Number(id));
    if (!c) return;
    document.getElementById('custDetailTitle').textContent = c.name;
    document.getElementById('custDetailBody').innerHTML = `
        <div class="row g-2">
            <div class="col-6"><strong>Phone:</strong> ${c.phone || '—'}</div>
            <div class="col-6"><strong>Email:</strong> ${c.email || '—'}</div>
            <div class="col-6"><strong>GSTIN:</strong> ${c.gstin || '—'}</div>
            <div class="col-6"><strong>Opening Bal:</strong> ${fmtMoney(c.opening_balance)}</div>
            <div class="col-12"><strong>Address:</strong> ${c.address || '—'}</div>
            <div class="col-6 border-top pt-2"><strong>Total Purchases:</strong> ${fmtMoney(c.total_purchases)}</div>
            <div class="col-6 border-top pt-2"><strong>Outstanding Due:</strong> <span class="text-danger fw-bold">${fmtMoney(c.total_outstanding)}</span></div>
        </div>
    `;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('custDetailModal')).show();
}

async function loadCustomers() {
    const { data } = await apiFetch('/api/v1/customers');
    custCache = data;
    renderCustomers();
}

function openCustModal(id = null) {
    const f = document.getElementById('custForm');
    f.reset();
    document.getElementById('cId').value = id || '';
    if (id) {
        const c = custCache.find(x => Number(x.id) === Number(id));
        document.getElementById('custModalTitle').textContent = 'Edit Customer';
        document.getElementById('cName').value = c.name;
        document.getElementById('cPhone').value = c.phone || '';
        document.getElementById('cEmail').value = c.email || '';
        document.getElementById('cGstin').value = c.gstin || '';
        document.getElementById('cOpen').value = c.opening_balance || 0;
        document.getElementById('cAddr').value = c.address || '';
    } else {
        document.getElementById('custModalTitle').textContent = 'Add Customer';
    }
    custModal.show();
}

document.getElementById('custForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(e.target).entries());
    const id = fd.id; delete fd.id;
    try {
        if (id) {
            await apiFetch('/api/v1/customers/' + id, { method: 'PUT', body: JSON.stringify(fd) });
            toast('success', 'Customer updated');
        } else {
            await apiFetch('/api/v1/customers', { method: 'POST', body: JSON.stringify(fd) });
            toast('success', 'Customer created');
        }
        custModal.hide();
        loadCustomers();
    } catch (err) { toast('error', err.message); }
});

async function delCustomer(id) {
    const r = await Swal.fire({ title: 'Delete customer?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete' });
    if (!r.isConfirmed) return;
    try { await apiFetch('/api/v1/customers/' + id, { method: 'DELETE' }); toast('success', 'Customer deleted'); loadCustomers(); }
    catch (err) { toast('error', err.message); }
}

document.getElementById('custSearch').addEventListener('input', renderCustomers);
document.addEventListener('DOMContentLoaded', () => {
    custModal = new bootstrap.Modal(document.getElementById('custModal'));
    loadCustomers();
});
</script>
