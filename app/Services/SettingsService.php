<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;

class SettingsService
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $rows = Database::getConnection()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[$row['setting_key']] = $row['setting_value'];
        }
        self::$cache = $out;
        return $out;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        return $all[$key] ?? $default;
    }

    public static function updateMany(array $pairs): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        foreach ($pairs as $k => $v) {
            $stmt->execute([(string) $k, (string) $v]);
        }
        self::$cache = null;
    }

    public static function nextInvoiceNumber(string $type = 'sale'): string
    {
        $pdo = Database::getConnection();
        if ($type === 'sale') {
            $prefix = (string) self::get('invoice_prefix', 'INV-');
            $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'invoice_next_number' FOR UPDATE");
            $stmt->execute();
            $num = (int) ($stmt->fetchColumn() ?: 1001);
            $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'invoice_next_number'")->execute([(string) ($num + 1)]);
            return $prefix . str_pad((string) $num, 5, '0', STR_PAD_LEFT);
        }
        if ($type === 'purchase') {
            $prefix = (string) self::get('purchase_prefix', 'PUR-');
            return $prefix . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
        }
        if ($type === 'payment') {
            $prefix = (string) self::get('payment_prefix', 'PAY-');
            return $prefix . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        }
        return 'REF-' . date('YmdHis') . '-' . rand(10, 99);
    }
}
