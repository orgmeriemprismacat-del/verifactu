<?php
declare(strict_types=1);

/**
 * Copy this template into a reviewed private directory OUTSIDE DocumentRoot.
 * PRISMA_UC130_RUNTIME_FILE selects that private file after separate activation.
 * No flag is activated and no DDL is applied by this file.
 * Existing SIF_LEGACY_* values are selectors; never put credentials in Git.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    return;
}
$connect = static function (string $prefix): PDO {
    $dsn = getenv($prefix . '_DSN');
    $user = getenv($prefix . '_USER');
    if (!is_string($dsn) || !str_starts_with($dsn, 'mysql:') || !is_string($user) || $user === '') {
        throw new RuntimeException('UC130_DATABASE_UNAVAILABLE', 503);
    }
    return new PDO($dsn, $user, getenv($prefix . '_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
};
return [
    'intranet'=>$connect('SIF_LEGACY_INTRANET_DB'),
    'web'=>$connect('SIF_LEGACY_DB'),
    // Owner-reviewed SIF identity: SELECT over the coverage tables, mutex-only
    // UPDATE, REPLICATION CLIENT and TRIGGER visibility for exact attestation.
    // TRIGGER permits DDL and must be reviewed; no fiscal DML is required or
    // granted here. A strict SELECT-only identity fails closed with503.
    'sif'=>getenv('SIF_DB_DSN') ? $connect('SIF_DB') : null,
    // Optional reviewed private SIF code path. The actual class attests the
    // candidate trigger protocol before any confirmation; missing installation
    // fails closed. Never configure a permissive/no-op callback instead.
    // 'receipt_fence_code'=>'/reviewed/private/sif/src/Service/Uc130ReceiptFence.php',
];
