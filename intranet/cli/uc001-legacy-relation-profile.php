<?php

declare(strict_types=1);

// Private CLI, read-only, aggregate-only: never emits invoice/student identifiers.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (count($argv ?? []) !== 2 || ($argv[1] ?? null) !== '--inspect') {
    fwrite(STDERR, "Usage: php intranet/cli/uc001-legacy-relation-profile.php --inspect\n");
    exit(2);
}
if (!in_array(getenv('SIF_ENV'), ['development', 'test'], true)) {
    fwrite(STDERR, "UC-001 relation profile requires development or test (no PROD/PRE).\n");
    exit(2);
}

$connection = null;
try {
    // A missing runtime dependency must not produce a PHP traceback or leak
    // local paths/hosting details to command output.
    foreach (['ConnexioWeb.php', 'Uc001LegacyRelationProfile.php'] as $file) {
        $required = dirname(__DIR__) . '/' . $file;
        if (!is_file($required) || !is_readable($required)) {
            throw new RuntimeException('UC-001 profile runtime dependency unavailable', 503);
        }
        require_once $required;
    }
    $connection = new ConnexioWeb();
    $connection->connectarBD();
    $counts = [];
    foreach (Uc001LegacyRelationProfile::aggregateSql() as $table => $sql) {
        $stmt = $connection->prepare($sql);
        try {
            if ($stmt->execute() !== true || $stmt->store_result() !== true
                || $stmt->num_rows !== 1
                || $stmt->bind_result($total, $null, $empty, $zero, $positive, $overflow, $malformed) !== true
                || $stmt->fetch() !== true) {
                throw new RuntimeException('UC-001 relation profile aggregate read failed', 503);
            }
            $counts[$table] = Uc001LegacyRelationProfile::verifyCounts(compact(
                'total', 'null', 'empty', 'zero', 'positive', 'overflow', 'malformed'
            ));
        } finally {
            $connection->closeStmt();
        }
    }

    $types = [];
    foreach (Uc001LegacyRelationProfile::columns() as $table => $column) {
        $stmt = $connection->prepare(Uc001LegacyRelationProfile::metadataSql());
        try {
            if ($stmt->bind_param('ss', $table, $column) !== true
                || $stmt->execute() !== true || $stmt->store_result() !== true
                || $stmt->num_rows !== 1 || $stmt->bind_result($type, $nullable) !== true
                || $stmt->fetch() !== true) {
                throw new RuntimeException('UC-001 relation profile column metadata unavailable', 503);
            }
            $types[$table] = ['type' => (string) $type, 'nullable' => (string) $nullable];
        } finally {
            $connection->closeStmt();
        }
    }
    echo json_encode([
        'ok' => true,
        'source' => 'DEV_TEST_READ_ONLY_AGGREGATE',
        'environment' => getenv('SIF_ENV'),
        'rows' => $counts,
        'columns' => $types,
        'policy_status' => 'APPROVED_PENDING_DATA_VERIFICATION',
        'decision_id' => 'DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02',
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
} catch (Throwable $e) {
    // No SQL text, hostnames, credentials, or row identifiers are ever emitted.
    fwrite(STDERR, "UC-001 relation profile unavailable; no changes performed.\n");
    exit(1);
} finally {
    if (isset($connection->connexio) && $connection->connexio instanceof mysqli) {
        $connection->desconectarBD();
    }
}
