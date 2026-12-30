<div class="kpi-scroll-row mb-2">
    <div><div class="stat-card"><div class="stat-label">Total Categories</div><div class="stat-value text-primary" id="catTotal">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Active</div><div class="stat-value text-success" id="catActiveCount">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Subcategories</div><div class="stat-value" id="catSubCount">—</div></div></div>
</div>

<div class="card-clean p-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="d-flex gap-2">
            <input type="text" id="catSearch" class="form-control form-control-sm" style="max-width:220px" placeholder="Search category...">
            <select id="catStatusFilter" class="form-select form-select-sm" style="width:auto">
                <option value="">All Status</option>
                <option value="1">Active</option>
                <option value="0">Inactive</option>
            </select>
        </div>
        <?php if (\App\Services\AuthService::hasPermission('categories.create', $user)): ?>
        <button class="btn btn-sm btn-primary" onclick="openCatModal()"><i class="bi bi-plus-lg me-1"></i>Add Category</button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light"><tr><th>Name</th><th>Parent</th><th>Description</th><th>Products</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody id="catBody"></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="catModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="catForm">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="catModalTitle">Add Category</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <input type="hidden" name="id" id="catId">
                <div class="col-12">
                    <label class="form-label small">Category Name *</label>
                    <input name="name" id="catName" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Parent Category</label>
                    <select name="parent_id" id="catParent" class="form-select form-select-sm"></select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Status</label>
                    <select name="is_active" id="catActive" class="form-select form-select-sm">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small">Description</label>
                    <textarea name="description" id="catDesc" rows="2" class="form-control form-control-sm"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-sm btn-primary">Save Category</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="catDetailModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold" id="catDetailTitle">Category Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="catDetailBody"></div>
        </div>
    </div>
</div>

<script>
let catsCache = [];
let catModal;

function renderCats() {
    const q = document.getElementById('catSearch').value.trim().toLowerCase();
    const st = document.getElementById('catStatusFilter').value;
    const filtered = catsCache.filter(c => {
        const matchSt = st === '' || String(c.is_active) === st;
        const matchQ = !q || c.name.toLowerCase().includes(q) || (c.description || '').toLowerCase().includes(q);
        return matchSt && matchQ;
    });

    document.getElementById('catTotal').textContent = catsCache.length;
    document.getElementById('catActiveCount').textContent = catsCache.filter(c => Number(c.is_active) === 1).length;
    document.getElementById('catSubCount').textContent = catsCache.filter(c => c.parent_id !== null).length;

    document.getElementById('catBody').innerHTML = filtered.length ? filtered.map(c => `
        <tr style="cursor:pointer" onclick="viewCategory(${c.id})">
            <td class="fw-semibold text-primary">${c.name}</td>
            <td>${c.parent_name || '—'}</td>
            <td class="text-muted">${c.description || '—'}</td>
            <td>${c.product_count}</td>
            <td><span class="badge bg-${Number(c.is_active) ? 'success' : 'secondary'}">${Number(c.is_active) ? 'Active' : 'Inactive'}</span></td>
            <td class="text-end" onclick="event.stopPropagation()">
                ${can('categories.edit') ? `<button class="btn btn-sm btn-outline-primary py-0 px-2" onclick="openCatModal(${c.id})"><i class="bi bi-pencil"></i></button>` : ''}
                ${can('categories.delete') ? `<button class="btn btn-sm btn-outline-danger py-0 px-2" onclick="delCat(${c.id})"><i class="bi bi-trash"></i></button>` : ''}
            </td>
        </tr>
    `).join('') : '<tr><td colspan="6" class="text-center py-4 text-muted">No categories found.</td></tr>';
}

function viewCategory(id) {
    const c = catsCache.find(x => Number(x.id) === Number(id));
    if (!c) return;
    document.getElementById('catDetailTitle').textContent = c.name;
    document.getElementById('catDetailBody').innerHTML = `
        <div class="row g-2">
            <div class="col-6"><strong>Parent:</strong> ${c.parent_name || 'None (Top Level)'}</div>
            <div class="col-6"><strong>Products:</strong> ${c.product_count}</div>
            <div class="col-6"><strong>Status:</strong> <span class="badge bg-${Number(c.is_active) ? 'success' : 'secondary'}">${Number(c.is_active) ? 'Active' : 'Inactive'}</span></div>
            <div class="col-12"><strong>Description:</strong> ${c.description || '—'}</div>
        </div>
    `;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('catDetailModal')).show();
}

async function loadCats() {
    const { data } = await apiFetch('/api/v1/categories');
    catsCache = data;
    renderCats();
}

function openCatModal(id = null) {
    const form = document.getElementById('catForm');
    form.reset();
    document.getElementById('catId').value = id || '';
    const parentOpts = '<option value="">None (Top Level)</option>' +
        catsCache.filter(x => Number(x.id) !== Number(id)).map(x => `<option value="${x.id}">${x.name}</option>`).join('');
    document.getElementById('catParent').innerHTML = parentOpts;

    if (id) {
        const c = catsCache.find(x => Number(x.id) === Number(id));
        document.getElementById('catModalTitle').textContent = 'Edit Category';
        document.getElementById('catName').value = c.name;
        document.getElementById('catParent').value = c.parent_id || '';
        document.getElementById('catActive').value = c.is_active;
        document.getElementById('catDesc').value = c.description || '';
    } else {
        document.getElementById('catModalTitle').textContent = 'Add Category';
        document.getElementById('catActive').value = '1';
    }
    catModal.show();
}

document.getElementById('catForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(e.target).entries());
    const id = fd.id;
    delete fd.id;
    fd.parent_id = fd.parent_id ? Number(fd.parent_id) : null;
    fd.is_active = Number(fd.is_active);
    try {
        if (id) {
            await apiFetch('/api/v1/categories/' + id, { method: 'PUT', body: JSON.stringify(fd) });
            toast('success', 'Category updated');
        } else {
            await apiFetch('/api/v1/categories', { method: 'POST', body: JSON.stringify(fd) });
            toast('success', 'Category created');
        }
        catModal.hide();
        loadCats();
    } catch (err) { toast('error', err.message); }
});

async function delCat(id) {
    const r = await Swal.fire({ title: 'Delete category?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete' });
    if (!r.isConfirmed) return;
    try { await apiFetch('/api/v1/categories/' + id, { method: 'DELETE' }); toast('success', 'Deleted'); loadCats(); }
    catch (err) { toast('error', err.message); }
}

document.getElementById('catSearch').addEventListener('input', renderCats);
document.getElementById('catStatusFilter').addEventListener('change', renderCats);

document.addEventListener('DOMContentLoaded', () => {
    catModal = new bootstrap.Modal(document.getElementById('catModal'));
    loadCats();
});
</script>
