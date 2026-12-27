<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/** True jika validasi sesi gagal karena database, bukan karena token. */
function portal_auth_gagal_database(): bool
{
    return !empty($GLOBALS['PORTAL_AUTH_DB_GAGAL']);
}

function portal_auth_set_gagal_database(bool $nilai): void
{
    if ($nilai) {
        $GLOBALS['PORTAL_AUTH_DB_GAGAL'] = true;
        return;
    }
    unset($GLOBALS['PORTAL_AUTH_DB_GAGAL']);
}

function portal_auth_normalisasi_header(): void
{
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        return;
    }
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $_SERVER['HTTP_AUTHORIZATION'] = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        return;
    }
    if (!empty($_SERVER['Authorization'])) {
        $_SERVER['HTTP_AUTHORIZATION'] = (string) $_SERVER['Authorization'];
    }
}

function portal_bearer_token(): string
{
    portal_auth_normalisasi_header();
    $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if ($header === '' && function_exists('getallheaders')) {
        $semua = getallheaders();
        if (is_array($semua)) {
            foreach ($semua as $kunci => $nilai) {
                if (strcasecmp((string) $kunci, 'Authorization') === 0) {
                    $header = (string) $nilai;
                    break;
                }
            }
        }
    }
    if (preg_match('/Bearer\s+(\S+)/i', $header, $cocok)) {
        return trim($cocok[1]);
    }
    return '';
}

function portal_auth_ident(string ...$nama): bool
{
    foreach ($nama as $item) {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $item)) {
            return false;
        }
    }
    return true;
}

/** Buat tabel sesi jika belum ada (aman diulang). */
function portal_ensure_auth_sessions_table(PDO $pdo): void
{
    $tabel = portal_cfg('auth_sessions_table', 'auth_sessions') ?? 'auth_sessions';
    if (!portal_auth_ident($tabel)) {
        throw new RuntimeException('Nama tabel sesi tidak valid.');
    }
    $kolomUser = portal_cfg('auth_user_column', 'target_id') ?? 'target_id';
    $kolomToken = portal_cfg('auth_token_column', 'token') ?? 'token';
    $kolomWaktu = portal_cfg('auth_expires_column', 'expires_at') ?? 'expires_at';
    if (!portal_auth_ident($kolomUser, $kolomToken, $kolomWaktu)) {
        throw new RuntimeException('Nama kolom sesi tidak valid.');
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `{$tabel}` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `{$kolomToken}` VARCHAR(128) NOT NULL,
            `{$kolomUser}` VARCHAR(64) NOT NULL,
            `{$kolomWaktu}` DATETIME DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_{$tabel}_token` (`{$kolomToken}`),
            KEY `idx_{$tabel}_user` (`{$kolomUser}`),
            KEY `idx_{$tabel}_expires` (`{$kolomWaktu}`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    );
}

function portal_auth_purge_expired(PDO $pdo): void
{
    $tabel = portal_cfg('auth_sessions_table', 'auth_sessions') ?? 'auth_sessions';
    $kolomWaktu = portal_cfg('auth_expires_column', 'expires_at') ?? 'expires_at';
    if (!portal_auth_ident($tabel, $kolomWaktu)) {
        return;
    }
    try {
        $pdo->exec("DELETE FROM `{$tabel}` WHERE `{$kolomWaktu}` IS NOT NULL AND `{$kolomWaktu}` < NOW()");
    } catch (Throwable) {
        /* abaikan jika kolom belum ada pada skema kustom */
    }
}

function portal_password_cocok(string $input, string $tersimpan): bool
{
    if ($tersimpan === '') {
        return false;
    }
    if (str_starts_with($tersimpan, '$2y$') || str_starts_with($tersimpan, '$argon2')) {
        return password_verify($input, $tersimpan);
    }
    return hash_equals($tersimpan, $input);
}

function portal_sesi_valid(): bool
{
    static $authTableReady = false;

    portal_auth_set_gagal_database(false);

    $token = portal_bearer_token();
    if ($token === '') {
        return false;
    }
    $tabel = portal_cfg('auth_sessions_table', 'auth_sessions') ?? 'auth_sessions';
    $kolomToken = portal_cfg('auth_token_column', 'token') ?? 'token';
    $kolomWaktu = portal_cfg('auth_expires_column', 'expires_at') ?? 'expires_at';
    if (!portal_auth_ident($tabel, $kolomToken, $kolomWaktu)) {
        return false;
    }

    if (!portal_db_kredensial_siap()) {
        portal_auth_set_gagal_database(true);
        portal_db_set_last_error('db_user atau db_name belum diisi di config.');
        return false;
    }

    try {
        $pdo = portal_db_pdo();
        if (!$authTableReady) {
            try {
                portal_ensure_auth_sessions_table($pdo);
            } catch (Throwable $e) {
                error_log('[portal-auth] ensure auth_sessions (non-fatal): ' . $e->getMessage());
            }
            $authTableReady = true;
        }
    } catch (Throwable $e) {
        portal_auth_set_gagal_database(true);
        if ($e instanceof PDOException) {
            portal_db_set_last_error($e->getMessage());
        }
        error_log('[portal-auth] koneksi DB gagal saat cek sesi: ' . $e->getMessage());
        return false;
    }

    $sql = "SELECT 1 FROM `{$tabel}` WHERE `{$kolomToken}` = ? AND (`{$kolomWaktu}` IS NULL OR `{$kolomWaktu}` > NOW()) LIMIT 1";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$token]);
        if ($stmt->fetchColumn()) {
            return true;
        }
    } catch (Throwable $e) {
        error_log('[portal-auth] cek token+durasi: ' . $e->getMessage());
    }

    try {
        $cadangan = "SELECT 1 FROM `{$tabel}` WHERE `{$kolomToken}` = ? LIMIT 1";
        $stmt = $pdo->prepare($cadangan);
        $stmt->execute([$token]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('[portal-auth] cek token (cadangan): ' . $e->getMessage());
        return false;
    }
}