<?php

declare(strict_types=1);

/** Private Comvive alias: only GIFT_PAYMENT_CONFIRMED, same outbox and SMTP. */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    exit(1);
}
require dirname(__DIR__) . '/comvive-postpayment-receipt-mail.php';
