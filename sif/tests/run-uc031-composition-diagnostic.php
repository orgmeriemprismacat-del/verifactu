<?php
declare(strict_types=1);

/**
 * UC031 composition diagnostic. Uses canonical classes and an in-memory SQLite
 * fixture only. Does not load runtime configuration, create a connection to an
 * environment, run migrations, call a worker transport, or contact AEAT.
 *
 * Supersedes the six baseline probes from the initial 2026-10-28 audit. The
 * original 3 PASS / 2 FAIL / 1 OBSERVATION evidence is preserved in the dossier.
 * These six acceptance probes exercise DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.
 * They do not certify real AEAT acceptance, MySQL concurrency or deployment.
 */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Aeat\{RecordFactory, XmlCodec};
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Service\{FiscalSubsanationWorkflow, FiscalRecordTransitionValidator};
use Prisma\Sif\Tests\Support\{SubsanationDatabase, Assert};
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

$results = [];
if (!extension_loaded('pdo_sqlite') || !class_exists(DOMDocument::class) || !extension_loaded('mbstring')) {
    echo json_encode(['status' => 'NO EXECUTAT', 'reason' => 'Requires PDO SQLite, DOM and mbstring',
        'remote_services_called' => false], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(2);
}

function uc031Workflow(SubsanationDatabase $db): FiscalSubsanationWorkflow
{
    return new FiscalSubsanationWorkflow($db,
        ['env' => 'test', 'fiscal_correction' => ['policy_version' => 'test-policy-v1']],
        ['approval_enabled' => true, 'execution_enabled' => true,
            'approval_roles' => ['FACTURACIO'], 'execution_roles' => ['FACTURACIO'],
            'allowed_record_types' => ['SUBSANACIO'],
            'subsanacio_reason_codes' => ['TEST_REGISTRATION_ERROR']]);
}

function uc031Actor(): array
{
    return ['actor_id' => 'synthetic-uc031-operator',
        'request_id' => 'synthetic-uc031-transport', 'roles' => ['FACTURACIO']];
}

function uc031Proposal(SubsanationDatabase $db, string $kind, string $suffix = '001'): array
{
    return ['action' => 'preview_record', 'uuid_factura' => $db->uuid, 'record_type' => 'SUBSANACIO',
        'input' => ['reason' => 'TEST_REGISTRATION_ERROR', 'reference' => 'TEST-UC031-COMPOSITION-' . $suffix,
            'subsanation_kind' => $kind]];
}

function uc031Execute(SubsanationDatabase $db, string $kind, string $suffix = '001'): array
{
    $workflow = uc031Workflow($db);
    $request = uc031Proposal($db, $kind, $suffix);
    $preview = $workflow->handle(uc031Actor(), $request);
    $approved = $workflow->handle(uc031Actor(), array_replace($request, [
        'action' => 'approve_record', 'approval_request_id' => 'test-uc031-composition-approval-' . $suffix,
        'expected_proposal_fingerprint' => $preview['proposal_fingerprint'],
        'approval_evidence' => ['legal_basis' => 'Synthetic registration-only correction for diagnostics',
            'business_facts' => 'Issued invoice is preserved; only the frozen registration is reconstructed'],
    ]));
    return $workflow->handle(uc031Actor(), [
        'action' => 'execute_record', 'uuid_factura' => $db->uuid,
        'record_type' => 'SUBSANACIO', 'classification_event_uuid' => $approved['decision_event_uuid'],
    ]);
}

function uc031Diagnostic(string $id, callable $callback): array
{
    try {
        return ['id' => $id] + $callback();
    } catch (Throwable $error) {
        return ['id' => $id, 'status' => 'FAIL', 'diagnostic_error' => get_class($error),
            'message' => $error->getMessage()];
    }
}

function uc031Payload(SubsanationDatabase $db, int $recordId): array
{
    $query = $db->prepare('SELECT PAYLOAD_JSON FROM factura_registres WHERE ID=?');
    $query->execute([$recordId]);
    return json_decode((string) $query->fetchColumn(), true, 64, JSON_THROW_ON_ERROR);
}

function uc031AppendOtherPendingInvoice(SubsanationDatabase $db): void
{
    $original = uc031Payload($db, 1);
    $other = $original;
    $other['uuid_factura'] = '22222222-2222-4222-8222-222222222222';
    $other['num_visible'] = 'A2026/000002';
    $other['fiscal_order'] = 2;
    $other['fiscal_snapshot']['invoice']['number'] = $other['num_visible'];
    $other['fiscal_snapshot_sha256'] = (new PayloadIdempotencyValidator())->calculateHash($other['fiscal_snapshot']);
    $fields = $original['aeat']['record'];
    $fields['IDFactura']['NumSerieFactura'] = $other['num_visible'];
    $other['aeat'] = (new RecordFactory())->freeze('RegistroAlta', $original['aeat']['header'], $fields,
        $original['aeat'], new DateTimeImmutable('2026-10-01T12:00:01+02:00'));
    $prior = $db->query('SELECT HASH_FACT FROM factura_registres WHERE ID=1')->fetchColumn();
    $hash = (new HashCalculator())->calculate($other, $prior);
    $db->prepare('INSERT INTO factura VALUES (?,?,?,?,?,?,?,?,?)')->execute([$other['uuid_factura'],
        $other['num_visible'], 'F1', 'ISSUED', 'PENDING', '2026-10-01 12:00:01',
        $other['fiscal_snapshot']['invoice']['billing']['name'],
        $other['fiscal_snapshot']['invoice']['billing']['nif'], '120.00']);
    $json = json_encode($other, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $db->prepare('INSERT INTO factura_registres (UUID_FACTURA,FISCAL_ORDER,TIPUS_REGISTRE,HASH_FACT,HASH_FACT_ANT,PAYLOAD_JSON)
        VALUES (?,2,?,?,?,?)')->execute([$other['uuid_factura'], 'ALTA', $hash, $prior, $json]);
    $db->prepare('INSERT INTO fiscal_queue (UUID_FACTURA,IDEMPOTENCY_KEY,PAYLOAD_JSON) VALUES (?,?,?)')
        ->execute([$other['uuid_factura'], 'AEAT|UC031-OTHER-PENDING', $json]);
    $db->prepare('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER=2,LAST_HASH=?')->execute([$hash]);
}

$results[] = uc031Diagnostic('known_initial_rejection_creates_immutable_correction_x', static function (): array {
    $db = new SubsanationDatabase('REJECTED');
    $invoiceBefore = $db->query('SELECT * FROM factura')->fetch(PDO::FETCH_ASSOC);
    $recordBefore = $db->query('SELECT * FROM factura_registres WHERE ID=1')->fetch(PDO::FETCH_ASSOC);
    $result = uc031Execute($db, 'SIN_REGISTRO_PREVIO');
    $payload = uc031Payload($db, 2);
    Assert::same('QUEUED', $result['state']);
    Assert::same($invoiceBefore, $db->query('SELECT * FROM factura')->fetch(PDO::FETCH_ASSOC));
    Assert::same($recordBefore, $db->query('SELECT * FROM factura_registres WHERE ID=1')->fetch(PDO::FETCH_ASSOC));
    Assert::same('S', $payload['aeat']['record']['Subsanacion']);
    Assert::same('X', $payload['aeat']['record']['RechazoPrevio']);
    Assert::same('ABSENT', $payload['subsanation_state']['remote_presence']);
    Assert::same(2, $db->countRows('factura_registres'));
    Assert::same(3, $db->countRows('sif_audit_event'));
    Assert::same('DEAD_LETTER', $db->query('SELECT STATUS FROM fiscal_queue WHERE ID=1')->fetchColumn());
    Assert::stringContainsString('RegistroAlta', (new XmlCodec())->request($payload['aeat']));
    return ['status' => 'PASS', 'queue_origin' => 'DEAD_LETTER', 'aeat_origin' => 'REJECTED',
        'result' => $result['state'], 'invoice_unchanged' => true, 'original_record_unchanged' => true,
        'observed_flags' => ['Subsanacion' => 'S', 'RechazoPrevio' => 'X'],
        'remote_presence' => 'ABSENT', 'records' => 2, 'audit_events' => 3, 'local_xml_xsd' => 'PASS',
        'source' => 'https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Veri-Factu_Descripcion_SWeb.pdf',
        'source_version' => '1.0.3 (2025-07-28), section 9.1.3, page 60/101'];
});

$results[] = uc031Diagnostic('pending_zero_cannot_create_a_subsanation', static function (): array {
    $db = new SubsanationDatabase('PENDING');
    foreach (['SUBSANACION', 'RECHAZO_PREVIO', 'SUBSANACION_RECHAZADA', 'SIN_REGISTRO_PREVIO'] as $kind) {
        Assert::throws(SifException::class,
            fn () => uc031Workflow($db)->handle(uc031Actor(), uc031Proposal($db, $kind)), 409);
    }
    Assert::same(1, $db->countRows('factura_registres'));
    Assert::same(1, $db->countRows('fiscal_queue'));
    Assert::same(0, $db->countRows('sif_audit_event'));
    Assert::same(0, $db->countRows('aeat_submission_attempt'));
    Assert::same(1, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state')->fetchColumn());
    return ['status' => 'PASS', 'aeat_origin' => 'PENDING', 'queue_origin' => 'PENDING',
        'attempts' => 0, 'observed_http_status' => 409, 'all_four_modes_denied' => true,
        'records' => 1, 'audit_events' => 0, 'original_delivery_preserved' => true];
});

$results[] = uc031Diagnostic('certified_terminal_preserves_fifo_of_real_pending_records', static function (): array {
    $db = new SubsanationDatabase('REJECTED');
    uc031AppendOtherPendingInvoice($db);
    $db->beginTransaction();
    Assert::same(null, (new FiscalQueueRepository())->claimNext($db, 3));
    $db->commit();
    uc031Execute($db, 'SIN_REGISTRO_PREVIO');
    $db->beginTransaction();
    $claimed = (new FiscalQueueRepository())->claimNext($db, 3);
    $db->commit();
    Assert::same(2, (int) ($claimed['ID'] ?? 0));
    Assert::same('AEAT|UC031-OTHER-PENDING', $claimed['IDEMPOTENCY_KEY']);
    Assert::same('DEAD_LETTER', $db->query('SELECT STATUS FROM fiscal_queue WHERE ID=1')->fetchColumn());
    Assert::same('REJECTED', $db->query('SELECT ESTAT_AEAT FROM factura_registres WHERE ID=1')->fetchColumn());
    Assert::same('PENDING', $db->query('SELECT STATUS FROM fiscal_queue WHERE ID=3')->fetchColumn());
    Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FISCAL_QUEUE_TERMINAL_RESOLVED'")->fetchColumn());
    return ['status' => 'PASS', 'uncertified_terminal_blocks' => true, 'original_queue_status' => 'DEAD_LETTER',
        'original_aeat_status' => 'REJECTED', 'first_claimed_queue_id' => 2,
        'first_claimed_key' => $claimed['IDEMPOTENCY_KEY'], 'correction_queue_id' => 3,
        'later_correction_pending' => true, 'terminal_certificates' => 1,
        'composition_limit' => 'Local repository claim only; no worker transport or MySQL concurrency executed'];
});

$results[] = uc031Diagnostic('rejected_subsanation_of_registered_invoice_creates_s_s', static function (): array {
    $db = new SubsanationDatabase('ACCEPTED');
    uc031Execute($db, 'SUBSANACION');
    $db->setTerminal(2, 'REJECTED');
    $result = uc031Execute($db, 'SUBSANACION_RECHAZADA', '002');
    $payload = uc031Payload($db, 3);
    Assert::same('QUEUED', $result['state']);
    Assert::same('EXISTS', $payload['subsanation_state']['remote_presence']);
    Assert::same('S', $payload['aeat']['record']['Subsanacion']);
    Assert::same('S', $payload['aeat']['record']['RechazoPrevio']);
    Assert::same(2, $payload['subsanation_state']['latest_terminal']['record_id']);
    Assert::same((new RecordFactory())->identity(uc031Payload($db, 1)['aeat']),
        (new RecordFactory())->identity($payload['aeat']));
    Assert::stringContainsString('RegistroAlta', (new XmlCodec())->request($payload['aeat']));
    return ['status' => 'PASS', 'prior_record_type' => 'SUBSANACIO', 'prior_aeat_status' => 'REJECTED',
        'remote_presence' => 'EXISTS', 'registered_history_record_id' => 1,
        'observed_flags' => ['Subsanacion' => 'S', 'RechazoPrevio' => 'S'],
        'invoice_identity_preserved' => true, 'local_xml_xsd' => 'PASS',
        'source' => 'https://www.agenciatributaria.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Validaciones_Errores_Veri-Factu.pdf',
        'source_version' => '1.2.2 (2026-04-08), section 6.1, page 27/28'];
});

$results[] = uc031Diagnostic('ordinary_registered_correction_preserves_s_n', static function (): array {
    $db = new SubsanationDatabase('ACCEPTED_WITH_ERRORS');
    $before = $db->query('SELECT * FROM factura')->fetch(PDO::FETCH_ASSOC);
    uc031Execute($db, 'SUBSANACION');
    $payload = uc031Payload($db, 2);
    Assert::same('S', $payload['aeat']['record']['Subsanacion']);
    Assert::same('N', $payload['aeat']['record']['RechazoPrevio']);
    Assert::same('EXISTS', $payload['subsanation_state']['remote_presence']);
    Assert::same($before, $db->query('SELECT * FROM factura')->fetch(PDO::FETCH_ASSOC));
    Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FISCAL_QUEUE_TERMINAL_RESOLVED'")->fetchColumn());
    Assert::stringContainsString('RegistroAlta', (new XmlCodec())->request($payload['aeat']));
    return ['status' => 'PASS', 'aeat_origin' => 'ACCEPTED_WITH_ERRORS', 'remote_presence' => 'EXISTS',
        'observed_flags' => ['Subsanacion' => 'S', 'RechazoPrevio' => 'N'],
        'invoice_unchanged' => true, 'terminal_certificates' => 0, 'local_xml_xsd' => 'PASS'];
});

$results[] = uc031Diagnostic('legacy_modes_and_sent_rejection_cannot_bypass_proof', static function (): array {
    $db = new SubsanationDatabase('REJECTED');
    foreach (['RECHAZO_PREVIO', 'SUBSANACION_RECHAZADA', 'SUBSANACION'] as $kind) {
        Assert::throws(SifException::class,
            fn () => uc031Workflow($db)->handle(uc031Actor(), uc031Proposal($db, $kind)), 409);
    }
    $db->exec("UPDATE fiscal_queue SET STATUS='SENT' WHERE ID=1");
    Assert::throws(SifException::class,
        fn () => uc031Workflow($db)->handle(uc031Actor(), uc031Proposal($db, 'SIN_REGISTRO_PREVIO')), 409);
    Assert::throws(SifException::class, fn () => (new FiscalRecordTransitionValidator())->validate(
        ['ESTAT_FACTURA' => 'ISSUED'],
        ['TIPUS_REGISTRE' => 'ALTA', 'ESTAT_AEAT' => 'REJECTED', 'QUEUE_STATUS' => 'DEAD_LETTER', 'QUEUE_ATTEMPTS' => 1],
        ['record_type' => 'SUBSANACIO', 'aeat_original' => uc031Payload($db, 1)['aeat'],
            'subsanation_kind' => 'SIN_REGISTRO_PREVIO']), 409);
    Assert::same(1, $db->countRows('factura_registres'));
    Assert::same(0, $db->countRows('sif_audit_event'));
    return ['status' => 'PASS', 'wrong_mode_http_status' => 409, 'unversioned_proof_http_status' => 409,
        'inconsistent_sent_rejection_http_status' => 409, 'records' => 1, 'audit_events' => 0,
        'historical_replay' => 'Covered separately by the producer workflow suite; no historical payload is rewritten'];
});

$counts = ['PASS' => 0, 'FAIL' => 0, 'OBSERVATION' => 0];
foreach ($results as $result) {
    $counts[$result['status']]++;
}
echo json_encode(['diagnostic' => 'UC031 terminal and queue composition', 'php' => PHP_VERSION,
    'storage' => 'SQLite in memory', 'remote_services_called' => false,
    'mysql_concurrency' => 'NO EXECUTAT', 'summary' => $counts, 'results' => $results],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit($counts['FAIL'] > 0 ? 1 : 0);
