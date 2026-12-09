<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\AuditLogger;
use App\Core\MfaService;
use App\Models\RateLimiter;
use App\Models\User;
use PDOException;

class AuthController extends Controller
{
    public function login(): void
    {
        if (\auth_user()) {
            $this->redirect($this->destinationFor((string) \auth_role()));
        }

        if (isset($_SESSION['mfa_pending']) && is_array($_SESSION['mfa_pending'])) {
            $this->renderPendingMfa();
            return;
        }

        $this->view('medico/login_medico', [
            'title' => 'Iniciar sesión',
            'csrfToken' => $this->csrfToken(),
            'error' => \flash('error') ?? '',
            'success' => \flash('success') ?? '',
            'loginUrl' => \url('/login'),
            'registerUrl' => \url('/registro'),
            'registerOpen' => false,
            'mfaMode' => '',
            'mfaEmail' => '',
            'mfaSecret' => '',
            'mfaUri' => '',
        ]);
    }

    public function registerForm(): void
    {
        if (\auth_user()) {
            $this->redirect($this->destinationFor((string) \auth_role()));
        }

        $this->view('medico/login_medico', [
            'title' => 'Registro de paciente',
            'csrfToken' => $this->csrfToken(),
            'error' => \flash('error') ?? '',
            'success' => \flash('success') ?? '',
            'loginUrl' => \url('/login'),
            'registerUrl' => \url('/registro'),
            'registerOpen' => true,
            'mfaMode' => '',
            'mfaEmail' => '',
            'mfaSecret' => '',
            'mfaUri' => '',
        ]);
    }

    public function register(): void
    {
        if (!$this->authCsrfIsValid()) {
            \set_flash('error', 'El formulario expiró. Recarga la página e inténtalo de nuevo.');
            $this->redirect('/registro');
        }

        $name = trim(strip_tags(is_string($_POST['nombre'] ?? null) ? $_POST['nombre'] : ''));
        $email = strtolower(trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''));
        $password = $_POST['password'] ?? '';
        $confirmation = $_POST['confirmar_password'] ?? '';

        if ($name === '' || mb_strlen($name, 'UTF-8') > 120 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160 ||
            !is_string($password) || strlen($password) < 12 || strlen($password) > 200 ||
            !is_string($confirmation) || !hash_equals($password, $confirmation)) {
            \set_flash('error', 'Completa los datos y usa una contraseña de 12 caracteres o más que coincida con su confirmación.');
            $this->redirect('/registro');
        }

        try {
            $limit = (new RateLimiter())->consume('patient-register-ip', RateLimiter::clientAddress(), 10, 3600);
            if (!$limit['allowed']) {
                header('Retry-After: ' . $limit['retry_after']);
                \set_flash('error', 'Se alcanzó el límite de registros desde esta conexión. Intenta más tarde.');
                $this->redirect('/registro');
            }
            $userId = (new User())->createPatientAccount($name, $email, $password);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                \set_flash('error', 'Ese correo ya tiene una cuenta registrada.');
                $this->redirect('/registro');
            }
            error_log('CliniBox patient registration DB: ' . $exception->getMessage());
            \set_flash('error', 'No se pudo guardar el registro. Revisa la conexión a la base de datos e inténtalo de nuevo.');
            $this->redirect('/registro');
        }

        $this->startSession([
            'id' => $userId,
            'name' => $name,
            'email' => $email,
            'role' => 'paciente',
        ]);
    }

    public function attempt(): void
    {
        if (!$this->authCsrfIsValid()) {
            $this->showLoginError('La solicitud expiró. Recarga la página e inténtalo de nuevo.', 419);
            return;
        }

        if (isset($_SESSION['mfa_pending']) && is_array($_SESSION['mfa_pending'])) {
            $this->completeMfa();
            return;
        }

        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';
        if (!is_string($email) || !is_string($password)) {
            $this->fail('Correo o contraseña incorrectos.');
        }
        $email = strtolower(trim($email));

        if ($email === '' || $password === '') {
            $this->fail('Escribe tu correo y contraseña.');
        }

        try {
            $limiter = new RateLimiter();
            $ipLimit = $limiter->consume('login-ip', RateLimiter::clientAddress(), 60, 900);
            if (!$ipLimit['allowed']) {
                header('Retry-After: ' . $ipLimit['retry_after']);
                $this->showLoginError('Demasiados intentos. Espera unos minutos antes de volver a intentarlo.', 429);
                return;
            }

            $user = (new User())->findByEmail($email);
        } catch (PDOException $exception) {
            error_log('CliniBox login DB: ' . $exception->getMessage());
            $this->fail('No se pudo conectar con la base de datos. Intenta de nuevo más tarde.');
        }

        if (!$user || !$this->passwordMatches($password, (string) ($user['password'] ?? ''))) {
            $this->fail('Correo o contraseña incorrectos.');
        }

        if (isset($user['estado']) && strtolower((string) $user['estado']) !== 'activo') {
            $this->fail('Esta cuenta está inactiva. Contacta al administrador.');
        }

        $role = $this->normaliseRole((string) ($user['rol'] ?? $user['role'] ?? ''));
        if ($role === null) {
            $this->fail('La cuenta no tiene un rol válido. Contacta al administrador.');
        }

        $account = [
            'id' => $user['id'] ?? null,
            'name' => $user['nombre'] ?? $user['name'] ?? $email,
            'email' => $email,
            'role' => $role,
        ];

        if (MfaService::requiredFor($role)) {
            try {
                MfaService::assertConfigured();
                session_regenerate_id(true);
                $_SESSION = [];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $_SESSION['mfa_pending'] = [
                    'user' => $account,
                    'created_at' => time(),
                    'mode' => MfaService::isEnrolled((int) $account['id']) ? 'verify' : 'enroll',
                ];
                if ($_SESSION['mfa_pending']['mode'] === 'enroll') {
                    $_SESSION['mfa_pending']['secret'] = MfaService::generateSecret();
                }
                $this->renderPendingMfa();
            } catch (\Throwable $error) {
                error_log('CliniBox MFA setup: ' . $error->getMessage());
                $this->showLoginError('No se pudo iniciar la verificación segura. Contacta al administrador.', 503);
            }
            return;
        }

        $this->startSession($account);
    }

    private function startSession(array $user, ?array $recoveryCodes = null): void
    {
        session_regenerate_id(true);
        $_SESSION = [];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['user'] = $user;
        $_SESSION['auth_time'] = time();
        $_SESSION['last_activity'] = time();
        if (MfaService::requiredFor((string) $user['role'])) {
            $_SESSION['mfa_verified_at'] = time();
        }
        if ($recoveryCodes !== null) {
            $_SESSION['mfa_recovery_codes_display'] = $recoveryCodes;
            $this->redirect('/mfa/recovery-codes');
        }
        $this->redirect($this->destinationFor($user['role']));
    }

    private function completeMfa(): void
    {
        $pending = $_SESSION['mfa_pending'];
        if (!isset($pending['created_at'], $pending['user']['id']) || time() - (int) $pending['created_at'] > 600) {
            unset($_SESSION['mfa_pending']);
            $this->showLoginError('La verificación expiró. Inicia sesión de nuevo.', 419);
            return;
        }

        try {
            $limiter = new RateLimiter();
            $idLimit = $limiter->consume('mfa-user', (string) $pending['user']['id'], 10, 900);
            $ipLimit = $limiter->consume('mfa-ip', RateLimiter::clientAddress(), 20, 900);
            if (!$idLimit['allowed'] || !$ipLimit['allowed']) {
                $retry = max($idLimit['allowed'] ? 0 : $idLimit['retry_after'], $ipLimit['allowed'] ? 0 : $ipLimit['retry_after']);
                header('Retry-After: ' . $retry);
                $this->renderPendingMfa('Demasiados intentos. Espera unos minutos y vuelve a intentarlo.', 429);
                return;
            }

            $user = $pending['user'];
            $userId = (int) $user['id'];
            $code = $_POST['mfa_code'] ?? '';
            if (!is_string($code)) {
                $code = '';
            }

            if (($pending['mode'] ?? '') === 'enroll') {
                $secret = (string) ($pending['secret'] ?? '');
                $counter = MfaService::matchingCounter($secret, $code);
                if ($counter === null) {
                    AuditLogger::record($userId, $user['role'], 'mfa.enroll', 'authentication', 'denied');
                    $this->renderPendingMfa('El código no es válido. Revisa la hora del teléfono e inténtalo de nuevo.');
                    return;
                }
                $codes = MfaService::storeEnrollment($userId, $secret, $counter);
                AuditLogger::record($userId, $user['role'], 'mfa.enroll', 'authentication', 'success');
                $this->startSession($user, $codes);
                return;
            }

            if (!MfaService::consumeTotp($userId, $code)) {
                $validRecovery = MfaService::consumeRecoveryCode($userId, $code);
                if (!$validRecovery) {
                    AuditLogger::record($userId, $user['role'], 'mfa.challenge', 'authentication', 'denied');
                    $this->renderPendingMfa('El código no es válido o ya fue utilizado.');
                    return;
                }
                AuditLogger::record($userId, $user['role'], 'mfa.recovery', 'authentication', 'success');
            } else {
                AuditLogger::record($userId, $user['role'], 'mfa.challenge', 'authentication', 'success');
            }
            $this->startSession($user);
        } catch (\Throwable $error) {
            error_log('CliniBox MFA verification: ' . $error->getMessage());
            $this->renderPendingMfa('No se pudo validar el código. Intenta de nuevo o contacta al administrador.', 503);
        }
    }

    private function renderPendingMfa(?string $error = null, int $status = 200): void
    {
        $pending = $_SESSION['mfa_pending'] ?? [];
        $mode = (string) ($pending['mode'] ?? 'verify');
        $secret = (string) ($pending['secret'] ?? '');
        http_response_code($status);
        $this->view('medico/login_medico', [
            'title' => 'Verificación segura',
            'csrfToken' => $this->csrfToken(),
            'error' => $error ?? '',
            'success' => '',
            'mfaMode' => $mode,
            'mfaEmail' => $pending['user']['email'] ?? '',
            'mfaSecret' => $secret,
            'mfaUri' => $secret !== '' ? MfaService::provisioningUri((string) ($pending['user']['email'] ?? ''), $secret) : '',
            'loginUrl' => \url('/login'),
            'registerUrl' => \url('/registro'),
            'registerOpen' => false,
        ]);
    }

    public function logout(): void
    {
        if (!$this->authCsrfIsValid()) {
            http_response_code(419);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'La sesión expiró. Recarga la página e inténtalo de nuevo.';
            return;
        }

        $_SESSION = [];
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'],
        ]);
        session_destroy();

        $this->redirect('/login');
    }

    private function passwordMatches(string $password, string $storedPassword): bool
    {
        return password_verify($password, $storedPassword);
    }

    private function normaliseRole(string $role): ?string
    {
        $role = strtolower(trim($role));
        $aliases = ['doctor' => 'medico', 'patient' => 'paciente', 'administrador' => 'admin'];
        $role = $aliases[$role] ?? $role;
        return in_array($role, ['paciente', 'medico', 'farmacia', 'admin', 'admin_tienda'], true) ? $role : null;
    }

    private function destinationFor(string $role): string
    {
        return match ($role) {
            'paciente' => '/paciente/inicio',
            'medico' => '/medico/pacientes',
            'farmacia' => '/tienda-fisica',
            'admin' => '/admin/administradores',
            'admin_tienda' => '/admin',
            default => '/login',
        };
    }

    private function fail(string $message): void
    {
        \set_flash('error', $message);
        $this->redirect('/login?error=1');
    }

    private function authCsrfIsValid(): bool
    {
        $token = $_POST['csrf_token'] ?? '';
        return is_string($token) && hash_equals($this->csrfToken(), $token);
    }

    private function showLoginError(string $message, int $status): void
    {
        http_response_code($status);
        $this->view('medico/login_medico', [
            'title' => 'Iniciar sesión',
            'csrfToken' => $this->csrfToken(),
            'error' => $message,
            'success' => '',
            'loginUrl' => \url('/login'),
            'registerUrl' => \url('/registro'),
            'registerOpen' => false,
            'mfaMode' => '',
            'mfaEmail' => '',
            'mfaSecret' => '',
            'mfaUri' => '',
        ]);
    }
}
