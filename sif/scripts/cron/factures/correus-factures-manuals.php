<?php
declare(strict_types=1);
/**
 * Comvive label: Correus de factures manuals. Use only this launcher.
 * DEV QA and explicitly admitted transitional PRE/PROD; existing gates unchanged.
 * Unscheduled and OFF by default. Do not launch generic notifications
 * concurrently for the same mail templates.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__, 2).'/comvive-manual-invoice-mail.php';
