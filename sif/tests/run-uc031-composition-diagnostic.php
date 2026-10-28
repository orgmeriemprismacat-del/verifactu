<?php
declare(strict_types=1);

/**
 * UC031 composition diagnostic. Uses canonical classes and an in-memory SQLite
 * fixture only. Does not load runtime configuration, create a connection to an
 * environment, run migrations, call a worker transport, or contact AEAT.
 *
 * A FAIL is a reproduced unresolved cross-UC contract gap, not an instruction
 * to relax the serial hold or change terminal states. This is an explicit
 * diagnostic runner and is not part of the default test discovery.
 */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Aeat\{RecordFactory, XmlCodec};
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Service\{FiscalSubsanationWorkflow, FiscalRecordTransitionValidator};
use Prisma\Sif\Tests\Support\{SubsanationDatabase, AeatFixtures};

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

function uc031Proposal(SubsanationDatabase $db, string $kind): array
{
    return ['action' => 'preview_record', 'uuid_factura' => $db->uuid, 'record_type' => 'SUBSANACIO',
        'input' => ['reason' => 'TEST_REGISTRATION_ERROR', 'reference' => 'TEST-UC031-COMPOSITION',
            'subsanation_kind' => $kind]];
}

function uc031Execute(SubsanationDatabase $db, string $kind): array
{
    $workflow = uc031Workflow($db);
    $request = uc031Proposal($db, $kind);
    $preview = $workflow->handle(uc031Actor(), $request);
    $approved = $workflow->handle(uc031Actor(), array_replace($request, [
        'action' => 'approve_record', 'approval_request_id' => 'test-uc031-composition-approval',
        'expected_proposal_fingerprint' => $preview['proposal_fingerprint'],
        'approval_evidence' => ['legal_basis' => 'Synthetic registration-only correction for diagnostics',
            'business_facts' => 'Issued invoice is preserved; only the frozen registration is reconstructed'],
    ]));
    return $workflow->handle(uc031Actor(), [
        'action' => 'execute_record', 'uuid_factura' => $db->uuid,
        'record_type' => 'SUBSANACIO', 'classification_event_uuid' => $approved['decision_event_uuid'],
    ]);
}

function uc031AddQueueClaimColumns(SubsanationDatabase $db): void
{
    // Fixture-only schema extension for the real repository claim method.
    // SQLite does not validate FOR UPDATE or MySQL advisory lock semantics.
    foreach (['NEXT_RETRY_AT', 'LOCKED_AT', 'CLAIM_TOKEN', 'LAST_ERROR'] as $column) {
        $db->exec('ALTER TABLE fiscal_queue ADD COLUMN ' . $column . ' TEXT');
    }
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

$results[] = uc031Diagnostic('control_rejected_sent_executes', static function (): array {
    $db = new SubsanationDatabase('REJECTED'); // historical fixture: SENT / attempts=1
    $invoiceBefore = $db->query('SELECT * FROM factura')->fetch(PDO::FETCH_ASSOC);
    $result = uc031Execute($db, 'RECHAZO_PREVIO');
    $preserved = $invoiceBefore === $db->query('SELECT * FROM factura')->fetch(PDO::FETCH_ASSOC);
    $passed = $result['state'] === 'QUEUED' && $db->countRows('factura_registres') === 2 && $preserved;
    return ['status' => $passed ? 'PASS' : 'FAIL', 'queue_origin' => 'SENT',
        'aeat_origin' => 'REJECTED', 'result' => $result['state'],
        'invoice_unchanged' => $preserved, 'records' => $db->countRows('factura_registres')];
});

$results[] = uc031Diagnostic('known_rejection_reaches_subsanation_preview', static function (): array {
    $db = new SubsanationDatabase('REJECTED');
    // The terminal state persisted by main FiscalQueueRepository::complete()
    // and ::reconcileReview() for an explicit REJECTED outcome.
    $db->exec("UPDATE fiscal_queue SET STATUS='DEAD_LETTER' WHERE ID=1");
    try {
        $result = uc031Workflow($db)->handle(uc031Actor(), uc031Proposal($db, 'RECHAZO_PREVIO'));
        return ['status' => $result['state'] === 'PROPOSED' ? 'PASS' : 'FAIL',
            'aeat_origin' => 'REJECTED', 'queue_origin' => 'DEAD_LETTER', 'result' => $result['state']];
    } catch (SifException $error) {
        return ['status' => 'FAIL', 'aeat_origin' => 'REJECTED', 'queue_origin' => 'DEAD_LETTER',
            'observed_http_status' => $error->getCode(), 'message' => $error->getMessage(),
            'records' => $db->countRows('factura_registres'), 'audit_events' => $db->countRows('sif_audit_event'),
            'dependency' => 'UC076 terminal-source contract and UC077/UC054 correction recovery'];
    }
});

$results[] = uc031Diagnostic('serial_hold_is_preserved_for_later_correction', static function (): array {
    $db = new SubsanationDatabase('REJECTED');
    uc031Execute($db, 'RECHAZO_PREVIO');
    // Composition probe: a valid later correction cannot leapfrog a held head.
    // This does NOT authorize changing the predecessor to SENT in an environment.
    $db->exec("UPDATE fiscal_queue SET STATUS='DEAD_LETTER' WHERE ID=1");
    uc031AddQueueClaimColumns($db);
    $claimed = (new FiscalQueueRepository())->claimNext($db, 3);
    $pending = (int) $db->query("SELECT COUNT(*) FROM fiscal_queue WHERE ID=2 AND STATUS='PENDING'")->fetchColumn();
    return ['status' => $claimed === null && $pending === 1 ? 'PASS' : 'FAIL',
        'head_status' => 'DEAD_LETTER', 'claimed' => $claimed,
        'later_correction_pending' => $pending === 1,
        'composition_limit' => 'A source-only fix does not make the new correction sendable; authorized recovery is still required'];
});

$results[] = uc031Diagnostic('without_previous_record_fifo_observation', static function (): array {
    $db = new SubsanationDatabase('PENDING');
    $result = uc031Execute($db, 'SIN_REGISTRO_PREVIO');
    $correction = json_decode((string) $db->query('SELECT PAYLOAD_JSON FROM factura_registres WHERE ID=2')->fetchColumn(), true, 64, JSON_THROW_ON_ERROR);
    uc031AddQueueClaimColumns($db);
    $claimed = (new FiscalQueueRepository())->claimNext($db, 3);
    return ['status' => 'OBSERVATION', 'created_result' => $result['state'],
        'correction_rechazo_previo' => $correction['aeat']['record']['RechazoPrevio'],
        'first_claimed_queue_id' => $claimed['ID'] ?? null,
        'first_claimed_key' => $claimed['IDEMPOTENCY_KEY'] ?? null,
        'remaining_correction_status' => $db->query('SELECT STATUS FROM fiscal_queue WHERE ID=2')->fetchColumn(),
        'requires_validation' => 'The original ALTA is selected before the correction marked X; preserve FIFO and validate the approved delivery policy'];
});

$results[] = uc031Diagnostic('initial_rejection_aeat_section_9_1_3_flags', static function (): array {
    // External protocol contrast, not a newly approved runtime rule. Source:
    // AEAT Descripcion servicios web v1.0.3, 28/07/2025, section 9.1.3, p.60.
    // PENDENT VALIDACIO FISCAL: owner must reconcile policy, classification,
    // source proof and delivery recovery before any implementation/activation.
    $factory = new RecordFactory();
    $original = AeatFixtures::snapshot();
    $prior = ['TIPUS_REGISTRE' => 'ALTA', 'ESTAT_AEAT' => 'REJECTED',
        'QUEUE_STATUS' => 'SENT', 'QUEUE_ATTEMPTS' => 1];
    $payload = ['record_type' => 'SUBSANACIO', 'aeat_original' => $original,
        'subsanation_kind' => 'RECHAZO_PREVIO'];
    $validator = new FiscalRecordTransitionValidator();
    $validator->validate(['ESTAT_FACTURA' => 'ISSUED'], $prior, $payload);
    $new = $factory->correct($original, $original['record'], $original,
        'RECHAZO_PREVIO', new DateTimeImmutable('2026-10-28T12:00:01+01:00'));
    $xml = (new XmlCodec())->request($new);
    $xModeAllowed = true;
    try {
        $validator->validate(['ESTAT_FACTURA' => 'ISSUED'], $prior,
            array_replace($payload, ['subsanation_kind' => 'SIN_REGISTRO_PREVIO']));
    } catch (SifException $error) {
        if ($error->getCode() !== 409) {
            throw $error;
        }
        $xModeAllowed = false;
    }
    return ['status' => ($new['record']['Subsanacion'] === 'S' && $new['record']['RechazoPrevio'] === 'X') ? 'PASS' : 'FAIL',
        'prior_record_type' => 'ALTA', 'prior_aeat_status' => 'REJECTED',
        'runtime_mode' => 'RECHAZO_PREVIO',
        'observed_flags' => ['Subsanacion' => $new['record']['Subsanacion'], 'RechazoPrevio' => $new['record']['RechazoPrevio']],
        'aeat_section_9_1_3_flags' => ['Subsanacion' => 'S', 'RechazoPrevio' => 'X'],
        'local_xml_xsd' => $xml !== '' ? 'PASS' : 'FAIL',
        'alternative_x_mode_allowed_for_rejected_alta' => $xModeAllowed,
        'source' => 'https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Veri-Factu_Descripcion_SWeb.pdf',
        'source_version' => '1.0.3 (2025-07-28), section 9.1.3, page 60/101',
        'disposition' => 'PENDENT VALIDACIO FISCAL and owner UC074/UC076 correction; runtime unchanged'];
});

$results[] = uc031Diagnostic('rejected_subsanation_preserves_internal_mode_contract', static function (): array {
    // Control of the existing internal contract; this test does not assert an
    // external fiscal interpretation of RechazoPrevio=S for every rejection.
    $factory = new RecordFactory();
    $original = AeatFixtures::snapshot();
    $prior = $factory->correct($original, $original['record'], $original,
        'SUBSANACION', new DateTimeImmutable('2026-10-28T12:00:01+01:00'));
    (new FiscalRecordTransitionValidator())->validate(['ESTAT_FACTURA' => 'ISSUED'],
        ['TIPUS_REGISTRE' => 'SUBSANACIO', 'ESTAT_AEAT' => 'REJECTED', 'QUEUE_STATUS' => 'SENT', 'QUEUE_ATTEMPTS' => 1],
        ['record_type' => 'SUBSANACIO', 'aeat_original' => $prior, 'subsanation_kind' => 'SUBSANACION_RECHAZADA']);
    $new = $factory->correct($prior, $original['record'], $prior,
        'SUBSANACION_RECHAZADA', new DateTimeImmutable('2026-10-28T12:00:02+01:00'));
    $xml = (new XmlCodec())->request($new);
    $sameIdentity = $factory->identity($new) === $factory->identity($original);
    return ['status' => ($new['record']['Subsanacion'] === 'S' && $new['record']['RechazoPrevio'] === 'S' && $sameIdentity) ? 'PASS' : 'FAIL',
        'prior_record_type' => 'SUBSANACIO', 'prior_aeat_status' => 'REJECTED',
        'runtime_mode' => 'SUBSANACION_RECHAZADA', 'basis' => 'INTERNAL_CONTRACT_CONTROL',
        'observed_flags' => ['Subsanacion' => $new['record']['Subsanacion'], 'RechazoPrevio' => $new['record']['RechazoPrevio']],
        'invoice_identity_preserved' => $sameIdentity, 'local_xml_xsd' => $xml !== '' ? 'PASS' : 'FAIL'];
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
