<?php

declare(strict_types=1);

/**
 * Nom visible del cron Comvive: Correus de resolució USOC a alumne i Secretaria.
 * Es manté exactament el mateix motor, flags, auditoria i bloquejos que abans.
 * NO programar simultàniament aquest fitxer i comvive-batch-usoc-secretary-notifications.php.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__, 2) . '/comvive-batch-usoc-secretary-notifications.php';
