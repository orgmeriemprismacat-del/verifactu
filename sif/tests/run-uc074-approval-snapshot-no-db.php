<?php
declare(strict_types=1);

/** Real producers -> immutable audit -> real projector; only PDO/SQL is modelled. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionCaseRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\FiscalCorrectionApprovalService;
use Prisma\Sif\Service\FiscalCorrectionCaseExecutor;
use Prisma\Sif\Service\FiscalCorrectionCaseNoEffectVerifier;
use Prisma\Sif\Service\FiscalCorrectionCaseService;
use Prisma\Sif\Service\FiscalCorrectionCaseSource;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\FiscalCorrectionSourceGuard;
use Prisma\Sif\Service\FiscalNoEffectApprovalPolicy;
use Prisma\Sif\Service\FiscalNoEffectApprovalService;
use Prisma\Sif\Service\FiscalNoEffectSourceEvidenceGuard;
use Prisma\Sif\Service\FiscalNoEffectSourceUnavailableVerifier;
use Prisma\Sif\Service\FiscalRectificationTypeCompatibility;
use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\RectificationDecisionFingerprint;

final class Uc074ApprovalSnapshotStatement extends PDOStatement
{
    private array $rows = [];
    private int $cursor = 0;
    public function __construct(private Uc074ApprovalSnapshotPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    { $this->rows = $this->db->runSql($this->sql, $params ?? []); $this->cursor = 0; return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    { return $this->rows[$this->cursor++] ?? false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    { $rows = array_slice($this->rows, $this->cursor); $this->cursor = count($this->rows); return $rows; }
    public function fetchColumn(int $column = 0): mixed
    { $row = $this->fetch(); return $row === false ? false : (array_values($row)[$column] ?? false); }
}

final class Uc074ApprovalSnapshotPdo extends PDO
{
    public array $invoice;
    public array $record;
    public array $audits = [];
    public array $operations = [];
    public array $statements = [];
    public int $commits = 0;
    public int $rollbacks = 0;
    public array $locks = [];
    private ?array $transaction = null;
    public function __construct()
    {
        $uuid = '10000000-0000-4000-8000-000000000001';
        $this->invoice = ['ID' => 17, 'UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => 'A/2026/17',
            'TIPUS_SERIE' => 'A', 'TIPUS_FACTURA' => 'F1', 'ANY_FACT' => 2026, 'NUM_SEQ' => 17,
            'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_AEAT' => 'ACCEPTED', 'TOTAL' => '100.00',
            'BILLING_NOM_RAO' => 'CLIENT SINTÈTIC', 'BILLING_NIF_CIF' => '12345678Z',
            'DATA_EMISSIO'=>'2026-10-01 10:00:00','DATA_OPERACIO'=>'2026-10-01',
            'BILLING_ADRECA'=>'Carrer Sintètic 17','BILLING_CP'=>'08001','BILLING_POBLACIO'=>'Barcelona',
            'BILLING_PROVINCIA'=>'Barcelona','BILLING_PAIS'=>'ES','BILLING_EMAIL'=>'synthetic@example.invalid',
            'IMPORT_BASE'=>'100.00','BASE_IMPOSABLE'=>'100.00','IVA_REGIM'=>'EXEMPT',
            'IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00','CAUSA_EXEMPCIO_NO_SUBJECTA'=>'E1'];
        // Complete preflight source; still synthetic storage and no accredited issuance.
        $this->record = ['UUID_FACTURA' => $uuid, 'TIPUS_REGISTRE' => 'ALTA',
            'ESTAT_AEAT' => 'ACCEPTED', 'FISCAL_ORDER' => 1, 'HASH_FACT' => str_repeat('a', 64),
            'PAYLOAD_JSON' => json_encode(['aeat'=>['type'=>'RegistroAlta',
                'header'=>['ObligadoEmision'=>['NombreRazon'=>'Emissor sintètic','NIF'=>'89890001K']],
                'record'=>['IDFactura'=>['IDEmisorFactura'=>'89890001K','NumSerieFactura'=>'A/2026/17','FechaExpedicionFactura'=>'01-10-2026'],
                    'TipoFactura'=>'F1','Desglose'=>['DetalleDesglose'=>[['Impuesto'=>'01','ClaveRegimen'=>'01','OperacionExenta'=>'E1','BaseImponibleOimporteNoSujeto'=>'100.00']]],
                    'ImporteTotal'=>'100.00','CuotaTotal'=>'0.00']]],JSON_THROW_ON_ERROR)];
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    { return new Uc074ApprovalSnapshotStatement($this, $query); }
    public function inTransaction(): bool { return $this->transaction !== null; }
    public function beginTransaction(): bool
    {
        snapshotAssert(!$this->inTransaction(), 'No nested model transactions');
        $this->transaction = [$this->audits, $this->operations]; return true;
    }
    public function commit(): bool
    { snapshotAssert($this->inTransaction(), 'Commit requires transaction'); $this->transaction = null; ++$this->commits; return true; }
    public function rollBack(): bool
    {
        snapshotAssert($this->inTransaction(), 'Rollback requires transaction');
        [$this->audits, $this->operations] = $this->transaction; $this->transaction = null; ++$this->rollbacks; return true;
    }
    public function runSql(string $sql, array $params): array
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql)); $this->statements[] = [$sql, $params];
        if ($sql === 'SELECT GET_LOCK(?, 5)') {
            snapshotAssert(!isset($this->locks[$params[0]]), 'Model named lock is exclusive');
            $this->locks[$params[0]] = true; return [['locked' => 1]];
        }
        if ($sql === 'SELECT RELEASE_LOCK(?)') { unset($this->locks[$params[0]]); return [['released' => 1]]; }
        if (preg_match('/^SELECT \* FROM factura WHERE UUID_FACTURA = \?(?: FOR UPDATE)?$/D', $sql)) {
            return $params[0] === $this->invoice['UUID_FACTURA'] ? [$this->invoice] : [];
        }
        if (preg_match('/^SELECT \* FROM factura_registres WHERE UUID_FACTURA = \? ORDER BY FISCAL_ORDER DESC LIMIT 1(?: FOR UPDATE)?$/D', $sql)) {
            return $params[0] === $this->record['UUID_FACTURA'] ? [$this->record] : [];
        }
        if (preg_match('/^SELECT ID, STATUS, ATTEMPTS, PAYLOAD_JSON FROM fiscal_queue WHERE UUID_FACTURA = \? ORDER BY ID DESC(?: FOR UPDATE)?$/D', $sql)) return [];
        if (str_starts_with($sql, 'INSERT INTO sif_audit_event (')) {
            $fields = ['UUID_EVENT','REQUEST_ID','CORRELATION_ID','CAUSATION_ID','ACTION','RESULT',
                'RESOURCE_TYPE','RESOURCE_ID','SOURCE_ENVIRONMENT','SOURCE_CHANNEL','ACTOR_TYPE','ACTOR_ID',
                'ACTOR_ROLE','REASON_CODE','BEFORE_HASH','AFTER_HASH','CHANGESET_JSON','ERROR_CODE','OCCURRED_AT'];
            snapshotAssert(count($fields) === count($params), 'Audit column contract');
            $this->audits[] = ['ID' => count($this->audits) + 1, 'RECORDED_AT' => '2026-10-26 12:00:00']
                + array_combine($fields, $params); return [];
        }
        if (str_starts_with($sql, 'INSERT INTO operational_event (')) {
            snapshotAssert($this->inTransaction(), 'Operational event shares the approval transaction');
            $fields = ['UUID_OPERATIONAL_EVENT','OPERATION_TYPE','SOURCE_TYPE','SOURCE_ID','UUID_FACTURA',
                'UUID_PAYMENT','FISCAL_IMPACT','ECONOMIC_IMPACT','STATUS','REASON_CODE','BEFORE_SNAPSHOT_JSON',
                'AFTER_SNAPSHOT_JSON','BEFORE_HASH','AFTER_HASH','ACTOR_TYPE','ACTOR_ID','ACTOR_ROLE',
                'SOURCE_CHANNEL','CORRELATION_ID','OCCURRED_AT'];
            snapshotAssert(count($fields) === count($params), 'Operational column contract');
            $this->operations[] = array_combine($fields, $params); return [];
        }
        if (str_starts_with($sql, 'SELECT RESOURCE_ID, ACTOR_ID, SOURCE_ENVIRONMENT, CHANGESET_JSON FROM sif_audit_event')) {
            $rows = array_values(array_filter($this->audits, static function (array $event) use ($sql,$params): bool {
                if ($event['RESOURCE_TYPE'] !== 'FISCAL_CORRECTION_CASE') return false;
                if (!str_contains($sql, 'JSON_EXTRACT')) return $event['RESOURCE_ID'] === $params[0];
                $case = json_decode($event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR)['case'];
                return $event['ACTOR_ID'] === $params[0] && $event['SOURCE_ENVIRONMENT'] === $params[1]
                    && $case['operation_request_id'] === $params[2];
            }));
            return $rows === [] ? [] : [$rows[count($rows) - 1]];
        }
        if (str_starts_with($sql, 'SELECT UUID_EVENT, RESOURCE_ID, ACTOR_ID,')
            && str_contains($sql, "ACTION = 'FISCAL_CORRECTION_CLASSIFIED'")) {
            foreach ($this->audits as $event) {
                if ($event['REQUEST_ID'] === $params[0] && $event['ACTION'] === 'FISCAL_CORRECTION_CLASSIFIED'
                    && (!str_contains($sql, "RESULT = 'SUCCEEDED'") || $event['RESULT'] === 'SUCCEEDED')) return [$event];
            }
            return [];
        }
        // Any fiscal graph/payment/academic write or unmodelled query fails.
        throw new RuntimeException('Unexpected approval snapshot SQL: ' . $sql);
    }
    public function classifiedEvent(): array
    {
        $events = array_values(array_filter($this->audits,
            static fn (array $event): bool => $event['ACTION'] === 'FISCAL_CORRECTION_CLASSIFIED'));
        snapshotAssert(count($events) === 1, 'Exactly one classified event'); return $events[0];
    }
}

function snapshotAssert(bool $condition, string $message): void
{ if (!$condition) throw new RuntimeException($message); }
function snapshotReject(int $code, callable $work): void
{
    try { $work(); }
    catch (SifException $error) { snapshotAssert($error->getCode() === $code, 'Expected HTTP ' . $code . ', got ' . $error->getCode()); return; }
    throw new RuntimeException('Expected HTTP ' . $code);
}
function snapshotActor(): array
{
    return ['actor_id' => 'synthetic-staff-17', 'request_id' => 'snapshot-transport-17',
        'roles' => ['STAFF_TEST'], 'fiscal_correction_role' => 'STAFF_TEST',
        'fiscal_correction_scope' => ['approve_rectification' => true, 'approve_no_fiscal_effect' => true]];
}
function snapshotCorrection(): array
{
    return ['amount' => '-12.34', 'reason' => 'SYNTHETIC_DOCUMENTED_CORRECTION', 'mode' => 'DIFERENCIES',
        'concept' => 'Correcció sintètica del document', 'reference' => 'SYNTHETIC-APPROVAL-17'];
}
function snapshotClassification(): array
{
    return ['decision' => 'RECTIFICATION', 'source_uc' => 'UC-74', 'reason_code' => 'SYNTHETIC_DOCUMENTED_CORRECTION',
        'policy_version' => 'SYNTHETIC-POLICY-1', 'invoice_type' => 'R1', 'rectification_mode' => 'DIFERENCIES'];
}
function snapshotEvidence(): array
{ return ['legal_basis' => 'PRIVATE legal justification for this synthetic approval.',
    'business_facts' => 'PRIVATE documented facts for this synthetic approval.']; }
function snapshotApproval(): FiscalCorrectionApprovalService
{
    return new FiscalCorrectionApprovalService(new ManualPaymentInvoiceRepository(), new SifAuditEventRepository(),
        new FiscalCorrectionDecisionGuard(), new FiscalRectificationTypeCompatibility(),
        new FiscalCorrectionSourceGuard(), new FiscalCorrectionSourceFingerprint(),
        new RectificationDecisionFingerprint(), 'TEST');
}
function snapshotApprove(Uc074ApprovalSnapshotPdo $db, ?array $correction = null): array
{
    return snapshotApproval()->approve($db, snapshotActor(), $db->invoice['UUID_FACTURA'],
        $correction ?? snapshotCorrection(), snapshotClassification(), snapshotEvidence(), 'snapshot-functional-17');
}
function snapshotProject(array $event): ?array
{
    $reader = (new ReflectionClass(InvoiceQueryService::class))->newInstanceWithoutConstructor();
    return (new ReflectionMethod(InvoiceQueryService::class, 'correctionDecisionProjection'))->invoke($reader, $event);
}
function snapshotCore(Uc074ApprovalSnapshotPdo $db): FiscalCorrectionCaseService
{
    $config = ['env' => 'TEST', 'fiscal_correction' => ['enabled' => true, 'workflow_enabled' => true,
        'policy_version' => 'SYNTHETIC-POLICY-1', 'write_roles' => ['STAFF_TEST'],
        'no_effect_enabled' => true, 'no_effect_write_roles' => ['STAFF_TEST'],
        'no_effect_reason_codes' => ['DOCUMENT_REVIEW_UNCHANGED'], 'no_effect_operation_types' => ['INVOICE_REVIEW']]];
    return new FiscalCorrectionCaseService(new FiscalCorrectionCaseRepository($db),
        new FiscalCorrectionCaseSource($db, $config), new FiscalCorrectionCaseExecutor($db, $config),
        'TEST', 'SYNTHETIC-POLICY-1', static fn (): int => 1000,
        static fn (): string => '30000000-0000-4000-8000-000000000001');
}
function snapshotNoEffectRequest(Uc074ApprovalSnapshotPdo $db): array
{
    return ['action' => 'propose_case', 'operation_request_id' => '20000000-0000-4000-8000-000000000001',
        'uuid_factura' => $db->invoice['UUID_FACTURA'], 'cause' => 'NO_CHANGE_REVIEW',
        'business_facts' => snapshotEvidence()['business_facts'], 'legal_basis' => snapshotEvidence()['legal_basis'], 'details' => []];
}
function snapshotNoEffectService(bool $unavailable = false): FiscalNoEffectApprovalService
{
    return new FiscalNoEffectApprovalService(new ManualPaymentInvoiceRepository(), new SifAuditEventRepository(),
        new OperationalEventRepository(new UuidGenerator()), new FiscalCorrectionSourceGuard(),
        new FiscalCorrectionSourceFingerprint(), new FiscalNoEffectApprovalPolicy('SYNTHETIC-POLICY-1',
            ['DOCUMENT_REVIEW_UNCHANGED'], ['INVOICE_REVIEW']),
        $unavailable ? new FiscalNoEffectSourceUnavailableVerifier() : new FiscalCorrectionCaseNoEffectVerifier(),
        new FiscalNoEffectSourceEvidenceGuard(), 'TEST');
}
function snapshotNoEffectInput(): array
{
    return ['reason_code' => 'DOCUMENT_REVIEW_UNCHANGED', 'source_operation_type' => 'INVOICE_REVIEW',
        'source_operation_id' => '30000000-0000-4000-8000-000000000001',
        'approval_evidence' => snapshotEvidence() + ['no_fiscal_change_confirmed' => true]];
}

$tests = [];
$tests['actual alternate approval stores exact correction and reader validates it'] = static function (): void {
    $db = new Uc074ApprovalSnapshotPdo(); $result = snapshotApprove($db); $event = $db->classifiedEvent();
    $stored = json_decode($event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR); $view = snapshotProject($event);
    snapshotAssert($stored['correction'] === \Prisma\Sif\Service\FiscalCorrectionClassifier::normalizeCorrection(snapshotCorrection()), 'Producer must persist actual correction input');
    snapshotAssert($view['ready_for_uc005_ui'] === true && $view['correction_fingerprint_valid'] === true, 'Real reader accepts actual producer output');
    snapshotAssert($view['correction'] === \Prisma\Sif\Service\FiscalCorrectionClassifier::normalizeCorrection(snapshotCorrection()) && $view['event_uuid'] === $result['decision_event_uuid'], 'Immutable reader identity and correction');
    snapshotAssert($db->commits === 1 && $db->locks === [], 'Model transaction committed and lock released');
};
$tests['actual alternate replay reuses immutable event without a second write'] = static function (): void {
    $db = new Uc074ApprovalSnapshotPdo(); $first = snapshotApprove($db); $again = snapshotApprove($db);
    snapshotAssert($again['idempotency_reused'] === true && $again['decision_event_uuid'] === $first['decision_event_uuid'], 'Stable functional replay');
    snapshotAssert(count($db->audits) === 1, 'No duplicate approval event');
};
$tests['alternate request rejects changed correction and preserves existing event'] = static function (): void {
    $db = new Uc074ApprovalSnapshotPdo(); snapshotApprove($db); $correction = snapshotCorrection(); $correction['amount'] = '-12.35';
    snapshotReject(409, static fn () => snapshotApprove($db, $correction));
    snapshotAssert(count($db->audits) === 1 && $db->rollbacks === 1 && $db->locks === [], 'Conflicting request rolled back');
};
$tests['reader detects drift in actual stored correction snapshot'] = static function (): void {
    $db = new Uc074ApprovalSnapshotPdo(); snapshotApprove($db); $event = $db->classifiedEvent();
    $stored = json_decode($event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR); $stored['correction']['amount'] = '-99.00';
    $event['CHANGESET_JSON'] = json_encode($stored, JSON_THROW_ON_ERROR); $view = snapshotProject($event);
    snapshotAssert($view['ready_for_uc005_ui'] === false && $view['correction_fingerprint_valid'] === false, 'Altered snapshot never executable');
};
$tests['actual alternate projection does not disclose approval evidence'] = static function (): void {
    $db = new Uc074ApprovalSnapshotPdo(); snapshotApprove($db);
    snapshotAssert(!str_contains(json_encode(snapshotProject($db->classifiedEvent()), JSON_THROW_ON_ERROR), 'PRIVATE'), 'Private justification not projected');
};
$tests['actual alternate producer enforces role before SQL'] = static function (): void {
    $db = new Uc074ApprovalSnapshotPdo(); $actor = snapshotActor(); $actor['fiscal_correction_scope'] = [];
    snapshotReject(403, static fn () => snapshotApproval()->approve($db, $actor, $db->invoice['UUID_FACTURA'], snapshotCorrection(), snapshotClassification(), snapshotEvidence()));
    snapshotAssert($db->statements === [] && $db->audits === [], 'No SQL without scope');
};
$tests['rejected fiscal source cannot produce rectification approval'] = static function (): void {
    $db = new Uc074ApprovalSnapshotPdo(); $db->invoice['ESTAT_AEAT'] = $db->record['ESTAT_AEAT'] = 'REJECTED';
    snapshotReject(409, static fn () => snapshotApprove($db));
    snapshotAssert($db->audits === [] && $db->rollbacks === 1 && $db->locks === [], 'Rejected source has no approval');
};
$tests['real documentary case confirms through real no-effect producer and verifier then remains readable'] = static function (): void {
    $db = new Uc074ApprovalSnapshotPdo(); $original = [$db->invoice, $db->record]; $core = snapshotCore($db);
    $proposed = $core->handle(snapshotActor(), snapshotNoEffectRequest($db));
    snapshotAssert($proposed['proposal']['decision'] === 'NO_FISCAL_EFFECT', 'Real source proposes documentary review');
    $done = $core->handle(snapshotActor(), ['action' => 'confirm_case', 'case_uuid' => $proposed['case_uuid'],
        'proposal_fingerprint' => $proposed['proposal_fingerprint'], 'confirmed' => true]);
    $event = $db->classifiedEvent(); $stored = json_decode($event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR); $view = snapshotProject($event);
    snapshotAssert($done['state'] === 'COMPLETED' && $done['result']['status'] === 'NO_FISCAL_EFFECT_APPROVED', 'Canonical no-effect producer committed');
    snapshotAssert($view['classification']['decision'] === 'NO_FISCAL_EFFECT'
        && $view['classification']['source_operation_id'] === $proposed['case_uuid'], 'Actual producer decision identity');
    snapshotAssert($view['eligible_for_uc005'] === false && $view['ready_for_uc005_ui'] === false
        && $view['correction'] === null && $view['correction_fingerprint'] === null, 'No invented rectification evidence');
    snapshotAssert(isset($stored['source_fingerprint'], $stored['business_source_fingerprint'])
        && !isset($stored['correction_fingerprint']), 'Verified source evidence without fake correction fingerprint');
    snapshotAssert(count($db->operations) === 1 && $db->operations[0]['FISCAL_IMPACT'] === 'NONE'
        && $db->operations[0]['ECONOMIC_IMPACT'] === 'NONE', 'Only explicit nonfiscal operational effect');
    snapshotAssert([$db->invoice, $db->record] === $original && $db->locks === [], 'Invoice and fiscal record unchanged');
    snapshotAssert(!str_contains(json_encode($view, JSON_THROW_ON_ERROR), 'PRIVATE'), 'No private no-effect evidence in reader');
    $count = count($db->audits);
    $again = $core->handle(snapshotActor(), ['action' => 'confirm_case', 'case_uuid' => $proposed['case_uuid'],
        'proposal_fingerprint' => $proposed['proposal_fingerprint'], 'confirmed' => true]);
    snapshotAssert($again === $done && count($db->audits) === $count && count($db->operations) === 1, 'Replay adds no producer write');
};
$tests['real no-effect verifier rejects attestation without persisted case'] = static function (): void {
    $db = new Uc074ApprovalSnapshotPdo();
    snapshotReject(409, static fn () => snapshotNoEffectService()->approve($db, snapshotActor(),
        $db->invoice['UUID_FACTURA'], snapshotNoEffectInput(), 'NFE-unpersisted-17'));
    snapshotAssert($db->audits === [] && $db->operations === [], 'Attestation alone never creates approval');
};
$tests['real no-effect verifier rejects proposed case before human confirmation'] = static function (): void {
    $db = new Uc074ApprovalSnapshotPdo(); snapshotCore($db)->handle(snapshotActor(), snapshotNoEffectRequest($db));
    snapshotReject(409, static fn () => snapshotNoEffectService()->approve($db, snapshotActor(),
        $db->invoice['UUID_FACTURA'], snapshotNoEffectInput(), 'NFE-unconfirmed-17'));
    snapshotAssert(count($db->audits) === 1 && $db->operations === [], 'Proposal alone is not approval');
};
$tests['legacy unavailable verifier remains a real no-effect approval fence'] = static function (): void {
    $db = new Uc074ApprovalSnapshotPdo();
    snapshotReject(409, static fn () => snapshotNoEffectService(true)->approve($db, snapshotActor(),
        $db->invoice['UUID_FACTURA'], snapshotNoEffectInput(), 'NFE-unavailable-17'));
    snapshotAssert($db->audits === [] && $db->operations === [], 'Unavailable route creates no evidence');
};

$tests['alternate source guard remains bound to the reviewed fingerprint'] = static function (): void {
    $db=new Uc074ApprovalSnapshotPdo();
    snapshotReject(409,static fn()=>snapshotApproval()->approve($db,snapshotActor(),$db->invoice['UUID_FACTURA'],snapshotCorrection(),snapshotClassification(),snapshotEvidence(),'strict-source-17',str_repeat('0',64)));
    snapshotAssert($db->audits===[] && !$db->inTransaction(),'No approval written for a mismatched reviewed source');
};
$tests['equivalent classification key order reuses the original event'] = static function (): void {
    $db=new Uc074ApprovalSnapshotPdo();$first=snapshotApprove($db);
    $again=snapshotApproval()->approve($db,snapshotActor(),$db->invoice['UUID_FACTURA'],snapshotCorrection(),array_reverse(snapshotClassification(),true),snapshotEvidence(),'snapshot-functional-17');
    snapshotAssert($again['decision_event_uuid']===$first['decision_event_uuid'] && count($db->audits)===1,'Equivalent legal classification is order independent');
};

$passed = 0; $failed = 0;
foreach ($tests as $name => $test) {
    try { $test(); ++$passed; echo '[PASS] ' . $name . "\n"; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] ' . $name . ': ' . $error->getMessage() . "\n"; }
}
$root = dirname(__DIR__, 2);
$paths = ['sif/src/Service/FiscalCorrectionApprovalService.php', 'sif/src/Service/FiscalNoEffectApprovalService.php',
    'sif/src/Service/FiscalCorrectionCaseNoEffectVerifier.php', 'sif/src/Service/FiscalCorrectionCaseSource.php',
    'sif/src/Service/FiscalCorrectionCaseService.php', 'sif/src/Service/FiscalCorrectionCaseExecutor.php',
    'sif/src/Repository/FiscalCorrectionCaseRepository.php', 'sif/src/Repository/SifAuditEventRepository.php',
    'sif/src/Repository/OperationalEventRepository.php', 'sif/src/Service/InvoiceQueryService.php',
    'sif/src/Service/RectificationDecisionFingerprint.php', 'sif/tests/run-uc074-approval-snapshot-no-db.php'];
$identity = [];
foreach ($paths as $path) {
    $bytes = file_get_contents($root . '/' . $path);
    if (!is_string($bytes)) { ++$failed; continue; }
    $identity[] = ['path' => $path, 'git_blob_sha1' => sha1('blob ' . strlen($bytes) . "\0" . $bytes), 'sha256' => hash('sha256', $bytes)];
}
echo 'UC-074 actual approval snapshots: ' . $passed . ' PASS / ' . $failed . " FAIL\n";
echo json_encode(['evidence_kind' => 'ACTUAL_APPROVAL_PRODUCERS_SQL_MODEL_TO_REAL_READER',
    'source_identity' => $identity, 'service_mocks' => false, 'synthetic_sql_storage' => true,
    'executed' => ['FiscalCorrectionApprovalService::approve', 'FiscalNoEffectApprovalService::approve',
        'FiscalCorrectionCaseNoEffectVerifier::verify', 'InvoiceQueryService::correctionDecisionProjection'],
    'not_executed' => ['MySQL', 'real transactions/advisory locks', 'HTTP/HMAC', 'hosting', 'AEAT or fiscal issuance']],
    JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
exit($failed === 0 ? 0 : 1);
