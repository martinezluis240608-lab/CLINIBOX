-- Ejecutar con la base de CliniBox seleccionada. Agrega el historial interno de facturación.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `facturas_tienda` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `folio_factura` VARCHAR(32) NULL,
  `venta_folio` VARCHAR(40) NOT NULL,
  `receptor_nombre` VARCHAR(160) NOT NULL,
  `rfc` VARCHAR(13) NOT NULL,
  `correo` VARCHAR(160) NOT NULL,
  `codigo_postal` CHAR(5) NOT NULL,
  `regimen_fiscal` CHAR(3) NOT NULL,
  `uso_cfdi` CHAR(3) NOT NULL,
  `creado_por` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_facturas_tienda_folio` (`folio_factura`),
  UNIQUE KEY `uq_facturas_tienda_venta` (`venta_folio`),
  KEY `idx_facturas_tienda_fecha` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
