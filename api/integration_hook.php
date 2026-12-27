<?php
declare(strict_types=1);

/**
 * Sisipkan di `query.php` SETELAH validasi Bearer token portal berhasil
 * dan `$payload` sudah berupa array dari body JSON.
 *
 * Contoh (tepat sebelum handler MySQL / switch action lama):
 *
 *   require_once __DIR__ . '/integration_hook.php';
 *   if (portal_handle_integration_if_any($payload)) {
 *       return; // response sudah dikirim
 *   }
 */

require_once __DIR__ . '/lib/integration_router.php';
require_once __DIR__ . '/lib/mysql_crud.php';

/** @param array<string, mixed> $payload */
function portal_handle_integration_if_any(array $payload): bool
{
    $action = isset($payload['action']) ? (string) $payload['action'] : '';
    if (IntegrationRouter::isIntegrationAction($action)) {
        IntegrationRouter::respond($action, $payload);
        return true;
    }
    if (MysqlCrud::isCrudAction($action)) {
        MysqlCrud::respond($payload);
        return true;
    }
    return false;
}