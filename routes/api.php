<?php

declare(strict_types=1);

use App\Helpers\AuditLogger;
use App\Helpers\Database;
use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Router;
use App\Helpers\Security;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Services\AuthService;
use App\Services\InventoryService;
use App\Services\PurchaseService;
use App\Services\ReportService;
use App\Services\SaleService;
use App\Services\SettingsService;

/** @var Router $router */

// Health check
$router->get('/api/v1/health', function () {
    Database::getConnection()->query('SELECT 1');
    Response::success('API is healthy', ['status' => 'ok', 'time' => date('c')]);
});

// ----------------------------------------------------------------------------
// AUTHENTICATION
// ----------------------------------------------------------------------------
$router->post('/api/v1/auth/login', function () {
    $data = Request::body();
    $errors = Validator::required($data, ['email', 'password']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    $useToken = !empty($data['device_name']) || Request::query('mode') === 'token';
    $result = AuthService::attempt(
        (string) $data['email'],
        (string) $data['password'],
        (string) ($data['device_name'] ?? 'web'),
        $useToken
    );
    Response::success('Login successful', $result);
});

$router->post('/api/v1/auth/logout', function () {
    AuthService::logout(Request::bearerToken());
    Response::success('Logged out successfully');
});

$router->get('/api/v1/auth/me', function () {
    $user = AuthMiddleware::requireApi();
    Response::success('Authenticated user', $user);
});

$router->post('/api/v1/auth/change-password', function () {
    $user = AuthMiddleware::requireApi();
    $data = Request::body();
    $errors = Validator::required($data, ['current_password', 'new_password']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    AuthService::changePassword((int) $user['id'], (string) $data['current_password'], (string) $data['new_password']);
    Response::success('Password updated successfully');
});

// ----------------------------------------------------------------------------
// DASHBOARD
// ----------------------------------------------------------------------------
$router->get('/api/v1/dashboard', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('dashboard.view');
    Response::success('Dashboard summary', ReportService::dashboardSummary());
});

// ----------------------------------------------------------------------------
// CATEGORIES
// ----------------------------------------------------------------------------
$router->get('/api/v1/categories', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('categories.view');
    $search = trim((string) Request::query('search', ''));
    $pdo = Database::getConnection();
    $sql = 'SELECT c.*, p.name AS parent_name,
                   (SELECT COUNT(*) FROM products pr WHERE pr.category_id = c.id) AS product_count
            FROM categories c
            LEFT JOIN categories p ON p.id = c.parent_id';
    $params = [];
    if ($search !== '') {
        $sql .= ' WHERE c.name LIKE ? OR c.description LIKE ?';
        $params = ["%$search%", "%$search%"];
    }
    $sql .= ' ORDER BY c.name ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    Response::success('Categories fetched', $stmt->fetchAll());
});

$router->post('/api/v1/categories', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('categories.manage');
    $data = Request::body();
    $errors = Validator::required($data, ['name']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    $slug = Security::slugify((string) $data['name']);
    $pdo = Database::getConnection();
    $check = $pdo->prepare('SELECT id FROM categories WHERE slug = ?');
    $check->execute([$slug]);
    if ($check->fetch()) {
        $slug .= '-' . substr(uniqid(), -4);
    }
    $pdo->prepare(
        'INSERT INTO categories (parent_id, name, slug, description, is_active, created_by)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([
        !empty($data['parent_id']) ? (int) $data['parent_id'] : null,
        trim((string) $data['name']),
        $slug,
        trim((string) ($data['description'] ?? '')),
        isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
        (int) $user['id'],
    ]);
    $id = (int) $pdo->lastInsertId();
    AuditLogger::log('category_created', 'categories', $id, "Created category {$data['name']}", (int) $user['id']);
    Response::success('Category created successfully', ['id' => $id, 'name' => trim((string) $data['name']), 'slug' => $slug], 201);
});

$router->get('/api/v1/categories/{id}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('categories.view');
    $stmt = Database::getConnection()->prepare('SELECT * FROM categories WHERE id = ?');
    $stmt->execute([(int) $params['id']]);
    $row = $stmt->fetch();
    if (!$row) {
        Response::error('Category not found', 404);
    }
    Response::success('Category fetched', $row);
});

$router->put('/api/v1/categories/{id}', function (array $params) {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('categories.manage');
    $id = (int) $params['id'];
    $data = Request::body();
    $errors = Validator::required($data, ['name']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    $pdo = Database::getConnection();
    $pdo->prepare(
        'UPDATE categories SET parent_id = ?, name = ?, description = ?, is_active = ?, updated_by = ? WHERE id = ?'
    )->execute([
        !empty($data['parent_id']) ? (int) $data['parent_id'] : null,
        trim((string) $data['name']),
        trim((string) ($data['description'] ?? '')),
        isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
        (int) $user['id'],
        $id,
    ]);
    Response::success('Category updated successfully', ['id' => $id]);
});

$router->delete('/api/v1/categories/{id}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('categories.manage');
    $id = (int) $params['id'];
    $pdo = Database::getConnection();
    $cnt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = ?');
    $cnt->execute([$id]);
    if ((int) $cnt->fetchColumn() > 0) {
        Response::error('Cannot delete category because products are associated with it.', 422);
    }
    $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
    Response::success('Category deleted successfully');
});

// ----------------------------------------------------------------------------
// PRODUCTS
// ----------------------------------------------------------------------------
$router->get('/api/v1/products', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('products.view');
    $pg = Request::pagination();
    $search = trim((string) Request::query('search', ''));
    $categoryId = (int) Request::query('category_id', 0);
    $activeOnly = Request::query('active') === '1';

    $where = [];
    $bind = [];
    if ($search !== '') {
        $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ? OR p.brand LIKE ?)';
        $like = "%$search%";
        array_push($bind, $like, $like, $like, $like);
    }
    if ($categoryId > 0) {
        $where[] = 'p.category_id = ?';
        $bind[] = $categoryId;
    }
    if ($activeOnly) {
        $where[] = 'p.is_active = 1';
    }
    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $pdo = Database::getConnection();
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM products p $whereSql");
    $countStmt->execute($bind);
    $total = (int) $countStmt->fetchColumn();

    $sql = "SELECT p.*, c.name AS category_name, COALESCE(s.quantity, 0) AS stock_qty
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            LEFT JOIN stock s ON s.product_id = p.id AND s.location_code = 'MAIN'
            $whereSql
            ORDER BY p.id DESC
            LIMIT {$pg['per_page']} OFFSET {$pg['offset']}";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($bind);

    Response::success('Products fetched', $stmt->fetchAll(), 200, [
        'total' => $total,
        'page' => $pg['page'],
        'per_page' => $pg['per_page'],
        'last_page' => (int) ceil($total / $pg['per_page']),
    ]);
});

$router->get('/api/v1/products/barcode/{barcode}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('products.view');
    $barcode = trim($params['barcode']);
    $pdo = Database::getConnection();
    $stmt = $pdo->prepare(
        'SELECT p.*, c.name AS category_name, COALESCE(s.quantity, 0) AS stock_qty
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN stock s ON s.product_id = p.id AND s.location_code = \'MAIN\'
         LEFT JOIN product_barcodes pb ON pb.product_id = p.id
         WHERE p.barcode = ? OR pb.barcode = ? OR p.sku = ?
         LIMIT 1'
    );
    $stmt->execute([$barcode, $barcode, $barcode]);
    $product = $stmt->fetch();
    if (!$product) {
        Response::error('No product found for this barcode.', 404);
    }
    Response::success('Product found', $product);
});

$router->get('/api/v1/products/{id}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('products.view');
    $id = (int) $params['id'];
    $pdo = Database::getConnection();
    $stmt = $pdo->prepare(
        'SELECT p.*, c.name AS category_name, COALESCE(s.quantity, 0) AS stock_qty
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN stock s ON s.product_id = p.id AND s.location_code = \'MAIN\'
         WHERE p.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    if (!$product) {
        Response::error('Product not found', 404);
    }
    $bc = $pdo->prepare('SELECT barcode, label FROM product_barcodes WHERE product_id = ?');
    $bc->execute([$id]);
    $product['extra_barcodes'] = $bc->fetchAll();

    $ph = $pdo->prepare(
        'SELECT p.invoice_number, p.purchase_date, s.name AS supplier_name, pi.quantity, pi.unit_price, pi.line_total
         FROM purchase_items pi
         INNER JOIN purchases p ON p.id = pi.purchase_id
         INNER JOIN suppliers s ON s.id = p.supplier_id
         WHERE pi.product_id = ? ORDER BY p.id DESC LIMIT 15'
    );
    $ph->execute([$id]);
    $product['purchase_history'] = $ph->fetchAll();

    $sh = $pdo->prepare(
        'SELECT movement_type, quantity, before_quantity, after_quantity, notes, created_at
         FROM stock_movements WHERE product_id = ? ORDER BY id DESC LIMIT 15'
    );
    $sh->execute([$id]);
    $product['stock_history'] = $sh->fetchAll();

    Response::success('Product fetched', $product);
});

$router->post('/api/v1/products', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('products.manage');
    $data = Request::body();
    $errors = Validator::required($data, ['name', 'category_id', 'sku', 'selling_price']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }

    $result = Database::transaction(function (PDO $pdo) use ($data, $user) {
        $barcode = trim((string) ($data['barcode'] ?? '')) ?: ('890' . str_pad((string) random_int(1000000000, 9999999999), 10, '0', STR_PAD_LEFT));
        $pdo->prepare(
            'INSERT INTO products
                (category_id, subcategory_id, name, sku, barcode, brand, description, unit,
                 purchase_price, selling_price, mrp, wholesale_price, tax_rate, is_taxable, hsn_code,
                 min_stock_alert, expiry_date, batch_number, is_active, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (int) $data['category_id'],
            !empty($data['subcategory_id']) ? (int) $data['subcategory_id'] : null,
            trim((string) $data['name']),
            trim((string) $data['sku']),
            $barcode,
            trim((string) ($data['brand'] ?? '')),
            trim((string) ($data['description'] ?? '')),
            $data['unit'] ?? 'Piece',
            Validator::money($data['purchase_price'] ?? 0),
            Validator::money($data['selling_price'] ?? 0),
            Validator::money($data['mrp'] ?? $data['selling_price']),
            isset($data['wholesale_price']) && $data['wholesale_price'] !== '' ? Validator::money($data['wholesale_price']) : null,
            Validator::money($data['tax_rate'] ?? 0),
            isset($data['is_taxable']) ? (int) (bool) $data['is_taxable'] : 1,
            trim((string) ($data['hsn_code'] ?? '')),
            max(0, Validator::numeric($data['min_stock_alert'] ?? 5)),
            !empty($data['expiry_date']) ? $data['expiry_date'] : null,
            trim((string) ($data['batch_number'] ?? '')) ?: null,
            isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
            (int) $user['id'],
        ]);
        $productId = (int) $pdo->lastInsertId();

        $openingStock = max(0.0, round(Validator::numeric($data['opening_stock'] ?? 0), 3));
        InventoryService::adjust(
            $pdo,
            $productId,
            $openingStock,
            'opening_stock',
            Validator::money($data['purchase_price'] ?? 0),
            'opening',
            $productId,
            'Opening stock on product creation',
            (int) $user['id']
        );

        AuditLogger::log('product_created', 'products', $productId, "Created product {$data['name']}", (int) $user['id']);
        return ['id' => $productId, 'name' => trim((string) $data['name']), 'barcode' => $barcode];
    });

    Response::success('Product created successfully', $result, 201);
});

$router->put('/api/v1/products/{id}', function (array $params) {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('products.manage');
    $id = (int) $params['id'];
    $data = Request::body();
    $errors = Validator::required($data, ['name', 'category_id', 'sku', 'selling_price']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }

    Database::getConnection()->prepare(
        'UPDATE products SET category_id=?, name=?, sku=?, barcode=?, brand=?, description=?, unit=?,
         purchase_price=?, selling_price=?, mrp=?, tax_rate=?, is_taxable=?, min_stock_alert=?, is_active=?, updated_by=?
         WHERE id = ?'
    )->execute([
        (int) $data['category_id'],
        trim((string) $data['name']),
        trim((string) $data['sku']),
        trim((string) ($data['barcode'] ?? '')) ?: null,
        trim((string) ($data['brand'] ?? '')),
        trim((string) ($data['description'] ?? '')),
        $data['unit'] ?? 'Piece',
        Validator::money($data['purchase_price'] ?? 0),
        Validator::money($data['selling_price'] ?? 0),
        Validator::money($data['mrp'] ?? $data['selling_price']),
        Validator::money($data['tax_rate'] ?? 0),
        isset($data['is_taxable']) ? (int) (bool) $data['is_taxable'] : 1,
        max(0, Validator::numeric($data['min_stock_alert'] ?? 5)),
        isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
        (int) $user['id'],
        $id,
    ]);
    Response::success('Product updated successfully', ['id' => $id]);
});

$router->delete('/api/v1/products/{id}', function (array $params) {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('products.manage');
    $id = (int) $params['id'];
    $pdo = Database::getConnection();
    $used = $pdo->prepare('SELECT COUNT(*) FROM sale_items WHERE product_id = ?');
    $used->execute([$id]);
    if ((int) $used->fetchColumn() > 0) {
        $pdo->prepare('UPDATE products SET is_active = 0, updated_by = ? WHERE id = ?')->execute([(int) $user['id'], $id]);
        Response::success('Product deactivated (has existing sales history)');
    }
    $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
    AuditLogger::log('product_deleted', 'products', $id, "Deleted product #{$id}", (int) $user['id']);
    Response::success('Product deleted successfully');
});

// ----------------------------------------------------------------------------
// INVENTORY
// ----------------------------------------------------------------------------
$router->get('/api/v1/inventory', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('inventory.view');
    Response::success('Inventory fetched', ReportService::inventoryReport());
});

$router->get('/api/v1/inventory/movements', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('inventory.view');
    $rows = Database::getConnection()->query(
        'SELECT sm.*, p.name AS product_name, p.sku, u.name AS user_name
         FROM stock_movements sm
         INNER JOIN products p ON p.id = sm.product_id
         LEFT JOIN users u ON u.id = sm.created_by
         ORDER BY sm.id DESC LIMIT 200'
    )->fetchAll();
    Response::success('Stock movements fetched', $rows);
});

$router->post('/api/v1/inventory/adjustment', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('inventory.adjust');
    $data = Request::body();
    $errors = Validator::required($data, ['product_id', 'type', 'quantity']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    $qty = abs(round(Validator::numeric($data['quantity']), 3));
    if ($qty <= 0) {
        Response::error('Quantity must be greater than zero.', 422);
    }
    $type = $data['type'] === 'out' ? 'adjustment_out' : 'adjustment_in';
    $delta = $type === 'adjustment_out' ? -$qty : $qty;
    $notes = trim((string) ($data['notes'] ?? 'Manual stock adjustment'));

    $res = Database::transaction(fn (PDO $pdo) => InventoryService::adjust(
        $pdo, (int) $data['product_id'], $delta, $type, 0.0, 'adjustment', null, $notes, (int) $user['id']
    ));
    Response::success('Stock adjusted successfully', $res);
});

// ----------------------------------------------------------------------------
// CUSTOMERS & SUPPLIERS
// ----------------------------------------------------------------------------
$router->get('/api/v1/customers', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('customers.view');
    $rows = Database::getConnection()->query(
        "SELECT c.*,
                COALESCE((SELECT SUM(grand_total) FROM sales s WHERE s.customer_id = c.id AND s.status != 'cancelled'), 0) AS total_purchases,
                COALESCE((SELECT SUM(due_amount) FROM sales s WHERE s.customer_id = c.id AND s.status != 'cancelled'), 0) + c.opening_balance AS total_outstanding
         FROM customers c ORDER BY c.is_walk_in DESC, c.name ASC"
    )->fetchAll();
    Response::success('Customers fetched', $rows);
});

$router->post('/api/v1/customers', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('customers.manage');
    $data = Request::body();
    $errors = Validator::required($data, ['name']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    $pdo = Database::getConnection();
    $pdo->prepare(
        'INSERT INTO customers (name, phone, email, address, gstin, opening_balance, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        trim((string) $data['name']),
        trim((string) ($data['phone'] ?? '')) ?: null,
        trim((string) ($data['email'] ?? '')) ?: null,
        trim((string) ($data['address'] ?? '')) ?: null,
        trim((string) ($data['gstin'] ?? '')) ?: null,
        Validator::money($data['opening_balance'] ?? 0),
        (int) $user['id'],
    ]);
    $id = (int) $pdo->lastInsertId();
    Response::success('Customer created successfully', ['id' => $id, 'name' => trim((string) $data['name'])], 201);
});

$router->put('/api/v1/customers/{id}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('customers.manage');
    $id = (int) $params['id'];
    $data = Request::body();
    $errors = Validator::required($data, ['name']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    Database::getConnection()->prepare(
        'UPDATE customers SET name = ?, phone = ?, email = ?, address = ?, gstin = ?, opening_balance = ? WHERE id = ?'
    )->execute([
        trim((string) $data['name']),
        trim((string) ($data['phone'] ?? '')) ?: null,
        trim((string) ($data['email'] ?? '')) ?: null,
        trim((string) ($data['address'] ?? '')) ?: null,
        trim((string) ($data['gstin'] ?? '')) ?: null,
        Validator::money($data['opening_balance'] ?? 0),
        $id,
    ]);
    Response::success('Customer updated successfully', ['id' => $id]);
});

$router->delete('/api/v1/customers/{id}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('customers.manage');
    $id = (int) $params['id'];
    if ($id === 1) {
        Response::error('Default Walk-in Customer cannot be deleted.', 422);
    }
    $pdo = Database::getConnection();
    $used = $pdo->prepare('SELECT COUNT(*) FROM sales WHERE customer_id = ?');
    $used->execute([$id]);
    if ((int) $used->fetchColumn() > 0) {
        Response::error('Cannot delete customer with existing sales.', 422);
    }
    $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$id]);
    Response::success('Customer deleted successfully');
});

$router->get('/api/v1/suppliers', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('suppliers.view');
    $rows = Database::getConnection()->query(
        "SELECT sp.*,
                COALESCE((SELECT SUM(grand_total) FROM purchases p WHERE p.supplier_id = sp.id AND p.status != 'cancelled'), 0) AS total_purchases,
                COALESCE((SELECT SUM(due_amount) FROM purchases p WHERE p.supplier_id = sp.id AND p.status != 'cancelled'), 0) + sp.opening_balance AS total_outstanding
         FROM suppliers sp ORDER BY sp.name ASC"
    )->fetchAll();
    Response::success('Suppliers fetched', $rows);
});

$router->post('/api/v1/suppliers', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('suppliers.manage');
    $data = Request::body();
    $errors = Validator::required($data, ['name']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    $pdo = Database::getConnection();
    $pdo->prepare(
        'INSERT INTO suppliers (name, company_name, phone, email, address, gstin, opening_balance, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        trim((string) $data['name']),
        trim((string) ($data['company_name'] ?? '')) ?: null,
        trim((string) ($data['phone'] ?? '')) ?: null,
        trim((string) ($data['email'] ?? '')) ?: null,
        trim((string) ($data['address'] ?? '')) ?: null,
        trim((string) ($data['gstin'] ?? '')) ?: null,
        Validator::money($data['opening_balance'] ?? 0),
        (int) $user['id'],
    ]);
    $id = (int) $pdo->lastInsertId();
    Response::success('Supplier created successfully', ['id' => $id, 'name' => trim((string) $data['name'])], 201);
});

$router->put('/api/v1/suppliers/{id}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('suppliers.manage');
    $id = (int) $params['id'];
    $data = Request::body();
    $errors = Validator::required($data, ['name']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    Database::getConnection()->prepare(
        'UPDATE suppliers SET name = ?, company_name = ?, phone = ?, email = ?, address = ?, gstin = ?, opening_balance = ? WHERE id = ?'
    )->execute([
        trim((string) $data['name']),
        trim((string) ($data['company_name'] ?? '')) ?: null,
        trim((string) ($data['phone'] ?? '')) ?: null,
        trim((string) ($data['email'] ?? '')) ?: null,
        trim((string) ($data['address'] ?? '')) ?: null,
        trim((string) ($data['gstin'] ?? '')) ?: null,
        Validator::money($data['opening_balance'] ?? 0),
        $id,
    ]);
    Response::success('Supplier updated successfully', ['id' => $id]);
});

$router->delete('/api/v1/suppliers/{id}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('suppliers.manage');
    $id = (int) $params['id'];
    $pdo = Database::getConnection();
    $used = $pdo->prepare('SELECT COUNT(*) FROM purchases WHERE supplier_id = ?');
    $used->execute([$id]);
    if ((int) $used->fetchColumn() > 0) {
        Response::error('Cannot delete supplier with existing purchases.', 422);
    }
    $pdo->prepare('DELETE FROM suppliers WHERE id = ?')->execute([$id]);
    Response::success('Supplier deleted successfully');
});

// ----------------------------------------------------------------------------
// PURCHASES
// ----------------------------------------------------------------------------
$router->get('/api/v1/purchases', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('purchases.view');
    $rows = Database::getConnection()->query(
        'SELECT p.*, s.name AS supplier_name, u.name AS created_by_name
         FROM purchases p
         INNER JOIN suppliers s ON s.id = p.supplier_id
         LEFT JOIN users u ON u.id = p.created_by
         ORDER BY p.id DESC LIMIT 100'
    )->fetchAll();
    Response::success('Purchases fetched', $rows);
});

$router->post('/api/v1/purchases', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('purchases.manage');
    $purchase = PurchaseService::createPurchase(Request::body(), (int) $user['id']);
    Response::success('Purchase recorded and stock updated', $purchase, 201);
});

$router->get('/api/v1/purchases/{id}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('purchases.view');
    Response::success('Purchase fetched', PurchaseService::getById((int) $params['id']));
});

// ----------------------------------------------------------------------------
// SALES & RETURNS
// ----------------------------------------------------------------------------
$router->get('/api/v1/sales', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('sales.view');
    $search = trim((string) Request::query('search', ''));
    $pdo = Database::getConnection();
    $sql = 'SELECT s.*, c.name AS customer_name, u.name AS cashier_name
            FROM sales s
            INNER JOIN customers c ON c.id = s.customer_id
            LEFT JOIN users u ON u.id = s.created_by';
    $bind = [];
    if ($search !== '') {
        $sql .= ' WHERE s.invoice_number LIKE ? OR c.name LIKE ?';
        $bind = ["%$search%", "%$search%"];
    }
    $sql .= ' ORDER BY s.id DESC LIMIT 150';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($bind);
    Response::success('Sales fetched', $stmt->fetchAll());
});

$router->post('/api/v1/sales', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('sales.create');
    $sale = SaleService::createSale(Request::body(), (int) $user['id']);
    Response::success('Sale invoice created successfully', $sale, 201);
});

$router->get('/api/v1/sales/{id}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('sales.view');
    Response::success('Sale invoice fetched', SaleService::getById((int) $params['id']));
});

$router->post('/api/v1/sales/{id}/return', function (array $params) {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('sales.return');
    $result = SaleService::returnSale((int) $params['id'], Request::body(), (int) $user['id']);
    Response::success('Sale return processed successfully', $result);
});

// Held Bills (POS Hold & Resume)
$router->get('/api/v1/pos/held', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('pos.access');
    $rows = Database::getConnection()->query('SELECT * FROM held_bills ORDER BY id DESC')->fetchAll();
    Response::success('Held bills fetched', $rows);
});

$router->post('/api/v1/pos/held', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('pos.access');
    $data = Request::body();
    $label = trim((string) ($data['reference_label'] ?? ('Bill ' . date('H:i'))));
    $pdo = Database::getConnection();
    $pdo->prepare('INSERT INTO held_bills (reference_label, customer_id, payload_json, created_by) VALUES (?, ?, ?, ?)')
        ->execute([$label, (int) ($data['customer_id'] ?? 1), json_encode($data['payload'] ?? []), (int) $user['id']]);
    Response::success('Bill held successfully', ['id' => (int) $pdo->lastInsertId()], 201);
});

$router->delete('/api/v1/pos/held/{id}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('pos.access');
    Database::getConnection()->prepare('DELETE FROM held_bills WHERE id = ?')->execute([(int) $params['id']]);
    Response::success('Held bill removed');
});

// Mobile-to-PC Barcode Scanner Sync
$router->post('/api/v1/pos/scan-push', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('pos.access');
    $data = Request::body();
    $barcode = trim((string) ($data['barcode'] ?? ''));
    if ($barcode === '') {
        Response::error('Barcode is required.', 422);
    }
    $pdo = Database::getConnection();
    $pdo->exec('CREATE TABLE IF NOT EXISTS pos_scan_queue (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        barcode VARCHAR(100) NOT NULL,
        consumed TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_psq_user_consumed (user_id, consumed)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    $st = $pdo->prepare(
        'SELECT p.id, p.name FROM products p
         LEFT JOIN product_barcodes pb ON pb.product_id = p.id
         WHERE p.barcode = ? OR pb.barcode = ? OR p.sku = ? LIMIT 1'
    );
    $st->execute([$barcode, $barcode, $barcode]);
    $prod = $st->fetch();
    if (!$prod) {
        Response::error('No product found for barcode: ' . $barcode, 404);
    }

    $pdo->prepare('INSERT INTO pos_scan_queue (user_id, barcode) VALUES (?, ?)')->execute([(int) $user['id'], $barcode]);
    Response::success('Synced to PC POS: ' . $prod['name'], $prod);
});

$router->get('/api/v1/pos/scan-poll', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('pos.access');
    $pdo = Database::getConnection();
    $pdo->exec('CREATE TABLE IF NOT EXISTS pos_scan_queue (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        barcode VARCHAR(100) NOT NULL,
        consumed TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_psq_user_consumed (user_id, consumed)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    $st = $pdo->prepare('SELECT id, barcode FROM pos_scan_queue WHERE user_id = ? AND consumed = 0 ORDER BY id ASC LIMIT 20');
    $st->execute([(int) $user['id']]);
    $rows = $st->fetchAll();
    if (empty($rows)) {
        Response::success('No new scans', []);
    }

    $ids = array_column($rows, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $pdo->prepare("UPDATE pos_scan_queue SET consumed = 1 WHERE id IN ($in)")->execute($ids);

    $prodStmt = $pdo->prepare(
        'SELECT p.id, p.name, p.selling_price, p.tax_rate, p.is_taxable
         FROM products p
         LEFT JOIN product_barcodes pb ON pb.product_id = p.id
         WHERE p.barcode = ? OR pb.barcode = ? OR p.sku = ? LIMIT 1'
    );
    $items = [];
    foreach ($rows as $r) {
        $prodStmt->execute([$r['barcode'], $r['barcode'], $r['barcode']]);
        if ($p = $prodStmt->fetch()) {
            $items[] = $p;
        }
    }
    Response::success('Scans synced', $items);
});

// ----------------------------------------------------------------------------
// PAYMENTS
// ----------------------------------------------------------------------------
$router->get('/api/v1/payments', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('payments.view');
    $rows = Database::getConnection()->query(
        'SELECT py.*, u.name AS created_by_name,
                CASE WHEN py.party_type = \'customer\' THEN c.name ELSE sp.name END AS party_name
         FROM payments py
         LEFT JOIN customers c ON py.party_type = \'customer\' AND c.id = py.party_id
         LEFT JOIN suppliers sp ON py.party_type = \'supplier\' AND sp.id = py.party_id
         LEFT JOIN users u ON u.id = py.created_by
         ORDER BY py.id DESC LIMIT 200'
    )->fetchAll();
    Response::success('Payments fetched', $rows);
});

$router->post('/api/v1/payments', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('payments.manage');
    $data = Request::body();
    $errors = Validator::required($data, ['party_type', 'party_id', 'amount', 'payment_method']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    $amount = Validator::money($data['amount']);
    if ($amount <= 0) {
        Response::error('Amount must be greater than zero.', 422);
    }
    $partyType = $data['party_type'] === 'supplier' ? 'supplier' : 'customer';
    $paymentType = $partyType === 'supplier' ? 'supplier_payment' : 'customer_payment';
    $direction = $partyType === 'supplier' ? 'out' : 'in';

    $res = Database::transaction(function (PDO $pdo) use ($data, $partyType, $paymentType, $direction, $amount, $user) {
        $receiptNo = SettingsService::nextInvoiceNumber('payment');
        $pdo->prepare(
            'INSERT INTO payments (receipt_number, payment_type, direction, party_type, party_id, reference_type, reference_id, amount, payment_method, payment_date, transaction_ref, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)'
        )->execute([
            $receiptNo,
            $paymentType,
            $direction,
            $partyType,
            (int) $data['party_id'],
            $data['reference_type'] ?? null,
            !empty($data['reference_id']) ? (int) $data['reference_id'] : null,
            $amount,
            $data['payment_method'],
            trim((string) ($data['transaction_ref'] ?? '')) ?: null,
            trim((string) ($data['notes'] ?? '')) ?: null,
            (int) $user['id'],
        ]);
        $pid = (int) $pdo->lastInsertId();

        // Update linked sale or purchase due_amount if provided
        if (($data['reference_type'] ?? '') === 'sale' && !empty($data['reference_id'])) {
            $saleId = (int) $data['reference_id'];
            $pdo->prepare(
                "UPDATE sales SET paid_amount = LEAST(grand_total, paid_amount + ?),
                 due_amount = GREATEST(0, due_amount - ?),
                 payment_status = IF(due_amount - ? <= 0.009, 'paid', 'partial')
                 WHERE id = ?"
            )->execute([$amount, $amount, $amount, $saleId]);
        } elseif (($data['reference_type'] ?? '') === 'purchase' && !empty($data['reference_id'])) {
            $purId = (int) $data['reference_id'];
            $pdo->prepare(
                "UPDATE purchases SET paid_amount = LEAST(grand_total, paid_amount + ?),
                 due_amount = GREATEST(0, due_amount - ?),
                 payment_status = IF(due_amount - ? <= 0.009, 'paid', 'partial')
                 WHERE id = ?"
            )->execute([$amount, $amount, $amount, $purId]);
        }

        return ['id' => $pid, 'receipt_number' => $receiptNo, 'amount' => $amount];
    });
    Response::success('Payment recorded successfully', $res, 201);
});

// ----------------------------------------------------------------------------
// EXPENSES
// ----------------------------------------------------------------------------
$router->get('/api/v1/expense-categories', function () {
    AuthMiddleware::requireApi();
    Response::success('Expense categories fetched', Database::getConnection()->query('SELECT * FROM expense_categories WHERE is_active = 1 ORDER BY name')->fetchAll());
});

$router->get('/api/v1/expenses', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('expenses.view');
    $rows = Database::getConnection()->query(
        'SELECT e.*, ec.name AS category_name, u.name AS created_by_name
         FROM expenses e
         INNER JOIN expense_categories ec ON ec.id = e.expense_category_id
         LEFT JOIN users u ON u.id = e.created_by
         ORDER BY e.expense_date DESC, e.id DESC LIMIT 200'
    )->fetchAll();
    Response::success('Expenses fetched', $rows);
});

$router->post('/api/v1/expenses', function () {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('expenses.manage');
    $data = Request::body();
    $errors = Validator::required($data, ['expense_category_id', 'expense_date', 'amount']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    $pdo = Database::getConnection();
    $pdo->prepare(
        'INSERT INTO expenses (expense_category_id, expense_date, amount, payment_method, reference_no, description, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        (int) $data['expense_category_id'],
        $data['expense_date'],
        Validator::money($data['amount']),
        $data['payment_method'] ?? 'Cash',
        trim((string) ($data['reference_no'] ?? '')) ?: null,
        trim((string) ($data['description'] ?? '')) ?: null,
        (int) $user['id'],
    ]);
    Response::success('Expense added successfully', ['id' => (int) $pdo->lastInsertId()], 201);
});

$router->put('/api/v1/expenses/{id}', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('expenses.manage');
    $id = (int) $params['id'];
    $data = Request::body();
    $errors = Validator::required($data, ['expense_category_id', 'expense_date', 'amount']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    Database::getConnection()->prepare(
        'UPDATE expenses SET expense_category_id = ?, expense_date = ?, amount = ?, payment_method = ?, reference_no = ?, description = ? WHERE id = ?'
    )->execute([
        (int) $data['expense_category_id'],
        $data['expense_date'],
        Validator::money($data['amount']),
        $data['payment_method'] ?? 'Cash',
        trim((string) ($data['reference_no'] ?? '')) ?: null,
        trim((string) ($data['description'] ?? '')) ?: null,
        $id,
    ]);
    Response::success('Expense updated successfully', ['id' => $id]);
});

$router->post('/api/v1/expenses/{id}/reverse', function (array $params) {
    $user = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('expenses.manage');
    $id = (int) $params['id'];
    $data = Request::body();
    Database::getConnection()->prepare(
        "UPDATE expenses SET status = 'reversed', reversed_reason = ?, reversed_by = ?, reversed_at = NOW() WHERE id = ?"
    )->execute([trim((string) ($data['reason'] ?? 'Reversed by admin')), (int) $user['id'], $id]);
    Response::success('Expense reversed successfully');
});

// ----------------------------------------------------------------------------
// REPORTS
// ----------------------------------------------------------------------------
$router->get('/api/v1/reports/sales', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('reports.view');
    $from = (string) Request::query('from', date('Y-m-01'));
    $to = (string) Request::query('to', date('Y-m-d'));
    Response::success('Sales report', ReportService::salesReport($from, $to));
});

$router->get('/api/v1/reports/profit', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('reports.view');
    $from = (string) Request::query('from', date('Y-m-01'));
    $to = (string) Request::query('to', date('Y-m-d'));
    Response::success('Profit report', ReportService::profitReport($from, $to));
});

$router->get('/api/v1/reports/inventory', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('reports.view');
    Response::success('Inventory report', ReportService::inventoryReport());
});

$router->get('/api/v1/reports/module', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('reports.view');
    $module = (string) Request::query('module', 'profit');
    $from = (string) Request::query('from', date('Y-m-01'));
    $to = (string) Request::query('to', date('Y-m-d'));
    Response::success('Report fetched', ReportService::moduleReport($module, $from, $to));
});

$router->get('/api/v1/reports/export', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('reports.view');
    $module = (string) Request::query('module', 'profit');
    $format = strtolower((string) Request::query('format', 'pdf'));
    $from = (string) Request::query('from', date('Y-m-01'));
    $to = (string) Request::query('to', date('Y-m-d'));
    $report = ReportService::moduleReport($module, $from, $to);
    $filename = $module . '_report_' . date('Ymd_His');

    if ($format === 'excel' || $format === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [$report['title'] . " ({$from} to {$to})"]);
        fputcsv($out, $report['columns']);
        foreach ($report['rows'] as $row) {
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

    require_once BASE_PATH . '/app/Libraries/fpdf/fpdf.php';
    $pdf = new \FPDF('L', 'mm', 'A4');
    $pdf->AddPage();
    $pdf->SetFont('Arial', 'B', 13);
    $pdf->Cell(0, 8, $report['title'], 0, 1, 'L');
    $pdf->SetFont('Arial', '', 9);
    $pdf->Cell(0, 6, "Period: {$from} to {$to} | Generated: " . date('d-m-Y H:i'), 0, 1, 'L');
    $pdf->Ln(3);

    $cols = $report['columns'];
    $colCount = max(1, count($cols));
    $colWidth = floor(277 / $colCount);

    $pdf->SetFont('Arial', 'B', 8);
    $pdf->SetFillColor(50, 93, 136);
    $pdf->SetTextColor(255, 255, 255);
    foreach ($cols as $col) {
        $pdf->Cell($colWidth, 7, substr((string) $col, 0, 22), 1, 0, 'L', true);
    }
    $pdf->Ln();

    $pdf->SetFont('Arial', '', 8);
    $pdf->SetTextColor(40, 40, 40);
    foreach ($report['rows'] as $row) {
        foreach ($row as $cell) {
            $pdf->Cell($colWidth, 6, substr((string) $cell, 0, 24), 1, 0, 'L');
        }
        $pdf->Ln();
    }

    $pdf->Output('D', $filename . '.pdf');
    exit;
});

// ----------------------------------------------------------------------------
// USERS, ROLES & SETTINGS
// ----------------------------------------------------------------------------
$router->get('/api/v1/users', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('users.manage');
    $rows = Database::getConnection()->query(
        'SELECT u.id, u.name, u.email, u.phone, u.is_active, u.last_login_at, r.name AS role_name, r.id AS role_id
         FROM users u INNER JOIN roles r ON r.id = u.role_id ORDER BY u.id ASC'
    )->fetchAll();
    Response::success('Users fetched', $rows);
});

$router->post('/api/v1/users', function () {
    $currentUser = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('users.manage');
    $data = Request::body();
    $errors = Validator::required($data, ['name', 'email', 'password', 'role_id']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    if (!Validator::email((string) $data['email'])) {
        Response::error('Invalid email address.', 422);
    }
    $pdo = Database::getConnection();
    $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $check->execute([trim((string) $data['email'])]);
    if ($check->fetch()) {
        Response::error('Email already exists.', 422);
    }
    $pdo->prepare(
        'INSERT INTO users (role_id, name, email, phone, password, is_active, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        (int) $data['role_id'],
        trim((string) $data['name']),
        trim((string) $data['email']),
        trim((string) ($data['phone'] ?? '')) ?: null,
        password_hash((string) $data['password'], PASSWORD_BCRYPT),
        isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
        (int) $currentUser['id'],
    ]);
    $id = (int) $pdo->lastInsertId();
    AuditLogger::log('user_created', 'users', $id, "Created user {$data['email']}", (int) $currentUser['id']);
    Response::success('User created successfully', ['id' => $id], 201);
});

$router->put('/api/v1/users/{id}', function (array $params) {
    $currentUser = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('users.manage');
    $id = (int) $params['id'];
    $data = Request::body();
    $errors = Validator::required($data, ['name', 'email', 'role_id']);
    if ($errors) {
        Response::error('Validation failed', 422, $errors);
    }
    $pdo = Database::getConnection();
    if (!empty($data['password'])) {
        $pdo->prepare(
            'UPDATE users SET role_id = ?, name = ?, email = ?, phone = ?, password = ?, is_active = ? WHERE id = ?'
        )->execute([
            (int) $data['role_id'],
            trim((string) $data['name']),
            trim((string) $data['email']),
            trim((string) ($data['phone'] ?? '')) ?: null,
            password_hash((string) $data['password'], PASSWORD_BCRYPT),
            isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
            $id,
        ]);
    } else {
        $pdo->prepare(
            'UPDATE users SET role_id = ?, name = ?, email = ?, phone = ?, is_active = ? WHERE id = ?'
        )->execute([
            (int) $data['role_id'],
            trim((string) $data['name']),
            trim((string) $data['email']),
            trim((string) ($data['phone'] ?? '')) ?: null,
            isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
            $id,
        ]);
    }
    AuditLogger::log('user_updated', 'users', $id, "Updated user #{$id}", (int) $currentUser['id']);
    Response::success('User updated successfully', ['id' => $id]);
});

$router->delete('/api/v1/users/{id}', function (array $params) {
    $currentUser = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('users.manage');
    $id = (int) $params['id'];
    if ($id === (int) $currentUser['id']) {
        Response::error('You cannot delete your own account.', 422);
    }
    Database::getConnection()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    AuditLogger::log('user_deleted', 'users', $id, "Deleted user #{$id}", (int) $currentUser['id']);
    Response::success('User deleted successfully');
});

$router->get('/api/v1/roles', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('users.manage');
    Response::success('Roles fetched', Database::getConnection()->query('SELECT * FROM roles ORDER BY id ASC')->fetchAll());
});

$router->get('/api/v1/roles/{id}/permissions', function (array $params) {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('users.manage');
    $roleId = (int) $params['id'];
    $pdo = Database::getConnection();
    $granular = [
        ['Add Categories', 'categories.create', 'categories'],
        ['Edit Categories', 'categories.edit', 'categories'],
        ['Delete Categories', 'categories.delete', 'categories'],
        ['Add Products', 'products.create', 'products'],
        ['Edit Products', 'products.edit', 'products'],
        ['Delete Products', 'products.delete', 'products'],
        ['Add Customers', 'customers.create', 'customers'],
        ['Edit Customers', 'customers.edit', 'customers'],
        ['Delete Customers', 'customers.delete', 'customers'],
        ['Add Suppliers', 'suppliers.create', 'suppliers'],
        ['Edit Suppliers', 'suppliers.edit', 'suppliers'],
        ['Delete Suppliers', 'suppliers.delete', 'suppliers'],
        ['Add Expenses', 'expenses.create', 'expenses'],
        ['Edit Expenses', 'expenses.edit', 'expenses'],
        ['Delete Expenses', 'expenses.delete', 'expenses'],
    ];
    $ins = $pdo->prepare('INSERT IGNORE INTO permissions (name, slug, module) VALUES (?, ?, ?)');
    foreach ($granular as $g) {
        $ins->execute($g);
    }
    $all = $pdo->query('SELECT id, name, slug, module FROM permissions ORDER BY module, id')->fetchAll();
    $st = $pdo->prepare('SELECT permission_id FROM role_permissions WHERE role_id = ?');
    $st->execute([$roleId]);
    $assigned = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    Response::success('Role permissions fetched', ['permissions' => $all, 'assigned_ids' => $assigned]);
});

$router->put('/api/v1/roles/{id}/permissions', function (array $params) {
    $currentUser = AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('users.manage');
    $roleId = (int) $params['id'];
    if ($roleId === 1) {
        Response::error('Super Admin always has all permissions.', 422);
    }
    $data = Request::body();
    $permIds = array_map('intval', $data['permission_ids'] ?? []);
    Database::transaction(function (PDO $pdo) use ($roleId, $permIds) {
        $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
        $ins = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
        foreach ($permIds as $pid) {
            if ($pid > 0) $ins->execute([$roleId, $pid]);
        }
    });
    AuditLogger::log('role_permissions_updated', 'roles', $roleId, "Updated permissions for role #{$roleId}", (int) $currentUser['id']);
    Response::success('Role permissions updated successfully');
});

$router->get('/api/v1/settings', function () {
    AuthMiddleware::requireApi();
    Response::success('Settings fetched', SettingsService::all());
});

$router->post('/api/v1/settings', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('settings.manage');
    $data = Request::body();
    SettingsService::updateMany($data);
    Response::success('Settings saved successfully', SettingsService::all());
});

$router->post('/api/v1/settings/logo', function () {
    AuthMiddleware::requireApi();
    AuthMiddleware::requirePermission('settings.manage');
    if (empty($_FILES['logo']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
        Response::error('Please select a valid image file.', 422);
    }
    $file = $_FILES['logo'];
    if ($file['size'] > 2 * 1024 * 1024) {
        Response::error('Logo must be smaller than 2MB.', 422);
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
        Response::error('Only PNG, JPG, JPEG, and WEBP images are allowed.', 422);
    }
    $dir = BASE_PATH . '/public/assets/images';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $filename = 'logo_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
        Response::error('Failed to save uploaded logo.', 500);
    }
    $url = '/assets/images/' . $filename;
    SettingsService::updateMany(['shop_logo' => $url]);
    Response::success('Logo uploaded successfully', ['shop_logo' => $url]);
});
