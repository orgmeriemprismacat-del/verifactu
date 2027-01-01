<?php

declare(strict_types=1);

/**
 * Nom visible del cron Comvive: Confirmació fiscal de pagament CURS.
 * Es manté exactament el mateix motor, flags, auditoria i bloquejos que abans.
 * NO programar simultàniament aquest fitxer i comvive-postpayment-course-mail.php.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__, 2) . '/comvive-postpayment-course-mail.php';
