<?php
declare(strict_types=1);

function portal_cors_preflight(): void
{
    global $PORTAL_CONFIG;
    $origin = (string) ($PORTAL_CONFIG['cors_allow_origin'] ?? '*');
    if (!headers_sent()) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization');
        header('Access-Control-Max-Age: 86400');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}