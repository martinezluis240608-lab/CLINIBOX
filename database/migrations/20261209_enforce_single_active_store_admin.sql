-- Conserva una sola cuenta activa para el rol encargado de la tienda.
SET @has_store_admin_guard_column := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'usuarios'
    AND COLUMN_NAME = 'admin_tienda_activo_unico'
);
SET @ddl := IF(@has_store_admin_guard_column = 0,
  'ALTER TABLE usuarios ADD COLUMN admin_tienda_activo_unico TINYINT GENERATED ALWAYS AS (CASE WHEN rol = ''admin_tienda'' AND estado = ''activo'' THEN 1 ELSE NULL END) STORED',
  'DO 0'
);
PREPARE clinibox_store_admin_guard FROM @ddl;
EXECUTE clinibox_store_admin_guard;
DEALLOCATE PREPARE clinibox_store_admin_guard;

SET @has_store_admin_guard_index := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'usuarios'
    AND INDEX_NAME = 'uq_usuarios_admin_tienda_activo_unico'
);
SET @ddl := IF(@has_store_admin_guard_index = 0,
  'CREATE UNIQUE INDEX uq_usuarios_admin_tienda_activo_unico ON usuarios (admin_tienda_activo_unico)',
  'DO 0'
);
PREPARE clinibox_store_admin_guard FROM @ddl;
EXECUTE clinibox_store_admin_guard;
DEALLOCATE PREPARE clinibox_store_admin_guard;
