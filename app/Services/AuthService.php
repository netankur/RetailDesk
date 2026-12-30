<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use App\Helpers\AuditLogger;
use App\Helpers\Security;
use RuntimeException;

class AuthService
{
    private static ?array $currentUser = null;

    public static function attempt(string $email, string $password, string $deviceName = 'web', bool $createToken = false): array
    {
        $rateKey = 'login:' . strtolower(trim($email));
        if (!Security::checkRateLimit($rateKey, 10, 300)) {
            throw new RuntimeException('Too many login attempts. Please try again in a few minutes.', 429);
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.role_id, u.name, u.email, u.phone, u.password, u.avatar, u.is_active,
                    r.name AS role_name, r.slug AS role_slug
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.email = ? LIMIT 1'
        );
        $stmt->execute([trim($email)]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            AuditLogger::log('login_failed', 'users', $user['id'] ?? null, "Failed login for {$email}");
            throw new RuntimeException('Invalid email or password.', 401);
        }

        if ((int) $user['is_active'] !== 1) {
            throw new RuntimeException('Your account has been deactivated.', 403);
        }

        Security::clearRateLimit($rateKey);

        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
        unset($user['password']);
        $user['permissions'] = self::getUserPermissions((int) $user['id'], (int) $user['role_id'], (string) $user['role_slug']);

        $result = ['user' => $user];

        if ($createToken) {
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $ttl = (int) ($_ENV['API_TOKEN_TTL'] ?? 86400);
            $expiresAt = date('Y-m-d H:i:s', time() + $ttl);

            $pdo->prepare(
                'INSERT INTO api_tokens (user_id, token_hash, device_name, expires_at) VALUES (?, ?, ?, ?)'
            )->execute([$user['id'], $tokenHash, substr($deviceName, 0, 120), $expiresAt]);

            $result['token'] = $rawToken;
            $result['expires_at'] = $expiresAt;
        } else {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
            }
        }

        self::$currentUser = $user;
        AuditLogger::log('login_success', 'users', (int) $user['id'], "User logged in ({$deviceName})", (int) $user['id']);

        return $result;
    }

    public static function userFromToken(string $rawToken): ?array
    {
        $tokenHash = hash('sha256', $rawToken);
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.role_id, u.name, u.email, u.phone, u.avatar, u.is_active,
                    r.name AS role_name, r.slug AS role_slug, t.id AS token_id
             FROM api_tokens t
             INNER JOIN users u ON u.id = t.user_id
             INNER JOIN roles r ON r.id = u.role_id
             WHERE t.token_hash = ? AND t.expires_at > NOW() AND u.is_active = 1
             LIMIT 1'
        );
        $stmt->execute([$tokenHash]);
        $user = $stmt->fetch();
        if (!$user) {
            return null;
        }

        $pdo->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?')->execute([$user['token_id']]);
        unset($user['token_id']);
        $user['permissions'] = self::getUserPermissions((int) $user['id'], (int) $user['role_id'], (string) $user['role_slug']);
        self::$currentUser = $user;
        return $user;
    }

    public static function userFromSession(): ?array
    {
        if (self::$currentUser !== null) {
            return self::$currentUser;
        }
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.role_id, u.name, u.email, u.phone, u.avatar, u.is_active,
                    r.name AS role_name, r.slug AS role_slug
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.is_active = 1 LIMIT 1'
        );
        $stmt->execute([(int) $_SESSION['user_id']]);
        $user = $stmt->fetch();
        if (!$user) {
            return null;
        }
        $user['permissions'] = self::getUserPermissions((int) $user['id'], (int) $user['role_id'], (string) $user['role_slug']);
        self::$currentUser = $user;
        return $user;
    }

    public static function currentUser(): ?array
    {
        return self::$currentUser ?? self::userFromSession();
    }

    public static function setCurrentUser(?array $user): void
    {
        self::$currentUser = $user;
    }

    public static function getUserPermissions(int $userId, int $roleId, string $roleSlug): array
    {
        $pdo = Database::getConnection();
        if ($roleSlug === 'super_admin') {
            return $pdo->query('SELECT slug FROM permissions')->fetchAll(\PDO::FETCH_COLUMN);
        }

        $stmt = $pdo->prepare(
            'SELECT p.slug FROM permissions p
             INNER JOIN role_permissions rp ON rp.permission_id = p.id
             WHERE rp.role_id = ?'
        );
        $stmt->execute([$roleId]);
        $perms = array_flip($stmt->fetchAll(\PDO::FETCH_COLUMN));

        $up = $pdo->prepare(
            'SELECT p.slug, up.granted FROM user_permissions up
             INNER JOIN permissions p ON p.id = up.permission_id
             WHERE up.user_id = ?'
        );
        $up->execute([$userId]);
        foreach ($up->fetchAll() as $row) {
            if ((int) $row['granted'] === 1) {
                $perms[$row['slug']] = true;
            } else {
                unset($perms[$row['slug']]);
            }
        }

        return array_keys($perms);
    }

    public static function hasPermission(string $slug, ?array $user = null): bool
    {
        $user = $user ?? self::currentUser();
        if (!$user) {
            return false;
        }
        if (($user['role_slug'] ?? '') === 'super_admin') {
            return true;
        }
        $perms = $user['permissions'] ?? [];
        if (in_array($slug, $perms, true)) {
            return true;
        }
        // Fallback: module.manage grants module.create, module.edit, module.delete
        if (preg_match('/^([a-z_]+)\.(create|edit|delete)$/', $slug, $m)) {
            return in_array($m[1] . '.manage', $perms, true);
        }
        return false;
    }

    public static function logout(?string $rawToken = null): void
    {
        $user = self::currentUser();
        if ($rawToken) {
            $tokenHash = hash('sha256', $rawToken);
            Database::getConnection()->prepare('DELETE FROM api_tokens WHERE token_hash = ?')->execute([$tokenHash]);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            session_destroy();
        }
        if ($user) {
            AuditLogger::log('logout', 'users', (int) $user['id'], 'User logged out', (int) $user['id']);
        }
        self::$currentUser = null;
    }

    public static function changePassword(int $userId, string $currentPassword, string $newPassword): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $hash = $stmt->fetchColumn();
        if (!$hash || !password_verify($currentPassword, (string) $hash)) {
            throw new RuntimeException('Current password is incorrect.', 422);
        }
        if (strlen($newPassword) < 6) {
            throw new RuntimeException('New password must be at least 6 characters.', 422);
        }
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$newHash, $userId]);
        AuditLogger::log('password_changed', 'users', $userId, 'User changed password', $userId);
    }
}
