<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

/**
 * Verifikasi cookie sesi wali (format sama dengan Next.js lib/session-token.ts).
 * Secret: config `wali_session_secret` atau env SESSION_SECRET.
 */
function portal_wali_session_secret(): ?string
{
    $dariConfig = portal_cfg('wali_session_secret');
    if ($dariConfig !== null && $dariConfig !== '' && strlen($dariConfig) >= 32) {
        return $dariConfig;
    }
    $dariEnv = $_ENV['SESSION_SECRET'] ?? $_SERVER['SESSION_SECRET'] ?? getenv('SESSION_SECRET');
    if (is_string($dariEnv) && strlen(trim($dariEnv)) >= 32) {
        return trim($dariEnv);
    }

    return null;
}

function portal_wali_base64url_decode(string $value): string
{
    $padded = strtr($value, '-_', '+/');
    $mod = strlen($padded) % 4;
    if ($mod > 0) {
        $padded .= str_repeat('=', 4 - $mod);
    }
    $raw = base64_decode($padded, true);

    return $raw === false ? '' : $raw;
}

function portal_wali_baca_id_siswa_dari_token(string $token): ?string
{
    $token = trim($token);
    if ($token === '') {
        return null;
    }
    $secret = portal_wali_session_secret();
    if ($secret === null) {
        return null;
    }

    $pos = strrpos($token, '.');
    if ($pos === false || $pos <= 0) {
        return null;
    }
    $body = substr($token, 0, $pos);
    $signature = substr($token, $pos + 1);
    $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $body, $secret, true)), '+/', '-_'), '=');
    if (!hash_equals($expected, $signature)) {
        return null;
    }

    $json = portal_wali_base64url_decode($body);
    if ($json === '') {
        return null;
    }
    try {
        $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable) {
        return null;
    }
    if (!is_array($payload)) {
        return null;
    }
    $id = isset($payload['id']) ? trim((string) $payload['id']) : '';
    $exp = isset($payload['exp']) ? (int) $payload['exp'] : 0;
    if ($id === '' || $exp < 1) {
        return null;
    }
    if ($exp < (int) (microtime(true) * 1000)) {
        return null;
    }
    if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) {
        return null;
    }

    return $id;
}

/** ID siswa dari cookie wali_session atau header X-Wali-Session (untuk SSR forward). */
function portal_wali_id_siswa_dari_permintaan(): ?string
{
    $header = (string) ($_SERVER['HTTP_X_WALI_SESSION'] ?? '');
    if ($header !== '') {
        $dariHeader = portal_wali_baca_id_siswa_dari_token($header);
        if ($dariHeader !== null) {
            return $dariHeader;
        }
    }
    $cookie = (string) ($_COOKIE['wali_session'] ?? '');

    return portal_wali_baca_id_siswa_dari_token($cookie);
}