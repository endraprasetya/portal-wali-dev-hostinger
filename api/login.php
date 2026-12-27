<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/lib/cors.php';
require_once __DIR__ . '/lib/json.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';

portal_cors_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    portal_json_error('Metode tidak diizinkan.', 405);
}

if (!defined('PORTAL_CONFIG_DARI_LOKAL') || !PORTAL_CONFIG_DARI_LOKAL) {
    portal_json_error(
        'Server belum dikonfigurasi: buat api/config.local.php (salin dari config.example.php) dan isi db_user/db_pass.',
        503,
    );
}

if (!portal_db_kredensial_siap()) {
    portal_json_error('db_user atau db_name belum diisi di api/config.local.php.', 503);
}

$mentah = file_get_contents('php://input') ?: '';
$body = json_decode($mentah, true);
if (!is_array($body)) {
    portal_json_error('Body permintaan harus JSON.', 400);
}

$username = trim((string) ($body['username'] ?? ''));
$password = (string) ($body['password'] ?? '');
if ($username === '' || $password === '') {
    portal_json_error('Username dan password wajib diisi.', 400);
}

try {
    $pdo = portal_db_pdo();
    portal_ensure_auth_sessions_table($pdo);

    $stmt = $pdo->prepare(
        'SELECT `target_id`, `id_user`, `username`, `password`, `nama_lengkap`, `nama`, `role`, `unit`, `sekolah`, `nip`, `is_pemeriksa_hq`
         FROM `users`
         WHERE `username` = ?
         LIMIT 1',
    );
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($user) || !portal_password_cocok($password, (string) ($user['password'] ?? ''))) {
        portal_json_error('Username atau password tidak sesuai.', 401);
    }

    $token = bin2hex(random_bytes(32));
    $jam = max(1, min(168, (int) (portal_cfg('auth_session_ttl_hours', '12') ?? '12')));
    $targetId = (string) ($user['target_id'] ?? $user['username']);

    $tabel = portal_cfg('auth_sessions_table', 'auth_sessions') ?? 'auth_sessions';
    $kolomToken = portal_cfg('auth_token_column', 'token') ?? 'token';
    $kolomWaktu = portal_cfg('auth_expires_column', 'expires_at') ?? 'expires_at';
    $kolomUser = portal_cfg('auth_user_column', 'target_id') ?? 'target_id';

    portal_auth_purge_expired($pdo);

    $zona = defined('PORTAL_TIMEZONE') ? PORTAL_TIMEZONE : 'Asia/Jakarta';
    $sekarang = portal_waktu_mysql();
    $kadaluarsa = (new DateTimeImmutable($sekarang, new DateTimeZone($zona)))
        ->modify('+' . $jam . ' hours')
        ->format('Y-m-d H:i:s');

    $simpan = $pdo->prepare(
        "INSERT INTO `{$tabel}` (`{$kolomToken}`, `{$kolomUser}`, `{$kolomWaktu}`, `created_at`)
         VALUES (?, ?, ?, ?)",
    );
    $simpan->execute([$token, $targetId, $kadaluarsa, $sekarang]);

    unset($user['password']);
    portal_json([
        'token' => $token,
        'user' => $user,
        'expires_in_hours' => $jam,
    ]);
} catch (Throwable $e) {
    portal_db_log_diagnostik('login.php gagal', $e);
    portal_json_error('Login gagal: ' . portal_db_pesan_ramah($e), 500);
}