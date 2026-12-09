<?php

namespace App\Controllers;

use App\Config\Database;
use App\Core\Controller;
use Throwable;

final class SystemController extends Controller
{
    public function health(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        try {
            Database::connection()->query('SELECT 1')->fetchColumn();
            http_response_code(200);
            echo json_encode(['status' => 'ok'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (Throwable $error) {
            error_log('CliniBox health check: ' . $error->getMessage());
            http_response_code(503);
            echo json_encode(['status' => 'unavailable'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
    }
}
