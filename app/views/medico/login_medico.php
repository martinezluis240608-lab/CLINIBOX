<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso | CliniBox</title>
    <link rel="stylesheet" href="/CLINIBOX/public/assets/css/login_medico.css?v=20261126.1">
    <link rel="stylesheet" href="/CLINIBOX/public/assets/css/clinibox.css?v=7">
    <script src="/CLINIBOX/public/assets/js/page-size.js?v=3" defer></script>
</head>
<body class="auth-page">
<main class="auth-shell">
    <section class="form-panel login-panel" aria-label="Iniciar sesión">
        <a class="brand" href="/CLINIBOX/index.html" aria-label="CliniBox, inicio">
            <span class="brand-icon">♡</span>
            <span><strong>CliniBox</strong><small>Tu salud, nuestra prioridad</small></span>
        </a>
        <form class="auth-form login-form" method="post" action="/CLINIBOX/public/login">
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
            <?php endif; ?>
        </form>
    </section>
    <aside class="blue-pane">
        <a class="pane-brand" href="/CLINIBOX/index.html">
            <span class="brand-icon">♡</span>
            <span><strong>CliniBox</strong><small>Tu salud, nuestra prioridad</small></span>
        </a>
        <div class="pane-copy pane-login-copy">
            <h2>Acceso al sistema</h2>
            <p>Las cuentas de pacientes se crean desde el panel del administrador.</p>
        </div>
    </aside>
</main>
<script>
const passwordToggle = document.querySelector('.toggle-password');
if (passwordToggle) passwordToggle.addEventListener('click', function () {
    const input = document.getElementById('loginPassword');
    input.type = input.type === 'password' ? 'text' : 'password';
});
</script>
</body>
</html>
