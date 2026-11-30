<aside class="admin-sidebar">
    <clinibox-profile-menu data-label="Administración"></clinibox-profile-menu>
    <div class="admin-nav-caption">GESTIÓN</div>
    <nav class="admin-nav" aria-label="Navegación administrativa">
        <a href="admin"<?= $section === 'summary' ? ' class="active" aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg><span>Inicio</span><span class="admin-nav-indicator"></span></a>
        <a href="admin/productos"<?= $section === 'products' ? ' class="active" aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m12 3 8.5 4.7v8.6L12 21l-8.5-4.7V7.7L12 3Z"/><path d="m3.8 7.8 8.2 4.6 8.2-4.6M12 12.5V21"/></svg><span>Productos</span><span class="admin-nav-indicator"></span></a>
        <a href="admin/pacientes"<?= $section === 'patients' ? ' class="active" aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.8 20a6.2 6.2 0 0 1 12.4 0M16 5.2a3.5 3.5 0 0 1 0 6.7m2 2.2a5.8 5.8 0 0 1 3.2 5.2"/></svg><span>Pacientes</span><span class="admin-nav-indicator"></span></a>
        <a href="admin/inventario"<?= $section === 'inventory' ? ' class="active" aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 19.5h16M6.5 16V9m5.5 7V4m5.5 12v-4"/><circle cx="6.5" cy="7" r="2"/><circle cx="12" cy="2.8" r="1"/><circle cx="17.5" cy="10" r="2"/></svg><span>Inventario</span><span class="admin-nav-indicator"></span></a>
        <a href="admin/administradores"<?= $section === 'administrators' ? ' class="active" aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.8 20a6.2 6.2 0 0 1 12.4 0M16 5.2a3.5 3.5 0 0 1 0 6.7m2 2.2a5.8 5.8 0 0 1 3.2 5.2"/></svg><span>Administrador principal</span><span class="admin-nav-indicator"></span></a>
        <a href="tienda" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 10v10h18V10M2 4h20l-1.5 6H3.5L2 4Z"/><path d="M9 20v-6h6v6"/></svg><span>Catálogo en línea</span><span class="admin-nav-indicator"></span></a>
    </nav>
    <div class="admin-sidebar-spacer"></div>
    <div class="admin-profile">
        <span class="admin-avatar" data-admin-initial><?= e(mb_substr((string) (\auth_user()['name'] ?? 'Administrador'), 0, 1, 'UTF-8')) ?></span>
        <span class="admin-profile-copy"><strong data-admin-name><?= e(\auth_user()['name'] ?? 'Administrador') ?></strong><small>Administrador</small></span>
        <form action="logout" method="post"><button type="submit" class="admin-logout" aria-label="Cerrar sesión" title="Cerrar sesión"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M10 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h5m5-4 4-4-4-4m4 4H9"/></svg></button></form>
    </div>
</aside>
