<?php

declare(strict_types=1);

use App\Helpers\Router;
use App\Middleware\AuthMiddleware;
use App\Services\AuthService;
use App\Services\SaleService;
use App\Services\SettingsService;

/** @var Router $router */

function renderView(string $view, array $data = []): void
{
    $user = AuthService::currentUser();
    $settings = SettingsService::all();
    extract($data, EXTR_SKIP);
    ob_start();
    require BASE_PATH . "/resources/views/{$view}.php";
    $content = ob_get_clean();
    require BASE_PATH . '/resources/views/layouts/app.php';
}

$router->get('/login', function () {
    if (AuthService::userFromSession()) {
        header('Location: /');
        exit;
    }
    $settings = SettingsService::all();
    require BASE_PATH . '/resources/views/auth/login.php';
});

$router->get('/logout', function () {
    AuthService::logout();
    header('Location: /login');
    exit;
});

$router->get('/', function () {
    AuthMiddleware::requireWeb();
    renderView('dashboard/index', ['pageTitle' => 'Dashboard', 'activeMenu' => 'dashboard']);
});

$router->get('/pos', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('pos.access', false);
    renderView('pos/index', ['pageTitle' => 'POS Billing', 'activeMenu' => 'pos']);
});

$router->get('/scanner', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('pos.access', false);
    renderView('pos/scanner', ['pageTitle' => 'Mobile Scanner', 'activeMenu' => 'scanner']);
});

$router->get('/sales', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('sales.view', false);
    renderView('sales/index', ['pageTitle' => 'Sales Invoices', 'activeMenu' => 'sales']);
});

$router->get('/sales/{id}/invoice', function (array $params) {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('sales.view', false);
    $sale = SaleService::getById((int) $params['id']);
    $settings = SettingsService::all();
    $format = $_GET['format'] ?? 'a4';
    require BASE_PATH . '/resources/views/invoices/print.php';
});

$router->get('/products', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('products.view', false);
    renderView('products/index', ['pageTitle' => 'Products', 'activeMenu' => 'products']);
});

$router->get('/categories', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('categories.view', false);
    renderView('categories/index', ['pageTitle' => 'Categories', 'activeMenu' => 'categories']);
});

$router->get('/inventory', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('inventory.view', false);
    renderView('inventory/index', ['pageTitle' => 'Inventory Management', 'activeMenu' => 'inventory']);
});

$router->get('/purchases', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('purchases.view', false);
    renderView('purchases/index', ['pageTitle' => 'Purchases', 'activeMenu' => 'purchases']);
});

$router->get('/suppliers', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('suppliers.view', false);
    renderView('suppliers/index', ['pageTitle' => 'Suppliers', 'activeMenu' => 'suppliers']);
});

$router->get('/customers', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('customers.view', false);
    renderView('customers/index', ['pageTitle' => 'Customers', 'activeMenu' => 'customers']);
});

$router->get('/payments', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('payments.view', false);
    renderView('payments/index', ['pageTitle' => 'Payments', 'activeMenu' => 'payments']);
});

$router->get('/expenses', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('expenses.view', false);
    renderView('expenses/index', ['pageTitle' => 'Expenses', 'activeMenu' => 'expenses']);
});

$router->get('/reports', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('reports.view', false);
    renderView('reports/index', ['pageTitle' => 'Reports & Analytics', 'activeMenu' => 'reports']);
});

$router->get('/users', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('users.manage', false);
    renderView('users/index', ['pageTitle' => 'Users & Roles', 'activeMenu' => 'users']);
});

$router->get('/settings', function () {
    AuthMiddleware::requireWeb();
    AuthMiddleware::requirePermission('settings.manage', false);
    renderView('settings/index', ['pageTitle' => 'Settings', 'activeMenu' => 'settings']);
});
