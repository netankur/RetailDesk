<div class="card-clean p-3 w-100">
    <h6 class="fw-semibold mb-3">Shop & Billing Settings</h6>
    <form id="settingsForm" class="row g-3 small">
        <div class="col-12 d-flex align-items-center gap-3">
            <img id="logoPreview" src="" alt="Shop Logo" class="rounded border bg-light" style="width:56px;height:56px;object-fit:contain;display:none;">
            <div>
                <label class="form-label mb-1">Shop Logo (PNG/JPG/WEBP, max 2MB)</label>
                <input type="file" id="logoFile" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm">
            </div>
        </div>
        <div class="col-md-6"><label class="form-label">Shop Name</label><input name="shop_name" class="form-control form-control-sm"></div>
        <div class="col-md-6"><label class="form-label">Phone</label><input name="shop_phone" class="form-control form-control-sm"></div>
        <div class="col-12"><label class="form-label">Address</label><input name="shop_address" class="form-control form-control-sm"></div>
        <div class="col-md-6"><label class="form-label">GSTIN</label><input name="shop_gstin" class="form-control form-control-sm"></div>
        <div class="col-md-3"><label class="form-label">Currency Symbol</label><input name="currency_symbol" class="form-control form-control-sm"></div>
        <div class="col-md-3"><label class="form-label">Invoice Prefix</label><input name="invoice_prefix" class="form-control form-control-sm"></div>
        <div class="col-12"><label class="form-label">Receipt Footer</label><input name="receipt_footer" class="form-control form-control-sm"></div>
        <div class="col-12"><button type="submit" class="btn btn-sm btn-primary px-4">Save Settings</button></div>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', async () => {
    const { data } = await apiFetch('/api/v1/settings');
    const form = document.getElementById('settingsForm');
    Object.keys(data).forEach(k => { if (form.elements[k]) form.elements[k].value = data[k]; });
    if (data.shop_logo) {
        const img = document.getElementById('logoPreview');
        img.src = data.shop_logo;
        img.style.display = 'block';
    }
});

document.getElementById('logoFile').addEventListener('change', async (e) => {
    const file = e.target.files[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('logo', file);
    try {
        const res = await fetch('/api/v1/settings/logo', { method: 'POST', body: fd });
        const json = await res.json();
        if (!res.ok || !json.success) throw new Error(json.message || 'Upload failed');
        const img = document.getElementById('logoPreview');
        img.src = json.data.shop_logo + '?t=' + Date.now();
        img.style.display = 'block';
        toast('success', 'Logo uploaded');
    } catch (err) { toast('error', err.message); }
});

document.getElementById('settingsForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = Object.fromEntries(new FormData(e.target).entries());
    await apiFetch('/api/v1/settings', { method: 'POST', body: JSON.stringify(payload) });
    toast('success', 'Settings saved');
});
</script>
