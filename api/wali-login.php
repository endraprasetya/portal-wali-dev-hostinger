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
    portal_json_error('Server belum dikonfigurasi (config.local.php).', 503);
}

$mentah = file_get_contents('php://input') ?: '';
$body = json_decode($mentah, true);
if (!is_array($body)) {
    portal_json_error('Body permintaan harus JSON.', 400);
}

$idSiswa = trim((string) ($body['id_siswa'] ?? ''));
$password = (string) ($body['password'] ?? '');

if ($idSiswa === '' || $password === '') {
    portal_json_error('ID siswa dan kata sandi wajib diisi.', 400);
}
if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $idSiswa)) {
    portal_json_error('ID siswa atau kata sandi tidak sesuai.', 401);
}

try {
    $pdo = portal_db_pdo();
    $stmt = $pdo->prepare(
        'SELECT `id_siswa`, `password_ortu` FROM `siswa` WHERE `id_siswa` = ? LIMIT 1',
    );
    $stmt->execute([$idSiswa]);
    $baris = $stmt->fetch(PDO::FETCH_ASSOC);
    $tersimpan = is_array($baris) ? trim((string) ($baris['password_ortu'] ?? '')) : '';
    if (!is_array($baris) || $tersimpan === '' || !portal_password_cocok($password, $tersimpan)) {
        portal_json_error('ID siswa atau kata sandi tidak sesuai.', 401);
    }

    portal_json([
        'ok' => true,
        'id_siswa' => (string) $baris['id_siswa'],
    ]);
} catch (Throwable $e) {
    portal_db_log_diagnostik('wali-login.php gagal', $e);
    portal_json_error('Login gagal: ' . portal_db_pesan_ramah($e), 500);
}