-- Auditoría de accesos clínicos, MFA TOTP y códigos de recuperación de un solo uso.
ALTER TABLE `usuarios`
  ADD COLUMN `mfa_secret_enc` VARBINARY(256) NULL,
  ADD COLUMN `mfa_last_counter` BIGINT NULL;

CREATE TABLE IF NOT EXISTS `mfa_recovery_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` BIGINT UNSIGNED NOT NULL,
  `codigo_hash` VARCHAR(255) NOT NULL,
  `usado_en` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mfa_recovery_user_unused` (`usuario_id`, `usado_en`),
  CONSTRAINT `fk_mfa_recovery_user` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` BIGINT UNSIGNED NULL,
  `rol` VARCHAR(24) NOT NULL,
  `accion` VARCHAR(80) NOT NULL,
  `recurso` VARCHAR(80) NOT NULL,
  `resultado` ENUM('attempt','success','denied','error') NOT NULL DEFAULT 'attempt',
  `request_id` VARCHAR(80) NOT NULL,
  `ip_address` VARBINARY(16) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user_time` (`usuario_id`, `created_at`),
  KEY `idx_audit_resource_time` (`recurso`, `created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
