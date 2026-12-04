<?php

namespace App\Core;

use App\Config\Database;

/** Records clinical access metadata without copying clinical content into logs. */
final class AuditLogger
{
    public static function record(int $userId, string $role, string $action, string $resource, string $outcome = 'attempt'): void
    {
        $statement = Database::connection()->prepare(
            'INSERT INTO audit_logs (usuario_id, rol, accion, recurso, resultado, request_id, ip_address)
             VALUES (:user_id, :role, :action, :resource, :outcome, :request_id, INET6_ATON(:ip))'
        );
        $statement->execute([
            'user_id' => $userId,
            'role' => substr($role, 0, 24),
            'action' => substr(preg_replace('/[^a-z0-9_.-]/i', '_', $action) ?: 'unknown', 0, 80),
            'resource' => substr(preg_replace('/[^a-z0-9_.-]/i', '_', $resource) ?: 'unknown', 0, 80),
            'outcome' => in_array($outcome, ['attempt', 'success', 'denied', 'error'], true) ? $outcome : 'attempt',
            'request_id' => (string) ($_SERVER['CLINIBOX_REQUEST_ID'] ?? bin2hex(random_bytes(16))),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
        ]);
    }
}
