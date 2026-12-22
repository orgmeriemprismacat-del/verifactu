<?php
declare(strict_types=1);
/**
 * Comvive DEV label: Correus de factures manuals. Use only this launcher.
 * Unscheduled and OFF by default. Do not launch generic notifications
 * concurrently for the same mail templates.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__).'/comvive-manual-invoice-mail.php';
