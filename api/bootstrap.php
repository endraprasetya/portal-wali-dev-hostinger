<?php
declare(strict_types=1);

/** Seluruh endpoint API memakai WIB (Asia/Jakarta). */
if (!defined('PORTAL_TIMEZONE')) {
    define('PORTAL_TIMEZONE', 'Asia/Jakarta');
}
date_default_timezone_set(PORTAL_TIMEZONE);

$configLocal = __DIR__ . '/config.local.php';
$configExample = __DIR__ . '/config.example.php';
$configPath = is_file($configLocal) ? $configLocal : $configExample;
/** @var array<string, mixed> $PORTAL_CONFIG */
$PORTAL_CONFIG = require $configPath;

/** True bila production memakai `config.local.php` (bukan contoh). */
define('PORTAL_CONFIG_DARI_LOKAL', is_file($configLocal));

/** Path file config yang sedang aktif (untuk log diagnostik). */
define('PORTAL_CONFIG_PATH', $configPath);

portal_bootstrap_cek_berkas_legacy();

function portal_bootstrap_cek_berkas_legacy(): void
{
    $legacyConfig = __DIR__ . '/config.php';
    if (!is_file($legacyConfig)) {
        return;
    }
    if (!defined('PORTAL_LEGACY_CONFIG_LOGGED')) {
        define('PORTAL_LEGACY_CONFIG_LOGGED', true);
        $pesan = '[portal-bootstrap] api/config.php masih ada. Pastikan skrip memakai bootstrap.php + config.local.php';
        if (PORTAL_CONFIG_DARI_LOKAL) {
            $pesan .= ' (config aktif: config.local.php).';
        } else {
            $pesan .= ' (PERINGATAN: config.local.php belum ada — login akan gagal).';
        }
        error_log($pesan);
    }
}

function portal_cfg(string $key, ?string $default = null): ?string
{
    global $PORTAL_CONFIG;
    if (array_key_exists($key, $PORTAL_CONFIG) && $PORTAL_CONFIG[$key] !== '' && $PORTAL_CONFIG[$key] !== null) {
        return trim((string) $PORTAL_CONFIG[$key]);
    }
    $env = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if (is_string($env) && $env !== '') {
        return trim($env);
    }
    return $default;
}

function portal_cfg_wajib(string $key): string
{
    $nilai = portal_cfg($key);
    if ($nilai === null || $nilai === '') {
        throw new RuntimeException("Pengaturan server {$key} belum diisi.");
    }
    return $nilai;
}

/**
 * ISO-8601 dengan offset zona portal (WIB +07:00), untuk metadata/log respons internal.
 * Bukan UTC/Z — kontrak SIDIA/AMPSS ke server pihak ketiga tidak memakai field ini.
 */
function portal_waktu_iso(): string
{
    $zona = defined('PORTAL_TIMEZONE') ? PORTAL_TIMEZONE : 'Asia/Jakarta';

    return (new DateTimeImmutable('now', new DateTimeZone($zona)))->format('c');
}

/** Format `Y-m-d H:i:s` untuk kolom DATETIME MySQL (zona portal / WIB). */
function portal_waktu_mysql(): string
{
    $zona = defined('PORTAL_TIMEZONE') ? PORTAL_TIMEZONE : 'Asia/Jakarta';

    return (new DateTimeImmutable('now', new DateTimeZone($zona)))->format('Y-m-d H:i:s');
}