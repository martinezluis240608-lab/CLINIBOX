<?php

namespace App\Core;

use App\Config\Database;

/** Enforces session lifetime and current account status on every application request. */
final class SessionGuard
{
    private const IDLE_TIMEOUT = 1800;
    private const ABSOLUTE_TIMEOUT = 28800;

    public static function enforce(): void
    {
        $user = $_SESSION['user'] ?? null;
        if (!is_array($user)) {
            return;
        }

        $now = time();
        $userId = filter_var($user['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $authenticatedAt = filter_var($_SESSION['auth_time'] ?? null, FILTER_VALIDATE_INT);
        $lastActivity = filter_var($_SESSION['last_activity'] ?? null, FILTER_VALIDATE_INT);

        if ($userId === false || $authenticatedAt === false || $lastActivity === false ||
            $now - $lastActivity > self::IDLE_TIMEOUT || $now - $authenticatedAt > self::ABSOLUTE_TIMEOUT) {
            self::invalidate();
            return;
        }

        $statement = Database::connection()->prepare('SELECT rol, estado FROM usuarios WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $userId]);
        $current = $statement->fetch();
        $role = strtolower(trim((string) ($current['rol'] ?? '')));
        $role = ['doctor' => 'medico', 'patient' => 'paciente', 'administrador' => 'admin'][$role] ?? $role;

        if (!$current || strtolower((string) $current['estado']) !== 'activo' || $role !== ($user['role'] ?? null)) {
            self::invalidate();
            return;
        }

        $_SESSION['last_activity'] = $now;
    }

    private static function invalidate(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}
