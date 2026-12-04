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
            $this->json(['status' => 'ok']);
        } catch (Throwable $error) {
            error_log('CliniBox health check: ' . $error->getMessage());
            $this->json(['status' => 'unavailable'], 503);
        }
    }
}
