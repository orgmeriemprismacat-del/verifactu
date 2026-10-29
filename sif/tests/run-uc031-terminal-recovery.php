<?php
declare(strict_types=1);

/**
 * UC031 terminal recovery: real approval, execution and certificate verification
 * against an in-memory SQLite fixture. No environment configuration, migration,
 * network, AEAT, worker transport or external database is used. SQLite does not
 * establish MySQL row/advisory locking, isolation or concurrent claim safety.
 */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Aeat\{FiscalMapper, RecordFactory, RegistrationSnapshot};
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{FiscalQueueRepository, FiscalQueueSchedulingHead,
    FiscalQueueTerminalResolutionRepository, FiscalRecordRepository};
use Prisma\Sif\Service\{FiscalRecordUc074Fingerprint, FiscalSubsanationWorkflow, PayloadIdempotencyValidator};
use Prisma\Sif\Tests\Support\SubsanationDatabase;

if (!extension_loaded('pdo_sqlite') || !extension_loaded('mbstring') || !class_exists(DOMDocument::class)) {
    echo "NO EXECUTAT: PDO SQLite, mbstring and DOM are required.\n";
    exit(2);
}

function u31tSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': expected ' . json_encode($expected)
            . ', got ' . json_encode($actual));
    }
}

function u31tActor(): array
{
    return ['actor_id' => 'synthetic-terminal-reviewer',
        'request_id' => 'synthetic-terminal-transport', 'roles' => ['FACTURACIO']];
}

function u31tWorkflow(SubsanationDatabase $db): FiscalSubsanationWorkflow
{
    return new FiscalSubsanationWorkflow($db,
        ['env' => 'test', 'fiscal_correction' => ['policy_version' => 'test-policy-v1']],
        ['approval_enabled' => true, 'execution_enabled' => true,
            'approval_roles' => ['FACTURACIO'], 'execution_roles' => ['FACTURACIO'],
            'allowed_record_types' => ['SUBSANACIO'],
            'subsanacio_reason_codes' => ['TEST_REGISTRATION_ERROR']]);
}

function u31tApprove(SubsanationDatabase $db, string $kind = 'SIN_REGISTRO_PREVIO', string $suffix = '001'): array
{
    $request = ['action' => 'preview_record', 'uuid_factura' => $db->uuid,
        'record_type' => 'SUBSANACIO', 'input' => ['reason' => 'TEST_REGISTRATION_ERROR',
            'reference' => 'TEST-UC031-TERMINAL-' . $suffix, 'subsanation_kind' => $kind]];
    $preview = u31tWorkflow($db)->handle(u31tActor(), $request);
    $approved = u31tWorkflow($db)->handle(u31tActor(), array_replace($request,
        ['action' => 'approve_record', 'approval_request_id' => 'test-terminal-approval-' . $suffix,
            'expected_proposal_fingerprint' => $preview['proposal_fingerprint'],
            'approval_evidence' => ['legal_basis' => 'Synthetic approved registration-only correction',
                'business_facts' => 'Issued invoice remains immutable; correct its frozen registration text']]));
    return ['action' => 'execute_record', 'uuid_factura' => $db->uuid,
        'record_type' => 'SUBSANACIO', 'classification_event_uuid' => $approved['decision_event_uuid']];
}

function u31tExecute(SubsanationDatabase $db, string $kind = 'SIN_REGISTRO_PREVIO', string $suffix = '001'): array
{
    $request = u31tApprove($db, $kind, $suffix);
    $result = u31tWorkflow($db)->handle(u31tActor(), $request);
    u31tSame('QUEUED', $result['state'], 'real workflow execution state');
    return ['request' => $request, 'result' => $result];
}

function u31tRow(SubsanationDatabase $db, string $table, int $id): array
{
    $query = $db->prepare('SELECT * FROM ' . $table . ' WHERE ID=?');
    $query->execute([$id]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) throw new RuntimeException('Missing synthetic row ' . $table . '/' . $id);
    return $row;
}

function u31tEvents(SubsanationDatabase $db, string $action): array
{
    $query = $db->prepare('SELECT * FROM sif_audit_event WHERE ACTION=? ORDER BY ID');
    $query->execute([$action]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function u31tCertificate(SubsanationDatabase $db): array
{
    $events = u31tEvents($db, FiscalQueueTerminalResolutionRepository::ACTION);
    if (count($events) !== 1) throw new RuntimeException('Expected one real terminal certificate');
    return $events[0];
}

function u31tChangeEvent(SubsanationDatabase $db, string $action, callable $change): void
{
    $events = u31tEvents($db, $action);
    if (count($events) !== 1) throw new RuntimeException('Expected unique event for mutation');
    $data = json_decode($events[0]['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
    $change($data);
    $db->prepare('UPDATE sif_audit_event SET CHANGESET_JSON=? WHERE ID=?')
        ->execute([json_encode($data, JSON_THROW_ON_ERROR), $events[0]['ID']]);
}

function u31tClaim(SubsanationDatabase $db): ?array
{
    $db->beginTransaction();
    try {
        $result = (new FiscalQueueRepository())->claimNext($db, 3);
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function u31tBlocked(SubsanationDatabase $db, int $id = 1): void
{
    $head = (new FiscalQueueSchedulingHead())->next($db);
    u31tSame($id, isset($head['ID']) ? (int) $head['ID'] : null, 'unresolved FIFO head');
    u31tSame(null, u31tClaim($db), 'unresolved head must not be claimed or skipped');
}

function u31tDurableSnapshot(SubsanationDatabase $db): array
{
    $snapshot = [];
    foreach (['factura', 'factura_registres', 'fiscal_queue', 'fiscal_chain_state',
        'factura_registre_control', 'sif_audit_event', 'aeat_submission_attempt', 'aeat_worker_state'] as $table) {
        $snapshot[$table] = $db->query('SELECT * FROM ' . $table)->fetchAll(PDO::FETCH_ASSOC);
    }
    return $snapshot;
}

/** Adds another synthetic invoice via the canonical record repository and hash chain. */
function u31tOtherInvoice(SubsanationDatabase $db): array
{
    $uuid = '22222222-2222-4222-8222-222222222222';
    $invoice = $db->query('SELECT * FROM factura')->fetch(PDO::FETCH_ASSOC);
    $invoice['UUID_FACTURA'] = $uuid;
    $invoice['NUM_VISIBLE'] = 'B2026/000002';
    $invoice['ESTAT_AEAT'] = 'PENDING';
    $columns = array_keys($invoice);
    $db->prepare('INSERT INTO factura (' . implode(',', $columns) . ') VALUES ('
        . implode(',', array_fill(0, count($columns), '?')) . ')')->execute(array_values($invoice));
    $original = json_decode(u31tRow($db, 'factura_registres', 1)['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR);
    $snapshot = $original['fiscal_snapshot'];
    $snapshot['invoice']['number'] = $invoice['NUM_VISIBLE'];
    $mapped = (new FiscalMapper())->map($snapshot);
    $chain = $db->query('SELECT * FROM fiscal_chain_state WHERE ID=1')->fetch(PDO::FETCH_ASSOC);
    $previous = (new RegistrationSnapshot())->previous($db, $chain, true);
    $aeat = (new RecordFactory())->freeze('RegistroAlta', $mapped['aeat_header'], $mapped['aeat_fields'],
        $previous, new DateTimeImmutable('2026-10-02T12:00:00+02:00'));
    $payload = ['uuid_factura' => $uuid, 'num_visible' => $invoice['NUM_VISIBLE'],
        'record_type' => 'ALTA', 'type' => 'F1', 'fiscal_snapshot' => $snapshot,
        'fiscal_snapshot_sha256' => (new PayloadIdempotencyValidator())->calculateHash($snapshot), 'aeat' => $aeat];
    $db->beginTransaction();
    try {
        $result = (new FiscalRecordRepository(new HashCalculator()))->create(
            $db, $invoice, 'ALTA', 'TEST-UC031-OTHER-INVOICE', $payload, false);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    return $result;
}

$cases = [];
$cases['real approval and execution certify the correction; rejected history stays immutable'] = static function (): void {
    $db = new SubsanationDatabase();
    $before = [u31tRow($db, 'fiscal_queue', 1), u31tRow($db, 'factura_registres', 1),
        $db->query('SELECT * FROM aeat_submission_attempt')->fetchAll(PDO::FETCH_ASSOC)];
    u31tExecute($db);
    $verified = (new FiscalQueueTerminalResolutionRepository())->assertForQueue($db, u31tRow($db, 'fiscal_queue', 1));
    u31tSame(2, $verified['successor_queue_id'], 'real certificate successor');
    u31tSame('APPROVED_CORRECTION_QUEUED', $verified['state'], 'certificate scope');
    u31tSame(2, (int) (new FiscalQueueSchedulingHead())->next($db)['ID'], 'next pending correction');
    u31tSame(['total' => 1, 'resolved' => 1, 'unresolved' => 0],
        (new FiscalQueueSchedulingHead())->terminalCounts($db), 'historical terminal counters');
    u31tSame($before, [u31tRow($db, 'fiscal_queue', 1), u31tRow($db, 'factura_registres', 1),
        $db->query('SELECT * FROM aeat_submission_attempt')->fetchAll(PDO::FETCH_ASSOC)], 'original terminal/evidence immutable');
    u31tSame(2, (int) u31tClaim($db)['ID'], 'canonical claim selects certified successor');
    u31tSame('DEAD_LETTER', u31tRow($db, 'fiscal_queue', 1)['STATUS'], 'claim preserves original dead letter');
};

$cases['approval without execution cannot resolve the terminal'] = static function (): void {
    $db = new SubsanationDatabase();
    u31tApprove($db);
    u31tSame(1, $db->countRows('sif_audit_event'), 'approval only');
    u31tSame(1, $db->countRows('fiscal_queue'), 'no correction before execution');
    u31tSame([], u31tEvents($db, FiscalQueueTerminalResolutionRepository::ACTION), 'no premature certificate');
    u31tBlocked($db);
};

$mutations = [
    'missing certificate' => static fn (SubsanationDatabase $db) => $db->exec("DELETE FROM sif_audit_event WHERE ACTION='FISCAL_QUEUE_TERMINAL_RESOLVED'"),
    'duplicate certificate' => static function (SubsanationDatabase $db): void {
        $event = u31tCertificate($db);
        unset($event['ID']);
        $event['UUID_EVENT'] = '33333333-3333-4333-8333-333333333333';
        $keys = array_keys($event);
        $db->prepare('INSERT INTO sif_audit_event (' . implode(',', $keys) . ') VALUES ('
            . implode(',', array_fill(0, count($keys), '?')) . ')')->execute(array_values($event));
    },
    'proof digest changed' => static fn (SubsanationDatabase $db) => u31tChangeEvent($db,
        FiscalQueueTerminalResolutionRepository::ACTION, static function (array &$data): void { $data['proof_sha256'] = str_repeat('0', 64); }),
    'successor points to original queue' => static fn (SubsanationDatabase $db) => u31tChangeEvent($db,
        FiscalQueueTerminalResolutionRepository::ACTION, static function (array &$data): void { $data['successor']['queue_id'] = 1; }),
    'successor identifier overflows' => static fn (SubsanationDatabase $db) => u31tChangeEvent($db,
        FiscalQueueTerminalResolutionRepository::ACTION, static function (array &$data): void { $data['successor']['queue_id'] = '99999999999999999999999999999'; }),
    'approval UUID changed' => static fn (SubsanationDatabase $db) => u31tChangeEvent($db,
        FiscalQueueTerminalResolutionRepository::ACTION, static function (array &$data): void { $data['approval_event_uuid'] = '44444444-4444-4444-8444-444444444444'; }),
    'approval failed' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE sif_audit_event SET RESULT='FAILED' WHERE ACTION='FISCAL_CORRECTION_CLASSIFIED'"),
    'approval command changed with a recomputed approval fingerprint' => static fn (SubsanationDatabase $db) => u31tChangeEvent($db,
        'FISCAL_CORRECTION_CLASSIFIED', static function (array &$data): void {
            $data['approved_record_input']['reference'] = 'ALTERED-APPROVED-REFERENCE';
            $data['request_fingerprint'] = (new FiscalRecordUc074Fingerprint())->calculate('SUBSANACIO', $data['approved_record_input']);
        }),
    'execution audit missing' => static fn (SubsanationDatabase $db) => $db->exec("DELETE FROM sif_audit_event WHERE ACTION='FISCAL_SUBSANATION_EXECUTED'"),
    'execution audit has another actor' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE sif_audit_event SET ACTOR_ID='other-operator' WHERE ACTION='FISCAL_SUBSANATION_EXECUTED'"),
    'execution result hash changed' => static fn (SubsanationDatabase $db) => u31tChangeEvent($db,
        'FISCAL_SUBSANATION_EXECUTED', static function (array &$data): void { $data['fiscal_record']['hash'] = str_repeat('0', 64); }),
    'correction control XML hash changed' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE factura_registre_control SET XML_HASH='invalid'"),
    'correction queue payload changed' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE fiscal_queue SET PAYLOAD_JSON='{}' WHERE ID=2"),
    'correction immutable hash changed' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE factura_registres SET HASH_FACT='invalid' WHERE ID=2"),
    'predecessor request hash changed' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE aeat_submission_attempt SET REQUEST_HASH='invalid' WHERE FISCAL_QUEUE_ID=1"),
    'predecessor response evidence changed' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE aeat_submission_attempt SET EVIDENCE_RESPONSE_SHA256='invalid' WHERE FISCAL_QUEUE_ID=1"),
    'predecessor latest terminal attempt changed' => static fn (SubsanationDatabase $db) => $db->setTerminal(1, 'REJECTED'),
    'technical dead letter with no known fiscal rejection' => static fn (SubsanationDatabase $db) => $db->exec("UPDATE factura_registres SET ESTAT_AEAT='PENDING' WHERE ID=1"),
];
foreach ($mutations as $name => $mutation) {
    $cases['invalid certificate blocks: ' . $name] = static function () use ($mutation): void {
        $db = new SubsanationDatabase();
        u31tExecute($db);
        $mutation($db);
        u31tSame(null, (new FiscalQueueTerminalResolutionRepository())->verified($db, u31tRow($db, 'fiscal_queue', 1)),
            'invalid certificate must not resolve terminal');
        u31tSame(['total' => 1, 'resolved' => 0, 'unresolved' => 1],
            (new FiscalQueueSchedulingHead())->terminalCounts($db), 'invalid terminal remains visible');
        u31tBlocked($db);
    };
}

$cases['A resolved, B pending, C correction preserves FIFO B before C'] = static function (): void {
    $db = new SubsanationDatabase();
    u31tOtherInvoice($db);
    u31tExecute($db);
    $certificate = (new FiscalQueueTerminalResolutionRepository())->assertForQueue($db, u31tRow($db, 'fiscal_queue', 1));
    u31tSame(3, $certificate['successor_queue_id'], 'certificate follows interleaved invoice');
    u31tSame(2, (int) (new FiscalQueueSchedulingHead())->next($db)['ID'], 'FIFO selects other invoice B');
    $claimed = u31tClaim($db);
    u31tSame(2, (int) $claimed['ID'], 'claim cannot jump to linked C');
    u31tSame('PENDING', u31tRow($db, 'fiscal_queue', 3)['STATUS'], 'C not claimed out of order');
};

$cases['A resolved, B unresolved dead letter, C correction remains blocked at B'] = static function (): void {
    $db = new SubsanationDatabase();
    u31tOtherInvoice($db);
    $db->setTerminal(2, 'REJECTED');
    u31tExecute($db);
    u31tBlocked($db, 2);
    u31tSame(['total' => 2, 'resolved' => 1, 'unresolved' => 1],
        (new FiscalQueueSchedulingHead())->terminalCounts($db), 'unresolved B is counted');
};

$cases['future RETRY of the correction blocks later pending work'] = static function (): void {
    $db = new SubsanationDatabase();
    u31tExecute($db);
    u31tOtherInvoice($db);
    $db->exec("UPDATE fiscal_queue SET STATUS='RETRY',ATTEMPTS=1,NEXT_RETRY_AT='9999-12-31 23:59:59' WHERE ID=2");
    $head = (new FiscalQueueSchedulingHead())->next($db);
    u31tSame(2, (int) $head['ID'], 'retry remains FIFO head');
    u31tSame(0, (int) $head['IS_DUE'], 'retry uses database clock');
    u31tSame(null, u31tClaim($db), 'future retry not claimable');
    u31tSame('PENDING', u31tRow($db, 'fiscal_queue', 3)['STATUS'], 'later work remains pending');
};

$cases['an unresolved terminal correction remains the next blocking obligation'] = static function (): void {
    $db = new SubsanationDatabase();
    u31tExecute($db);
    $db->setTerminal(2, 'REJECTED');
    u31tBlocked($db, 2);
    u31tSame(['total' => 2, 'resolved' => 1, 'unresolved' => 1],
        (new FiscalQueueSchedulingHead())->terminalCounts($db), 'a new rejection is not automatically resolved');
};

$cases['successive rejected corrections require and verify separate approved certificates'] = static function (): void {
    $db = new SubsanationDatabase();
    u31tExecute($db);
    $db->setTerminal(2, 'REJECTED');
    u31tExecute($db, 'SIN_REGISTRO_PREVIO', '002');
    u31tSame(2, count(u31tEvents($db, FiscalQueueTerminalResolutionRepository::ACTION)), 'one certificate per rejection');
    u31tSame(['total' => 2, 'resolved' => 2, 'unresolved' => 0],
        (new FiscalQueueSchedulingHead())->terminalCounts($db), 'both exact terminal links verify');
    u31tSame(3, (int) u31tClaim($db)['ID'], 'third immutable record is next');
};

$cases['ordinary correction of an accepted record creates no terminal certificate'] = static function (): void {
    $db = new SubsanationDatabase('ACCEPTED');
    u31tExecute($db, 'SUBSANACION');
    u31tSame([], u31tEvents($db, FiscalQueueTerminalResolutionRepository::ACTION), 'accepted original needs no bypass');
    u31tSame(2, (int) u31tClaim($db)['ID'], 'accepted original already left the active FIFO');
};

$cases['rejected subsanation with accepted history verifies S/S and its real approval'] = static function (): void {
    $db = new SubsanationDatabase('ACCEPTED');
    u31tExecute($db, 'SUBSANACION');
    $db->setTerminal(2, 'REJECTED');
    u31tExecute($db, 'SUBSANACION_RECHAZADA', '002');
    $verified = (new FiscalQueueTerminalResolutionRepository())->assertForQueue($db, u31tRow($db, 'fiscal_queue', 2));
    u31tSame(3, $verified['successor_queue_id'], 'S/S rejected correction certificate');
    $payload = json_decode(u31tRow($db, 'factura_registres', 3)['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR);
    u31tSame('S', $payload['aeat']['record']['RechazoPrevio'], 'remote registration still exists');
    u31tSame(3, (int) u31tClaim($db)['ID'], 'S/S successor claim');
};

$cases['changed accepted history invalidates the S/S certificate despite an unchanged rejected predecessor'] = static function (): void {
    $db = new SubsanationDatabase('ACCEPTED');
    u31tExecute($db, 'SUBSANACION');
    $db->setTerminal(2, 'REJECTED');
    u31tExecute($db, 'SUBSANACION_RECHAZADA', '002');
    $rejectedProofBefore = u31tRow($db, 'factura_registres', 2);
    $db->exec("UPDATE aeat_submission_attempt SET EVIDENCE_RESPONSE_SHA256='invalid' WHERE FISCAL_QUEUE_ID=1");
    u31tSame($rejectedProofBefore, u31tRow($db, 'factura_registres', 2), 'immediate predecessor remains untouched');
    u31tSame(null, (new FiscalQueueTerminalResolutionRepository())->verified($db, u31tRow($db, 'fiscal_queue', 2)),
        'remote presence must still be proved by the full accepted history');
    u31tBlocked($db, 2);
};

$cases['exact replay does not duplicate records, execution events or certificates'] = static function (): void {
    $db = new SubsanationDatabase();
    $executed = u31tExecute($db);
    $before = u31tDurableSnapshot($db);
    $replay = u31tWorkflow($db)->handle(u31tActor(), $executed['request']);
    u31tSame(true, $replay['idempotency_reused'], 'execution replay is explicit');
    u31tSame($executed['result']['fiscal_record']['hash'], $replay['fiscal_record']['hash'], 'same immutable correction');
    u31tSame($before, u31tDurableSnapshot($db), 'replay has no persistent side effects');
};

foreach (['execute_record', 'get_record'] as $action) {
    foreach (['missing', 'tampered'] as $corruption) {
        $cases[$action . ' denies a ' . $corruption . ' certificate without writes or backfill'] = static function () use ($action, $corruption): void {
            $db = new SubsanationDatabase();
            $executed = u31tExecute($db);
            if ($corruption === 'missing') {
                $db->exec("DELETE FROM sif_audit_event WHERE ACTION='FISCAL_QUEUE_TERMINAL_RESOLVED'");
            } else {
                u31tChangeEvent($db, FiscalQueueTerminalResolutionRepository::ACTION,
                    static function (array &$data): void { $data['proof_sha256'] = str_repeat('0', 64); });
            }
            $before = u31tDurableSnapshot($db);
            $denied = false;
            try {
                u31tWorkflow($db)->handle(u31tActor(), array_replace($executed['request'], ['action' => $action]));
            } catch (SifException $error) {
                $denied = $error->getCode() === 409;
            }
            u31tSame(true, $denied, 'new-protocol replay/status needs the durable terminal certificate');
            u31tSame($before, u31tDurableSnapshot($db), 'denial creates no replacement certificate, record or audit');
            u31tBlocked($db);
        };
    }
}

$cases['a terminal successor does not invalidate immutable replay or its predecessor certificate'] = static function (): void {
    $db = new SubsanationDatabase();
    $executed = u31tExecute($db);
    $db->setTerminal(2, 'ACCEPTED');
    $before = u31tDurableSnapshot($db);
    $replay = u31tWorkflow($db)->handle(u31tActor(), $executed['request']);
    u31tSame(true, $replay['idempotency_reused'], 'delivered result replay');
    u31tSame('DELIVERED', $replay['state'], 'current delivery state');
    u31tSame($before, u31tDurableSnapshot($db), 'terminal replay does not write');
    u31tSame(null, (new FiscalQueueSchedulingHead())->next($db), 'resolved original and sent successor leave no obligation');
};

$cases['certificate write failure rolls back record, queue, chain, control and execution audit'] = static function (): void {
    $db = new SubsanationDatabase();
    $request = u31tApprove($db);
    $before = u31tDurableSnapshot($db);
    $db->exec("CREATE TRIGGER uc031_certificate_failure BEFORE INSERT ON sif_audit_event
        WHEN NEW.ACTION='FISCAL_QUEUE_TERMINAL_RESOLVED'
        BEGIN SELECT RAISE(ABORT, 'synthetic certificate write failure'); END");
    $failed = false;
    try { u31tWorkflow($db)->handle(u31tActor(), $request); }
    catch (PDOException $error) { $failed = str_contains($error->getMessage(), 'synthetic certificate write failure'); }
    u31tSame(true, $failed, 'original certificate persistence error is preserved, not mislabeled as duplicate success');
    u31tSame(false, $db->inTransaction(), 'writer rolled back transaction');
    u31tSame($before, u31tDurableSnapshot($db), 'all correction effects rolled back; approval preserved');
    u31tBlocked($db);
    $db->exec('DROP TRIGGER uc031_certificate_failure');
    $recovered = u31tWorkflow($db)->handle(u31tActor(), $request);
    u31tSame(false, $recovered['idempotency_reused'], 'retry performs the single missing execution');
    u31tSame(1, count(u31tEvents($db, FiscalQueueTerminalResolutionRepository::ACTION)), 'exactly one durable certificate after recovery');
};

$cases['silent PDO certificate write failure still rolls back the complete correction graph'] = static function (): void {
    $db = new SubsanationDatabase();
    $request = u31tApprove($db);
    $before = u31tDurableSnapshot($db);
    $db->exec("CREATE TRIGGER uc031_certificate_failure BEFORE INSERT ON sif_audit_event
        WHEN NEW.ACTION='FISCAL_QUEUE_TERMINAL_RESOLVED'
        BEGIN SELECT RAISE(ABORT, 'synthetic silent certificate write failure'); END");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
    $failed = false;
    try { u31tWorkflow($db)->handle(u31tActor(), $request); }
    catch (SifException $error) { $failed = $error->getCode() === 503; }
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    u31tSame(true, $failed, 'silent failed INSERT is surfaced by the canonical audit repository');
    u31tSame(false, $db->inTransaction(), 'silent error transaction rolled back');
    u31tSame($before, u31tDurableSnapshot($db), 'silent failed certificate creates no partial graph');
    u31tBlocked($db);
};

foreach (['sif_audit_event', 'aeat_submission_attempt'] as $table) {
    $cases['silent PDO read failure in ' . $table . ' cannot skip or claim the rejected head'] = static function () use ($table): void {
        $db = new SubsanationDatabase();
        u31tExecute($db);
        $before = u31tDurableSnapshot($db);
        // Rename only an in-memory fixture table to force prepare()=false;
        // this is neither an environment migration nor a mocked verifier.
        $db->exec('ALTER TABLE ' . $table . ' RENAME TO uc031_unavailable_table');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        try {
            // The shared selector now preserves infrastructure failures instead
            // of reporting a normal missing/invalid-certificate head. None of
            // these callers may return an apparently successful read or claim.
            foreach ([
                'head' => static fn () => (new FiscalQueueSchedulingHead())->next($db),
                'counters' => static fn () => (new FiscalQueueSchedulingHead())->terminalCounts($db),
                'claim' => static fn () => u31tClaim($db),
            ] as $boundary => $work) {
                $unavailable = false;
                try { $work(); }
                catch (RuntimeException $error) {
                    if ($error instanceof SifException) throw $error;
                    $unavailable = str_contains($error->getMessage(), 'query failed');
                }
                catch (Error $error) {
                    // The integrated UC031 reader still delegates a failed PDO
                    // prepare directly; its technical error must now escape.
                    $unavailable = preg_match('/execute\(\) on (?:false|bool)\b/', $error->getMessage()) === 1;
                }
                u31tSame(true, $unavailable, $boundary . ' preserves the SQL failure instead of false absence/readiness');
                u31tSame(false, $db->inTransaction(), 'failed claim leaves no open transaction');
            }
        } finally {
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db->exec('ALTER TABLE uc031_unavailable_table RENAME TO ' . $table);
        }
        u31tSame($before, u31tDurableSnapshot($db), 'silent read failure caused no persistent mutation');
    };
}

$cases['certificate read SQL failure propagates without a claim or silent skip'] = static function (): void {
    $db = new SubsanationDatabase();
    u31tExecute($db);
    $before = u31tDurableSnapshot($db);
    $db->failPrepareContaining = 'SELECT * FROM sif_audit_event';
    $failed = false;
    try { (new FiscalQueueSchedulingHead())->next($db); }
    catch (PDOException $error) { $failed = str_contains($error->getMessage(), 'Injected SQL boundary failure'); }
    $db->failPrepareContaining = null;
    u31tSame(true, $failed, 'technical read error is not a missing-certificate success');
    u31tSame($before, u31tDurableSnapshot($db), 'technical read failure leaves all state unchanged');
};

$cases['certificate verification is read-only and preserves the global HOLD'] = static function (): void {
    $db = new SubsanationDatabase();
    $db->exec("UPDATE aeat_worker_state SET NEXT_SEND_AT='9999-12-31 23:59:59' WHERE ID=1");
    u31tExecute($db);
    $before = u31tDurableSnapshot($db);
    $db->executedSql = [];
    (new FiscalQueueSchedulingHead())->next($db);
    (new FiscalQueueSchedulingHead())->terminalCounts($db);
    foreach ($db->executedSql as $sql) {
        if (preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE|GET_LOCK|RELEASE_LOCK)\b/i', $sql)) {
            throw new RuntimeException('Read-only scheduling inspection emitted a mutation or lock');
        }
    }
    u31tSame($before, u31tDurableSnapshot($db), 'verification preserves global HOLD and history');
};

$passed = $failed = 0;
foreach ($cases as $name => $case) {
    try { $case(); echo '[PASS] ' . $name . PHP_EOL; $passed++; }
    catch (Throwable $error) {
        echo '[FAIL] ' . $name . ': ' . get_class($error) . ': ' . $error->getMessage() . PHP_EOL;
        $failed++;
    }
}
echo "UC031 terminal recovery: $passed PASS / $failed FAIL; real workflow with SQLite synthetic evidence; MySQL/concurrency/AEAT/hosting NO EXECUTAT\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
