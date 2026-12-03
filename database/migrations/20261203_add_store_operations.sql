-- Ejecutar con la base de CliniBox seleccionada.
-- Conserva los tipos de llave de las instalaciones antiguas.
SET NAMES utf8mb4;
SET @store_user_id = (SELECT CASE WHEN DATA_TYPE = 'bigint' THEN 'BIGINT' ELSE 'INT' END
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'id');
SET @store_product_id = (SELECT CASE WHEN DATA_TYPE = 'bigint' THEN 'BIGINT' ELSE 'INT' END
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND COLUMN_NAME = 'id');

SET @store_column = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND COLUMN_NAME = 'codigo_barras'),
  'SELECT 1 WHERE 0', 'ALTER TABLE productos ADD COLUMN codigo_barras VARCHAR(32) NULL, ADD UNIQUE KEY uq_productos_codigo_barras (codigo_barras)');
PREPARE store_patch FROM @store_column;
EXECUTE store_patch;
DEALLOCATE PREPARE store_patch;

SET @store_column = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND COLUMN_NAME = 'emoji'),
  'SELECT 1 WHERE 0', 'ALTER TABLE productos ADD COLUMN emoji VARCHAR(16) NULL');
PREPARE store_patch FROM @store_column;
EXECUTE store_patch;
DEALLOCATE PREPARE store_patch;

-- Asigna un código interno a los productos antiguos sin código.
UPDATE productos p
LEFT JOIN productos existing ON existing.codigo_barras = CONCAT('CB-', LPAD(p.id, 15, '0')) AND existing.id <> p.id
SET p.codigo_barras = CONCAT('CB-', LPAD(p.id, 15, '0'))
WHERE (p.codigo_barras IS NULL OR p.codigo_barras = '') AND existing.id IS NULL;

SET @store_ddl = CONCAT('CREATE TABLE IF NOT EXISTS `movimientos_inventario` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `producto_id` ', @store_product_id, ' UNSIGNED NOT NULL,
  `usuario_id` ', @store_user_id, ' UNSIGNED NULL,
  `tipo` ENUM(''entrada'',''salida'',''ajuste'') NOT NULL,
  `cantidad` INT NOT NULL COMMENT ''Entradas positivas; salidas negativas; ajustes como diferencia.'',
  `motivo` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_movimientos_producto_fecha` (`producto_id`,`created_at`),
  KEY `idx_movimientos_usuario_fecha` (`usuario_id`,`created_at`),
  CONSTRAINT `fk_movimientos_producto` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_movimientos_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
PREPARE store_patch FROM @store_ddl; EXECUTE store_patch; DEALLOCATE PREPARE store_patch;

SET @store_ddl = CONCAT('CREATE TABLE IF NOT EXISTS `ventas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `folio` VARCHAR(40) NOT NULL,
  `usuario_id` ', @store_user_id, ' UNSIGNED NOT NULL,
  `metodo_pago` VARCHAR(30) NOT NULL DEFAULT ''efectivo'',
  `subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ventas_folio` (`folio`),
  KEY `idx_ventas_fecha` (`created_at`),
  KEY `idx_ventas_usuario_fecha` (`usuario_id`,`created_at`),
  CONSTRAINT `fk_ventas_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
PREPARE store_patch FROM @store_ddl; EXECUTE store_patch; DEALLOCATE PREPARE store_patch;

SET @store_ddl = CONCAT('CREATE TABLE IF NOT EXISTS `venta_detalles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `venta_id` BIGINT UNSIGNED NOT NULL,
  `producto_id` ', @store_product_id, ' UNSIGNED NULL,
  `codigo_barras` VARCHAR(32) NULL,
  `producto_nombre` VARCHAR(160) NOT NULL,
  `cantidad` INT UNSIGNED NOT NULL,
  `precio_unitario` DECIMAL(10,2) NOT NULL,
  `total_linea` DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_venta_detalles_venta` (`venta_id`),
  CONSTRAINT `fk_venta_detalles_venta` FOREIGN KEY (`venta_id`) REFERENCES `ventas` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_venta_detalles_producto` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
PREPARE store_patch FROM @store_ddl; EXECUTE store_patch; DEALLOCATE PREPARE store_patch;

SET @store_ddl = CONCAT('CREATE TABLE IF NOT EXISTS `clientes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` ', @store_user_id, ' UNSIGNED NULL,
  `nombre` VARCHAR(160) NOT NULL,
  `email` VARCHAR(160) NULL,
  `telefono` VARCHAR(40) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_clientes_email` (`email`),
  CONSTRAINT `fk_clientes_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
PREPARE store_patch FROM @store_ddl; EXECUTE store_patch; DEALLOCATE PREPARE store_patch;

CREATE TABLE IF NOT EXISTS `proveedores` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(160) NOT NULL,
  `contacto` VARCHAR(120) NULL,
  `email` VARCHAR(160) NULL,
  `telefono` VARCHAR(40) NULL,
  `direccion` VARCHAR(255) NULL,
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_proveedores_nombre` (`nombre`),
  KEY `idx_proveedores_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @store_ddl = CONCAT('CREATE TABLE IF NOT EXISTS `compras` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `proveedor_id` BIGINT UNSIGNED NULL,
  `usuario_id` ', @store_user_id, ' UNSIGNED NOT NULL,
  `folio` VARCHAR(60) NULL,
  `estado` ENUM(''pendiente'',''recibida'',''cancelada'') NOT NULL DEFAULT ''pendiente'',
  `subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `fecha_compra` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `notas` TEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_compras_fecha_estado` (`fecha_compra`,`estado`),
  CONSTRAINT `fk_compras_proveedor` FOREIGN KEY (`proveedor_id`) REFERENCES `proveedores` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_compras_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
PREPARE store_patch FROM @store_ddl; EXECUTE store_patch; DEALLOCATE PREPARE store_patch;

SET @store_ddl = CONCAT('CREATE TABLE IF NOT EXISTS `compra_detalles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `compra_id` BIGINT UNSIGNED NOT NULL,
  `producto_id` ', @store_product_id, ' UNSIGNED NULL,
  `producto_nombre` VARCHAR(160) NOT NULL,
  `cantidad` INT UNSIGNED NOT NULL,
  `costo_unitario` DECIMAL(10,2) NOT NULL,
  `total_linea` DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_compra_detalles_compra` (`compra_id`),
  CONSTRAINT `fk_compra_detalles_compra` FOREIGN KEY (`compra_id`) REFERENCES `compras` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_compra_detalles_producto` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
PREPARE store_patch FROM @store_ddl; EXECUTE store_patch; DEALLOCATE PREPARE store_patch;

SET @store_ddl = CONCAT('CREATE TABLE IF NOT EXISTS `gastos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` ', @store_user_id, ' UNSIGNED NOT NULL,
  `categoria` VARCHAR(100) NOT NULL,
  `descripcion` VARCHAR(255) NOT NULL,
  `importe` DECIMAL(10,2) NOT NULL,
  `fecha_gasto` DATE NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_gastos_fecha_categoria` (`fecha_gasto`,`categoria`),
  CONSTRAINT `fk_gastos_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
PREPARE store_patch FROM @store_ddl; EXECUTE store_patch; DEALLOCATE PREPARE store_patch;
