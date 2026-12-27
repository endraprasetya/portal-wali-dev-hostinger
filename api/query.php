<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/lib/cors.php';
require_once __DIR__ . '/lib/json.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/integration_hook.php';

portal_cors_preflight();

$mentah = file_get_contents('php://input') ?: '';
$payload = json_decode($mentah, true);
if (!is_array($payload)) {
    portal_json_error('Body permintaan harus JSON.', 400);
}

try {
    if (!portal_sesi_valid()) {
        if (portal_auth_gagal_database()) {
            $detail = portal_db_last_error();
            portal_db_log_diagnostik('query.php validasi sesi — database gagal', $detail ? new PDOException((string) $detail) : null);
            $pesan = portal_db_pesan_ramah(
                $detail
                    ? new PDOException((string) $detail)
                    : new RuntimeException('Database tidak tersedia.'),
            );
            portal_json_error($pesan, 503);
        }
        portal_json_error('Sesi tidak valid atau kedaluwarsa. Silakan logout lalu login ulang.', 401);
    }
} catch (Throwable $e) {
    portal_json_error('Database portal belum dapat diperiksa: ' . portal_db_pesan_ramah($e), 503);
}

if (portal_handle_integration_if_any($payload)) {
    exit;
}

portal_json_error('Aksi tidak dikenali.', 400);