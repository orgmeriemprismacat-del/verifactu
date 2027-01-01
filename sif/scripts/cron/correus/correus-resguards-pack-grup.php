<?php

declare(strict_types=1);

/**
 * Nom visible del cron Comvive: Resguards i avisos de PACK/GRUP.
 * Es manté exactament el mateix motor, flags, auditoria i bloquejos que abans.
 * NO programar simultàniament aquest fitxer i comvive-postpayment-receipt-mail.php.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__, 2) . '/comvive-postpayment-receipt-mail.php';
