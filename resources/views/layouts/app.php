<?php
use App\Helpers\Security;
use App\Services\AuthService;

$shopName = $settings['shop_name'] ?? 'MSME Shop POS';
$currency = $settings['currency_symbol'] ?? '₹';
$activeMenu = $activeMenu ?? 'dashboard';
$pageTitle = $pageTitle ?? 'Dashboard';

$menuItems = [
    ['id' => 'dashboard', 'label' => 'Dashboard', 'url' => '/', 'icon' => 'bi-speedometer2', 'perm' => 'dashboard.view'],
    ['id' => 'pos', 'label' => 'POS Billing', 'url' => '/pos', 'icon' => 'bi-calculator', 'perm' => 'pos.access'],
    ['id' => 'scanner', 'label' => 'Mobile Scanner', 'url' => '/scanner', 'icon' => 'bi-qr-code-scan', 'perm' => 'pos.access'],
    ['id' => 'sales', 'label' => 'Sales', 'url' => '/sales', 'icon' => 'bi-receipt', 'perm' => 'sales.view'],
    ['id' => 'products', 'label' => 'Products', 'url' => '/products', 'icon' => 'bi-box-seam', 'perm' => 'products.view'],
    ['id' => 'categories', 'label' => 'Categories', 'url' => '/categories', 'icon' => 'bi-tags', 'perm' => 'categories.view'],
    ['id' => 'inventory', 'label' => 'Inventory', 'url' => '/inventory', 'icon' => 'bi-boxes', 'perm' => 'inventory.view'],
    ['id' => 'purchases', 'label' => 'Purchases', 'url' => '/purchases', 'icon' => 'bi-cart-plus', 'perm' => 'purchases.view'],
    ['id' => 'suppliers', 'label' => 'Suppliers', 'url' => '/suppliers', 'icon' => 'bi-truck', 'perm' => 'suppliers.view'],
    ['id' => 'customers', 'label' => 'Customers', 'url' => '/customers', 'icon' => 'bi-people', 'perm' => 'customers.view'],
    ['id' => 'payments', 'label' => 'Payments', 'url' => '/payments', 'icon' => 'bi-wallet2', 'perm' => 'payments.view'],
    ['id' => 'expenses', 'label' => 'Expenses', 'url' => '/expenses', 'icon' => 'bi-cash-coin', 'perm' => 'expenses.view'],
    ['id' => 'reports', 'label' => 'Reports', 'url' => '/reports', 'icon' => 'bi-bar-chart-line', 'perm' => 'reports.view'],
    ['id' => 'users', 'label' => 'Users & Roles', 'url' => '/users', 'icon' => 'bi-shield-lock', 'perm' => 'users.manage'],
    ['id' => 'settings', 'label' => 'Settings', 'url' => '/settings', 'icon' => 'bi-gear', 'perm' => 'settings.manage'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= Security::e($pageTitle) ?> — <?= Security::e($shopName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootswatch@5.3.3/dist/sandstone/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/assets/css/app.css" rel="stylesheet">
</head>
<body>
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar()"></div>
<aside class="app-sidebar" id="appSidebar">
    <a href="/" class="sidebar-brand">
        <?php if (!empty($settings['shop_logo'])): ?>
            <img src="<?= Security::e($settings['shop_logo']) ?>" alt="Logo" class="rounded" style="width:30px;height:30px;object-fit:contain;flex-shrink:0;background:#fff;padding:2px;">
        <?php else: ?>
            <i class="bi bi-shop text-primary fs-4 flex-shrink-0"></i>
        <?php endif; ?>
        <span class="sidebar-brand-text"><?= Security::e($shopName) ?></span>
    </a>
    <ul class="sidebar-nav">
        <?php foreach ($menuItems as $item): ?>
            <?php if (AuthService::hasPermission($item['perm'], $user)): ?>
                <li>
                    <a href="<?= $item['url'] ?>" class="<?= $activeMenu === $item['id'] ? 'active' : '' ?>">
                        <i class="bi <?= $item['icon'] ?>"></i>
                        <span><?= Security::e($item['label']) ?></span>
                    </a>
                </li>
            <?php endif; ?>
        <?php endforeach; ?>
        <li class="mt-2 pt-2 border-top border-secondary border-opacity-25">
            <a href="/logout" class="text-danger">
                <i class="bi bi-box-arrow-right"></i>
                <span>Logout</span>
            </a>
        </li>
    </ul>
</aside>

<div class="app-main">
    <header class="app-topbar">
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-sm btn-outline-secondary d-lg-none py-1 px-2" type="button" onclick="toggleSidebar()">
                <i class="bi bi-list fs-5"></i>
            </button>
            <h1 class="h6 mb-0 fw-semibold text-truncate"><?= Security::e($pageTitle) ?></h1>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="/pos" class="btn btn-sm btn-primary py-1 px-2"><i class="bi bi-calculator me-1"></i><span class="d-none d-sm-inline">New Bill</span></a>
            <div class="text-end d-none d-md-block">
                <div class="fw-semibold small lh-1"><?= Security::e($user['name'] ?? '') ?></div>
                <div class="text-muted" style="font-size:0.7rem"><?= Security::e($user['role_name'] ?? '') ?></div>
            </div>
        </div>
    </header>

    <main class="app-content">
        <?= $content ?>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
function toggleSidebar() {
    document.getElementById('appSidebar').classList.toggle('show');
    document.getElementById('sidebarBackdrop').classList.toggle('show');
}
const APP_CURRENCY = <?= json_encode($currency) ?>;
const APP_PERMISSIONS = <?= json_encode($user['permissions'] ?? []) ?>;
const APP_ROLE = <?= json_encode($user['role_slug'] ?? '') ?>;
const can = (perm) => {
    if (APP_ROLE === 'super_admin' || APP_PERMISSIONS.includes(perm)) return true;
    const m = perm.match(/^([a-z_]+)\.(create|edit|delete)$/);
    return m ? APP_PERMISSIONS.includes(m[1] + '.manage') : false;
};
const fmtMoney = (v) => APP_CURRENCY + Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

async function apiFetch(url, options = {}) {
    const res = await fetch(url, {
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', ...(options.headers || {}) },
        ...options,
    });
    const json = await res.json().catch(() => ({ success: false, message: 'Invalid server response' }));
    if (!res.ok || !json.success) {
        throw new Error(json.message || 'Request failed');
    }
    return json;
}

function toast(icon, title) {
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon,
        title,
        showConfirmButton: false,
        timer: 2000,
        width: 'auto',
        padding: '0.45rem 0.75rem',
        customClass: { popup: 'swal-toast-sm' }
    });
}
</script>
</body>
</html>
