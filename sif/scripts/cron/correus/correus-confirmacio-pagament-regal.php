<?php

declare(strict_types=1);

/** Private Comvive alias: only GIFT_PAYMENT_CONFIRMED and authorized GIFT_CARD_RESEND, same outbox and SMTP. */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    exit(1);
}
// Fail closed if deployed under an alias/symlink that would otherwise
// fall back to the PACK/GRUP scope in the shared launcher.
$entry = $_SERVER['SCRIPT_FILENAME'] ?? '';
if (!is_string($entry) || $entry === '' || is_link($entry)
    || is_link(__FILE__) || realpath($entry) !== __FILE__) {
    fwrite(STDERR, "GIFT_CRON_ENTRYPOINT_INVALID\n");
    exit(1);
}
$root = dirname(__DIR__, 3);
require_once $root . '/src/Service/CronLogFileNamer.php';
if (!method_exists(\Prisma\Sif\Service\CronLogFileNamer::class, 'matchesAlias')
    || !\Prisma\Sif\Service\CronLogFileNamer::matchesAlias($root, 'correus-confirmacio-pagament-regal')) {
    fwrite(STDERR, "GIFT_CRON_ENTRYPOINT_INVALID\n");
    exit(1);
}
require dirname(__DIR__, 2) . '/comvive-postpayment-receipt-mail.php';
