<?php

declare(strict_types=1);

namespace App\Helpers;

class Security
{
    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function csrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        if (empty($token) || empty($_SESSION['_csrf_token'])) {
            return false;
        }
        return hash_equals($_SESSION['_csrf_token'], $token);
    }

    public static function slugify(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        return trim($text, '-') ?: 'item-' . uniqid();
    }

    public static function sanitizeFilename(string $filename): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return bin2hex(random_bytes(12)) . ($ext ? '.' . $ext : '');
    }

    public static function checkRateLimit(string $key, int $maxAttempts = 10, int $decaySeconds = 300): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT attempts, reset_at FROM rate_limits WHERE rate_key = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();

        $now = date('Y-m-d H:i:s');
        if (!$row || $row['reset_at'] <= $now) {
            $resetAt = date('Y-m-d H:i:s', time() + $decaySeconds);
            $up = $pdo->prepare('INSERT INTO rate_limits (rate_key, attempts, reset_at) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE attempts = 1, reset_at = VALUES(reset_at)');
            $up->execute([$key, $resetAt]);
            return true;
        }

        if ((int) $row['attempts'] >= $maxAttempts) {
            return false;
        }

        $up = $pdo->prepare('UPDATE rate_limits SET attempts = attempts + 1 WHERE rate_key = ?');
        $up->execute([$key]);
        return true;
    }

    public static function clearRateLimit(string $key): void
    {
        $pdo = Database::getConnection();
        $pdo->prepare('DELETE FROM rate_limits WHERE rate_key = ?')->execute([$key]);
    }
}
