<?php

declare(strict_types=1);

/**
 * Explicit opt-in MySQL 8 WPS-03 race regression. Run ONLY on localhost with:
 * SIF_ENV=test RUN_COURSE_PROJECTION_MYSQL_RACE=1
 * SIF_RACE_SIF_DSN=mysql:host=127.0.0.1;dbname=sif_test_course_projection;charset=utf8mb4
 * SIF_RACE_WEB_DSN=mysql:host=127.0.0.1;dbname=web_test_course_projection;charset=utf8mb4
 * SIF_RACE_DB_USER / SIF_RACE_DB_PASSWORD
 *
 * These must be disposable test databases that already exist. This script
 * creates/resets fixture tables in them. Never run it against live schemas.
 */
require dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Service\CourseLegacyPaymentSyncService;

function checkRace(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

function connectRace(string $variable, string $expected): PDO
{
    checkRace(PHP_SAPI === 'cli'
        && getenv('SIF_ENV') === 'test'
        && getenv('RUN_COURSE_PROJECTION_MYSQL_RACE') === '1',
        'Explicit CLI/test opt-in required');
    $dsn = (string) getenv($variable);
    checkRace(str_starts_with($dsn, 'mysql:'), 'MySQL DSN required');
    $options = [];
    foreach (explode(';', substr($dsn, 6)) as $part) {
        $pair = explode('=', $part, 2);
        if (count($pair) === 2) {
            $options[strtolower(trim($pair[0]))] = trim($pair[1]);
        }
    }
    checkRace(($options['dbname'] ?? '') === $expected
        && in_array($options['host'] ?? '', ['127.0.0.1', 'localhost'], true),
        'Unsafe DB or host');
    $db = new PDO($dsn, (string) getenv('SIF_RACE_DB_USER'),
        (string) getenv('SIF_RACE_DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    checkRace($db->query('SELECT DATABASE()')->fetchColumn() === $expected,
        'Unexpected connected database');
    return $db;
}

function paymentRace(PDO $web): string
{
    return (string) $web->query(
        'SELECT PAGAMENT FROM inscripcions WHERE ID = 910007'
    )->fetchColumn();
}

$sif = connectRace('SIF_RACE_SIF_DSN', 'sif_test_course_projection');
$web = connectRace('SIF_RACE_WEB_DSN', 'web_test_course_projection');

if (($argv[1] ?? '') === '--child') {
    echo "START\n";
    flush();
    $result = (new CourseLegacyPaymentSyncService())->sync(
        $sif, $web, 910008, 910007, 'synthetic-uuid', 'TEST/1'
    );
    echo 'DONE ' . $result['projected_payment'] . "\n";
    flush();
    exit(0);
}

checkRace(function_exists('proc_open'), 'Requires proc_open to spawn worker');
$sif->exec('CREATE TABLE IF NOT EXISTS payment_transaction (
    ID BIGINT PRIMARY KEY AUTO_INCREMENT,
    IDPAG INT NOT NULL, ESTAT VARCHAR(20) NOT NULL,
    TIPUS_MOVIMENT VARCHAR(20) NOT NULL, IMPORT DECIMAL(12,2) NOT NULL
) ENGINE=InnoDB');
$q = chr(96);
$web->exec('CREATE TABLE IF NOT EXISTS inscripcions (
    ID INT PRIMARY KEY, IDPAG INT NOT NULL,
    A_PAGAR DECIMAL(12,2) NOT NULL, PAGAMENT DECIMAL(12,2) NOT NULL,
    FRACCIO VARCHAR(10) NULL, ' . $q . 'INSC CURS' . $q . ' VARCHAR(10) NULL,
    ' . $q . 'DATA PAG' . $q . ' DATETIME NULL, OBSERVACIONS TEXT NULL
) ENGINE=InnoDB');
$sif->exec('DELETE FROM payment_transaction');
$web->exec('DELETE FROM inscripcions');
$web->exec("INSERT INTO inscripcions (ID, IDPAG, A_PAGAR, PAGAMENT)
    VALUES (910007, 910008, 120.00, 0.00)");
$sif->exec("INSERT INTO payment_transaction (IDPAG, ESTAT, TIPUS_MOVIMENT, IMPORT)
    VALUES (910008, 'CONFIRMED', 'CHARGE', 50.00)");

// First, reproduce the old unprotected interleaving using two live sessions:
// A reads 50; B writes updated 100; A's old stale UPDATE then publishes 50.
$aSif = connectRace('SIF_RACE_SIF_DSN', 'sif_test_course_projection');
$aWeb = connectRace('SIF_RACE_WEB_DSN', 'web_test_course_projection');
$stale = (string) $aSif->query("SELECT COALESCE(SUM(IMPORT), 0)
    FROM payment_transaction WHERE IDPAG = 910008 AND ESTAT = 'CONFIRMED'"
)->fetchColumn();
checkRace($stale === '50.00', 'Fixture did not start at 50');
$sif->exec("INSERT INTO payment_transaction (IDPAG, ESTAT, TIPUS_MOVIMENT, IMPORT)
    VALUES (910008, 'CONFIRMED', 'CHARGE', 50.00)");
(new CourseLegacyPaymentSyncService())->sync(
    $sif, $web, 910008, 910007, 'synthetic-uuid', 'TEST/1'
);
checkRace(paymentRace($web) === '100.00', 'Newer 100 balance missing');
$aWeb->prepare('UPDATE inscripcions SET PAGAMENT = ? WHERE ID = 910007')
    ->execute([$stale]); // Simulates A's OLD non-serialized projection.
checkRace(paymentRace($web) === '50.00', 'Old stale overwrite not reproduced');
echo "OLD CODE: 100.00 overwritten with stale 50.00\n";

// Now prove the real mutex excludes a second MySQL session and that a
// separately spawned worker re-reads 100 only AFTER it acquires that mutex.
$web->exec('UPDATE inscripcions SET PAGAMENT = 0.00 WHERE ID = 910007');
$lockName = 'SIF.CURS.' . substr(hash('sha256', '910007'), 0, 40);
$acquire = $aSif->prepare('SELECT GET_LOCK(?, 10)');
$acquire->execute([$lockName]);
checkRace((int) $acquire->fetchColumn() === 1, 'Cannot acquire test mutex');

$proc = proc_open([PHP_BINARY, __FILE__, '--child'], [
    0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
], $pipes);
if (!is_resource($proc)) {
    $aSif->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    throw new RuntimeException('Cannot start child worker');
}
fclose($pipes[0]);
try {
    checkRace(trim((string) fgets($pipes[1])) === 'START',
        'Child worker did not start');
    $probe = $sif->prepare('SELECT GET_LOCK(?, 0)');
    $probe->execute([$lockName]);
    checkRace((int) $probe->fetchColumn() === 0,
        'Other MySQL connection bypassed settlement mutex');
    checkRace(paymentRace($web) === '0.00', 'Worker wrote before lock release');
} finally {
    $release = $aSif->prepare('SELECT RELEASE_LOCK(?)');
    $release->execute([$lockName]);
    checkRace((int) $release->fetchColumn() === 1, 'Test mutex release failed');
}
$stdout = (string) stream_get_contents($pipes[1]);
$stderr = (string) stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$status = proc_close($proc);
checkRace($status === 0 && str_contains($stdout, 'DONE 100.00'),
    'Child projection failed: ' . substr($stderr, 0, 1000));
checkRace(paymentRace($web) === '100.00', 'New projection became stale');
checkRace((int) $sif->query('SELECT COUNT(*) FROM payment_transaction')
    ->fetchColumn() === 2, 'Projection unexpectedly created economic movements');
echo "FIXED CODE: independent worker held until lock release; WEB = 100.00\n";
