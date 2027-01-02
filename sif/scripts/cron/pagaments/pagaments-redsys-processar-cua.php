<?php

declare(strict_types=1);

/**
 * Nom visible del cron Comvive: Processa cobraments Redsys confirmats i reintents vençuts.
 * Es manté exactament el mateix motor, flags, auditoria i bloquejos que abans.
 * NO programar simultàniament aquest fitxer i comvive-redsys-queue-cron.php.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__, 2) . '/comvive-redsys-queue-cron.php';
