<?php
declare(strict_types=1);

function portal_json(array $body, int $code = 200): never
{
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function portal_json_error(string $pesan, int $code = 400): never
{
    portal_json(['error' => $pesan], $code);
}

function portal_json_data(mixed $data, int $code = 200): never
{
    portal_json(['data' => $data], $code);
}