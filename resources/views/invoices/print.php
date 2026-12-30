<?php
use App\Helpers\Security;

$currency = $settings['currency_symbol'] ?? '₹';
$isThermal = in_array($format, ['58mm', '80mm'], true);
$width = $format === '58mm' ? '58mm' : ($format === '80mm' ? '80mm' : '210mm');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice <?= Security::e($sale['invoice_number']) ?></title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 16px; background: #f3f4f6; color: #111; }
        .sheet { background: #fff; margin: 0 auto; width: <?= $width ?>; max-width: 100%; padding: <?= $isThermal ? '10px' : '28px' ?>; box-sizing: border-box; font-size: <?= $isThermal ? '11px' : '13px' ?>; }
        .center { text-align: center; }
        .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { padding: 5px 4px; border-bottom: 1px dashed #ccc; text-align: left; }
        .totals td { border-bottom: none; padding: 3px 4px; }
        .no-print { text-align: center; margin-bottom: 12px; }
        @media print {
            body { background: #fff; padding: 0; }
            .no-print { display: none; }
            .sheet { margin: 0; width: 100%; }
        }
    </style>
</head>
<body>
<div class="no-print">
    <button onclick="window.print()">Print Invoice</button>
    <a href="?format=58mm">58mm</a> |
    <a href="?format=80mm">80mm</a> |
    <a href="?format=a4">A4</a>
</div>
<div class="sheet">
    <div class="center">
        <?php if (!empty($settings['shop_logo'])): ?>
            <img src="<?= Security::e($settings['shop_logo']) ?>" alt="Logo" style="max-height:<?= $isThermal ? '42px' : '64px' ?>;max-width:140px;object-fit:contain;margin-bottom:4px;"><br>
        <?php endif; ?>
        <h3 style="margin:0"><?= Security::e($settings['shop_name'] ?? 'MSME Shop') ?></h3>
        <div><?= Security::e($settings['shop_address'] ?? '') ?></div>
        <div>Phone: <?= Security::e($settings['shop_phone'] ?? '') ?></div>
        <?php if (!empty($settings['shop_gstin'])): ?>
            <div>GSTIN: <?= Security::e($settings['shop_gstin']) ?></div>
        <?php endif; ?>
        <hr style="border:none;border-top:1px dashed #999;margin:8px 0">
        <strong>TAX INVOICE</strong>
    </div>
    <div style="margin:6px 0">
        <div><strong>Invoice:</strong> <?= Security::e($sale['invoice_number']) ?></div>
        <div><strong>Date:</strong> <?= Security::e($sale['sale_date']) ?></div>
        <div><strong>Customer:</strong> <?= Security::e($sale['customer_name']) ?></div>
        <div><strong>Cashier:</strong> <?= Security::e($sale['cashier_name'] ?? 'Admin') ?></div>
    </div>
    <table>
        <thead>
        <tr><th>Item</th><th class="right">Qty</th><th class="right">Rate</th><th class="right">Total</th></tr>
        </thead>
        <tbody>
        <?php foreach ($sale['items'] as $item): ?>
            <tr>
                <td><?= Security::e($item['product_name']) ?></td>
                <td class="right"><?= (float) $item['quantity'] ?></td>
                <td class="right"><?= $currency . number_format((float) $item['unit_price'], 2) ?></td>
                <td class="right"><?= $currency . number_format((float) $item['line_total'], 2) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <table class="totals">
        <tr><td>Subtotal</td><td class="right"><?= $currency . number_format((float) $sale['subtotal'], 2) ?></td></tr>
        <?php if ((float) $sale['discount_amount'] > 0): ?>
            <tr><td>Discount</td><td class="right">-<?= $currency . number_format((float) $sale['discount_amount'], 2) ?></td></tr>
        <?php endif; ?>
        <tr><td>GST / Tax</td><td class="right"><?= $currency . number_format((float) $sale['tax_amount'], 2) ?></td></tr>
        <tr style="font-size:1.15em;font-weight:bold"><td>Grand Total</td><td class="right"><?= $currency . number_format((float) $sale['grand_total'], 2) ?></td></tr>
        <tr><td>Paid</td><td class="right"><?= $currency . number_format((float) $sale['paid_amount'], 2) ?></td></tr>
        <tr><td>Due</td><td class="right"><?= $currency . number_format((float) $sale['due_amount'], 2) ?></td></tr>
        <?php if ((float) $sale['change_amount'] > 0): ?>
            <tr><td>Change</td><td class="right"><?= $currency . number_format((float) $sale['change_amount'], 2) ?></td></tr>
        <?php endif; ?>
    </table>
    <div class="center" style="margin-top:12px;border-top:1px dashed #999;padding-top:8px">
        <?= Security::e($settings['receipt_footer'] ?? 'Thank you for shopping with us!') ?>
    </div>
</div>
</body>
</html>
