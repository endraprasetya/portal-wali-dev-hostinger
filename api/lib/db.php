<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

const PORTAL_DB_HOST_DEFAULT = 'srv1864.hstgr.io';
const PORTAL_DB_NAME_DEFAULT = 'u133242095_portal_dev';

/** Offset sesi MySQL — selaras dengan PORTAL_TIMEZONE (WIB). */
const PORTAL_MYSQL_TIME_ZONE = '+07:00';

function portal_db_set_session_timezone(PDO $pdo): void
{
    $pdo->exec("SET time_zone = '" . PORTAL_MYSQL_TIME_ZONE . "'");
    $baris = $pdo->query('SELECT @@session.time_zone AS tz')->fetch(PDO::FETCH_ASSOC);
    $tz = is_array($baris) ? trim((string) ($baris['tz'] ?? '')) : '';
    if ($tz !== PORTAL_MYSQL_TIME_ZONE && $tz !== '+7:00') {
        error_log('[portal-db] peringatan: @@session.time_zone=' . $tz . ' setelah SET ' . PORTAL_MYSQL_TIME_ZONE);
    }
}

function portal_db_last_error(): ?string
{
    return $GLOBALS['PORTAL_DB_LAST_ERROR'] ?? null;
}

/** @return list<string> */
function portal_db_last_attempts(): array
{
    return $GLOBALS['PORTAL_DB_ATTEMPTS'] ?? [];
}

function portal_db_clear_last_error(): void
{
    unset($GLOBALS['PORTAL_DB_LAST_ERROR'], $GLOBALS['PORTAL_DB_ATTEMPTS']);
}

function portal_db_set_last_error(?string $pesan): void
{
    if ($pesan === null || $pesan === '') {
        portal_db_clear_last_error();
        return;
    }
    $GLOBALS['PORTAL_DB_LAST_ERROR'] = $pesan;
}

function portal_db_catat_percobaan(string $host, PDOException $e): void
{
    if (!isset($GLOBALS['PORTAL_DB_ATTEMPTS']) || !is_array($GLOBALS['PORTAL_DB_ATTEMPTS'])) {
        $GLOBALS['PORTAL_DB_ATTEMPTS'] = [];
    }
    $GLOBALS['PORTAL_DB_ATTEMPTS'][] = sprintf(
        'host=%s sqlstate=%s code=%s msg=%s',
        $host,
        (string) $e->getCode(),
        (string) ($e->errorInfo[1] ?? ''),
        $e->getMessage(),
    );
}

function portal_db_log_diagnostik(string $konteks, ?Throwable $e = null): void
{
    $user = portal_cfg('db_user', '(kosong)') ?? '(kosong)';
    $db = portal_cfg('db_name', PORTAL_DB_NAME_DEFAULT) ?? PORTAL_DB_NAME_DEFAULT;
    $configPath = defined('PORTAL_CONFIG_PATH') ? PORTAL_CONFIG_PATH : '(tidak diketahui)';
    $lokal = defined('PORTAL_CONFIG_DARI_LOKAL') && PORTAL_CONFIG_DARI_LOKAL ? 'ya' : 'tidak';

    error_log(sprintf(
        '[portal-db] %s | config_lokal=%s file=%s db=%s user=%s hosts_dicoba=[%s]',
        $konteks,
        $lokal,
        $configPath,
        $db,
        $user,
        implode(' ; ', portal_db_last_attempts()),
    ));

    if ($e instanceof Throwable) {
        error_log('[portal-db] exception: ' . $e->getMessage());
        if ($e instanceof PDOException && !empty($e->errorInfo)) {
            error_log('[portal-db] errorInfo: ' . json_encode($e->errorInfo));
        }
    }
}

function portal_db_kredensial_siap(): bool
{
    $user = portal_cfg('db_user');
    $nama = portal_cfg('db_name', PORTAL_DB_NAME_DEFAULT);
    return $user !== null && $user !== '' && $nama !== null && $nama !== '';
}

function portal_mysql_host(): string
{
    $host = portal_cfg('db_host', PORTAL_DB_HOST_DEFAULT);
    $host = $host !== null && $host !== '' ? $host : PORTAL_DB_HOST_DEFAULT;
    return $host;
}

/**
 * Urutan host: localhost/127.0.0.1 dulu (Hostinger), lalu host dari config.
 *
 * @return list<string>
 */
function portal_mysql_hosts_coba(): array
{
    $utama = portal_mysql_host();
    $fallback = portal_cfg('db_host_fallback');
    $localDulu = (portal_cfg('db_try_localhost_first', '1') ?? '1') !== '0';

    $daftar = [];
    if ($localDulu) {
        $daftar[] = 'localhost';
        $daftar[] = '127.0.0.1';
    }
    $daftar[] = $utama;
    if ($fallback !== null && $fallback !== '') {
        $daftar[] = $fallback;
    }
    if (!$localDulu) {
        $daftar[] = 'localhost';
        $daftar[] = '127.0.0.1';
    }
    if (!in_array(PORTAL_DB_HOST_DEFAULT, $daftar, true)) {
        $daftar[] = PORTAL_DB_HOST_DEFAULT;
    }

    return array_values(array_unique($daftar));
}

function portal_db_port(): ?int
{
    $mentah = portal_cfg('db_port');
    if ($mentah === null || $mentah === '') {
        return null;
    }
    $port = (int) $mentah;
    return $port > 0 && $port <= 65535 ? $port : null;
}

/**
 * @param array<int, mixed> $opsiTambahan
 */
function portal_db_buat_pdo(string $host, array $opsiTambahan = []): PDO
{
    $nama = portal_cfg('db_name', PORTAL_DB_NAME_DEFAULT);
    if ($nama === null || $nama === '') {
        $nama = PORTAL_DB_NAME_DEFAULT;
    }
    $user = portal_cfg_wajib('db_user');
    $pass = portal_cfg('db_pass', '') ?? '';

    $socket = portal_cfg('db_socket');
    if ($socket !== null && $socket !== '') {
        $dsn = 'mysql:unix_socket=' . $socket . ';dbname=' . $nama . ';charset=utf8mb4';
    } else {
        $dsn = 'mysql:host=' . $host . ';dbname=' . $nama . ';charset=utf8mb4';
        $port = portal_db_port();
        if ($port !== null) {
            $dsn .= ';port=' . $port;
        }
    }

    $initTz = "SET time_zone = '" . PORTAL_MYSQL_TIME_ZONE . "'";
    $dasar = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => $initTz,
    ];

    $pdo = new PDO($dsn, $user, $pass, array_replace($dasar, $opsiTambahan));
    portal_db_set_session_timezone($pdo);

    return $pdo;
}

function portal_db_galat_bisa_coba_host_lain(PDOException $e): bool
{
    $kode = (int) ($e->errorInfo[1] ?? 0);
    $pesan = strtolower($e->getMessage());
    if ($kode === 1045 || str_contains($pesan, 'access denied')) {
        return true;
    }
    if ($kode === 2002 || $kode === 2003 || str_contains($pesan, 'connection refused')) {
        return true;
    }
    if ($kode === 1049 || str_contains($pesan, 'unknown database')) {
        return false;
    }
    if (str_contains($pesan, 'unknown mysql server host')) {
        return true;
    }
    return false;
}

function portal_db_pesan_ramah(Throwable $e): string
{
    if ($e instanceof PDOException) {
        $pesan = $e->getMessage();
        if (str_contains($pesan, 'Access denied')) {
            if (!defined('PORTAL_CONFIG_DARI_LOKAL') || !PORTAL_CONFIG_DARI_LOKAL) {
                return 'File api/config.local.php belum ada di server atau db_user/db_pass belum diisi.';
            }
            return 'MySQL menolak koneksi (Access denied). Periksa db_user/db_pass di hPanel → MySQL. '
                . 'Untuk PHP di Hostinger gunakan db_host localhost (lihat error_log untuk detail percobaan host).';
        }
        if (str_contains(strtolower($pesan), 'unknown database')) {
            return 'Database tidak ditemukan. Periksa db_name di config.local.php.';
        }
    }
    if ($e instanceof RuntimeException && str_contains($e->getMessage(), 'belum diisi')) {
        return $e->getMessage();
    }
    return 'Koneksi database gagal.';
}

/**
 * @param array<int, mixed> $opsiTambahan
 */
function portal_db_pdo(array $opsiTambahan = []): PDO
{
    static $cache = null;
    if ($cache instanceof PDO) {
        return $cache;
    }

    portal_db_clear_last_error();
    $hosts = portal_mysql_hosts_coba();
    $terakhir = null;

    foreach ($hosts as $host) {
        try {
            $cache = portal_db_buat_pdo($host, $opsiTambahan);
            portal_db_clear_last_error();
            return $cache;
        } catch (PDOException $e) {
            $terakhir = $e;
            portal_db_catat_percobaan($host, $e);
            portal_db_set_last_error($e->getMessage());
            if (!portal_db_galat_bisa_coba_host_lain($e)) {
                break;
            }
        }
    }

    if ($terakhir !== null) {
        portal_db_log_diagnostik('semua host gagal pada portal_db_pdo', $terakhir);
        throw $terakhir;
    }
    throw new RuntimeException('Koneksi database tidak dapat dibuat.');
}

function portal_db_pdo_opsional(): ?PDO
{
    if (!portal_db_kredensial_siap()) {
        portal_db_set_last_error('db_user atau db_name belum diisi di config.');
        return null;
    }
    try {
        return portal_db_pdo();
    } catch (Throwable $e) {
        if ($e instanceof PDOException) {
            portal_db_set_last_error($e->getMessage());
        }
        return null;
    }
}