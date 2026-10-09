<?php
/** Només CLI; no llegir dades de persones, factures ni secrets. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require_once dirname(__DIR__) . '/Uc108LegacySchemaReadiness.php';
if (getenv('UC108_SCHEMA_ACK') !== 'READ_ONLY') {
    fwrite(STDERR, "Required: UC108_SCHEMA_ACK=READ_ONLY\n");
    exit(2);
}
$dsn = getenv('UC108_SCHEMA_DSN');
$user = getenv('UC108_SCHEMA_USER');
$password = getenv('UC108_SCHEMA_PASS');
if (!is_string($dsn) || !str_starts_with($dsn, 'mysql:') || !is_string($user) || $user === '' || !is_string($password)) {
    fwrite(STDERR, "MySQL DSN/user/password environment not configured\n");
    exit(2);
}
try {
    $db = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $names = Uc108LegacySchemaReadiness::tableNames();
    $placeholders = implode(',', array_fill(0, count($names), '?'));
    $queries = [
        'tables' => "SELECT TABLE_NAME, ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($placeholders)",
        'columns' => "SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($placeholders)",
        'indexes' => "SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($placeholders)",
    ];
    $results = [];
    foreach ($queries as $name => $sql) {
        $stmt = $db->prepare($sql);
        $stmt->execute($names);
        $results[$name] = $stmt->fetchAll();
    }
    echo json_encode(
        Uc108LegacySchemaReadiness::evaluate($results['tables'], $results['columns'], $results['indexes']),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ), "\n";
} catch (Throwable $e) {
    // Do not print exception messages: DSN, credentials, and server details
    // must not be echoed in stdout/stderr or CI logs.
    fwrite(STDERR, "UC-108 schema inventory unavailable; check connection/privileges securely\n");
    exit(3);
}
