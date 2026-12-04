<?php

namespace App\Models;

use App\Config\Database;
use PDO;

/** Persistent fixed-window limits shared by all PHP workers using the same database. */
class RateLimiter
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /** @return array{allowed: bool, retry_after: int} */
    public function consume(string $scope, string $subject, int $limit, int $windowSeconds): array
    {
        $windowStart = intdiv(time(), $windowSeconds) * $windowSeconds;
        $bucketKey = hash('sha256', $scope . "\0" . $subject);
        $statement = $this->db->prepare(
            'INSERT INTO request_limits (bucket_key, window_start, request_count)
             VALUES (:bucket_key, :window_start, 1)
             ON DUPLICATE KEY UPDATE
               request_count = IF(window_start = VALUES(window_start), request_count + 1, 1),
               window_start = VALUES(window_start)'
        );
        $statement->execute(['bucket_key' => $bucketKey, 'window_start' => $windowStart]);

        $read = $this->db->prepare('SELECT request_count FROM request_limits WHERE bucket_key = :bucket_key');
        $read->execute(['bucket_key' => $bucketKey]);
        $count = (int) $read->fetchColumn();

        return [
            'allowed' => $count <= $limit,
            'retry_after' => max(1, $windowStart + $windowSeconds - time()),
        ];
    }

    public static function clientAddress(): string
    {
        $address = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        return filter_var($address, FILTER_VALIDATE_IP) ? $address : 'unknown';
    }
}
