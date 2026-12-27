-- Cek skema live (jalankan di phpMyAdmin). Harapan: DATETIME, tanpa ON UPDATE, tanpa trigger.

SHOW CREATE TABLE `auth_sessions`\G

SELECT
  COLUMN_NAME,
  COLUMN_TYPE,
  COLUMN_DEFAULT,
  EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'auth_sessions'
  AND COLUMN_NAME IN ('created_at', 'expires_at');

SELECT
  TRIGGER_NAME,
  EVENT_MANIPULATION,
  ACTION_TIMING
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND EVENT_OBJECT_TABLE = 'auth_sessions';