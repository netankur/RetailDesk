<div class="kpi-scroll-row mb-2">
    <div><div class="stat-card"><div class="stat-label">Total Suppliers</div><div class="stat-value text-primary" id="supTotal">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Purchases</div><div class="stat-value text-success" id="supPurchases">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Payables</div><div class="stat-value text-danger" id="supDue">—</div></div></div>
</div>

<div class="card-clean p-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <input type="text" id="supSearch" class="form-control form-control-sm" style="max-width:240px" placeholder="Search name, company, phone or GSTIN...">
        <?php if (\App\Services\AuthService::hasPermission('suppliers.create', $user)): ?>
        <button class="btn btn-sm btn-primary" onclick="openSupModal()"><i class="bi bi-plus-lg me-1"></i>Add Supplier</button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Name</th><th>Company</th><th>Phone</th><th>GSTIN</th><th class="text-end">Total Purchases</th><th class="text-end">Outstanding</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody id="supBody"><tr><td colspan="7" class="text-center py-4 text-muted">Loading...</td></tr></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="supModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="supForm">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="supModalTitle">Add Supplier</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <input type="hidden" name="id" id="sId">
                <div class="col-md-6"><label class="form-label small">Supplier Name *</label><input name="name" id="sName" class="form-control form-control-sm" required></div>
                <div class="col-md-6"><label class="form-label small">Company Name</label><input name="company_name" id="sCompany" class="form-control form-control-sm"></div>
                <div class="col-md-6"><label class="form-label small">Phone</label><input name="phone" id="sPhone" class="form-control form-control-sm"></div>
                <div class="col-md-6"><label class="form-label small">Email</label><input name="email" id="sEmail" type="email" class="form-control form-control-sm"></div>
                <div class="col-md-6"><label class="form-label small">GSTIN</label><input name="gstin" id="sGstin" class="form-control form-control-sm"></div>
                <div class="col-md-6"><label class="form-label small">Opening Balance</label><input name="opening_balance" id="sOpen" type="number" step="0.01" class="form-control form-control-sm" value="0"></div>
                <div class="col-12"><label class="form-label small">Address</label><textarea name="address" id="sAddr" rows="2" class="form-control form-control-sm"></textarea></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-sm btn-primary">Save Supplier</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="supDetailModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold" id="supDetailTitle">Supplier Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="supDetailBody"></div>
        </div>
    </div>
</div>

<script>
let supCache = [];
let supModal;

function renderSuppliers() {
    const q = document.getElementById('supSearch').value.trim().toLowerCase();
    const filtered = supCache.filter(s =>
        !q || s.name.toLowerCase().includes(q) || (s.company_name || '').toLowerCase().includes(q) || (s.phone || '').toLowerCase().includes(q) || (s.gstin || '').toLowerCase().includes(q)
    );

    let sumPur = 0, sumDue = 0;
    supCache.forEach(s => {
        sumPur += Number(s.total_purchases || 0);
        sumDue += Number(s.total_outstanding || 0);
    });
    document.getElementById('supTotal').textContent = supCache.length;
    document.getElementById('supPurchases').textContent = fmtMoney(sumPur);
    document.getElementById('supDue').textContent = fmtMoney(sumDue);

    document.getElementById('supBody').innerHTML = filtered.length ? filtered.map(s => `
        <tr style="cursor:pointer" onclick="viewSupplier(${s.id})">
            <td class="fw-semibold text-primary">${s.name}</td>
            <td class="text-muted">${s.company_name || '—'}</td>
            <td>${s.phone || '—'}</td>
            <td>${s.gstin || '—'}</td>
            <td class="text-end">${fmtMoney(s.total_purchases)}</td>
            <td class="text-end text-danger fw-semibold">${fmtMoney(s.total_outstanding)}</td>
            <td class="text-end" onclick="event.stopPropagation()">
                ${can('suppliers.edit') ? `<button class="btn btn-sm btn-outline-primary py-0 px-2" onclick="openSupModal(${s.id})"><i class="bi bi-pencil"></i></button>` : ''}
                ${can('suppliers.delete') ? `<button class="btn btn-sm btn-outline-danger py-0 px-2" onclick="delSupplier(${s.id})"><i class="bi bi-trash"></i></button>` : ''}
            </td>
        </tr>
    `).join('') : '<tr><td colspan="7" class="text-center py-4 text-muted">No suppliers found.</td></tr>';
}

function viewSupplier(id) {
    const s = supCache.find(x => Number(x.id) === Number(id));
    if (!s) return;
    document.getElementById('supDetailTitle').textContent = s.name;
    document.getElementById('supDetailBody').innerHTML = `
        <div class="row g-2">
            <div class="col-6"><strong>Company:</strong> ${s.company_name || '—'}</div>
            <div class="col-6"><strong>Phone:</strong> ${s.phone || '—'}</div>
            <div class="col-6"><strong>Email:</strong> ${s.email || '—'}</div>
            <div class="col-6"><strong>GSTIN:</strong> ${s.gstin || '—'}</div>
            <div class="col-12"><strong>Address:</strong> ${s.address || '—'}</div>
            <div class="col-6 border-top pt-2"><strong>Total Purchases:</strong> ${fmtMoney(s.total_purchases)}</div>
            <div class="col-6 border-top pt-2"><strong>Payable Due:</strong> <span class="text-danger fw-bold">${fmtMoney(s.total_outstanding)}</span></div>
        </div>
    `;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('supDetailModal')).show();
}

async function loadSuppliers() {
    const { data } = await apiFetch('/api/v1/suppliers');
    supCache = data;
    renderSuppliers();
}

function openSupModal(id = null) {
    const f = document.getElementById('supForm');
    f.reset();
    document.getElementById('sId').value = id || '';
    if (id) {
        const s = supCache.find(x => Number(x.id) === Number(id));
        document.getElementById('supModalTitle').textContent = 'Edit Supplier';
        document.getElementById('sName').value = s.name;
        document.getElementById('sCompany').value = s.company_name || '';
        document.getElementById('sPhone').value = s.phone || '';
        document.getElementById('sEmail').value = s.email || '';
        document.getElementById('sGstin').value = s.gstin || '';
        document.getElementById('sOpen').value = s.opening_balance || 0;
        document.getElementById('sAddr').value = s.address || '';
    } else {
        document.getElementById('supModalTitle').textContent = 'Add Supplier';
    }
    supModal.show();
}

document.getElementById('supForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(e.target).entries());
    const id = fd.id; delete fd.id;
    try {
        if (id) {
            await apiFetch('/api/v1/suppliers/' + id, { method: 'PUT', body: JSON.stringify(fd) });
            toast('success', 'Supplier updated');
        } else {
            await apiFetch('/api/v1/suppliers', { method: 'POST', body: JSON.stringify(fd) });
            toast('success', 'Supplier created');
        }
        supModal.hide();
        loadSuppliers();
    } catch (err) { toast('error', err.message); }
});

async function delSupplier(id) {
    const r = await Swal.fire({ title: 'Delete supplier?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete' });
    if (!r.isConfirmed) return;
    try { await apiFetch('/api/v1/suppliers/' + id, { method: 'DELETE' }); toast('success', 'Supplier deleted'); loadSuppliers(); }
    catch (err) { toast('error', err.message); }
}

document.getElementById('supSearch').addEventListener('input', renderSuppliers);
document.addEventListener('DOMContentLoaded', () => {
    supModal = new bootstrap.Modal(document.getElementById('supModal'));
    loadSuppliers();
});
</script>
