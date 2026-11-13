<?php
declare(strict_types=1);

/**
 * Scheduling-only terminal AEAT rejection continuation, synthetic SQLite.
 * No real AEAT delivery, live database, MySQL advisory locks or FTP.
 */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Repository\{FiscalQueueSchedulingHead, FiscalQueueMetricsRepository};
use Prisma\Sif\Service\AeatQueueOperationalAlerts;
use Prisma\Sif\Tests\Support\SubsanationDatabase;

if (!extension_loaded('pdo_sqlite') || !extension_loaded('mbstring') || !class_exists(\DOMDocument::class)) {
    echo "NO EXECUTAT: pdo_sqlite, mbstring and DOM are required.\n";
    exit(2);
}

function uRejectionEnv(callable $work): void
{
    $variables = [
        'SIF_ENV' => 'development',
        'SIF_AEAT_MODE' => 'test',
        'SIF_AEAT_REJECTED_CONTINUE_ENABLED' => '1',
        'SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED' => '1',
    ];
    $old = [];
    foreach ($variables as $name => $value) {
        $old[$name] = getenv($name);
        putenv($name . '=' . $value);
    }
    try { $work(); }
    finally {
        foreach ($old as $name => $value) {
            if ($value === false) putenv($name);
            else putenv($name . '=' . $value);
        }
    }
}

function uRejectionFixture(): SubsanationDatabase
{
    $db = new SubsanationDatabase('REJECTED');
    // A subsequent known, immutable terminal attempt. The earlier synthetic
    // attempt is deliberately retained to exercise latest-attempt selection.
    $db->setTerminal(1, 'REJECTED', ['error_code' => '1239']);
    $db->exec("UPDATE aeat_submission_attempt SET ERROR_CODE='1239'
        WHERE ID=(SELECT MAX(ID) FROM aeat_submission_attempt)");
    $db->exec("UPDATE fiscal_queue SET AEAT_ERROR_CODE='1239' WHERE ID=1");
    $db->exec("CREATE TABLE errors_verifactu (ID INTEGER PRIMARY KEY, IDEMPOTENCY_KEY TEXT,
        RESOURCE_TYPE TEXT, RESOURCE_ID TEXT, TIPUS_INCIDENCIA TEXT, ESTAT TEXT)");
    $db->exec("INSERT INTO errors_verifactu VALUES
        (1,'AEAT_REJECTED|QUEUE:1','FISCAL_QUEUE','1','AEAT_REJECTED','OPEN')");
    // Distinct later row is sufficient for the shared scheduling read model.
    // No attempt to claim or send this synthetic second invoice is made.
    $db->prepare('INSERT INTO fiscal_queue
        (UUID_FACTURA,IDEMPOTENCY_KEY,PAYLOAD_JSON,STATUS,ATTEMPTS) VALUES (?,?,?,?,?)')
        ->execute(['22222222-2222-4222-8222-222222222222', 'AEAT|SYNTHETIC-NEXT',
            '{}', 'PENDING', 0]);
    return $db;
}

function uRejectionSame(mixed $expected, mixed $actual, string $name): void
{
    if ($expected !== $actual) {
        throw new \RuntimeException($name . ' expected ' . json_encode($expected)
            . ', got ' . json_encode($actual));
    }
}

$cases = [];
$cases['feature gate OFF preserves blocked head'] = static function (): void {
    uRejectionEnv(static function (): void {
        putenv('SIF_AEAT_REJECTED_CONTINUE_ENABLED=0');
        $db = uRejectionFixture();
        uRejectionSame(1, (int) (new FiscalQueueSchedulingHead())->next($db)['ID'], 'FIFO head');
        $metrics = (new FiscalQueueMetricsRepository())->snapshot($db);
        uRejectionSame(1, $metrics['blocking_dead_letter'], 'blocking count');
        uRejectionSame(['DEAD_LETTER_THRESHOLD'],
            (new AeatQueueOperationalAlerts())->evaluate($metrics), 'blocked alert');
    });
};
$cases['known 1239 does not block later queue or resolve open incident'] = static function (): void {
    uRejectionEnv(static function (): void {
        $db = uRejectionFixture();
        $beforeQueue = $db->query('SELECT * FROM fiscal_queue ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
        $beforeRecord = $db->query('SELECT * FROM factura_registres')->fetchAll(PDO::FETCH_ASSOC);
        uRejectionSame(2, (int) (new FiscalQueueSchedulingHead())->next($db)['ID'], 'effective head');
        $metrics = (new FiscalQueueMetricsRepository())->snapshot($db);
        uRejectionSame(1, $metrics['counts']['DEAD_LETTER'], 'historical terminal count');
        uRejectionSame(0, $metrics['resolved_terminal'], 'no false fiscal resolution');
        uRejectionSame(1, $metrics['unresolved_dead_letter'], 'incident still unresolved');
        uRejectionSame(1, $metrics['continuable_rejections'], 'continuation only');
        uRejectionSame(0, $metrics['blocking_dead_letter'], 'no blocking terminal');
        uRejectionSame(2, $metrics['head']['queue_id'], 'metrics same FIFO head');
        uRejectionSame([], (new AeatQueueOperationalAlerts())->evaluate($metrics), 'no false blocking alert');
        uRejectionSame('OPEN', $db->query('SELECT ESTAT FROM errors_verifactu')->fetchColumn(), 'incident open');
        uRejectionSame('REJECTED', $db->query('SELECT ESTAT_AEAT FROM factura_registres WHERE ID=1')->fetchColumn(), 'AEAT unchanged');
        uRejectionSame($beforeQueue, $db->query('SELECT * FROM fiscal_queue ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC), 'queue immutable');
        uRejectionSame($beforeRecord, $db->query('SELECT * FROM factura_registres')->fetchAll(PDO::FETCH_ASSOC), 'record immutable');
    });
};
foreach ([
    'no open incident' => static fn (SubsanationDatabase $db) => $db->exec('DELETE FROM errors_verifactu'),
    'incident already dismissed' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE errors_verifactu SET ESTAT='DISMISSED'"),
    'unapproved error code' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE fiscal_queue SET AEAT_ERROR_CODE='1241' WHERE ID=1"),
    'attempt error mismatch' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE aeat_submission_attempt SET ERROR_CODE='1250' WHERE ID=2"),
    'duplicate response' => static function (SubsanationDatabase $db): void {
        $raw = $db->query('SELECT RESPONSE_JSON FROM aeat_submission_attempt WHERE ID=2')->fetchColumn();
        $response = json_decode((string) $raw, true, 64, JSON_THROW_ON_ERROR);
        $response['duplicate'] = true;
        $json = json_encode($response, JSON_THROW_ON_ERROR);
        $db->prepare('UPDATE aeat_submission_attempt SET RESPONSE_JSON=? WHERE ID=2')->execute([$json]);
        $db->prepare('UPDATE factura_registres SET AEAT_RESPONSE_JSON=? WHERE ID=1')->execute([$json]);
    },
    'conflicting immutable record' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE factura_registres SET HASH_FACT='tampered' WHERE ID=1"),
    'latest attempt uncertain' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE aeat_submission_attempt SET STATUS='UNCERTAIN' WHERE ID=2"),
    'uncertain review' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE fiscal_queue SET STATUS='REVIEW' WHERE ID=1"),
    'missing evidence anchor' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE aeat_submission_attempt SET EVIDENCE_RESPONSE_SHA256=NULL WHERE ID=2"),
    'wrong endpoint environment' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE aeat_submission_attempt SET ENVIRONMENT='production' WHERE ID=2"),
] as $name => $damage) {
    $cases[$name . ' remains blocking'] = static function () use ($damage): void {
        uRejectionEnv(static function () use ($damage): void {
            $db = uRejectionFixture();
            $damage($db);
            uRejectionSame(1, (int) (new FiscalQueueSchedulingHead())->next($db)['ID'], 'blocked head');
        });
    };
}
$cases['global AEAT HOLD remains active after safe terminal'] = static function (): void {
    uRejectionEnv(static function (): void {
        $db = uRejectionFixture();
        $db->exec("UPDATE aeat_worker_state SET NEXT_SEND_AT='9999-12-31 23:59:59' WHERE ID=1");
        $metrics = (new FiscalQueueMetricsRepository())->snapshot($db);
        uRejectionSame(['AEAT_FLOW_CONTROL_HOLD'],
            (new AeatQueueOperationalAlerts())->evaluate($metrics), 'HOLD must remain');
    });
};
$cases['DEV toggle never authorizes PRE or PROD'] = static function (): void {
    uRejectionEnv(static function (): void {
        foreach (['preproduction','production'] as $environment) {
            putenv('SIF_ENV=' . $environment);
            uRejectionSame(1, (int) (new FiscalQueueSchedulingHead())->next(uRejectionFixture())['ID'], 'non-DEV blocked');
        }
    });
};
$cases['SQL read failure cannot authorize continuation'] = static function (): void {
    uRejectionEnv(static function (): void {
        $db = uRejectionFixture();
        $db->failPrepareContaining = 'SELECT ESTAT FROM errors_verifactu';
        $caught = false;
        try { (new FiscalQueueSchedulingHead())->next($db); }
        catch (\PDOException) { $caught = true; }
        uRejectionSame(true, $caught, 'SQL failure propagated');
    });
};

$passed = 0;
foreach ($cases as $name => $work) {
    try {
        $work();
        $passed++;
        echo "[PASS] $name\n";
    } catch (\Throwable $error) {
        echo "[FAIL] $name: {$error->getMessage()}\n";
    }
}
echo "Cases: $passed/" . count($cases) . " (synthetic SQLite only; real AEAT/MySQL/FTP NOT EXECUTED)\n";
exit($passed === count($cases) ? 0 : 1);
