<div class="kpi-scroll-row mb-2">
    <div><div class="stat-card"><div class="stat-label">Total Users</div><div class="stat-value text-primary" id="usrTotal">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Active Users</div><div class="stat-value text-success" id="usrActive">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">System Roles</div><div class="stat-value" id="usrRoles">—</div></div></div>
</div>

<div class="card-clean p-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="d-flex gap-2">
            <input type="text" id="usrSearch" class="form-control form-control-sm" style="max-width:220px" placeholder="Search name, email or phone...">
            <select id="usrRoleFilter" class="form-select form-select-sm" style="width:auto">
                <option value="0">All Roles</option>
            </select>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-sm btn-outline-primary" onclick="openRolePermModal()"><i class="bi bi-shield-check me-1"></i>Role Permissions</button>
            <button class="btn btn-sm btn-primary" onclick="openUserModal()"><i class="bi bi-plus-lg me-1"></i>Add User</button>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Last Login</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody id="usrBody"><tr><td colspan="7" class="text-center py-4 text-muted">Loading...</td></tr></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="userForm">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="userModalTitle">Add User</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <input type="hidden" name="id" id="uId">
                <div class="col-12"><label class="form-label small">Full Name *</label><input name="name" id="uName" class="form-control form-control-sm" required></div>
                <div class="col-md-6"><label class="form-label small">Email *</label><input name="email" id="uEmail" type="email" class="form-control form-control-sm" required></div>
                <div class="col-md-6"><label class="form-label small">Phone</label><input name="phone" id="uPhone" class="form-control form-control-sm"></div>
                <div class="col-md-6"><label class="form-label small">Role *</label><select name="role_id" id="uRole" class="form-select form-select-sm" required></select></div>
                <div class="col-md-6"><label class="form-label small">Status</label><select name="is_active" id="uActive" class="form-select form-select-sm"><option value="1">Active</option><option value="0">Inactive</option></select></div>
                <div class="col-12"><label class="form-label small">Password <span id="pwHint" class="text-muted">(required)</span></label><input name="password" id="uPass" type="password" class="form-control form-control-sm"></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-sm btn-primary">Save User</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="rolePermModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="rolePermForm">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold">Role-Wise Module Permissions</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <div class="mb-2">
                    <label class="form-label fw-semibold">Select Role</label>
                    <select id="rpRoleSelect" class="form-select form-select-sm" onchange="loadRolePerms()"></select>
                </div>
                <div id="rpPermList" class="row g-2" style="max-height:55vh;overflow-y:auto;"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="submit" class="btn btn-sm btn-primary">Save Permissions</button>
            </div>
        </form>
    </div>
</div>

<script>
let usersCache = [];
let userModal;

function renderUsers() {
    const q = document.getElementById('usrSearch').value.trim().toLowerCase();
    const roleId = Number(document.getElementById('usrRoleFilter').value);
    const filtered = usersCache.filter(u => {
        const matchRole = roleId === 0 || Number(u.role_id) === roleId;
        const matchQ = !q || u.name.toLowerCase().includes(q) || u.email.toLowerCase().includes(q) || (u.phone || '').toLowerCase().includes(q);
        return matchRole && matchQ;
    });

    document.getElementById('usrTotal').textContent = usersCache.length;
    document.getElementById('usrActive').textContent = usersCache.filter(u => Number(u.is_active) === 1).length;

    document.getElementById('usrBody').innerHTML = filtered.length ? filtered.map(u => `
        <tr>
            <td class="fw-semibold">${u.name}</td>
            <td>${u.email}</td>
            <td>${u.phone || '—'}</td>
            <td><span class="badge bg-primary-subtle text-primary">${u.role_name}</span></td>
            <td class="text-muted">${u.last_login_at || 'Never'}</td>
            <td><span class="badge bg-${Number(u.is_active) ? 'success' : 'secondary'}">${Number(u.is_active) ? 'Active' : 'Inactive'}</span></td>
            <td class="text-end">
                <button class="btn btn-sm btn-outline-primary py-0 px-2" onclick="openUserModal(${u.id})"><i class="bi bi-pencil"></i></button>
                <button class="btn btn-sm btn-outline-danger py-0 px-2" onclick="deleteUser(${u.id})"><i class="bi bi-trash"></i></button>
            </td>
        </tr>
    `).join('') : '<tr><td colspan="7" class="text-center py-4 text-muted">No users found.</td></tr>';
}

async function loadUsers() {
    const { data } = await apiFetch('/api/v1/users');
    usersCache = data;
    renderUsers();
}

function openUserModal(id = null) {
    const form = document.getElementById('userForm');
    form.reset();
    document.getElementById('uId').value = id || '';
    if (id) {
        const u = usersCache.find(x => Number(x.id) === Number(id));
        document.getElementById('userModalTitle').textContent = 'Edit User';
        document.getElementById('uName').value = u.name;
        document.getElementById('uEmail').value = u.email;
        document.getElementById('uPhone').value = u.phone || '';
        document.getElementById('uRole').value = u.role_id;
        document.getElementById('uActive').value = u.is_active;
        document.getElementById('uPass').required = false;
        document.getElementById('pwHint').textContent = '(leave blank to keep current)';
    } else {
        document.getElementById('userModalTitle').textContent = 'Add User';
        document.getElementById('uPass').required = true;
        document.getElementById('pwHint').textContent = '(required)';
    }
    userModal.show();
}

async function deleteUser(id) {
    const res = await Swal.fire({ title: 'Delete user?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete' });
    if (!res.isConfirmed) return;
    try {
        await apiFetch('/api/v1/users/' + id, { method: 'DELETE' });
        toast('success', 'User deleted');
        loadUsers();
    } catch (err) { toast('error', err.message); }
}

document.getElementById('userForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(e.target).entries());
    const id = fd.id;
    delete fd.id;
    try {
        if (id) {
            await apiFetch('/api/v1/users/' + id, { method: 'PUT', body: JSON.stringify(fd) });
            toast('success', 'User updated');
        } else {
            await apiFetch('/api/v1/users', { method: 'POST', body: JSON.stringify(fd) });
            toast('success', 'User created');
        }
        userModal.hide();
        loadUsers();
    } catch (err) { toast('error', err.message); }
});

document.getElementById('usrSearch').addEventListener('input', renderUsers);
document.getElementById('usrRoleFilter').addEventListener('change', renderUsers);

let rolePermModal;
let rolesCache = [];

async function openRolePermModal() {
    document.getElementById('rpRoleSelect').innerHTML = rolesCache
        .filter(r => r.slug !== 'super_admin')
        .map(r => `<option value="${r.id}">${r.name}</option>`).join('');
    rolePermModal.show();
    loadRolePerms();
}

async function loadRolePerms() {
    const roleId = document.getElementById('rpRoleSelect').value;
    const { data } = await apiFetch(`/api/v1/roles/${roleId}/permissions`);
    const assigned = new Set(data.assigned_ids);
    const grouped = {};
    data.permissions.forEach(p => {
        if (!grouped[p.module]) grouped[p.module] = [];
        grouped[p.module].push(p);
    });
    document.getElementById('rpPermList').innerHTML = Object.keys(grouped).map(mod => `
        <div class="col-md-6">
            <div class="border rounded p-2 h-100">
                <div class="fw-semibold text-uppercase text-primary mb-1" style="font-size:0.75rem">${mod}</div>
                ${grouped[mod].map(p => `
                    <div class="form-check">
                        <input class="form-check-input rp-chk" type="checkbox" value="${p.id}" id="perm_${p.id}" ${assigned.has(p.id) ? 'checked' : ''}>
                        <label class="form-check-label" for="perm_${p.id}">${p.name}</label>
                    </div>
                `).join('')}
            </div>
        </div>
    `).join('');
}

document.getElementById('rolePermForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const roleId = document.getElementById('rpRoleSelect').value;
    const permission_ids = Array.from(document.querySelectorAll('.rp-chk:checked')).map(el => Number(el.value));
    try {
        await apiFetch(`/api/v1/roles/${roleId}/permissions`, { method: 'PUT', body: JSON.stringify({ permission_ids }) });
        rolePermModal.hide();
        toast('success', 'Role permissions updated');
    } catch (err) { toast('error', err.message); }
});

document.addEventListener('DOMContentLoaded', async () => {
    userModal = new bootstrap.Modal(document.getElementById('userModal'));
    rolePermModal = new bootstrap.Modal(document.getElementById('rolePermModal'));
    const rolesRes = await apiFetch('/api/v1/roles');
    rolesCache = rolesRes.data;
    document.getElementById('usrRoles').textContent = rolesRes.data.length;
    document.getElementById('uRole').innerHTML = rolesRes.data.map(r => `<option value="${r.id}">${r.name}</option>`).join('');
    document.getElementById('usrRoleFilter').innerHTML = '<option value="0">All Roles</option>' + rolesRes.data.map(r => `<option value="${r.id}">${r.name}</option>`).join('');
    loadUsers();
});
</script>
