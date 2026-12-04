<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso | CliniBox</title>
    <link rel="stylesheet" href="/CLINIBOX/public/assets/css/login_medico.css?v=20261126.1">
    <link rel="stylesheet" href="/CLINIBOX/public/assets/css/clinibox.css?v=5">
    <script src="/CLINIBOX/public/assets/js/page-size.js?v=1" defer></script>
</head>
<body class="auth-page">
<main class="auth-shell">
    <section class="form-panel login-panel" aria-label="Iniciar sesión">
        <a class="brand" href="/CLINIBOX/index.html" aria-label="CliniBox, inicio">
            <span class="brand-icon">♡</span>
            <span><strong>CliniBox</strong><small>Tu salud, nuestra prioridad</small></span>
        </a>
        <form class="auth-form login-form" method="post" action="/CLINIBOX/public/login">
            <h1>INICIAR SESIÓN</h1>
            <p class="form-intro">Ingresa con tu correo y contraseña</p>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
            <?php if (!empty($error)): ?>
                <p class="register-notice visible" role="alert"><?= e($error) ?></p>
            <?php endif; ?>
            <?php if (!empty($success)): ?>
                <p class="register-notice visible" role="status"><?= e($success) ?></p>
            <?php endif; ?>
            <label for="loginEmail">Correo electrónico</label>
            <input id="loginEmail" name="email" type="email" autocomplete="username" placeholder="tucorreo@clinica.com" required>
            <label for="loginPassword">Contraseña</label>
            <div class="password-field">
                <input id="loginPassword" name="password" type="password" autocomplete="current-password" required>
                <button type="button" class="toggle-password" aria-label="Mostrar contraseña">◉</button>
            </div>
            <button class="submit-button" type="submit">Iniciar sesión</button>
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
document.querySelector('.toggle-password').addEventListener('click', function () {
    const input = document.getElementById('loginPassword');
    input.type = input.type === 'password' ? 'text' : 'password';
});
</script>
</body>
</html>
