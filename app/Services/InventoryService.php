<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use PDO;
use RuntimeException;

class InventoryService
{
    public static function getStock(int $productId, string $locationCode = 'MAIN'): float
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT quantity FROM stock WHERE product_id = ? AND location_code = ?'
        );
        $stmt->execute([$productId, $locationCode]);
        $val = $stmt->fetchColumn();
        return $val === false ? 0.0 : (float) $val;
    }

    /**
     * Adjust stock and ALWAYS create a stock_movements record.
     * Positive delta = stock in, negative delta = stock out.
     */
    public static function adjust(
        PDO $pdo,
        int $productId,
        float $delta,
        string $movementType,
        float $unitCost = 0.0,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null,
        ?int $userId = null,
        string $locationCode = 'MAIN'
    ): array {
        $stmt = $pdo->prepare(
            'SELECT id, quantity FROM stock WHERE product_id = ? AND location_code = ? FOR UPDATE'
        );
        $stmt->execute([$productId, $locationCode]);
        $row = $stmt->fetch();

        $beforeQty = $row ? (float) $row['quantity'] : 0.0;
        $afterQty = round($beforeQty + $delta, 3);

        $allowNegative = (string) SettingsService::get('allow_negative_stock', '0') === '1';
        if ($afterQty < 0 && !$allowNegative) {
            $pName = $pdo->prepare('SELECT name FROM products WHERE id = ?');
            $pName->execute([$productId]);
            $name = $pName->fetchColumn() ?: "Product #$productId";
            throw new RuntimeException("Insufficient stock for {$name}. Available: {$beforeQty}.", 422);
        }

        if ($row) {
            $pdo->prepare('UPDATE stock SET quantity = ? WHERE id = ?')->execute([$afterQty, $row['id']]);
        } else {
            $pdo->prepare('INSERT INTO stock (product_id, location_code, quantity) VALUES (?, ?, ?)')->execute([
                $productId,
                $locationCode,
                $afterQty,
            ]);
        }

        $pdo->prepare(
            'INSERT INTO stock_movements
                (product_id, location_code, movement_type, quantity, before_quantity, after_quantity, unit_cost, reference_type, reference_id, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $productId,
            $locationCode,
            $movementType,
            abs($delta),
            $beforeQty,
            $afterQty,
            round($unitCost, 2),
            $referenceType,
            $referenceId,
            $notes,
            $userId,
        ]);

        return [
            'product_id' => $productId,
            'before_quantity' => $beforeQty,
            'after_quantity' => $afterQty,
            'delta' => $delta,
        ];
    }
}
