<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\AuditLogger;
use App\Helpers\Database;
use App\Helpers\Validator;
use PDO;
use RuntimeException;

class PurchaseService
{
    public static function createPurchase(array $payload, int $userId): array
    {
        $supplierId = (int) ($payload['supplier_id'] ?? 0);
        $items = $payload['items'] ?? [];
        if ($supplierId <= 0 || empty($items) || !is_array($items)) {
            throw new RuntimeException('Supplier and at least one item are required.', 422);
        }

        $purchaseDate = $payload['purchase_date'] ?? date('Y-m-d');
        $supplierInvoiceNo = trim((string) ($payload['supplier_invoice_no'] ?? ''));
        $discountType = ($payload['discount_type'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed';
        $discountValue = Validator::money($payload['discount_value'] ?? 0);
        $paidAmount = Validator::money($payload['paid_amount'] ?? 0);
        $paymentMethod = $payload['payment_method'] ?? 'Cash';
        $notes = trim((string) ($payload['notes'] ?? ''));

        return Database::transaction(function (PDO $pdo) use (
            $supplierId, $items, $purchaseDate, $supplierInvoiceNo, $discountType, $discountValue, $paidAmount, $paymentMethod, $notes, $userId
        ) {
            $sup = $pdo->prepare('SELECT id FROM suppliers WHERE id = ? LIMIT 1');
            $sup->execute([$supplierId]);
            if (!$sup->fetch()) {
                throw new RuntimeException('Supplier not found.', 404);
            }

            $subtotal = 0.0;
            $taxTotal = 0.0;
            $prepared = [];

            $prodStmt = $pdo->prepare('SELECT id, name, purchase_price, tax_rate FROM products WHERE id = ? LIMIT 1');
            foreach ($items as $it) {
                $pid = (int) ($it['product_id'] ?? 0);
                $qty = round(Validator::numeric($it['quantity'] ?? 0), 3);
                if ($pid <= 0 || $qty <= 0) {
                    throw new RuntimeException('Invalid product or quantity.', 422);
                }
                $prodStmt->execute([$pid]);
                $prod = $prodStmt->fetch();
                if (!$prod) {
                    throw new RuntimeException("Product #{$pid} not found.", 404);
                }
                $rate = isset($it['unit_price']) ? Validator::money($it['unit_price']) : (float) $prod['purchase_price'];
                $disc = Validator::money($it['discount_amount'] ?? 0);
                $taxRate = isset($it['tax_rate']) ? Validator::money($it['tax_rate']) : (float) $prod['tax_rate'];
                $gross = round($rate * $qty, 2);
                $taxable = max(0.0, $gross - $disc);
                $taxAmt = round($taxable * $taxRate / 100, 2);
                $lineTotal = round($taxable + $taxAmt, 2);

                $subtotal += $gross;
                $taxTotal += $taxAmt;
                $prepared[] = [
                    'product_id' => $pid,
                    'quantity' => $qty,
                    'unit_price' => $rate,
                    'discount_amount' => $disc,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmt,
                    'line_total' => $lineTotal,
                ];
            }

            $discountAmount = $discountType === 'percent'
                ? round($subtotal * min($discountValue, 100) / 100, 2)
                : min($subtotal, $discountValue);

            $grandTotal = round(max(0.0, $subtotal - $discountAmount + $taxTotal), 2);
            $paidApplied = min($grandTotal, $paidAmount);
            $dueAmount = round(max(0.0, $grandTotal - $paidApplied), 2);
            $paymentStatus = $dueAmount <= 0.009 ? 'paid' : ($paidApplied > 0 ? 'partial' : 'unpaid');

            $invoiceNo = SettingsService::nextInvoiceNumber('purchase');

            $pdo->prepare(
                'INSERT INTO purchases
                    (invoice_number, supplier_invoice_no, supplier_id, purchase_date, status, subtotal,
                     discount_type, discount_value, discount_amount, tax_amount, grand_total,
                     paid_amount, due_amount, payment_status, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $invoiceNo,
                $supplierInvoiceNo ?: null,
                $supplierId,
                $purchaseDate,
                'confirmed',
                round($subtotal, 2),
                $discountType,
                $discountValue,
                $discountAmount,
                round($taxTotal, 2),
                $grandTotal,
                $paidApplied,
                $dueAmount,
                $paymentStatus,
                $notes,
                $userId,
            ]);
            $purchaseId = (int) $pdo->lastInsertId();

            $piStmt = $pdo->prepare(
                'INSERT INTO purchase_items (purchase_id, product_id, quantity, unit_price, discount_amount, tax_rate, tax_amount, line_total)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($prepared as $pi) {
                $piStmt->execute([
                    $purchaseId,
                    $pi['product_id'],
                    $pi['quantity'],
                    $pi['unit_price'],
                    $pi['discount_amount'],
                    $pi['tax_rate'],
                    $pi['tax_amount'],
                    $pi['line_total'],
                ]);
                // Update last purchase price
                $pdo->prepare('UPDATE products SET purchase_price = ? WHERE id = ?')
                    ->execute([$pi['unit_price'], $pi['product_id']]);

                InventoryService::adjust(
                    $pdo,
                    $pi['product_id'],
                    $pi['quantity'],
                    'purchase',
                    $pi['unit_price'],
                    'purchase',
                    $purchaseId,
                    "Purchase {$invoiceNo}",
                    $userId
                );
            }

            if ($paidApplied > 0) {
                $receiptNo = SettingsService::nextInvoiceNumber('payment');
                $pdo->prepare(
                    'INSERT INTO payments
                        (receipt_number, payment_type, direction, party_type, party_id, reference_type, reference_id,
                         amount, payment_method, payment_date, notes, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)'
                )->execute([
                    $receiptNo,
                    'purchase',
                    'out',
                    'supplier',
                    $supplierId,
                    'purchase',
                    $purchaseId,
                    $paidApplied,
                    $paymentMethod,
                    "Payment for purchase {$invoiceNo}",
                    $userId,
                ]);
            }

            AuditLogger::log('purchase_created', 'purchases', $purchaseId, "Created purchase {$invoiceNo} total {$grandTotal}", $userId);

            return self::getById($purchaseId);
        });
    }

    public static function getById(int $purchaseId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT p.*, s.name AS supplier_name, s.phone AS supplier_phone, u.name AS created_by_name
             FROM purchases p
             INNER JOIN suppliers s ON s.id = p.supplier_id
             LEFT JOIN users u ON u.id = p.created_by
             WHERE p.id = ? LIMIT 1'
        );
        $stmt->execute([$purchaseId]);
        $purchase = $stmt->fetch();
        if (!$purchase) {
            throw new RuntimeException('Purchase not found.', 404);
        }
        $items = $pdo->prepare(
            'SELECT pi.*, pr.name AS product_name, pr.sku
             FROM purchase_items pi
             INNER JOIN products pr ON pr.id = pi.product_id
             WHERE pi.purchase_id = ?'
        );
        $items->execute([$purchaseId]);
        $purchase['items'] = $items->fetchAll();
        return $purchase;
    }
}
