<?php
declare(strict_types=1);

// Read-only regression: actual WEB prepared connection, synthetic data only.
// Run from a DEV CLI with the normal private WEB environment loaded.
// No registration, mail, payment, invoice, DDL or DML is performed.
if (PHP_SAPI !== 'cli' || strtolower(trim((string) getenv('SIF_ENV'))) !== 'development'
    || getenv('WEB_DB_NAME') !== 'web_dev') {
    exit(2);
}
require_once __DIR__ . '/../app/ConnexioBBDD_PreparedStatment.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$connection = new ConnexioBBDDSTMT();
try {
    $connection->connectarBD();
    if ($connection->connexio->character_set_name() !== 'utf8mb4') {
        throw new RuntimeException('Unexpected connection charset');
    }
    $schema = $connection->connexio->query(
        "SELECT CHARACTER_SET_NAME FROM information_schema.COLUMNS "
        . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inscripcions' AND COLUMN_NAME = 'ADRECA'"
    )->fetch_assoc();
    if (($schema['CHARACTER_SET_NAME'] ?? null) !== 'utf8mb4') {
        throw new RuntimeException('Unexpected enrollment address column charset');
    }
    $stmt = $connection->prepare('SELECT CAST(? AS CHAR CHARACTER SET utf8mb4), HEX(?)');
    $fixture = '';
    $stmt->bind_param('ss', $fixture, $fixture);
    $fixtures = [
        "Carrer Exemple 84 1\u{2070} 2\u{00AA}",
        "Carrer Exemple 84 1\u{00BA} 2\u{00AA}",
        "Carrer de l'Hospital",
        "Carrer de l\u{2019}Hospital",
        "Carrer Paral\u{00B7}lel, \u{00E0}, \u{0141}, \u{00F8}",
        "Carrer Exemple \u{0065}\u{0301}",
        "Carrer Exemple \u{1F600}",
    ];
    foreach ($fixtures as $fixture) {
        $stmt->execute();
        $stmt->bind_result($returned, $hex);
        if (!$stmt->fetch() || $returned !== $fixture || $hex !== strtoupper(bin2hex($fixture))) {
            throw new RuntimeException('Unicode roundtrip mismatch');
        }
        $stmt->free_result();
    }
    $connection->closeStmt();
    echo 'PASS: ' . count($fixtures) . " UTF-8 prepared roundtrips and ADRECA charset\n";
} catch (Throwable $failure) {
    fwrite(STDERR, "FAIL: WEB Unicode regression (" . get_class($failure) . ")\n");
    exit(1);
} finally {
    if ($connection->connexio instanceof mysqli) {
        $connection->connexio->close();
    }
}
