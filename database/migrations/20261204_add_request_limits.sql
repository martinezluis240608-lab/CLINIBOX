-- Límite de intentos compartido entre workers y servidores de aplicación.
CREATE TABLE IF NOT EXISTS `request_limits` (
  `bucket_key` CHAR(64) NOT NULL,
  `window_start` BIGINT UNSIGNED NOT NULL,
  `request_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`bucket_key`),
  KEY `idx_request_limits_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
