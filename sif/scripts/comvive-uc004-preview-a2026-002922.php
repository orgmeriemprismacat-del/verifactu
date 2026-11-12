<?php

declare(strict_types=1);

/**
 * One-click PAY-DEV / Comvive reproduction of the existing test invoice
 * A2026/002922 with the real bundled tFPDF renderer and frozen ALTA payload.
 *
 * No arguments, no database writes, no fiscal issue, no document READY update,
 * no AEAT transport, no SMTP, no new Redsys operation.
 *
 * Output via FTP:
 *   htdocs/private/logs/uc004-fiscal-pdf-preview-last.json
 *   htdocs/private/previews/uc004/preview-A2026-002922-*.pdf
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    fwrite(STDERR, "UC004_PREVIEW_CLI_ONLY\n");
    exit(1);
}
$root = dirname(__DIR__);
try {
    // config/sif.php loads the private PAY runtime secrets first.
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development'
        || ($config['aeat']['mode'] ?? null) !== 'test') {
        throw new \RuntimeException('UC004_PREVIEW_DEV_ONLY');
    }

    // This CLI adapter has an immutable invoice target; do not require a
    // permanent worker activation flag in runtime-secrets.ini.
    putenv('SIF_UC004_DEV_PDF_PREVIEW_ENABLED=1');
    putenv('SIF_UC004_DEV_PDF_PREVIEW_INVOICE=A2026/002922');
    $argv = [$root . '/scripts/comvive-uc004-fiscal-pdf-preview.php'];
    $argc = 1;
    $_SERVER['argv'] = $argv;
    $_SERVER['argc'] = $argc;
    require $root . '/scripts/comvive-uc004-fiscal-pdf-preview.php';
} catch (\Throwable) {
    fwrite(STDERR, "UC004_PREVIEW_CONFIG_BLOCKED\n");
    exit(1);
}
