<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\AuditLogger;
use App\Helpers\Database;
use App\Helpers\Validator;
use PDO;
use RuntimeException;

class SaleService
{
    public static function createSale(array $payload, int $userId): array
    {
        $items = $payload['items'] ?? [];
        if (empty($items) || !is_array($items)) {
            throw new RuntimeException('At least one product item is required.', 422);
        }

        $customerId = (int) ($payload['customer_id'] ?? 1);
        $billDiscountType = ($payload['discount_type'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed';
        $billDiscountValue = Validator::money($payload['discount_value'] ?? 0);
        $notes = trim((string) ($payload['notes'] ?? ''));
        $payments = $payload['payments'] ?? [];
        if (!is_array($payments)) {
            $payments = [];
        }

        $gstEnabled = (string) SettingsService::get('gst_enabled', '1') === '1';
        $gstType = (string) SettingsService::get('gst_type', 'cgst_sgst');

        return Database::transaction(function (PDO $pdo) use (
            $items, $customerId, $billDiscountType, $billDiscountValue, $notes, $payments, $gstEnabled, $gstType, $userId
        ) {
            $custStmt = $pdo->prepare('SELECT id, name FROM customers WHERE id = ? LIMIT 1');
            $custStmt->execute([$customerId]);
            if (!$custStmt->fetch()) {
                throw new RuntimeException('Selected customer not found.', 404);
            }

            $subtotal = 0.0;
            $itemDiscountTotal = 0.0;
            $totalTax = 0.0;
            $totalCogs = 0.0;
            $preparedItems = [];

            $prodStmt = $pdo->prepare(
                'SELECT id, name, sku, purchase_price, selling_price, tax_rate, is_taxable
                 FROM products WHERE id = ? AND is_active = 1 LIMIT 1'
            );

            $canEditPrice = AuthService::hasPermission('pos.edit_price');

            foreach ($items as $item) {
                $productId = (int) ($item['product_id'] ?? 0);
                $qty = round(Validator::numeric($item['quantity'] ?? 0), 3);
                if ($productId <= 0 || $qty <= 0) {
                    throw new RuntimeException('Invalid product or quantity in cart.', 422);
                }

                $prodStmt->execute([$productId]);
                $product = $prodStmt->fetch();
                if (!$product) {
                    throw new RuntimeException("Product #{$productId} not found or inactive.", 404);
                }

                $unitPrice = (isset($item['unit_price']) && $canEditPrice)
                    ? Validator::money($item['unit_price'])
                    : (float) $product['selling_price'];
                $costPrice = (float) $product['purchase_price'];
                $lineGross = round($unitPrice * $qty, 2);

                $discType = ($item['discount_type'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed';
                $discVal = Validator::money($item['discount_value'] ?? 0);
                $discAmt = $discType === 'percent'
                    ? round($lineGross * min($discVal, 100) / 100, 2)
                    : min($lineGross, $discVal);

                $taxableAmount = max(0.0, $lineGross - $discAmt);
                $taxRate = ($gstEnabled && (int) $product['is_taxable'] === 1) ? (float) $product['tax_rate'] : 0.0;
                $taxAmt = round($taxableAmount * $taxRate / 100, 2);
                $lineTotal = round($taxableAmount + $taxAmt, 2);

                $subtotal += $lineGross;
                $itemDiscountTotal += $discAmt;
                $totalTax += $taxAmt;
                $totalCogs += round($costPrice * $qty, 2);

                $preparedItems[] = [
                    'product_id' => $productId,
                    'product_name' => $product['name'],
                    'sku' => $product['sku'],
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'cost_price' => $costPrice,
                    'discount_type' => $discType,
                    'discount_value' => $discVal,
                    'discount_amount' => $discAmt,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmt,
                    'line_total' => $lineTotal,
                ];
            }

            $afterItemDiscount = max(0.0, $subtotal - $itemDiscountTotal);
            $billDiscountAmount = $billDiscountType === 'percent'
                ? round($afterItemDiscount * min($billDiscountValue, 100) / 100, 2)
                : min($afterItemDiscount, $billDiscountValue);

            $grandTotal = round(max(0.0, $afterItemDiscount - $billDiscountAmount + $totalTax), 2);
            $cgst = $gstType === 'igst' ? 0.0 : round($totalTax / 2, 2);
            $sgst = $gstType === 'igst' ? 0.0 : round($totalTax - $cgst, 2);
            $igst = $gstType === 'igst' ? round($totalTax, 2) : 0.0;

            $totalPaidRaw = 0.0;
            foreach ($payments as $p) {
                $totalPaidRaw += Validator::money($p['amount'] ?? 0);
            }
            $totalPaidRaw = round($totalPaidRaw, 2);
            $paidApplied = min($grandTotal, $totalPaidRaw);
            $dueAmount = round(max(0.0, $grandTotal - $paidApplied), 2);
            $changeAmount = round(max(0.0, $totalPaidRaw - $grandTotal), 2);
            $paymentStatus = $dueAmount <= 0.009 ? 'paid' : ($paidApplied > 0 ? 'partial' : 'unpaid');

            $invoiceNumber = SettingsService::nextInvoiceNumber('sale');

            $pdo->prepare(
                'INSERT INTO sales
                    (invoice_number, customer_id, sale_date, status, subtotal, item_discount_total,
                     discount_type, discount_value, discount_amount, tax_amount, cgst_amount, sgst_amount, igst_amount,
                     grand_total, cost_of_goods_sold, paid_amount, due_amount, change_amount, payment_status, notes, created_by)
                 VALUES (?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $invoiceNumber,
                $customerId,
                'completed',
                round($subtotal, 2),
                round($itemDiscountTotal, 2),
                $billDiscountType,
                $billDiscountValue,
                $billDiscountAmount,
                round($totalTax, 2),
                $cgst,
                $sgst,
                $igst,
                $grandTotal,
                round($totalCogs, 2),
                $paidApplied,
                $dueAmount,
                $changeAmount,
                $paymentStatus,
                $notes,
                $userId,
            ]);

            $saleId = (int) $pdo->lastInsertId();

            $siStmt = $pdo->prepare(
                'INSERT INTO sale_items
                    (sale_id, product_id, product_name, sku, quantity, unit_price, cost_price,
                     discount_type, discount_value, discount_amount, tax_rate, tax_amount, line_total)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($preparedItems as $pi) {
                $siStmt->execute([
                    $saleId,
                    $pi['product_id'],
                    $pi['product_name'],
                    $pi['sku'],
                    $pi['quantity'],
                    $pi['unit_price'],
                    $pi['cost_price'],
                    $pi['discount_type'],
                    $pi['discount_value'],
                    $pi['discount_amount'],
                    $pi['tax_rate'],
                    $pi['tax_amount'],
                    $pi['line_total'],
                ]);

                InventoryService::adjust(
                    $pdo,
                    $pi['product_id'],
                    -$pi['quantity'],
                    'sale',
                    $pi['cost_price'],
                    'sale',
                    $saleId,
                    "Sale {$invoiceNumber}",
                    $userId
                );
            }

            // Record payments
            $remainingToApply = $paidApplied;
            $payStmt = $pdo->prepare(
                'INSERT INTO payments
                    (receipt_number, payment_type, direction, party_type, party_id, reference_type, reference_id,
                     amount, payment_method, payment_date, transaction_ref, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)'
            );
            $allowedMethods = ['Cash', 'UPI', 'Card', 'Bank Transfer', 'Other'];
            foreach ($payments as $p) {
                $amt = Validator::money($p['amount'] ?? 0);
                if ($amt <= 0 || $remainingToApply <= 0) {
                    continue;
                }
                $applyAmt = min($amt, $remainingToApply);
                $remainingToApply = round($remainingToApply - $applyAmt, 2);
                $method = in_array($p['method'] ?? 'Cash', $allowedMethods, true) ? $p['method'] : 'Cash';
                $receiptNo = SettingsService::nextInvoiceNumber('payment');

                $payStmt->execute([
                    $receiptNo,
                    'sale',
                    'in',
                    'customer',
                    $customerId,
                    'sale',
                    $saleId,
                    $applyAmt,
                    $method,
                    $p['transaction_ref'] ?? null,
                    "Payment for {$invoiceNumber}",
                    $userId,
                ]);
            }

            AuditLogger::log('sale_created', 'sales', $saleId, "Created sale {$invoiceNumber} total {$grandTotal}", $userId);

            return self::getById($saleId);
        });
    }

    public static function getById(int $saleId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.*, c.name AS customer_name, c.phone AS customer_phone, c.address AS customer_address, c.gstin AS customer_gstin,
                    u.name AS cashier_name
             FROM sales s
             INNER JOIN customers c ON c.id = s.customer_id
             LEFT JOIN users u ON u.id = s.created_by
             WHERE s.id = ? LIMIT 1'
        );
        $stmt->execute([$saleId]);
        $sale = $stmt->fetch();
        if (!$sale) {
            throw new RuntimeException('Sale invoice not found.', 404);
        }

        $items = $pdo->prepare('SELECT * FROM sale_items WHERE sale_id = ?');
        $items->execute([$saleId]);
        $sale['items'] = $items->fetchAll();

        $payments = $pdo->prepare("SELECT * FROM payments WHERE reference_type = 'sale' AND reference_id = ? ORDER BY id ASC");
        $payments->execute([$saleId]);
        $sale['payments'] = $payments->fetchAll();

        return $sale;
    }

    public static function returnSale(int $saleId, array $payload, int $userId): array
    {
        $returnItems = $payload['items'] ?? [];
        if (empty($returnItems)) {
            throw new RuntimeException('Please specify items to return.', 422);
        }
        $refundMethod = $payload['refund_method'] ?? 'Cash';
        $reason = trim((string) ($payload['reason'] ?? 'Customer return'));

        return Database::transaction(function (PDO $pdo) use ($saleId, $returnItems, $refundMethod, $reason, $userId) {
            $saleStmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? FOR UPDATE');
            $saleStmt->execute([$saleId]);
            $sale = $saleStmt->fetch();
            if (!$sale) {
                throw new RuntimeException('Sale not found.', 404);
            }
            if ($sale['status'] === 'cancelled') {
                throw new RuntimeException('Cannot return a cancelled sale.', 422);
            }

            $returnNo = 'RET-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
            $totalReturnAmt = 0.0;
            $prepared = [];

            $siStmt = $pdo->prepare('SELECT * FROM sale_items WHERE id = ? AND sale_id = ? FOR UPDATE');
            foreach ($returnItems as $ri) {
                $saleItemId = (int) ($ri['sale_item_id'] ?? 0);
                $qty = round(Validator::numeric($ri['quantity'] ?? 0), 3);
                if ($qty <= 0) {
                    continue;
                }
                $siStmt->execute([$saleItemId, $saleId]);
                $si = $siStmt->fetch();
                if (!$si) {
                    throw new RuntimeException("Sale item #{$saleItemId} not found.", 404);
                }
                $available = round((float) $si['quantity'] - (float) $si['returned_quantity'], 3);
                if ($qty > $available) {
                    throw new RuntimeException("Return quantity exceeds sold quantity for {$si['product_name']}.", 422);
                }
                $unitRatio = $qty / (float) $si['quantity'];
                $lineTotal = round((float) $si['line_total'] * $unitRatio, 2);
                $taxAmt = round((float) $si['tax_amount'] * $unitRatio, 2);
                $totalReturnAmt += $lineTotal;
                $prepared[] = [
                    'sale_item' => $si,
                    'quantity' => $qty,
                    'tax_amount' => $taxAmt,
                    'line_total' => $lineTotal,
                ];
            }

            if (empty($prepared)) {
                throw new RuntimeException('No valid return quantities provided.', 422);
            }

            $refundAmount = min($totalReturnAmt, Validator::money($payload['refund_amount'] ?? $totalReturnAmt));

            $pdo->prepare(
                'INSERT INTO sale_returns (return_number, sale_id, customer_id, return_date, total_amount, refund_amount, refund_method, reason, created_by)
                 VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?)'
            )->execute([
                $returnNo,
                $saleId,
                (int) $sale['customer_id'],
                round($totalReturnAmt, 2),
                $refundAmount,
                $refundMethod,
                $reason,
                $userId,
            ]);
            $returnId = (int) $pdo->lastInsertId();

            $sriStmt = $pdo->prepare(
                'INSERT INTO sale_return_items (sale_return_id, sale_item_id, product_id, quantity, unit_price, cost_price, tax_amount, line_total)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($prepared as $p) {
                $si = $p['sale_item'];
                $sriStmt->execute([
                    $returnId,
                    (int) $si['id'],
                    (int) $si['product_id'],
                    $p['quantity'],
                    (float) $si['unit_price'],
                    (float) $si['cost_price'],
                    $p['tax_amount'],
                    $p['line_total'],
                ]);
                $pdo->prepare('UPDATE sale_items SET returned_quantity = returned_quantity + ? WHERE id = ?')
                    ->execute([$p['quantity'], (int) $si['id']]);

                InventoryService::adjust(
                    $pdo,
                    (int) $si['product_id'],
                    $p['quantity'],
                    'sale_return',
                    (float) $si['cost_price'],
                    'sale_return',
                    $returnId,
                    "Sale Return {$returnNo}",
                    $userId
                );
            }

            if ($refundAmount > 0 && $refundMethod !== 'Credit') {
                $receiptNo = SettingsService::nextInvoiceNumber('payment');
                $pdo->prepare(
                    'INSERT INTO payments
                        (receipt_number, payment_type, direction, party_type, party_id, reference_type, reference_id,
                         amount, payment_method, payment_date, notes, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)'
                )->execute([
                    $receiptNo,
                    'sale_refund',
                    'out',
                    'customer',
                    (int) $sale['customer_id'],
                    'sale_return',
                    $returnId,
                    $refundAmount,
                    $refundMethod,
                    "Refund for {$returnNo}",
                    $userId,
                ]);
            }

            // Update sale status
            $check = $pdo->prepare('SELECT SUM(quantity) AS q, SUM(returned_quantity) AS rq FROM sale_items WHERE sale_id = ?');
            $check->execute([$saleId]);
            $totals = $check->fetch();
            $newStatus = ((float) $totals['rq'] >= (float) $totals['q']) ? 'returned' : 'partially_returned';
            $pdo->prepare('UPDATE sales SET status = ? WHERE id = ?')->execute([$newStatus, $saleId]);

            AuditLogger::log('sale_returned', 'sale_returns', $returnId, "Return {$returnNo} for sale #{$saleId}", $userId);

            return [
                'id' => $returnId,
                'return_number' => $returnNo,
                'total_amount' => round($totalReturnAmt, 2),
                'refund_amount' => $refundAmount,
                'sale_status' => $newStatus,
            ];
        });
    }
}
