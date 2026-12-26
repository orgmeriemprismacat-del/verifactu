<?php

declare(strict_types=1);

/**
 * Readable Comvive launcher for the AEAT 20-record SOAP candidate.
 * Original cron/aeat/factures-enviar-registres-aeat.php is unchanged.
 * No second scheduled task may run concurrently with the original sender.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__, 2) . '/comvive-aeat-batch20.php';
