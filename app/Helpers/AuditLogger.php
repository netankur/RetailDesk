<?php

declare(strict_types=1);

namespace App\Helpers;

class AuditLogger
{
    public static function log(string $action, ?string $entityType = null, ?int $entityId = null, ?string $description = null, ?int $userId = null): void
    {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, description, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $userId,
                $action,
                $entityType,
                $entityId,
                $description,
                Request::ip(),
                Request::userAgent(),
            ]);
        } catch (\Throwable $e) {
            error_log('Audit log failed: ' . $e->getMessage());
        }
    }
}
