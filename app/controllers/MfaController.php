<?php

namespace App\Controllers;

use App\Core\Controller;

final class MfaController extends Controller
{
    public function recoveryCodes(): void
    {
        $this->requireRole(['admin', 'medico', 'farmacia']);
        $codes = $_SESSION['mfa_recovery_codes_display'] ?? null;
        if (!is_array($codes) || $codes === []) {
            $this->redirect($this->destinationFor((string) \auth_role()));
        }
        $this->view('mfa/recovery_codes', ['codes' => $codes, 'csrfToken' => $this->csrfToken()]);
    }

    public function acknowledgeRecoveryCodes(): void
    {
        $this->requireRole(['admin', 'medico', 'farmacia']);
        $this->verifyCsrfToken();
        unset($_SESSION['mfa_recovery_codes_display']);
        $this->redirect($this->destinationFor((string) \auth_role()));
    }

    private function destinationFor(string $role): string
    {
        return match ($role) {
            'paciente' => '/paciente/inicio',
            'medico' => '/medico/pacientes',
            'farmacia' => '/farmacia',
            'admin' => '/admin',
            default => '/login',
        };
    }
}
