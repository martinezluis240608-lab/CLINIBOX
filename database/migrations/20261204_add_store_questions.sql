-- Ejecutar con la base de CliniBox seleccionada. Solo crea la bandeja de dudas.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `preguntas_tienda` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `producto_id` BIGINT UNSIGNED NOT NULL,
  `nombre` VARCHAR(120) NOT NULL,
  `correo` VARCHAR(160) NOT NULL,
  `pregunta` TEXT NOT NULL,
  `respuesta` TEXT NULL,
  `estado` ENUM('nueva','respondida') NOT NULL DEFAULT 'nueva',
  `respondido_por` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `responded_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_preguntas_tienda_estado_fecha` (`estado`,`created_at`),
  KEY `idx_preguntas_tienda_producto_fecha` (`producto_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
