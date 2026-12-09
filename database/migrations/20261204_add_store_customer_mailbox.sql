-- Permite guardar consultas generales además de preguntas ligadas a un producto.
ALTER TABLE `preguntas_tienda`
  MODIFY COLUMN `producto_id` BIGINT UNSIGNED NULL,
  ADD COLUMN `categoria` ENUM('producto','queja','duda','sugerencia') NOT NULL DEFAULT 'producto' AFTER `producto_id`,
  ADD COLUMN `asunto` VARCHAR(160) NULL AFTER `categoria`;
