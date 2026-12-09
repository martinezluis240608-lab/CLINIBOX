<?php

namespace App\Controllers;

use App\Core\Controller;

/** Interfaz operativa independiente para el punto de venta de la tienda física. */
class PhysicalStoreController extends Controller
{
    public function index(): void
    {
        $this->requireRole(['farmacia']);
        $staff = \auth_user() ?? [];
        $name = trim((string) ($staff['name'] ?? '')) ?: 'Personal de tienda';
        $this->view('tienda_fisica/index', [
            'baseUrl' => \url(),
            'staffName' => $name,
            'staffInitial' => mb_substr($name, 0, 1, 'UTF-8'),
            'csrfToken' => $this->csrfToken(),
        ]);
    }
}
