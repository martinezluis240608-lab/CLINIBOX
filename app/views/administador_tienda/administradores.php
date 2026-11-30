<!doctype html>
<html lang="es">
<?php $pageTitle = 'Administrador principal'; require __DIR__ . '/head.php'; ?>
<body class="admin-body" data-admin-page="administrators">
<div class="admin-shell">
    <?php $section = 'administrators'; require __DIR__ . '/sidebar.php'; ?>
    <main class="admin-main"><div class="admin-content">
        <?php $breadcrumb = 'Administrador principal'; require __DIR__ . '/topbar.php'; ?>
        <header class="admin-page-heading"><div><p class="admin-eyebrow">Acceso del sistema</p><h1>Administrador principal</h1><p class="admin-page-description">La base de datos permite una sola cuenta administradora activa.</p></div></header>
        <div class="admin-alert alert-error" role="alert" data-feedback hidden></div>
        <section class="admin-panel"><div class="admin-panel-heading"><div><span class="admin-section-kicker">CUENTA CON PERMISOS COMPLETOS</span><h2>Administrador activo <span class="admin-count" data-admin-count>0</span></h2><p>Esta cuenta puede gestionar el sistema y dar de alta pacientes.</p></div></div>
            <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Nombre</th><th>Correo electrónico</th><th>Fecha de alta</th><th>Estado</th></tr></thead><tbody data-admin-rows><tr><td colspan="4"><div class="admin-empty-inline"><strong>Cargando cuenta</strong><span>Estamos consultando la base de datos.</span></div></td></tr></tbody></table></div>
        </section>
    </div></main>
</div>
</body>
</html>
