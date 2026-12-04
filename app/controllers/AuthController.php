<?php

namespace App\Controllers;

use App\Core\Controller;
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

        $this->view('medico/login_medico', [
            'title' => 'Iniciar sesión',
            'csrfToken' => $this->csrfToken(),
            'error' => \flash('error'),
            'success' => \flash('success'),
        ]);
    }

    public function attempt(): void
    {
        if (!$this->authCsrfIsValid()) {
            $this->showLoginError('La solicitud expiró. Recarga la página e inténtalo de nuevo.', 419);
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

        $this->startSession([
            'id' => $user['id'] ?? null,
            'name' => $user['nombre'] ?? $user['name'] ?? $email,
            'email' => $email,
            'role' => $role,
        ]);
    }

    private function startSession(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['user'] = $user;
        $_SESSION['auth_time'] = time();
        $_SESSION['last_activity'] = time();
        $this->redirect($this->destinationFor($user['role']));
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
        return in_array($role, ['paciente', 'medico', 'farmacia', 'admin'], true) ? $role : null;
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
            'success' => null,
        ]);
    }
}
