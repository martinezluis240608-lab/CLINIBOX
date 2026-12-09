-- Sales already present in this installation belong to the pre-existing online store admin.
ALTER TABLE `ventas`
  ADD COLUMN `canal` VARCHAR(20) NOT NULL DEFAULT 'fisica' AFTER `total`,
  ADD KEY `idx_ventas_canal_fecha` (`canal`, `created_at`);

UPDATE `ventas` SET `canal` = 'admin_tienda';
