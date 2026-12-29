<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Service\FiscalQueueSnapshotVerifier;
use Prisma\Sif\Exception\SifException;

function fixture(): PDO
{
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE factura_registres (ID INTEGER, UUID_FACTURA TEXT, FISCAL_ORDER INTEGER, HASH_FACT TEXT,
        HASH_FACT_ANT TEXT, PAYLOAD_JSON TEXT, ESTAT_AEAT TEXT, AEAT_RESPONSE_JSON TEXT)');
    $db->exec('CREATE TABLE fiscal_queue (ID INTEGER, UUID_FACTURA TEXT, STATUS TEXT, ATTEMPTS INTEGER, PAYLOAD_JSON TEXT)');
    $db->exec('CREATE TABLE aeat_submission_attempt (ID INTEGER, UUID_ATTEMPT TEXT, FACTURA_REGISTRE_ID INTEGER,
        FISCAL_QUEUE_ID INTEGER, ATTEMPT_NO INTEGER, STATUS TEXT, RESPONSE_JSON TEXT, RESPONSE_CODE TEXT, RESPONSE_CSV TEXT)');
    $previous = null;
    for ($i = 1; $i <= 3; ++$i) {
        $uuid = 'fixture-invoice-' . $i;
        $payload = ['uuid_factura' => $uuid, 'fiscal_order' => $i, 'trace' => 'PRIVATE_FIXTURE_' . $i];
        $digest = (new HashCalculator())->calculate($payload, $previous);
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $response = $i === 1 ? '{"estado_registro":"Correcto","csv":"PRIVATE_CSV"}' : null;
        $db->prepare('INSERT INTO factura_registres VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$i, $uuid, $i, $digest, $previous, $json, $i === 1 ? 'ACCEPTED' : 'PENDING', $response]);
        $db->prepare('INSERT INTO fiscal_queue VALUES (?, ?, ?, ?, ?)')
            ->execute([$i, $uuid, ['SENT', 'PENDING', 'RETRY'][$i - 1], $i === 2 ? 0 : 1, $json]);
        $previous = $digest;
    }
    $db->exec("INSERT INTO aeat_submission_attempt VALUES
        (1,'PRIVATE_ATTEMPT_1',1,1,1,'ACCEPTED','{\"estado_registro\":\"Correcto\",\"csv\":\"PRIVATE_CSV\"}','Correcto','PRIVATE_CSV'),
        (2,'PRIVATE_ATTEMPT_2',3,3,1,'FAILED',NULL,NULL,NULL)");
    return $db;
}

function report(PDO $db): array
{
    $db->beginTransaction();
    try {
        return (new FiscalQueueSnapshotVerifier())->verify($db);
    } finally {
        $db->rollBack();
    }
}

function same(mixed $expect, mixed $actual): void
{
    if ($expect !== $actual) {
        throw new RuntimeException('unexpected result: ' . json_encode($actual));
    }
}

function issue(array $report, string $code): void
{
    same('FAIL', $report['status']);
    same(false, $report['bindings_verified']);
    same(true, in_array($code, array_column($report['issues'], 'code'), true));
}

$tests = [
    'exact queues incl pending and retry, terminal attempt' => function (): void {
        $db = fixture();
        $r = report($db);
        same('PASS', $r['status']);
        same(true, $r['bindings_verified']);
        same(3, $r['record_count']);
        same(3, $r['queue_count']);
        same(2, $r['attempt_count']);
        same(1, $r['queue_states']['PENDING']);
        same(1, $r['queue_states']['SENT']);
        same(false, $r['remote_acceptance_proven']);
        same(false, str_contains(json_encode($r), 'PRIVATE_'));
        same('PASS', report($db)['status']);
    },
    'queue deleted' => function (): void {
        $db = fixture(); $db->exec('DELETE FROM fiscal_queue WHERE ID=2');
        issue(report($db), 'RECORD_WITHOUT_EXACT_QUEUE');
    },
    'duplicate queue for same order' => function (): void {
        $db = fixture(); $db->exec('INSERT INTO fiscal_queue SELECT 20, UUID_FACTURA, STATUS, ATTEMPTS, PAYLOAD_JSON FROM fiscal_queue WHERE ID=2');
        issue(report($db), 'RECORD_WITH_MULTIPLE_QUEUES');
    },
    'orphan queue' => function (): void {
        $db = fixture(); $db->exec('DELETE FROM factura_registres WHERE ID=2');
        issue(report($db), 'QUEUE_RECORD_BINDING_INVALID');
    },
    'malformed payload' => function (): void {
        $db = fixture(); $db->exec("UPDATE fiscal_queue SET PAYLOAD_JSON='broken' WHERE ID=2");
        issue(report($db), 'QUEUE_RECORD_BINDING_INVALID');
    },
    'changed payload with same UUID and order' => function (): void {
        $db = fixture(); $db->exec("UPDATE fiscal_queue SET PAYLOAD_JSON='{\"uuid_factura\":\"fixture-invoice-2\",\"fiscal_order\":2,\"trace\":\"tampered\"}' WHERE ID=2");
        issue(report($db), 'QUEUE_PAYLOAD_HASH_MISMATCH');
    },
    'wrong chain digest in immutable record' => function (): void {
        $db = fixture(); $db->exec("UPDATE factura_registres SET HASH_FACT='" . str_repeat('0',64) . "' WHERE ID=2");
        issue(report($db), 'QUEUE_PAYLOAD_HASH_MISMATCH');
    },
    'wrong owner even with valid original payload' => function (): void {
        $db = fixture(); $db->exec("UPDATE fiscal_queue SET UUID_FACTURA='other' WHERE ID=2");
        issue(report($db), 'QUEUE_RECORD_BINDING_INVALID');
    },
    'sent without accepted evidence' => function (): void {
        $db = fixture(); $db->exec("UPDATE fiscal_queue SET STATUS='SENT' WHERE ID=2");
        issue(report($db), 'SENT_WITHOUT_ACCEPTED_RECORD_RESPONSE');
    },
    'attempt wrong record or queue' => function (): void {
        $db = fixture(); $db->exec('UPDATE aeat_submission_attempt SET FISCAL_QUEUE_ID=2 WHERE ID=1');
        issue(report($db), 'ATTEMPT_BINDING_INVALID_OR_DUPLICATED');
    },
    'contradictory terminal response' => function (): void {
        $db = fixture(); $db->exec("UPDATE aeat_submission_attempt SET RESPONSE_CODE='Incorrecto' WHERE ID=1");
        issue(report($db), 'ATTEMPT_TERMINAL_RESPONSE_INCONSISTENT');
    },
    'missing historic terminal attempt requires review' => function (): void {
        $db = fixture(); $db->exec('DELETE FROM aeat_submission_attempt WHERE ID=1');
        $r = report($db); same('REVIEW', $r['status']); same(true, $r['bindings_verified']);
        same(1, $r['attention']['TERMINAL_ATTEMPT_EVIDENCE_MISSING']);
    },
    'uncertain result cannot be auto-retried' => function (): void {
        $db = fixture(); $db->exec("UPDATE fiscal_queue SET STATUS='REVIEW' WHERE ID=3");
        $db->exec("UPDATE aeat_submission_attempt SET STATUS='UNCERTAIN' WHERE ID=2");
        $r = report($db); same('REVIEW', $r['status']); same(1, $r['attention']['ATTEMPT_OUTCOME_UNCERTAIN']);
    },
    'terminal attempt without projection requires review' => function (): void {
        $db = fixture(); $db->exec("UPDATE aeat_submission_attempt SET STATUS='ACCEPTED', RESPONSE_JSON='{\"estado_registro\":\"Correcto\"}', RESPONSE_CODE='Correcto' WHERE ID=2");
        $r = report($db); same('REVIEW', $r['status']); same(1, $r['attention']['TERMINAL_ATTEMPT_NOT_PROJECTED']);
    },
    'missing snapshot fails closed' => function (): void {
        try { (new FiscalQueueSnapshotVerifier())->verify(fixture()); }
        catch (SifException $e) { same(503, $e->getCode()); return; }
        throw new RuntimeException('unavailable expected');
    },
    'missing table fails closed' => function (): void {
        $db = fixture(); $db->exec('DROP TABLE aeat_submission_attempt');
        try { report($db); }
        catch (SifException $e) { same(503, $e->getCode()); return; }
        throw new RuntimeException('unavailable expected');
    },
];

$failed = 0;
foreach ($tests as $name => $run) {
    try { $run(); echo "PASS $name\n"; }
    catch (Throwable $e) { ++$failed; echo "FAIL $name: " . $e->getMessage() . "\n"; }
}
echo (count($tests) - $failed) . ' PASS, ' . $failed . " FAIL (SQLite synthetic fixtures only)\n";
exit($failed === 0 ? 0 : 1);
