ALTER TABLE `productos`
  ADD COLUMN `costo` DECIMAL(10,2) NULL AFTER `descripcion`,
  ADD COLUMN `margen_porcentaje` DECIMAL(7,2) NULL AFTER `costo`;
