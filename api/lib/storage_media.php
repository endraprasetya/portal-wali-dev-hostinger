<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

/** Folder di luar `uploads/` — diblokir .htaccess, dibaca lewat media.php + tanda tangan. */
function portal_storage_private_root(): string
{
    return dirname(__DIR__) . '/var/private_storage';
}

function portal_storage_signing_key(): string
{
    $kunci = portal_cfg('storage_hmac_key', '');
    if ($kunci !== null && $kunci !== '') {
        return $kunci;
    }
    $dbPass = portal_cfg('db_pass', '') ?? '';
    $dbUser = portal_cfg('db_user', '') ?? '';
    return hash('sha256', 'portal-storage|' . $dbUser . '|' . $dbPass, true);
}

function portal_storage_signed_url(string $bucket, string $path, int $ttlSeconds = 86400 * 30): string
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $bucket)) {
        throw new RuntimeException('Bucket tidak valid.');
    }
    if ($path === '' || str_contains($path, '..') || str_contains($path, '\\')) {
        throw new RuntimeException('Path tidak valid.');
    }
    $exp = time() + max(300, $ttlSeconds);
    $msg = $bucket . "\0" . $path . "\0" . (string) $exp;
    $sig = hash_hmac('sha256', $msg, portal_storage_signing_key());
    $basis = portal_api_base_url();
    $q = http_build_query([
        'bucket' => $bucket,
        'path' => $path,
        'exp' => $exp,
        'sig' => $sig,
    ]);
    return $basis . '/media.php?' . $q;
}

function portal_api_base_url(): string
{
    $dariCfg = portal_cfg('public_api_base', '');
    if ($dariCfg !== null && $dariCfg !== '') {
        return rtrim($dariCfg, '/');
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $skema = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = $_SERVER['SCRIPT_NAME'] ?? '/api/media.php';
    $folder = str_replace('\\', '/', dirname($script));
    return $skema . '://' . $host . rtrim($folder, '/');
}

/** @return array{ok: true, path: string}|array{ok: false, pesan: string} */
function portal_storage_verify_query(string $bucket, string $path, int $exp, string $sig): array
{
    if ($exp < time()) {
        return ['ok' => false, 'pesan' => 'Tautan kedaluwarsa.'];
    }
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $bucket)) {
        return ['ok' => false, 'pesan' => 'Bucket tidak valid.'];
    }
    if ($path === '' || str_contains($path, '..') || str_contains($path, '\\')) {
        return ['ok' => false, 'pesan' => 'Path tidak valid.'];
    }
    $msg = $bucket . "\0" . $path . "\0" . (string) $exp;
    $diharapkan = hash_hmac('sha256', $msg, portal_storage_signing_key());
    if (!hash_equals($diharapkan, $sig)) {
        return ['ok' => false, 'pesan' => 'Tanda tangan tidak valid.'];
    }
    $file = portal_storage_private_root() . '/' . $bucket . '/' . $path;
    if (!is_file($file)) {
        return ['ok' => false, 'pesan' => 'Berkas tidak ditemukan.'];
    }
    return ['ok' => true, 'path' => $file];
}