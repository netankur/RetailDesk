<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;

class ReportService
{
    public static function dashboardSummary(): array
    {
        $pdo = Database::getConnection();
        $today = date('Y-m-d');

        $todaySales = $pdo->prepare(
            "SELECT COALESCE(SUM(grand_total), 0) AS total, COUNT(*) AS invoices,
                    COALESCE(SUM(grand_total - tax_amount - cost_of_goods_sold), 0) AS gross_profit
             FROM sales WHERE DATE(sale_date) = ? AND status != 'cancelled'"
        );
        $todaySales->execute([$today]);
        $salesRow = $todaySales->fetch();

        $todayPurchases = $pdo->prepare(
            "SELECT COALESCE(SUM(grand_total), 0) AS total FROM purchases WHERE purchase_date = ? AND status != 'cancelled'"
        );
        $todayPurchases->execute([$today]);
        $purchaseTotal = (float) $todayPurchases->fetchColumn();

        $totalExpenses = (float) $pdo->query(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE status = 'active'"
        )->fetchColumn();

        $totalProducts = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn();
        $totalStock = (float) $pdo->query('SELECT COALESCE(SUM(quantity), 0) FROM stock')->fetchColumn();

        $lowStock = (int) $pdo->query(
            'SELECT COUNT(*) FROM products p
             LEFT JOIN stock s ON s.product_id = p.id
             WHERE p.is_active = 1 AND COALESCE(s.quantity, 0) > 0 AND COALESCE(s.quantity, 0) <= p.min_stock_alert'
        )->fetchColumn();

        $outOfStock = (int) $pdo->query(
            'SELECT COUNT(*) FROM products p
             LEFT JOIN stock s ON s.product_id = p.id
             WHERE p.is_active = 1 AND COALESCE(s.quantity, 0) <= 0'
        )->fetchColumn();

        $totalCustomers = (int) $pdo->query('SELECT COUNT(*) FROM customers WHERE is_active = 1')->fetchColumn();

        $customerDue = (float) $pdo->query(
            "SELECT COALESCE(SUM(due_amount), 0) FROM sales WHERE status != 'cancelled'"
        )->fetchColumn();

        $supplierDue = (float) $pdo->query(
            "SELECT COALESCE(SUM(due_amount), 0) FROM purchases WHERE status != 'cancelled'"
        )->fetchColumn();

        $recentSales = $pdo->query(
            'SELECT s.id, s.invoice_number, s.grand_total, s.payment_status, s.sale_date, c.name AS customer_name
             FROM sales s INNER JOIN customers c ON c.id = s.customer_id
             ORDER BY s.id DESC LIMIT 6'
        )->fetchAll();

        $topProducts = $pdo->query(
            "SELECT si.product_id, si.product_name, SUM(si.quantity) AS qty_sold, SUM(si.line_total) AS revenue
             FROM sale_items si
             INNER JOIN sales s ON s.id = si.sale_id
             WHERE s.status != 'cancelled'
             GROUP BY si.product_id, si.product_name
             ORDER BY qty_sold DESC LIMIT 5"
        )->fetchAll();

        $lowStockItems = $pdo->query(
            'SELECT p.id, p.name, p.sku, p.min_stock_alert, COALESCE(s.quantity, 0) AS stock_qty
             FROM products p
             LEFT JOIN stock s ON s.product_id = p.id
             WHERE p.is_active = 1 AND COALESCE(s.quantity, 0) <= p.min_stock_alert
             ORDER BY stock_qty ASC LIMIT 6'
        )->fetchAll();

        $chartRows = $pdo->query(
            "SELECT DATE(sale_date) AS day, COALESCE(SUM(grand_total), 0) AS total
             FROM sales
             WHERE sale_date >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) AND status != 'cancelled'
             GROUP BY DATE(sale_date)
             ORDER BY day ASC"
        )->fetchAll();

        return [
            'today_sales' => round((float) $salesRow['total'], 2),
            'today_invoices' => (int) $salesRow['invoices'],
            'today_purchases' => round($purchaseTotal, 2),
            'total_expenses' => round($totalExpenses, 2),
            'estimated_gross_profit' => round((float) $salesRow['gross_profit'], 2),
            'total_products' => $totalProducts,
            'total_stock_qty' => round($totalStock, 2),
            'low_stock_count' => $lowStock,
            'out_of_stock_count' => $outOfStock,
            'total_customers' => $totalCustomers,
            'customer_outstanding' => round($customerDue, 2),
            'supplier_outstanding' => round($supplierDue, 2),
            'recent_sales' => $recentSales,
            'top_products' => $topProducts,
            'low_stock_items' => $lowStockItems,
            'sales_chart' => $chartRows,
        ];
    }

    public static function salesReport(string $from, string $to): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT DATE(sale_date) AS period, COUNT(*) AS invoice_count,
                    COALESCE(SUM(subtotal), 0) AS subtotal,
                    COALESCE(SUM(discount_amount + item_discount_total), 0) AS discount_total,
                    COALESCE(SUM(tax_amount), 0) AS tax_total,
                    COALESCE(SUM(grand_total), 0) AS grand_total
             FROM sales
             WHERE DATE(sale_date) BETWEEN ? AND ? AND status != 'cancelled'
             GROUP BY DATE(sale_date)
             ORDER BY period DESC"
        );
        $stmt->execute([$from, $to]);
        return $stmt->fetchAll();
    }

    public static function profitReport(string $from, string $to): array
    {
        $pdo = Database::getConnection();
        $sales = $pdo->prepare(
            "SELECT COALESCE(SUM(grand_total), 0) AS revenue,
                    COALESCE(SUM(tax_amount), 0) AS tax_total,
                    COALESCE(SUM(cost_of_goods_sold), 0) AS cogs
             FROM sales
             WHERE DATE(sale_date) BETWEEN ? AND ? AND status != 'cancelled'"
        );
        $sales->execute([$from, $to]);
        $s = $sales->fetch();

        $exp = $pdo->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE expense_date BETWEEN ? AND ? AND status = 'active'"
        );
        $exp->execute([$from, $to]);
        $expenses = (float) $exp->fetchColumn();

        $netSales = (float) $s['revenue'] - (float) $s['tax_total'];
        $grossProfit = $netSales - (float) $s['cogs'];
        $netProfit = $grossProfit - $expenses;

        return [
            'from' => $from,
            'to' => $to,
            'gross_sales' => round((float) $s['revenue'], 2),
            'tax_collected' => round((float) $s['tax_total'], 2),
            'net_sales' => round($netSales, 2),
            'cost_of_goods_sold' => round((float) $s['cogs'], 2),
            'gross_profit' => round($grossProfit, 2),
            'total_expenses' => round($expenses, 2),
            'estimated_net_profit' => round($netProfit, 2),
        ];
    }

    public static function inventoryReport(): array
    {
        $pdo = Database::getConnection();
        $rows = $pdo->query(
            'SELECT p.id, p.name, p.sku, p.barcode, p.unit, p.purchase_price, p.selling_price, p.min_stock_alert,
                    c.name AS category_name, COALESCE(s.quantity, 0) AS quantity,
                    ROUND(COALESCE(s.quantity, 0) * p.purchase_price, 2) AS stock_value
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN stock s ON s.product_id = p.id
             WHERE p.is_active = 1
             ORDER BY p.name ASC'
        )->fetchAll();

        $totalValue = 0.0;
        foreach ($rows as $r) {
            $totalValue += (float) $r['stock_value'];
        }

        return [
            'items' => $rows,
            'total_valuation' => round($totalValue, 2),
        ];
    }

    public static function moduleReport(string $module, string $from, string $to): array
    {
        $pdo = Database::getConnection();
        return match ($module) {
            'sales' => [
                'title' => 'Sales Report',
                'columns' => ['Invoice #', 'Date', 'Customer', 'Subtotal', 'Discount', 'Tax', 'Grand Total', 'Paid', 'Due', 'Status'],
                'rows' => (function () use ($pdo, $from, $to) {
                    $st = $pdo->prepare(
                        "SELECT s.invoice_number, DATE(s.sale_date) AS dt, c.name, s.subtotal,
                                (s.discount_amount + s.item_discount_total) AS disc, s.tax_amount,
                                s.grand_total, s.paid_amount, s.due_amount, s.payment_status
                         FROM sales s INNER JOIN customers c ON c.id = s.customer_id
                         WHERE DATE(s.sale_date) BETWEEN ? AND ? AND s.status != 'cancelled'
                         ORDER BY s.id DESC"
                    );
                    $st->execute([$from, $to]);
                    return $st->fetchAll(\PDO::FETCH_NUM);
                })(),
            ],
            'purchases' => [
                'title' => 'Purchases Report',
                'columns' => ['Invoice #', 'Date', 'Supplier', 'Subtotal', 'Discount', 'Tax', 'Grand Total', 'Paid', 'Due', 'Status'],
                'rows' => (function () use ($pdo, $from, $to) {
                    $st = $pdo->prepare(
                        "SELECT p.invoice_number, p.purchase_date, sp.name, p.subtotal, p.discount_amount,
                                p.tax_amount, p.grand_total, p.paid_amount, p.due_amount, p.payment_status
                         FROM purchases p INNER JOIN suppliers sp ON sp.id = p.supplier_id
                         WHERE p.purchase_date BETWEEN ? AND ? AND p.status != 'cancelled'
                         ORDER BY p.id DESC"
                    );
                    $st->execute([$from, $to]);
                    return $st->fetchAll(\PDO::FETCH_NUM);
                })(),
            ],
            'inventory' => [
                'title' => 'Inventory Valuation Report',
                'columns' => ['SKU', 'Product', 'Category', 'Unit', 'Qty', 'Cost Price', 'Selling Price', 'Stock Value'],
                'rows' => array_map(fn ($r) => [
                    $r['sku'], $r['name'], $r['category_name'] ?? '-', $r['unit'],
                    $r['quantity'], $r['purchase_price'], $r['selling_price'], $r['stock_value']
                ], self::inventoryReport()['items']),
            ],
            'expenses' => [
                'title' => 'Expenses Report',
                'columns' => ['Date', 'Category', 'Method', 'Reference', 'Description', 'Amount', 'Status'],
                'rows' => (function () use ($pdo, $from, $to) {
                    $st = $pdo->prepare(
                        "SELECT e.expense_date, ec.name, e.payment_method, COALESCE(e.reference_no, '-'),
                                COALESCE(e.description, '-'), e.amount, e.status
                         FROM expenses e INNER JOIN expense_categories ec ON ec.id = e.expense_category_id
                         WHERE e.expense_date BETWEEN ? AND ?
                         ORDER BY e.expense_date DESC"
                    );
                    $st->execute([$from, $to]);
                    return $st->fetchAll(\PDO::FETCH_NUM);
                })(),
            ],
            'payments' => [
                'title' => 'Payments Report',
                'columns' => ['Receipt #', 'Date', 'Type', 'Direction', 'Party', 'Method', 'Amount'],
                'rows' => (function () use ($pdo, $from, $to) {
                    $st = $pdo->prepare(
                        "SELECT py.receipt_number, DATE(py.payment_date), py.payment_type, py.direction,
                                COALESCE(CASE WHEN py.party_type='customer' THEN c.name ELSE sp.name END, '-'),
                                py.payment_method, py.amount
                         FROM payments py
                         LEFT JOIN customers c ON py.party_type='customer' AND c.id = py.party_id
                         LEFT JOIN suppliers sp ON py.party_type='supplier' AND sp.id = py.party_id
                         WHERE DATE(py.payment_date) BETWEEN ? AND ?
                         ORDER BY py.id DESC"
                    );
                    $st->execute([$from, $to]);
                    return $st->fetchAll(\PDO::FETCH_NUM);
                })(),
            ],
            'customers' => [
                'title' => 'Customers & Dues Report',
                'columns' => ['Name', 'Phone', 'GSTIN', 'Total Purchases', 'Outstanding Due'],
                'rows' => $pdo->query(
                    "SELECT c.name, COALESCE(c.phone, '-'), COALESCE(c.gstin, '-'),
                            COALESCE((SELECT SUM(grand_total) FROM sales s WHERE s.customer_id = c.id AND s.status != 'cancelled'), 0),
                            COALESCE((SELECT SUM(due_amount) FROM sales s WHERE s.customer_id = c.id AND s.status != 'cancelled'), 0) + c.opening_balance
                     FROM customers c ORDER BY c.name ASC"
                )->fetchAll(\PDO::FETCH_NUM),
            ],
            'suppliers' => [
                'title' => 'Suppliers & Payables Report',
                'columns' => ['Name', 'Phone', 'GSTIN', 'Total Purchases', 'Outstanding Due'],
                'rows' => $pdo->query(
                    "SELECT sp.name, COALESCE(sp.phone, '-'), COALESCE(sp.gstin, '-'),
                            COALESCE((SELECT SUM(grand_total) FROM purchases p WHERE p.supplier_id = sp.id AND p.status != 'cancelled'), 0),
                            COALESCE((SELECT SUM(due_amount) FROM purchases p WHERE p.supplier_id = sp.id AND p.status != 'cancelled'), 0) + sp.opening_balance
                     FROM suppliers sp ORDER BY sp.name ASC"
                )->fetchAll(\PDO::FETCH_NUM),
            ],
            default => [
                'title' => 'Profit & Loss Summary',
                'columns' => ['Metric', 'Amount'],
                'rows' => (function () use ($from, $to) {
                    $p = self::profitReport($from, $to);
                    return [
                        ['Gross Sales', $p['gross_sales']],
                        ['Tax Collected', $p['tax_collected']],
                        ['Net Sales', $p['net_sales']],
                        ['Cost of Goods Sold (COGS)', $p['cost_of_goods_sold']],
                        ['Gross Profit', $p['gross_profit']],
                        ['Total Expenses', $p['total_expenses']],
                        ['Estimated Net Profit', $p['estimated_net_profit']],
                    ];
                })(),
            ],
        };
    }
}
