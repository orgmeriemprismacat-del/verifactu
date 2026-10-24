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
    // Read-only SIF account. With no SIF configuration all edits fail closed.
    'sif'=>getenv('SIF_DB_DSN') ? $connect('SIF_DB') : null,
    // No permissive default. Supply ONLY an owner-reviewed shared payment
    // exclusion protocol which calls the operation once while holding its fence
    // across the commercial COMMIT, or a reviewed reconciliation implementation.
    // Never replace this with fn(...,$operation) => $operation() in a deployment.
    'confirmation_fence'=>null,
];
