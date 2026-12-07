<?php
declare(strict_types=1);

/**
 * Real UC-074 source, classifier, record preview and no-effect verifier composed
 * over a SQL-only PDO model. No canonical service/repository is replaced.
 * Run: php sif/tests/run-uc074-case-source-no-db.php
 */
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/AeatFixtures.php';
require __DIR__ . '/Support/Fixtures.php';

use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionCaseRepository;
use Prisma\Sif\Repository\FiscalRecordRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Service\FiscalCorrectionCaseExecutor;
use Prisma\Sif\Service\FiscalCorrectionCaseNoEffectVerifier;
use Prisma\Sif\Service\FiscalCorrectionCaseService;
use Prisma\Sif\Service\FiscalCorrectionCaseSource;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\FiscalNoEffectApprovalPolicy;
use Prisma\Sif\Service\FiscalNoEffectSourceEvidenceGuard;
use Prisma\Sif\Service\FiscalRecordPayloadBuilder;
use Prisma\Sif\Service\FiscalRecordService;
use Prisma\Sif\Tests\Support\AeatFixtures;

final class Uc074SourceModelStatement extends PDOStatement
{
    private array $rows = [];
    private int $cursor = 0;
    public function __construct(private Uc074SourceModelPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->rows = $this->db->executeModel($this->sql, $params ?? []);
        $this->cursor = 0;
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[$this->cursor++] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = array_slice($this->rows, $this->cursor); $this->cursor = count($this->rows);
        return $rows;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        $row = $this->fetch();
        return $row === false ? false : (array_values($row)[$column] ?? false);
    }
}

/** SQL behaviour only. Unexpected statements fail instead of supplying defaults. */
final class Uc074SourceModelPdo extends PDO
{
    public ?array $invoice;
    public ?array $record;
    public array $queue;
    public array $audits = [];
    public array $sql = [];
    public int $begins = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    private bool $transaction = false;
    private array $locks = [];

    public function __construct(array $invoice, array $record, array $queue)
    {
        $this->invoice = $invoice; $this->record = $record; $this->queue = $queue;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc074SourceModelStatement($this, $query);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $statement = $this->prepare($query); $statement->execute(); return $statement;
    }
    public function beginTransaction(): bool
    {
        sourceAssert(!$this->transaction, 'Canonical preview cannot nest transactions');
        ++$this->begins; return $this->transaction = true;
    }
    public function commit(): bool { ++$this->commits; $this->transaction = false; return true; }
    public function rollBack(): bool { ++$this->rollbacks; $this->transaction = false; return true; }
    public function inTransaction(): bool { return $this->transaction; }

    public function executeModel(string $sql, array $params): array
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql));
        $this->sql[] = [$sql, $params];
        if ($sql === 'SELECT GET_LOCK(?, 5)') {
            sourceAssert(!isset($this->locks[$params[0]]), 'Duplicate SQL advisory lock');
            $this->locks[$params[0]] = true; return [['locked' => 1]];
        }
        if ($sql === 'SELECT RELEASE_LOCK(?)') {
            unset($this->locks[$params[0]]); return [['released' => 1]];
        }
        if (preg_match('/^SELECT \* FROM factura WHERE UUID_FACTURA = \?(?: FOR UPDATE)?$/D', $sql)) {
            return $this->invoice !== null && $params[0] === $this->invoice['UUID_FACTURA'] ? [$this->invoice] : [];
        }
        if (preg_match('/^SELECT \* FROM factura_registres WHERE UUID_FACTURA = \? ORDER BY FISCAL_ORDER DESC LIMIT 1(?: FOR UPDATE)?$/D', $sql)) {
            return $this->record !== null && $params[0] === $this->record['UUID_FACTURA'] ? [$this->record] : [];
        }
        if (preg_match('/^SELECT ID, STATUS, ATTEMPTS, PAYLOAD_JSON FROM fiscal_queue WHERE UUID_FACTURA = \? ORDER BY ID DESC(?: FOR UPDATE)?$/D', $sql)) {
            return array_values(array_filter($this->queue, static fn (array $row): bool => $row['UUID_FACTURA'] === $params[0]));
        }
        if (preg_match('/^SELECT \* FROM fiscal_queue WHERE IDEMPOTENCY_KEY = \?(?: FOR UPDATE)?$/D', $sql)) {
            return array_values(array_filter($this->queue, static fn (array $row): bool => ($row['IDEMPOTENCY_KEY'] ?? null) === $params[0]));
        }
        if ($sql === "SELECT * FROM factura_registres WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA' ORDER BY FISCAL_ORDER LIMIT 2 FOR UPDATE") {
            return $this->record !== null && $params[0] === $this->record['UUID_FACTURA'] ? [$this->record] : [];
        }
        if ($sql === 'SELECT * FROM fiscal_chain_state WHERE ID = 1') {
            return [['ID' => 1, 'LAST_FISCAL_ORDER' => $this->record['FISCAL_ORDER'], 'LAST_HASH' => $this->record['HASH_FACT']]];
        }
        if ($sql === 'SELECT PAYLOAD_JSON FROM factura_registres WHERE FISCAL_ORDER = ?') {
            return (int) $params[0] === (int) $this->record['FISCAL_ORDER'] ? [['PAYLOAD_JSON' => $this->record['PAYLOAD_JSON']]] : [];
        }
        if (str_starts_with($sql, 'INSERT INTO sif_audit_event (')) {
            sourceAssert(!$this->transaction, 'Case snapshots must be independently durable');
            $fields = ['UUID_EVENT', 'REQUEST_ID', 'CORRELATION_ID', 'CAUSATION_ID', 'ACTION', 'RESULT',
                'RESOURCE_TYPE', 'RESOURCE_ID', 'SOURCE_ENVIRONMENT', 'SOURCE_CHANNEL', 'ACTOR_TYPE',
                'ACTOR_ID', 'ACTOR_ROLE', 'REASON_CODE', 'BEFORE_HASH', 'AFTER_HASH', 'CHANGESET_JSON',
                'ERROR_CODE', 'OCCURRED_AT'];
            sourceAssert(count($params) === count($fields), 'Complete immutable audit event');
            $this->audits[] = ['ID' => count($this->audits) + 1] + array_combine($fields, $params);
            return [];
        }
        if (str_starts_with($sql, 'SELECT RESOURCE_ID, ACTOR_ID, SOURCE_ENVIRONMENT, CHANGESET_JSON FROM sif_audit_event')) {
            $rows = array_filter($this->audits, static function (array $row) use ($sql, $params): bool {
                if ($row['RESOURCE_TYPE'] !== 'FISCAL_CORRECTION_CASE') return false;
                if (str_contains($sql, 'JSON_EXTRACT')) {
                    $case = json_decode($row['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR)['case'];
                    return $row['ACTOR_ID'] === $params[0] && $row['SOURCE_ENVIRONMENT'] === $params[1]
                        && $case['operation_request_id'] === $params[2];
                }
                return $row['RESOURCE_ID'] === $params[0];
            });
            return $rows === [] ? [] : [array_values($rows)[count($rows) - 1]];
        }
        throw new RuntimeException('Unexpected source SQL: ' . $sql);
    }
}

function sourceAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function sourceReject(int $code, callable $work): void
{
    try { $work(); }
    catch (SifException $error) {
        sourceAssert($error->getCode() === $code, 'Expected HTTP ' . $code . ', got ' . $error->getCode() . ': ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected HTTP ' . $code . ' rejection');
}
function sourceActor(): array
{
    return ['actor_id' => 'staff-source-17', 'request_id' => 'source-transport-17',
        'source_channel' => 'INTERNAL_API', 'roles' => ['STAFF_TEST'],
        'fiscal_correction_role' => 'STAFF_TEST', 'fiscal_correction_scope' => ['approve_rectification' => true]];
}
function sourceRequest(string $cause = 'NO_CHANGE_REVIEW', array $details = []): array
{
    return ['operation_request_id' => '40000000-0000-4000-8000-000000000001',
        'uuid_factura' => '10000000-0000-4000-8000-000000000001',
        'cause' => $cause, 'business_facts' => 'Documentary review of the immutable issued invoice.',
        'legal_basis' => 'The issued document and the authoritative source have not changed.',
        'details' => $details, 'source_type' => 'INVOICE_REVIEW',
        'source_id' => '10000000-0000-4000-8000-000000000001'];
}
function sourceFixture(bool $exempt = false): object
{
    $aeat = AeatFixtures::snapshot();
    $fields = $aeat['record'];
    $fields['IDFactura']['NumSerieFactura'] = 'A2024/000033';
    if ($exempt) {
        $fields['Desglose'] = ['DetalleDesglose' => [['Impuesto' => '01', 'ClaveRegimen' => '01',
            'OperacionExenta' => 'E1', 'BaseImponibleOimporteNoSujeto' => '100.00']]];
        $fields['CuotaTotal'] = '0.00'; $fields['ImporteTotal'] = '100.00';
    }
    $aeat = (new RecordFactory())->freeze('RegistroAlta', $aeat['header'], $fields, null,
        new DateTimeImmutable('2024-01-01T19:20:30+01:00'));
    $uuid = '10000000-0000-4000-8000-000000000001';
    $invoice = ['ID' => 17, 'UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => 'A2024/000033',
        'TIPUS_SERIE' => 'A', 'ANY_FACT' => 2024, 'NUM_SEQ' => 33, 'TIPUS_FACTURA' => 'F1',
        'DATA_EMISSIO' => '2024-01-01', 'DATA_OPERACIO' => '2024-01-01', 'EMESA_ABANS_COBRAMENT' => 0,
        'E_FACT' => 0, 'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_AEAT' => 'ACCEPTED',
        'BILLING_NOM_RAO' => 'CLIENT DE PROVES', 'BILLING_NIF_CIF' => '12345678Z',
        'BILLING_ADRECA' => 'Carrer sintètic 17', 'BILLING_CP' => '08001',
        'BILLING_POBLACIO' => 'Barcelona', 'BILLING_PROVINCIA' => 'Barcelona',
        'BILLING_PAIS' => 'ES', 'BILLING_EMAIL' => 'synthetic@example.invalid',
        'IMPORT_BASE' => '100.00', 'BASE_IMPOSABLE' => '100.00',
        'IVA_REGIM' => $exempt ? 'EXEMPT' : 'TAXABLE', 'IVA_PCT' => $exempt ? '0.00' : '21.00',
        'IVA_IMPORT' => $exempt ? '0.00' : '21.00', 'TOTAL' => $exempt ? '100.00' : '121.00',
        'CAUSA_EXEMPCIO_NO_SUBJECTA' => $exempt ? 'E1' : null];
    // The record is a complete immutable issued-invoice source. Synthetic
    // hashes and an AEAT tree alone cannot attest UC075/076 origin integrity.
    $payload = Fixtures::invoicePayload(['billing' => ['name' => $invoice['BILLING_NOM_RAO']],
        'totals' => ['import_base' => '100.00', 'taxable_base' => '100.00',
            'iva_regim' => $invoice['IVA_REGIM'], 'exemption_reason' => $exempt ? 'E1' : null,
            'iva_pct' => $invoice['IVA_PCT'], 'iva_import' => $invoice['IVA_IMPORT'], 'total' => $invoice['TOTAL']],
        'lines' => [['unit_price' => '100.00', 'base' => '100.00', 'import_base' => '100.00',
            'taxable_base' => '100.00', 'iva_regim' => $invoice['IVA_REGIM'],
            'exemption_reason' => $exempt ? 'E1' : null, 'iva_pct' => $invoice['IVA_PCT'],
            'iva_import' => $invoice['IVA_IMPORT'], 'total' => $invoice['TOTAL']]]]);
    $snapshot = ['version' => 1, 'invoice' => ['number' => $invoice['NUM_VISIBLE'], 'type' => 'F1',
        'issued_at' => '2024-01-01T19:20:30+01:00', 'billing' => $payload['billing'],
        'totals' => $payload['totals'], 'lines' => $payload['lines']],
        'issuer' => ['name' => 'EMISOR TEST', 'nif' => '89890001K'],
        'system' => ['producer_name' => 'PRODUCTOR TEST', 'producer_nif' => '89890001K',
            'name' => 'SIF TEST', 'id' => 'PM', 'version' => 'TEST', 'installation_id' => 'SYNTHETIC']];
    $mapped = (new FiscalMapper())->map($snapshot); $mappedFields = $mapped['aeat_fields'];
    $aeat = (new RecordFactory())->freeze('RegistroAlta', $mapped['aeat_header'], $mappedFields, null,
        new DateTimeImmutable('2024-01-01T19:20:30+01:00'));
    $frozen = ['uuid_factura' => $uuid, 'num_visible' => $invoice['NUM_VISIBLE'], 'fiscal_order' => 1,
        'type' => 'F1', 'aeat' => $aeat, 'fiscal_snapshot' => $snapshot,
        'fiscal_snapshot_sha256' => (new \Prisma\Sif\Service\PayloadIdempotencyValidator())->calculateHash($snapshot)];
    $record = ['ID' => 21, 'UUID_FACTURA' => $uuid, 'FISCAL_ORDER' => 1,
        'TIPUS_REGISTRE' => 'ALTA', 'ESTAT_AEAT' => 'ACCEPTED',
        'HASH_FACT' => (new HashCalculator())->calculate($frozen, null), 'HASH_FACT_ANT' => null,
        'PAYLOAD_JSON' => json_encode($frozen, JSON_THROW_ON_ERROR)];
    $queue = [['ID' => 31, 'UUID_FACTURA' => $uuid, 'STATUS' => 'SENT', 'ATTEMPTS' => 1,
        'IDEMPOTENCY_KEY' => 'AEAT|ORIGINAL', 'PAYLOAD_JSON' => json_encode(['fiscal_order' => 1], JSON_THROW_ON_ERROR)]];
    $config = ['env' => 'test', 'fiscal_correction' => ['enabled' => true, 'workflow_enabled' => true,
        'policy_version' => 'TEST-UC074-POLICY-1', 'write_roles' => ['STAFF_TEST'],
        'no_effect_enabled' => true, 'no_effect_write_roles' => ['STAFF_TEST'],
        'no_effect_reason_codes' => ['DOCUMENT_REVIEW_UNCHANGED'], 'no_effect_operation_types' => ['INVOICE_REVIEW'],
        'workflow_record_write_roles' => ['STAFF_TEST']],
        'rectification' => ['enabled' => true, 'write_roles' => ['STAFF_TEST']]];
    $db = new Uc074SourceModelPdo($invoice, $record, $queue);
    $source = new FiscalCorrectionCaseSource($db, $config);
    $store = new FiscalCorrectionCaseRepository($db);
    $core = new FiscalCorrectionCaseService($store, $source, new FiscalCorrectionCaseExecutor($db, $config),
        'TEST', $config['fiscal_correction']['policy_version'], static fn (): int => 1000,
        static fn (): string => '30000000-0000-4000-8000-000000000001');
    return (object) compact('db', 'source', 'store', 'core', 'config', 'aeat', 'mappedFields');
}
function sourceBuild(object $f, string $cause = 'NO_CHANGE_REVIEW', array $details = []): array
{
    return $f->source->build(sourceActor(), sourceRequest($cause, $details), '30000000-0000-4000-8000-000000000001');
}
function sourceDurableProposal(object $f, string $cause = 'NO_CHANGE_REVIEW', array $details = []): array
{
    return $f->core->handle(sourceActor(), ['action' => 'propose_case'] + sourceRequest($cause, $details));
}
function sourceStartedCase(object $f): array
{
    $dto = sourceDurableProposal($f);
    $case = $f->store->load($dto['case_uuid']);
    $case['state'] = 'EXECUTION_STARTED';
    // Simulate the durable hand-off point, not an approval or fiscal execution.
    $f->store->save($case, 'EXECUTION_STARTED', sourceActor());
    return $case;
}
function sourceClassification(object $f, array $case): array
{
    $cfg = $f->config['fiscal_correction'];
    return (new FiscalNoEffectApprovalPolicy($cfg['policy_version'], $cfg['no_effect_reason_codes'],
        $cfg['no_effect_operation_types']))->classify($case['proposal']['plan']['no_effect_input'])['classification'];
}
function sourceVerifier(object $f, array $classification): array
{
    return (new FiscalCorrectionCaseNoEffectVerifier())->verify($f->db, $f->db->invoice, $f->db->record, $classification);
}
function sourceRecordPreview(object $f, array $proposal): array
{
    return (new FiscalRecordService(new TransactionRunner($f->db), new ManualPaymentInvoiceRepository(),
        new FiscalRecordRepository(new HashCalculator()), new FiscalRecordPayloadBuilder()))
        ->previewByUuid($f->db->invoice['UUID_FACTURA'], $proposal['decision'], $proposal['plan']['record_input']);
}

$tests = [];
$tests['no-effect proposal uses real canonical policy and read-only source'] = static function (): void {
    $f = sourceFixture(); $p = sourceBuild($f);
    sourceAssert($p['available'] === true && $p['decision'] === 'NO_FISCAL_EFFECT' && $p['target_uc'] === 'UC-074', 'No-effect route');
    sourceAssert($p['plan']['no_effect_input']['source_operation_id'] === '30000000-0000-4000-8000-000000000001', 'Owned review case reference');
    sourceAssert($f->db->audits === [] && $f->db->begins === 0, 'A proposal does not approve or mutate the source');
};
$tests['no-effect proof is tied to its own durable case and the evidence guard'] = static function (): void {
    $f = sourceFixture(); $case = sourceStartedCase($f); $classification = sourceClassification($f, $case);
    $proof = sourceVerifier($f, $classification);
    $business = (new FiscalNoEffectSourceEvidenceGuard())->assertVerified($proof, $classification,
        $case['uuid_factura'], $case['proposal']['source_fingerprint']);
    sourceAssert($proof['no_fiscal_change'] === true && $business === $case['proposal']['business_source_fingerprint'], 'Persisted authoritative proof');
    sourceAssert(count($f->db->audits) === 2 && $f->db->audits[1]['ACTION'] === 'FISCAL_CORRECTION_CASE_EXECUTION_STARTED', 'Append-only hand-off evidence');
};
$tests['a documentary declaration without a persisted case cannot prove no effect'] = static function (): void {
    $f = sourceFixture();
    $classification = ['source_operation_type' => 'INVOICE_REVIEW', 'source_operation_id' => '30000000-0000-4000-8000-000000000001',
        'reason_code' => 'DOCUMENT_REVIEW_UNCHANGED', 'policy_version' => $f->config['fiscal_correction']['policy_version']];
    sourceReject(409, static fn () => sourceVerifier($f, $classification));
};
$tests['unconfirmed durable proposal cannot supply executable no-effect evidence'] = static function (): void {
    $f = sourceFixture(); $dto = sourceDurableProposal($f); $case = $f->store->load($dto['case_uuid']);
    sourceReject(409, static fn () => sourceVerifier($f, sourceClassification($f, $case)));
};
$tests['no-effect verifier rejects another producer type'] = static function (): void {
    $f = sourceFixture(); $case = sourceStartedCase($f); $classification = sourceClassification($f, $case);
    $classification['source_operation_type'] = 'INSCRIPTION_CANCELLATION';
    sourceReject(409, static fn () => sourceVerifier($f, $classification));
};
$tests['no-effect verifier rejects a different policy'] = static function (): void {
    $f = sourceFixture(); $case = sourceStartedCase($f); $classification = sourceClassification($f, $case);
    $classification['policy_version'] = 'OTHER-POLICY';
    sourceReject(409, static fn () => sourceVerifier($f, $classification));
};
$tests['no-effect verifier rejects a different invoice identity'] = static function (): void {
    $f = sourceFixture(); $case = sourceStartedCase($f); $classification = sourceClassification($f, $case);
    $f->db->invoice['UUID_FACTURA'] = '10000000-0000-4000-8000-000000000009';
    sourceReject(409, static fn () => sourceVerifier($f, $classification));
};
$tests['foreign cancellation and course-change producers fail closed'] = static function (): void {
    foreach (['INSCRIPTION_CANCELLATION', 'COURSE_CHANGE'] as $type) {
        $f = sourceFixture(); $request = sourceRequest(); $request['source_type'] = $type;
        sourceReject(409, static fn () => $f->source->build(sourceActor(), $request, '30000000-0000-4000-8000-000000000001'));
        sourceAssert($f->db->sql === [], 'Foreign source cannot borrow invoice-review evidence');
    }
};
$tests['invoice review cannot name an unrelated source identifier'] = static function (): void {
    $f = sourceFixture(); $request = sourceRequest(); $request['source_id'] = 'unrelated-operation';
    sourceReject(409, static fn () => $f->source->build(sourceActor(), $request, '30000000-0000-4000-8000-000000000001'));
};
foreach ([['BEFORE_PAYMENT', [], 'UC-004', 'UC004_NOT_IMPLEMENTED'],
    ['NEW_ORDINARY', ['operation_uuid' => '50000000-0000-4000-8000-000000000001'], 'UC-001', 'COMMERCIAL_SOURCE_REQUIRED'],
    ['OTHER', [], 'UC-008/081', 'SOURCE_REVIEW_REQUIRED']] as [$cause, $details, $target, $reason]) {
    $tests[$cause . ' remains a durable review without inventing an executor'] = static function () use ($cause, $details, $target, $reason): void {
        $f = sourceFixture(); $dto = sourceDurableProposal($f, $cause, $details);
        $stored = $f->store->load($dto['case_uuid']);
        sourceAssert($dto['state'] === 'REVIEW_REQUIRED' && $dto['capabilities']['confirm'] === false, 'Review state');
        sourceAssert($stored['proposal']['target_uc'] === $target && $stored['proposal']['reason_code'] === $reason, 'Explicit pending dependency');
        sourceAssert(count($f->db->audits) === 1 && $f->db->audits[0]['RESOURCE_TYPE'] === 'FISCAL_CORRECTION_CASE', 'Review case is persisted');
    };
}
$tests['disabled no-effect policy requires review'] = static function (): void {
    $f = sourceFixture(); $config = $f->config; $config['fiscal_correction']['no_effect_enabled'] = false;
    $source = new FiscalCorrectionCaseSource($f->db, $config);
    $p = $source->build(sourceActor(), sourceRequest(), '30000000-0000-4000-8000-000000000001');
    sourceAssert($p['available'] === false && $p['reason_code'] === 'NO_EFFECT_ROUTE_UNAVAILABLE', 'Disabled route is not assumed executable');
};
$tests['client no-fiscal-change statements cannot replace source evidence'] = static function (): void {
    $f = sourceFixture();
    sourceReject(422, static fn () => sourceBuild($f, 'NO_CHANGE_REVIEW', ['no_fiscal_change_confirmed' => true]));
};
$tests['registration cancellation rejects caller AEAT fields'] = static function (): void {
    $f = sourceFixture();
    sourceReject(422, static fn () => sourceBuild($f, 'REGISTRATION_CANCELLATION', ['aeat_fields' => ['SinRegistroPrevio' => 'S']]));
};
$tests['registration subsanation rejects caller corrected fields'] = static function (): void {
    $f = sourceFixture();
    sourceReject(422, static fn () => sourceBuild($f, 'REGISTRATION_SUBSANATION', ['correction_summary' => 'A registration review.', 'corrected_fields' => $f->aeat['record']]));
};
$tests['recipient correction rejects arbitrary fiscal overrides'] = static function (): void {
    $f = sourceFixture(true);
    sourceReject(422, static fn () => sourceBuild($f, 'RECIPIENT_CORRECTION', ['billing' => ['name' => 'Corrected', 'nif' => '87654321X'], 'fiscal' => ['total' => '1.00']]));
};
foreach (['invoice_state', 'invoice_aeat', 'record_aeat', 'queue_status', 'queue_attempts'] as $drift) {
    $tests[$drift . ' drift is detected even when the immutable fiscal hash is unchanged'] = static function () use ($drift): void {
        $f = sourceFixture(); $case = sourceStartedCase($f); $classification = sourceClassification($f, $case);
        match ($drift) {
            'invoice_state' => $f->db->invoice['ESTAT_FACTURA'] = 'CANCELLED',
            'invoice_aeat' => $f->db->invoice['ESTAT_AEAT'] = 'REJECTED',
            'record_aeat' => $f->db->record['ESTAT_AEAT'] = 'REJECTED',
            'queue_status' => $f->db->queue[0]['STATUS'] = 'PROCESSING',
            'queue_attempts' => $f->db->queue[0]['ATTEMPTS'] = 2,
        };
        sourceAssert((new FiscalCorrectionSourceFingerprint())->calculate($f->db->invoice, $f->db->record)
            === $case['proposal']['source_fingerprint'], 'Test isolates status/delivery changes outside immutable fingerprint');
        sourceReject(409, static fn () => $f->source->verify(sourceActor(), $case));
        sourceReject(409, static fn () => sourceVerifier($f, $classification));
    };
}
$tests['accepted cancellation preview uses real AEAT factory without persistence'] = static function (): void {
    $f = sourceFixture(); $p = sourceBuild($f, 'REGISTRATION_CANCELLATION', ['detail' => 'Improper initial registration evidenced by this review.']);
    sourceAssert($p['available'] === true && $p['decision'] === 'ANULACIO' && $p['target_uc'] === 'UC-075', 'Cancellation route');
    sourceAssert($p['plan']['record_input']['cancellation_mode'] === 'NORMAL', 'Accepted registration uses normal mode');
    $preview = sourceRecordPreview($f, $p);
    sourceAssert($preview['payload']['aeat']['type'] === 'RegistroAnulacion'
        && $preview['payload']['aeat']['record']['Encadenamiento']['RegistroAnterior']['Huella'] === $f->aeat['record']['Huella'], 'Official cancellation factory and chain');
    sourceAssert($f->db->audits === [] && $f->db->commits === 2, 'Both previews are read-only transactions');
};
$tests['accepted subsanation preview regenerates the immutable registration only'] = static function (): void {
    $f = sourceFixture(); $p = sourceBuild($f, 'REGISTRATION_SUBSANATION', ['correction_summary' => 'Review and regenerate the registration from its immutable data.']);
    sourceAssert($p['available'] === true && $p['decision'] === 'SUBSANACIO' && $p['target_uc'] === 'UC-076', 'Subsanation route');
    sourceAssert($p['plan']['record_input']['corrected_fields'] === $f->mappedFields, 'Corrected fields come from immutable AEAT source');
    $preview = sourceRecordPreview($f, $p);
    sourceAssert($preview['payload']['aeat']['type'] === 'RegistroAlta'
        && $preview['payload']['aeat']['record']['Subsanacion'] === 'S'
        && $preview['payload']['aeat']['record']['RechazoPrevio'] === 'N', 'Official subsanation factory');
    sourceAssert($f->db->invoice['TOTAL'] === '121.00' && $f->db->audits === [], 'Issued amounts are preserved');
};
foreach ([['REGISTRATION_CANCELLATION', 'cancellation_mode'], ['REGISTRATION_SUBSANATION', 'subsanation_kind']] as [$cause, $key]) {
    $tests[$cause . ' derives rejection mode from the real source'] = static function () use ($cause, $key): void {
        $f = sourceFixture(); $f->db->record['ESTAT_AEAT'] = $f->db->invoice['ESTAT_AEAT'] = 'REJECTED';
        $p = sourceBuild($f, $cause, $cause === 'REGISTRATION_SUBSANATION' ? ['correction_summary' => 'Repair the rejected registration.'] : []);
        sourceAssert($p['available'] === true && $p['plan']['record_input'][$key] === 'RECHAZO_PREVIO', 'Rejected mode from persisted state');
    };
    $tests[$cause . ' derives never-attempted mode from the queue'] = static function () use ($cause, $key): void {
        $f = sourceFixture(); $f->db->record['ESTAT_AEAT'] = $f->db->invoice['ESTAT_AEAT'] = 'PENDING';
        $f->db->queue[0]['STATUS'] = 'PENDING'; $f->db->queue[0]['ATTEMPTS'] = 0;
        $p = sourceBuild($f, $cause, $cause === 'REGISTRATION_SUBSANATION' ? ['correction_summary' => 'Repair the never attempted registration.'] : []);
        sourceAssert($p['available'] === true && $p['plan']['record_input'][$key] === 'SIN_REGISTRO_PREVIO', 'Unsent mode requires zero attempts');
    };
    $tests[$cause . ' unresolved queue is a review rather than another route'] = static function () use ($cause): void {
        $f = sourceFixture(); $f->db->queue[0]['STATUS'] = 'REVIEW';
        $p = sourceBuild($f, $cause, $cause === 'REGISTRATION_SUBSANATION' ? ['correction_summary' => 'Repair a registration under review.'] : []);
        sourceAssert($p['available'] === false && $p['decision'] === 'REVIEW_REQUIRED', 'Canonical transition conflict is preserved as review');
        sourceAssert($f->db->rollbacks === 1, 'Canonical preview rolls back before any write');
    };
}
$tests['recipient correction composes R4 substitution with exact original amounts'] = static function (): void {
    $f = sourceFixture(true);
    $p = sourceBuild($f, 'RECIPIENT_CORRECTION', ['billing' => ['name' => 'DESTINATARI CORREGIT', 'nif' => '87654321X']]);
    sourceAssert($p['available'] === true && $p['decision'] === 'RECTIFICATION' && $p['target_uc'] === 'UC-005', 'Canonical recipient route');
    sourceAssert($p['plan']['approval']['invoice_type'] === 'R4' && $p['plan']['approval']['rectification_mode'] === 'SUBSTITUCIO', 'Canonical R4/S policy');
    sourceAssert($p['plan']['invoice_payload']['totals']['total'] === '100.00'
        && $p['plan']['invoice_payload']['totals']['iva_import'] === '0.00'
        && $p['plan']['invoice_payload']['billing']['nif'] === '87654321X', 'Frozen exact totals and corrected recipient');
    sourceAssert($f->db->commits === 1 && $f->db->audits === [], 'Preflight does not approve or issue');
};
$tests['human proposal displays the frozen recipient and invoice detail before approval'] = static function (): void {
    $f = sourceFixture(true); $f->db->invoice['BANK_ACCOUNT'] = 'ES-private-account';
    $dto = sourceDurableProposal($f, 'RECIPIENT_CORRECTION', ['billing' => ['name' => 'DESTINATARI CORREGIT', 'nif' => '87654321X']]);
    $display = $dto['proposal']['display'];
    sourceAssert($dto['state'] === 'PROPOSED' && $display['billing_name'] === 'DESTINATARI CORREGIT'
        && $display['billing_nif'] === '87654321X' && $display['billing_address'] === 'Carrer sintètic 17'
        && $display['billing_cp'] === '08001' && $display['billing_city'] === 'Barcelona'
        && $display['billing_province'] === 'Barcelona' && $display['billing_country'] === 'ES', 'Frozen recipient is reviewable');
    sourceAssert($display['concept'] !== '' && $display['quantity'] === '1.00'
        && $display['unit_price'] === '100.00' && $display['discount_amount'] === '0.00'
        && $display['original_total'] === '100.00' && $display['amount'] === '100.00'
        && $display['difference'] === '0.00', 'Frozen line, total and net fiscal effect are reviewable');
    $public = json_encode($dto, JSON_THROW_ON_ERROR);
    sourceAssert(!str_contains($public, 'ES-private-account') && !str_contains($public, 'synthetic@example.invalid')
        && !isset($dto['proposal']['plan']), 'Public proposal excludes bank, communication and executor plan data');
};
$tests['difference proposal takes the original fiscal total from immutable AEAT data'] = static function (): void {
    $f = sourceFixture(true); $f->db->invoice['TOTAL'] = '999.00';
    $p = sourceBuild($f, 'RECTIFICATION', ['invoice_type' => 'R1',
        'correction' => ['amount' => '-25.00', 'mode' => 'DIFERENCIES',
            'concept' => 'A documented partial correction']]);
    sourceAssert($p['available'] === true && $p['decision'] === 'RECTIFICATION', 'Canonical differences proposal');
    sourceAssert($p['display']['original_total'] === '100.00' && $p['display']['amount'] === '-25.00'
        && $p['display']['difference'] === '-25.00', 'Mutable invoice summary cannot change the immutable fiscal total or net effect');
    sourceAssert($p['plan']['invoice_payload']['rectification']['mode'] === 'DIFERENCIES', 'Existing canonical difference executor payload');
};
$tests['recipient correction with unchanged billing is rejected by canonical policy'] = static function (): void {
    $f = sourceFixture(true);
    sourceReject(422, static fn () => sourceBuild($f, 'RECIPIENT_CORRECTION', ['billing' => ['name' => 'CLIENT DE PROVES', 'nif' => '12345678Z']]));
    sourceAssert($f->db->rollbacks === 1, 'Canonical policy rejects before approval');
};
$tests['rejected original cannot be silently rectified instead of repaired'] = static function (): void {
    $f = sourceFixture(true); $f->db->invoice['ESTAT_AEAT'] = $f->db->record['ESTAT_AEAT'] = 'REJECTED';
    $p = sourceBuild($f, 'RECIPIENT_CORRECTION', ['billing' => ['name' => 'DESTINATARI CORREGIT', 'nif' => '87654321X']]);
    sourceAssert($p['available'] === false && $p['decision'] === 'REVIEW_REQUIRED', 'Source guard does not guess an alternative fiscal route');
};
$tests['missing fiscal record cannot create a proposal'] = static function (): void {
    $f = sourceFixture(); $f->db->record = null;
    sourceReject(409, static fn () => sourceBuild($f));
};

$tests['recipient total cannot launder a native float through the common source'] = static function (): void {
    $f = sourceFixture(true);
    $f->db->invoice['TOTAL'] = 100.0;
    sourceReject(422, static fn () => sourceBuild($f, 'RECIPIENT_CORRECTION', ['billing' => ['name' => 'DESTINATARI CORREGIT', 'nif' => '87654321X']]));
    sourceAssert($f->db->audits === [] && !$f->db->inTransaction(), 'Invalid money cannot produce an approval');
};

$pass = 0; $fail = 0;
foreach ($tests as $name => $test) {
    try { $test(); ++$pass; echo "[PASS] {$name}\n"; }
    catch (Throwable $error) { ++$fail; echo "[FAIL] {$name}: {$error->getMessage()}\n"; }
}
echo "UC-074 concrete source composition: {$pass} PASS / {$fail} FAIL\n";
echo "NO EXECUTAT: real MySQL locking/commit durability, fiscal mutation executors, HTTP/HMAC, AEAT delivery and hosting.\n";
exit($fail === 0 && $pass === count($tests) ? 0 : 1);
