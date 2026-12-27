<?php
declare(strict_types=1);

function portal_cors_origin_diizinkan(): string
{
    global $PORTAL_CONFIG;
    $permintaan = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    $daftar = $PORTAL_CONFIG['cors_allowed_origins'] ?? null;
    if (is_array($daftar) && $daftar !== []) {
        foreach ($daftar as $item) {
            $item = trim((string) $item);
            if ($item !== '' && $permintaan !== '' && strcasecmp($item, $permintaan) === 0) {
                return $permintaan;
            }
        }

        return (string) ($daftar[0] ?? '*');
    }
    $tunggal = (string) ($PORTAL_CONFIG['cors_allow_origin'] ?? '*');
    if ($tunggal !== '*' && $permintaan !== '' && strcasecmp($tunggal, $permintaan) === 0) {
        return $permintaan;
    }

    return $tunggal !== '' ? $tunggal : '*';
}

function portal_cors_preflight(): void
{
    $origin = portal_cors_origin_diizinkan();
    if (!headers_sent()) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Wali-Session');
        header('Access-Control-Max-Age: 86400');
        if ($origin !== '*') {
            header('Vary: Origin');
        }
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}