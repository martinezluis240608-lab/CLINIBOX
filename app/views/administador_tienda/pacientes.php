<!doctype html>
<html lang="es">
<?php $pageTitle = 'Pacientes'; require __DIR__ . '/head.php'; ?>
<body class="admin-body" data-admin-page="patients">
<div class="admin-shell">
    <?php $section = 'patients'; require __DIR__ . '/sidebar.php'; ?>
    <main class="admin-main"><div class="admin-content">
        <?php $breadcrumb = 'Pacientes'; require __DIR__ . '/topbar.php'; ?>
        <header class="admin-page-heading">
            <div><p class="admin-eyebrow">Cuentas de pacientes</p><h1>Pacientes</h1><p class="admin-page-description">Crea las cuentas y perfiles de pacientes. Cada alta queda guardada junto con su relación en la base de datos.</p></div>
        </header>
        <?php if (!empty($success)): ?><div class="admin-alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
        <?php if (!empty($error)): ?><div class="admin-alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <section class="admin-panel admin-form-panel">
            <div class="admin-panel-heading"><div><span class="admin-section-kicker">NUEVA CUENTA</span><h2>Dar de alta un paciente</h2><p>Se creará el acceso y el perfil de paciente en una sola operación.</p></div></div>
            <form class="admin-form-grid" action="admin/pacientes" method="post" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <label class="admin-field"><span>Nombre completo <i>*</i></span><input name="nombre" maxlength="120" autocomplete="name" required></label>
                <label class="admin-field"><span>Correo electrónico <i>*</i></span><input type="email" name="email" maxlength="160" autocomplete="email" required></label>
                <label class="admin-field"><span>Contraseña inicial <i>*</i></span><input type="password" name="password" minlength="12" maxlength="200" autocomplete="new-password" required><small>Usa 12 caracteres o más y entrega la clave al paciente de forma segura.</small></label>
                <label class="admin-field"><span>Confirmar contraseña <i>*</i></span><input type="password" name="confirmar_password" minlength="12" maxlength="200" autocomplete="new-password" required></label>
                <div class="admin-form-actions"><button class="admin-button" type="submit">Crear cuenta de paciente <span aria-hidden="true">→</span></button></div>
            </form>
        </section>
        <section class="admin-panel">
            <div class="admin-panel-heading"><div><span class="admin-section-kicker">REGISTROS ACTIVOS</span><h2>Pacientes registrados <span class="admin-count"><?= count($patients) ?></span></h2></div></div>
            <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Paciente</th><th>Correo electrónico</th><th>Teléfono</th><th>Fecha de alta</th></tr></thead><tbody>
                <?php if (!$patients): ?>
                    <tr><td colspan="4"><div class="admin-empty-inline"><strong>No hay pacientes activos</strong><span>Las cuentas nuevas aparecerán aquí después de guardarlas.</span></div></td></tr>
                <?php else: foreach ($patients as $patient): ?>
                    <tr><td><strong><?= e($patient['nombre']) ?></strong><br><small>#<?= (int) $patient['patient_id'] ?></small></td><td><?= e($patient['email']) ?></td><td><?= e($patient['telefono'] ?: 'Sin teléfono') ?></td><td class="admin-date"><?= e(date('d/m/Y', strtotime($patient['created_at']))) ?></td></tr>
                <?php endforeach; endif; ?>
            </tbody></table></div>
        </section>
    </div></main>
</div>
<script>
document.querySelectorAll('[data-current-date]').forEach(function (node) {
    node.textContent = new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium' }).format(new Date());
});
</script>
</body>
</html>
