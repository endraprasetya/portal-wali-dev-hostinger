-- Tabel sesi Bearer portal (dipakai login.php + query.php).
-- Jalankan sekali di phpMyAdmin database `u133242095_portal_dev`.

CREATE TABLE IF NOT EXISTS `auth_sessions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `token` VARCHAR(128) NOT NULL,
  `target_id` VARCHAR(64) NOT NULL COMMENT 'users.target_id',
  `expires_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_auth_sessions_token` (`token`),
  KEY `idx_auth_sessions_target` (`target_id`),
  KEY `idx_auth_sessions_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;