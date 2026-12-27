<?php
declare(strict_types=1);

/**
 * CRUD MySQL untuk Portal Wali (Next SSR).
 * Auth: cookie `wali_session` atau header `X-Wali-Session` (token HMAC dari Next).
 * Body: sama dengan portal guru → action mysql_crud / integration (lihat integration_hook.php).
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/lib/cors.php';
require_once __DIR__ . '/lib/json.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/wali_session.php';
require_once __DIR__ . '/integration_hook.php';

portal_cors_preflight();

$mentah = file_get_contents('php://input') ?: '';
$payload = json_decode($mentah, true);
if (!is_array($payload)) {
    portal_json_error('Body permintaan harus JSON.', 400);
}

$idSiswa = portal_wali_id_siswa_dari_permintaan();
if ($idSiswa === null) {
    portal_json_error('Sesi wali tidak valid atau kedaluwarsa. Silakan login ulang.', 401);
}

$GLOBALS['PORTAL_WALI_ID_SISWA'] = $idSiswa;

try {
    if (!portal_db_kredensial_siap()) {
        portal_json_error('Database belum dikonfigurasi.', 503);
    }
    portal_db_pdo();
} catch (Throwable $e) {
    portal_json_error('Database portal belum dapat diperiksa: ' . portal_db_pesan_ramah($e), 503);
}

if (portal_handle_integration_if_any($payload)) {
    exit;
}

portal_json_error('Aksi tidak dikenali.', 400);