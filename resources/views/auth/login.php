<?php use App\Helpers\Security; ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login — <?= Security::e($settings['shop_name'] ?? 'MSME Shop POS') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootswatch@5.3.3/dist/sandstone/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100">
<div class="card shadow-sm border-0 rounded-4 p-4" style="max-width:410px;width:100%">
    <div class="text-center mb-4">
        <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-2" style="width:56px;height:56px">
            <i class="bi bi-shop fs-3"></i>
        </div>
        <h4 class="fw-bold mb-1"><?= Security::e($settings['shop_name'] ?? 'MSME Shop POS') ?></h4>
        <p class="text-muted small mb-0">Sign in to manage inventory, sales & POS billing</p>
    </div>
    <div id="loginAlert" class="alert alert-danger d-none py-2 small"></div>
    <form id="loginForm">
        <div class="mb-3">
            <label class="form-label small fw-medium">Email Address</label>
            <input type="email" id="email" class="form-control" required value="admin@msmeshop.local" placeholder="name@example.com">
        </div>
        <div class="mb-3">
            <label class="form-label small fw-medium">Password</label>
            <input type="password" id="password" class="form-control" required placeholder="Enter password">
        </div>
        <button type="submit" id="loginBtn" class="btn btn-primary w-100 py-2 fw-semibold">
            <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
        </button>
    </form>
</div>
<script>
document.getElementById('loginForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('loginBtn');
    const alertBox = document.getElementById('loginAlert');
    alertBox.classList.add('d-none');
    btn.disabled = true;
    try {
        const res = await fetch('/api/v1/auth/login', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                email: document.getElementById('email').value,
                password: document.getElementById('password').value,
            }),
        });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.message || 'Login failed');
        window.location.href = '/';
    } catch (err) {
        alertBox.textContent = err.message;
        alertBox.classList.remove('d-none');
    } finally {
        btn.disabled = false;
    }
});
</script>
</body>
</html>
