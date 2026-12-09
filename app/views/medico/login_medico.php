<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? 'Acceso') ?> | CliniBox</title>
    <link rel="stylesheet" href="/CLINIBOX/public/assets/css/login_medico.css?v=20261126.1">
    <link rel="stylesheet" href="/CLINIBOX/public/assets/css/clinibox.css?v=7">
    <script src="/CLINIBOX/public/assets/js/page-size.js?v=3" defer></script>
</head>
<body class="auth-page" data-mfa-mode="<?= e($mfaMode ?? '') ?>">
<main class="auth-shell<?= !empty($registerOpen) ? ' show-register' : '' ?><?= !empty($mfaMode) ? ' mfa-pending' : '' ?>">
    <section class="form-panel login-panel" aria-label="Iniciar sesión">
        <a class="brand" href="/CLINIBOX/index.html" aria-label="CliniBox, inicio">
            <span class="brand-icon">♡</span>
            <span><strong>CliniBox</strong><small>Tu salud, nuestra prioridad</small></span>
        </a>
        <form class="auth-form login-form" method="post" action="<?= e(\url('/login')) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
            <?php if (!empty($error)): ?>
                <p class="register-notice visible" role="alert"><?= e($error) ?></p>
            <?php endif; ?>
            <?php if (!empty($success)): ?>
                <p class="register-notice visible" role="status"><?= e($success) ?></p>
            <?php endif; ?>
            <?php if (!empty($mfaMode)): ?>
                <h1><?= $mfaMode === 'enroll' ? 'CONFIGURA MFA' : 'VERIFICACIÓN MFA' ?></h1>
                <?php if ($mfaMode === 'enroll'): ?>
                    <p class="form-intro">Agrega esta cuenta a tu app autenticadora con la clave manual y escribe el código que aparece.</p>
                    <label for="mfaSecret">Clave de configuración</label>
                    <input id="mfaSecret" value="<?= e($mfaSecret ?? '') ?>" readonly autocomplete="off">
                    <details><summary>URI para configurar manualmente</summary><p style="overflow-wrap:anywhere"><?= e($mfaUri ?? '') ?></p></details>
                <?php else: ?>
                    <p class="form-intro">Escribe el código temporal de tu app autenticadora. Cuenta: <?= e($mfaEmail ?? '') ?></p>
                <?php endif; ?>
                <label for="mfaCode">Código de 6 dígitos o código de recuperación de 16 caracteres</label>
                <input id="mfaCode" name="mfa_code" type="text" inputmode="text" autocomplete="one-time-code" pattern="[0-9A-Za-z -]{6,20}" maxlength="20" required autofocus>
                <button class="submit-button" type="submit"><?= $mfaMode === 'enroll' ? 'Activar y continuar' : 'Verificar e iniciar sesión' ?></button>
            <?php else: ?>
                <h1>INICIAR SESIÓN</h1>
                <p class="form-intro">Ingresa con tu correo y contraseña</p>
                <label for="loginEmail">Correo electrónico</label>
                <input id="loginEmail" name="email" type="email" autocomplete="username" placeholder="tucorreo@clinica.com" required>
                <label for="loginPassword">Contraseña</label>
                <div class="password-field">
                    <input id="loginPassword" name="password" type="password" autocomplete="current-password" required>
                    <button type="button" class="toggle-password" aria-label="Mostrar contraseña">◉</button>
                </div>
                <button class="submit-button" type="submit">Iniciar sesión</button>
                <p class="mobile-switch">¿No tienes cuenta? <button type="button" data-show-register>Registrarte</button></p>
            <?php endif; ?>
        </form>
    </section>
    <section class="form-panel register-panel" aria-label="Registro de paciente">
        <a class="brand" href="<?= e(\url('/')) ?>" aria-label="CliniBox, inicio"><span class="brand-icon">♡</span><span><strong>CliniBox</strong><small>Tu salud, nuestra prioridad</small></span></a>
        <form class="auth-form register-form" method="post" action="<?= e(\url('/registro')) ?>" autocomplete="off">
            <h1>REGISTRO</h1>
            <p class="form-intro">Crea una cuenta de paciente. Tu perfil se guardará en la base de datos.</p>
            <?php if (!empty($error) && !empty($registerOpen)): ?><p class="register-notice visible" role="alert"><?= e($error) ?></p><?php endif; ?>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
            <label for="registerName">Nombre completo</label>
            <input id="registerName" name="nombre" type="text" maxlength="120" autocomplete="name" required>
            <label for="registerEmail">Correo electrónico</label>
            <input id="registerEmail" name="email" type="email" maxlength="160" autocomplete="email" required>
            <label for="registerPassword">Contraseña</label>
            <input id="registerPassword" name="password" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
            <label for="registerPasswordConfirm">Confirmar contraseña</label>
            <input id="registerPasswordConfirm" name="confirmar_password" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
            <button class="submit-button" type="submit">Crear cuenta</button>
            <p class="mobile-switch">¿Ya tienes cuenta? <button type="button" data-show-login>Iniciar sesión</button></p>
        </form>
    </section>
    <aside class="blue-pane">
        <a class="pane-brand" href="/CLINIBOX/index.html">
            <span class="brand-icon">♡</span>
            <span><strong>CliniBox</strong><small>Tu salud, nuestra prioridad</small></span>
        </a>
        <div class="pane-copy pane-login-copy"><h2>Acceso al sistema</h2><p>Ingresa con el correo y contraseña de tu cuenta.</p><button class="outline-button" type="button" data-show-register>Crear cuenta</button></div>
        <div class="pane-copy pane-register-copy"><h2>¡Bienvenido de nuevo!</h2><p>¿Ya tienes una cuenta?</p><button class="outline-button" type="button" data-show-login>Iniciar sesión</button></div>
    </aside>
</main>
<script>
const passwordToggle = document.querySelector('.toggle-password');
if (passwordToggle) passwordToggle.addEventListener('click', function () {
    const input = document.getElementById('loginPassword');
    input.type = input.type === 'password' ? 'text' : 'password';
});
document.querySelectorAll('[data-show-register]').forEach(button => button.addEventListener('click', () => document.querySelector('.auth-shell').classList.add('show-register')));
document.querySelectorAll('[data-show-login]').forEach(button => button.addEventListener('click', () => document.querySelector('.auth-shell').classList.remove('show-register')));
</script>
</body>
</html>
