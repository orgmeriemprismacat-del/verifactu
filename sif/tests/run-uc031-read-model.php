<?php
declare(strict_types=1);

/** UC031/054/077 read projections on real local SQL; no external DB or transport. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Repository\{AeatOperationsReadRepository, FiscalQueueMetricsRepository};
use Prisma\Sif\Service\{AeatQueueOperationalAlerts, FiscalSubsanationWorkflow};
use Prisma\Sif\Tests\Support\SubsanationDatabase;

if (!extension_loaded('pdo_sqlite') || !extension_loaded('mbstring') || !class_exists(DOMDocument::class)) {
    echo "NO EXECUTAT: PDO SQLite, mbstring and DOM are required.\n";
    exit(2);
}

function u31rSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': expected ' . json_encode($expected) . ', got ' . json_encode($actual));
    }
}

function u31rDatabase(bool $corrected = false): SubsanationDatabase
{
    $db = new SubsanationDatabase('REJECTED');
    $db->exec('CREATE TABLE errors_verifactu (ID INTEGER PRIMARY KEY, UUID_FACTURA TEXT,
        TIPUS_INCIDENCIA TEXT, ESTAT TEXT, DETAILS TEXT, CREATED_AT TEXT, UPDATED_AT TEXT)');
    $db->prepare('INSERT INTO errors_verifactu VALUES (1,?,\'AEAT_REJECTED\',\'OPEN\',\'synthetic incident\',NOW(),NOW())')->execute([$db->uuid]);
    if (!$corrected) return $db;
    $workflow = new FiscalSubsanationWorkflow($db,
        ['env' => 'test', 'fiscal_correction' => ['policy_version' => 'test-policy-v1']],
        ['approval_enabled' => true, 'execution_enabled' => true,
            'approval_roles' => ['FACTURACIO'], 'execution_roles' => ['FACTURACIO'],
            'allowed_record_types' => ['SUBSANACIO'], 'subsanacio_reason_codes' => ['TEST_REGISTRATION_ERROR']]);
    $actor = ['actor_id' => 'synthetic-read-model-reviewer', 'request_id' => 'synthetic-read-model', 'roles' => ['FACTURACIO']];
    $request = ['action' => 'preview_record', 'uuid_factura' => $db->uuid, 'record_type' => 'SUBSANACIO',
        'input' => ['reason' => 'TEST_REGISTRATION_ERROR', 'reference' => 'TEST-UC031-READ-MODEL',
            'subsanation_kind' => 'SIN_REGISTRO_PREVIO']];
    $preview = $workflow->handle($actor, $request);
    $approved = $workflow->handle($actor, array_replace($request, [
        'action' => 'approve_record', 'approval_request_id' => 'synthetic-read-model-approval',
        'expected_proposal_fingerprint' => $preview['proposal_fingerprint'],
        'approval_evidence' => ['legal_basis' => 'Synthetic registration-only correction',
            'business_facts' => 'Issued invoice and original terminal remain unchanged']
    ]));
    $workflow->handle($actor, ['action' => 'execute_record', 'uuid_factura' => $db->uuid,
        'record_type' => 'SUBSANACIO', 'classification_event_uuid' => $approved['decision_event_uuid']]);
    return $db;
}

$cases = [];
$cases['uncorrected rejection remains blocking'] = static function (): void {
    $metrics = (new FiscalQueueMetricsRepository())->snapshot(u31rDatabase());
    u31rSame(1, $metrics['counts']['DEAD_LETTER'], 'historical count');
    u31rSame(0, $metrics['resolved_terminal'], 'resolved count');
    u31rSame(1, $metrics['unresolved_dead_letter'], 'unresolved count');
    u31rSame(1, $metrics['head']['queue_id'], 'blocked FIFO head');
    u31rSame(['DEAD_LETTER_THRESHOLD'], (new AeatQueueOperationalAlerts())->evaluate($metrics), 'blocked alert');
};
$cases['approved correction changes operational head and retains history'] = static function (): void {
    $db = u31rDatabase(true);
    $metrics = (new FiscalQueueMetricsRepository())->snapshot($db);
    u31rSame(1, $metrics['counts']['DEAD_LETTER'], 'historical count retained');
    u31rSame(1, $metrics['resolved_terminal'], 'verified resolution count');
    u31rSame(0, $metrics['unresolved_dead_letter'], 'remaining rejection count');
    u31rSame(2, $metrics['head']['queue_id'], 'same worker scheduling head');
    u31rSame([], (new AeatQueueOperationalAlerts())->evaluate($metrics), 'rejected history alone is not an operational block');
    u31rSame('REJECTED', $db->query('SELECT ESTAT_AEAT FROM factura_registres WHERE ID=1')->fetchColumn(), 'original rejection retained');
    u31rSame('OPEN', $db->query('SELECT ESTAT FROM errors_verifactu WHERE ID=1')->fetchColumn(), 'incident not closed');
};
$cases['operations detail exposes verified link without acceptance or incident closure'] = static function (): void {
    $detail = (new AeatOperationsReadRepository())->detail(u31rDatabase(true), 1);
    u31rSame('DEAD_LETTER', $detail['queue']['STATUS'], 'terminal stays visible');
    u31rSame('REJECTED', $detail['record']['ESTAT_AEAT'], 'remote rejection stays visible');
    u31rSame('APPROVED_CORRECTION_QUEUED', $detail['terminal_resolution']['state'], 'recovery evidence state');
    u31rSame('2', $detail['terminal_resolution']['successor_queue_id'], 'JSON-safe queue ID');
    u31rSame('2', $detail['terminal_resolution']['successor_record_id'], 'JSON-safe record ID');
    u31rSame('PENDING', $detail['terminal_resolution']['successor_aeat_status'], 'correction is not accepted');
    u31rSame('OPEN', $detail['incidents'][0]['ESTAT'], 'open incident preserved');
};
$cases['summary retains open incident and projects exact head ID'] = static function (): void {
    $summary = (new AeatOperationsReadRepository())->summary(u31rDatabase(true));
    u31rSame(1, $summary['open_incidents'], 'open incident count');
    u31rSame('2', $summary['queue']['head']['queue_id'], 'JSON-safe head');
    u31rSame(1, $summary['queue']['resolved_terminal'], 'summary uses same resolution');
};
$cases['missing certificate makes metrics and detail block again'] = static function (): void {
    $db = u31rDatabase(true);
    $db->exec("DELETE FROM sif_audit_event WHERE ACTION='FISCAL_QUEUE_TERMINAL_RESOLVED'");
    $metrics = (new FiscalQueueMetricsRepository())->snapshot($db);
    u31rSame(0, $metrics['resolved_terminal'], 'unproven recovery excluded');
    u31rSame(1, $metrics['unresolved_dead_letter'], 'unproven predecessor blocks');
    u31rSame(1, $metrics['head']['queue_id'], 'predecessor selected');
    u31rSame(null, (new AeatOperationsReadRepository())->detail($db, 1)['terminal_resolution'], 'no false recovery evidence');
};
$cases['correction review preserves operational review alert'] = static function (): void {
    $db = u31rDatabase(true);
    $db->exec("UPDATE fiscal_queue SET STATUS='REVIEW' WHERE ID=2");
    $metrics = (new FiscalQueueMetricsRepository())->snapshot($db);
    u31rSame(1, $metrics['resolved_terminal'], 'original resolution remains evidenced');
    u31rSame('REVIEW', $metrics['head']['status'], 'correction review is still head');
    u31rSame(['AEAT_REVIEW_REQUIRED'], (new AeatQueueOperationalAlerts())->evaluate($metrics), 'review blocks');
};
$cases['global HOLD remains visible with a resolved terminal'] = static function (): void {
    $db = u31rDatabase(true);
    $db->exec("UPDATE aeat_worker_state SET NEXT_SEND_AT='9999-12-31 23:59:59' WHERE ID=1");
    $metrics = (new FiscalQueueMetricsRepository())->snapshot($db);
    u31rSame(true, $metrics['flow_control_hold'], 'HOLD retained');
    u31rSame(['AEAT_FLOW_CONTROL_HOLD'], (new AeatQueueOperationalAlerts())->evaluate($metrics), 'HOLD alert');
};
$cases['later accepted correction keeps original history verifiable'] = static function (): void {
    $db = u31rDatabase(true);
    $db->setTerminal(2, 'ACCEPTED');
    $metrics = (new FiscalQueueMetricsRepository())->snapshot($db);
    u31rSame(1, $metrics['counts']['DEAD_LETTER'], 'history retained after acceptance');
    u31rSame(1, $metrics['resolved_terminal'], 'prefix proof survives valid later delivery');
    u31rSame(null, $metrics['head'], 'no actionable item');
    u31rSame([], (new AeatQueueOperationalAlerts())->evaluate($metrics), 'resolved history does not block');
};
$cases['all read models remain read-only and acquire no row locks'] = static function (): void {
    $db = u31rDatabase(true);
    $before = $db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
    $db->executedSql = [];
    (new FiscalQueueMetricsRepository())->snapshot($db);
    (new AeatOperationsReadRepository())->detail($db, 1);
    (new AeatOperationsReadRepository())->summary($db);
    foreach ($db->executedSql as $sql) {
        if (preg_match('/\b(?:FOR UPDATE|GET_LOCK)\b|^\s*(?:UPDATE|INSERT|DELETE|ALTER|DROP)\b/i', $sql)) {
            throw new RuntimeException('Read model wrote or locked: ' . $sql);
        }
    }
    u31rSame($before, $db->query('SELECT * FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC), 'audits unchanged');
};
$cases['audit storage failure propagates as unavailable instead of ready'] = static function (): void {
    $db = u31rDatabase(true);
    $db->failPrepareContaining = 'FROM sif_audit_event';
    try {
        (new FiscalQueueMetricsRepository())->snapshot($db);
    } catch (PDOException $error) {
        u31rSame('Injected SQL boundary failure', $error->getMessage(), 'original SQL failure');
        return;
    }
    throw new RuntimeException('Technical failure was swallowed');
};

$failed = 0;
foreach ($cases as $name => $case) {
    try { $case(); echo '[PASS] UC031 read model: ' . $name . PHP_EOL; }
    catch (Throwable $error) { $failed++; fwrite(STDERR, '[FAIL] UC031 read model: ' . $name . ': ' . $error->getMessage() . PHP_EOL); }
}
echo count($cases) . ' cases, ' . $failed . " failures (SQLite compatibility; no MySQL/network qualification)\n";
exit($failed === 0 ? 0 : 1);
