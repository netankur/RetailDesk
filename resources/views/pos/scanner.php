<div class="card-clean p-2">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <div>
            <h6 class="fw-semibold mb-0 small">Mobile Barcode Scanner (Auto-Sync to PC POS)</h6>
            <div class="text-muted" style="font-size:0.75rem">Log in with the same user on PC POS & Mobile. Scanned items appear on PC automatically.</div>
        </div>
        <button class="btn btn-sm btn-primary" id="toggleCamBtn" onclick="toggleScanner()"><i class="bi bi-camera-video me-1"></i>Start Camera</button>
    </div>

    <div class="input-group input-group-sm mb-2">
        <span class="input-group-text bg-white"><i class="bi bi-upc-scan"></i></span>
        <input type="text" id="manualCode" class="form-control" placeholder="Or type/scan barcode & press Enter">
    </div>

    <div id="mobileQrReader" class="border rounded bg-light mb-2" style="width:100%;max-width:420px;margin:0 auto;"></div>

    <h6 class="fw-semibold small mb-1">Synced Scans</h6>
    <ul class="list-group list-group-flush small" id="scanLog">
        <li class="list-group-item text-muted text-center py-3">Waiting for scans...</li>
    </ul>
</div>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
let scannerObj = null;
let scanning = false;
let lastCode = '';
let lastTime = 0;

async function pushBarcode(code) {
    if (!code) return;
    const now = Date.now();
    if (code === lastCode && now - lastTime < 1800) return; // debounce duplicate frames
    lastCode = code;
    lastTime = now;
    try {
        const res = await apiFetch('/api/v1/pos/scan-push', {
            method: 'POST',
            body: JSON.stringify({ barcode: code }),
        });
        toast('success', res.message);
        const log = document.getElementById('scanLog');
        if (log.querySelector('.text-muted')) log.innerHTML = '';
        const li = document.createElement('li');
        li.className = 'list-group-item d-flex justify-content-between px-1 py-1';
        li.innerHTML = `<span><strong>${res.data.name}</strong> <span class="text-muted">(${code})</span></span><span class="badge bg-success">Synced</span>`;
        log.prepend(li);
    } catch (err) {
        toast('error', err.message);
    }
}

function toggleScanner() {
    const btn = document.getElementById('toggleCamBtn');
    if (!scannerObj) scannerObj = new Html5Qrcode('mobileQrReader');
    if (scanning) {
        scannerObj.stop().then(() => {
            scanning = false;
            btn.innerHTML = '<i class="bi bi-camera-video me-1"></i>Start Camera';
            btn.classList.replace('btn-danger', 'btn-primary');
        });
    } else {
        scannerObj.start(
            { facingMode: 'environment' },
            { fps: 10, qrbox: { width: 240, height: 130 } },
            (decodedText) => pushBarcode(decodedText.trim())
        ).then(() => {
            scanning = true;
            btn.innerHTML = '<i class="bi bi-stop-circle me-1"></i>Stop Camera';
            btn.classList.replace('btn-primary', 'btn-danger');
        }).catch(err => toast('error', 'Camera error: ' + err));
    }
}

document.getElementById('manualCode').addEventListener('keydown', (e) => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const code = e.target.value.trim();
    e.target.value = '';
    pushBarcode(code);
});
</script>
