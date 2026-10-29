<?php

declare(strict_types=1);

// Real UC090 journals/readers; only the database and approved commercial
// decision source are simulated. This does not prove MySQL locks or HTTP ACL.
foreach ([
    'Exception/SifException', 'Repository/EnrollmentPaymentFlowLockRepository',
    'Service/LateDiscountSifLedgerEvidenceReader', 'Service/LateDiscountPaymentScopeReader',
    'Service/LateDiscountPostpaymentApprovalJournal',
    'Service/LateDiscountPostpaymentApprovalEvidenceReader',
    'Service/LateDiscountPostpaymentCoverageJournal',
    'Service/LateDiscountWebEnrollmentEvidenceReader', 'Service/LateDiscountPaymentGroupBinding',
    'Service/LateDiscountPaymentGroupEvidenceService', 'Service/LateDiscountPostpaymentGroupEvidenceService',
] as $class) {
    require_once dirname(__DIR__, 2) . '/src/' . $class . '.php';
}

use Prisma\Sif\Service\LateDiscountPostpaymentApprovalJournal;
use Prisma\Sif\Service\LateDiscountPostpaymentApprovalEvidenceReader;
use Prisma\Sif\Service\LateDiscountPostpaymentCoverageJournal;
use Prisma\Sif\Service\LateDiscountWebEnrollmentEvidenceReader;
use Prisma\Sif\Service\LateDiscountPaymentGroupBinding;
use Prisma\Sif\Service\LateDiscountPaymentScopeReader;
use Prisma\Sif\Service\LateDiscountPaymentGroupEvidenceService;
use Prisma\Sif\Service\LateDiscountPostpaymentGroupEvidenceService;

function uc090CoverageUuid(int $id): string
{
    return sprintf('00000000-0000-4000-8000-%012d', $id);
}

final class Uc090CoverageDb extends PDO
{
    public bool $active = true;
    public ?string $failPrepareOn = null;
    public ?string $failExecuteOn = null;
    public bool $failCoverageRowCount = false;
    public bool $missingFlowLock = false;
    public ?Closure $overrideSelect = null;
    public int $coverageInserts = 0;
    public int $approvalInserts = 0;
    public array $sql = [];
    public array $approvals = [];
    public array $coverages = [];
    public array $payments = [];
    public array $credits = [];
    public array $invoices = [];
    public array $lines = [];
    public array $relations = [];
    public array $allocations = [];
    public array $funds = [];
    public array $provenance = [];
    public array $rectifications = [];
    public string $role = 'SIF';
    public array $events = [];

    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool { throw new RuntimeException('Caller owns the transaction.'); }
    public function commit(): bool { throw new RuntimeException('Service must not commit.'); }
    public function rollBack(): bool { throw new RuntimeException('Service must not roll back.'); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $sql = preg_replace('/\s+/', ' ', trim($query));
        $this->sql[] = $sql;
        if ($this->failPrepareOn !== null && str_contains($sql, $this->failPrepareOn)) return false;
        return new Uc090CoverageStatement($this, $sql);
    }

    public function select(string $sql, array $p): array
    {
        $rows = $this->selectRows($sql, $p);
        return $this->overrideSelect === null ? $rows : ($this->overrideSelect)($sql, $p, $rows);
    }

    private function selectRows(string $sql, array $p): array
    {
        $filter = static fn(array $rows, callable $test): array => array_values(array_filter($rows, $test));
        if (str_contains($sql, 'FROM information_schema.TABLES')) {
            return [['TABLE_NAME'=>'discount_documentary_projection','ENGINE'=>'InnoDB'],['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB']];
        }
        if (str_contains($sql, 'FROM inscripcions WHERE IDPAG')) return [['ID'=>'99'],['ID'=>'200']];
        if (str_contains($sql, 'FROM inscripcions WHERE ID =')) {
            return [['ID'=>'99','IDPAG'=>'77','TIPUS_DESC'=>'5','VALID_DESC'=>'0','A_PAGAR'=>'100.00','PAGAMENT'=>'100.00','FACTURA_RELACIONADA'=>null]];
        }
        if (str_contains($sql, 'FROM discount_documentary_projection')) return [];
        if (str_contains($sql, 'FROM enrollment_payment_flow_lock')) {
            return $this->missingFlowLock ? [] : [['SOURCE_ID' => $p[1]]];
        }
        if (str_contains($sql, 'FROM uc090_postpayment_coverage')) {
            return isset($this->coverages[$p[0]]) ? [$this->coverages[$p[0]]] : [];
        }
        if (str_contains($sql, 'FROM uc090_postpayment_commercial_approval')) {
            if (str_contains($sql, 'WHERE SOURCE_REF')) {
                return $filter($this->approvals, static fn($r) => $r['SOURCE_REF'] === $p[0] || $r['REQUEST_ID'] === $p[1]);
            }
            return isset($this->approvals[$p[0]]) ? [$this->approvals[$p[0]]] : [];
        }
        if (str_contains($sql, 'FROM payment_transaction')) {
            return isset($this->payments[$p[0]]) ? [$this->payments[$p[0]]] : [];
        }
        if (str_contains($sql, 'FROM credit_balance')) {
            return isset($this->credits[$p[0]]) ? [$this->credits[$p[0]]] : [];
        }
        if (str_contains($sql, 'FROM factura_linia fl JOIN factura f')) {
            $rows = [];
            foreach ($this->lines as $line) {
                if ($line['SOURCE_TYPE'] !== 'INSCRIPCIO' || $line['SOURCE_ID'] !== (string)$p[0]) continue;
                $invoice = $this->invoices[$line['UUID_FACTURA']] ?? null;
                if ($invoice !== null) $rows[] = [
                    'LINE_ID' => $line['ID'], 'UUID_FACTURA' => $line['UUID_FACTURA'],
                    'SOURCE_TYPE' => $line['SOURCE_TYPE'], 'SOURCE_ID' => $line['SOURCE_ID'],
                    'LINE_TOTAL' => $line['TOTAL'], 'ESTAT_FACTURA' => $invoice['ESTAT_FACTURA'],
                    'ESTAT_COBRAMENT' => $invoice['ESTAT_COBRAMENT'], 'ESTAT_AEAT' => $invoice['ESTAT_AEAT'],
                ];
            }
            return $rows;
        }
        if (str_contains($sql, 'FROM fact_rels ')) {
            return $filter($this->relations, static fn($r) => $r['SOURCE_TYPE'] === 'INSCRIPCIO' && $r['SOURCE_ID'] === (string)$p[0]);
        }
        if (str_contains($sql, 'FROM factura_linia ')) {
            return $filter($this->lines, static fn($r) => $r['UUID_FACTURA'] === $p[0]);
        }
        if (str_contains($sql, 'FROM factura_rectificacio ')) {
            return $filter($this->rectifications, static fn($r) => $r['UUID_FACTURA_RECTIFICATIVA'] === $p[0] || $r['UUID_FACTURA_RECTIFICADA'] === $p[1]);
        }
        if (str_contains($sql, 'FROM factura ')) {
            return isset($this->invoices[$p[0]]) ? [$this->invoices[$p[0]]] : [];
        }
        if (str_contains($sql, 'FROM payment_allocation pa JOIN payment_transaction')) {
            $rows = [];
            foreach ($this->allocations as $allocation) {
                if ($allocation['UUID_FACTURA'] !== $p[0]) continue;
                $payment = $this->payments[$allocation['UUID_PAYMENT']] ?? null;
                if ($payment !== null) $rows[] = $allocation + [
                    'TIPUS_MOVIMENT' => $payment['TIPUS_MOVIMENT'],
                    'PAYMENT_STATUS' => $payment['ESTAT'], 'PAYMENT_AMOUNT' => $payment['IMPORT'],
                ];
            }
            return $rows;
        }
        if (str_contains($sql, 'FROM payment_allocation ')) {
            $column = str_contains($sql, 'WHERE UUID_PAYMENT') ? 'UUID_PAYMENT' : 'UUID_FACTURA';
            return $filter($this->allocations, static fn($r) => $r[$column] === $p[0]);
        }
        if (str_contains($sql, 'FROM enrollment_fund_movement_provenance ')) {
            return $filter($this->provenance, static fn($r) => $r['UUID_MOVEMENT'] === $p[0] || $r['UUID_SOURCE_MOVEMENT'] === $p[1]);
        }
        if (str_contains($sql, 'FROM enrollment_fund_movement ')) {
            if (str_contains($sql, 'WHERE REVERSES_UUID_MOVEMENT IN')) {
                return $filter($this->funds, static fn($r) => in_array($r['REVERSES_UUID_MOVEMENT'], $p, true));
            }
            if (str_contains($sql, 'WHERE REVERSES_UUID_MOVEMENT =')) {
                return $filter($this->funds, static fn($r) => $r['REVERSES_UUID_MOVEMENT'] === $p[0]);
            }
            if (str_contains($sql, 'WHERE UUID_MOVEMENT =')) {
                return isset($this->funds[$p[0]]) ? [$this->funds[$p[0]]] : [];
            }
            if (str_contains($sql, 'WHERE UUID_PAYMENT =')) {
                return $filter($this->funds, static fn($r) => $r['UUID_PAYMENT'] === $p[0]);
            }
            if (str_contains($sql, 'WHERE UUID_CREDIT =')) {
                return $filter($this->funds, static fn($r) => ($r['UUID_CREDIT'] ?? null) === $p[0]);
            }
            if (str_contains($sql, 'WHERE ID_INSC_ORIGEN =')) {
                return $filter($this->funds, static fn($r) => $r['ID_INSC_ORIGEN'] === (string)$p[0] || $r['ID_INSC_DESTI'] === (string)$p[1]);
            }
        }
        throw new RuntimeException('Unexpected SQL in coverage fixture: ' . $sql);
    }
}

final class Uc090CoverageStatement extends PDOStatement
{
    private array $rows = [];
    private int $affected = 0;
    public function __construct(private Uc090CoverageDb $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $p = $params ?? [];
        $this->db->events[] = ['role'=>$this->db->role,'sql'=>$this->sql,'params'=>$p];
        if ($this->db->failExecuteOn !== null && str_contains($this->sql, $this->db->failExecuteOn)) return false;
        if (str_starts_with($this->sql, 'INSERT IGNORE INTO enrollment_payment_flow_lock')) {
            $this->affected = 1;
        } elseif (str_starts_with($this->sql, 'INSERT INTO uc090_postpayment_commercial_approval')) {
            if (isset($this->db->approvals[$p[0]])) throw new PDOException('Duplicate approval.');
            $columns = ['APPROVAL_ID','REQUEST_ID','SOURCE_REF','ID_INSC','IDPAG','UUID_PAYMENT','LINE_REF',
                'RULE_REF','RULE_VERSION','REASON_CODE','APPROVED_BY','APPROVED_AT','ORIGINAL_QUOTE_HASH',
                'EVIDENCE_REF','EVIDENCE_HASH','SOURCE_SNAPSHOT_HASH','BEFORE_NET_CENTS','AFTER_NET_CENTS',
                'CANDIDATE_REDUCTION_CENTS','SNAPSHOT_HASH'];
            $this->db->approvals[$p[0]] = array_combine($columns, $p) + ['STATUS' => 'PENDING_FISCAL_REVIEW'];
            $this->db->approvalInserts++;
            $this->affected = 1;
        } elseif (str_starts_with($this->sql, 'INSERT INTO uc090_postpayment_coverage')) {
            if (isset($this->db->coverages[$p[0]])) throw new PDOException('Duplicate coverage.');
            $this->db->coverages[$p[0]] = array_combine(
                ['APPROVAL_ID','APPROVAL_SNAPSHOT_HASH','CONTRACT_VERSION','SNAPSHOT_JSON','SNAPSHOT_HASH','CAPTURED_AT'], $p
            );
            $this->db->coverageInserts++;
            $this->affected = $this->db->failCoverageRowCount ? 0 : 1;
        } elseif (str_starts_with($this->sql, 'SELECT ')) {
            if (!str_contains($this->sql, 'FOR UPDATE') && !str_contains($this->sql, 'information_schema.TABLES')) throw new RuntimeException('Evidence query lacks lock.');
            $this->rows = $this->db->select($this->sql, $p);
        } else {
            throw new RuntimeException('Forbidden mutation in coverage test: ' . $this->sql);
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed { return $this->rows === [] ? false : array_values($this->rows[0])[$column]; }
    public function rowCount(): int { return $this->affected; }
}

function uc090CoverageFixture(): Uc090CoverageDb
{
    $db = new Uc090CoverageDb();
    foreach ([1 => ['CHARGE','100.00'], 2 => ['CHARGE','50.00'], 3 => ['REFUND','10.00'], 4 => ['REFUND','5.00']] as $n => [$kind, $amount]) {
        $id = uc090CoverageUuid($n);
        $db->payments[$id] = ['UUID_PAYMENT' => $id, 'TIPUS_MOVIMENT' => $kind, 'ESTAT' => 'CONFIRMED',
            'IMPORT' => $amount, 'IDPAG' => '77', 'DATA_MOVIMENT' => '2026-10-25 10:00:00'];
    }
    foreach ([101 => ['99','50.00'], 102 => ['99','50.00'], 103 => [null,'-10.00'], 104 => ['200','50.00']] as $n => [$enrollment, $total]) {
        $id = uc090CoverageUuid($n);
        $db->invoices[$id] = ['UUID_FACTURA' => $id, 'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_COBRAMENT' => 'PAID', 'ESTAT_AEAT' => 'PENDING'];
        $db->lines[] = ['ID' => (string)$n, 'UUID_FACTURA' => $id, 'SOURCE_TYPE' => $enrollment === null ? null : 'INSCRIPCIO',
            'SOURCE_ID' => $enrollment, 'TOTAL' => $total];
        if ($enrollment === '99') $db->relations[] = ['ID' => (string)$n, 'UUID_FACTURA' => $id,
            'ID_FACTURA_LINIA' => (string)$n, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '99', 'RELATION_TYPE' => 'ORIGIN'];
    }
    foreach ([[1,101,'50.00'],[1,104,'50.00'],[2,102,'50.00'],[3,101,'10.00']] as $k => [$payment,$invoice,$amount]) {
        $db->allocations[] = ['ID' => (string)($k+1), 'UUID_PAYMENT' => uc090CoverageUuid($payment),
            'UUID_FACTURA' => uc090CoverageUuid($invoice), 'IMPORT_ASSIGNAT' => $amount,
            'TIPUS_ASSIGNACIO' => $payment === 3 ? 'REFUND_ALLOCATION' : 'INSTALLMENT_PAYMENT'];
    }
    $add = static function(int $n, string $type, ?int $payment, ?int $invoice, ?string $origin, ?string $dest, string $amount, ?int $reverses = null) use ($db): void {
        $id = uc090CoverageUuid($n);
        $db->funds[$id] = ['ID' => (string)$n, 'UUID_MOVEMENT' => $id, 'MOVEMENT_TYPE' => $type,
            'UUID_PAYMENT' => $payment === null ? null : uc090CoverageUuid($payment), 'UUID_CREDIT' => null,
            'UUID_FACTURA' => $invoice === null ? null : uc090CoverageUuid($invoice),
            'ID_FACTURA_LINIA' => $invoice === null ? null : (string)$invoice,
            'ID_INSC_ORIGEN' => $origin, 'ID_INSC_DESTI' => $dest, 'IMPORT' => $amount, 'CURRENCY' => 'EUR',
            'REVERSES_UUID_MOVEMENT' => $reverses === null ? null : uc090CoverageUuid($reverses)];
    };
    $add(201,'EXTERNAL_ALLOCATION',1,101,null,'99','50.00');
    $add(202,'EXTERNAL_ALLOCATION',2,102,null,'99','50.00');
    $add(203,'REFUND_EXIT',3,101,'999',null,'10.00');
    $add(204,'EXTERNAL_ALLOCATION',1,104,null,'200','50.00');
    $add(205,'REFUND_EXIT',4,null,'999',null,'5.00');
    $add(206,'REVERSAL',null,null,'800',null,'50.00',202);
    foreach ([203,205] as $k => $consumer) $db->provenance[] = [
        'ID' => (string)($k+1), 'UUID_MOVEMENT' => uc090CoverageUuid($consumer),
        'UUID_SOURCE_MOVEMENT' => uc090CoverageUuid(201), 'RELATION_TYPE' => 'CONSUMES',
        'ORDRE' => (string)($k+1), 'IMPORT' => $consumer === 203 ? '10.00' : '5.00',
    ];
    $db->rectifications[] = ['ID' => '1', 'UUID_FACTURA_RECTIFICATIVA' => uc090CoverageUuid(103),
        'UUID_FACTURA_RECTIFICADA' => uc090CoverageUuid(101), 'MOTIU' => 'PRIOR_CORRECTION', 'MODE_RECTIFICACIO' => 'I'];
    return $db;
}

$assertions = 0;
$ok = static function (bool $condition, string $label) use (&$assertions): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    $assertions++;
};
$reject = static function (callable $call, string $label, ?string $expectedMessage = null) use ($ok): void {
    try { $call(); } catch (DomainException|InvalidArgumentException|LogicException|RuntimeException|JsonException $e) {
        if ($expectedMessage !== null && !str_contains($e->getMessage(), $expectedMessage)) {
            throw new RuntimeException('FAIL: ' . $label . ' rejected for another reason: ' . $e->getMessage(), 0, $e);
        }
        $ok(true, $label); return;
    }
    $ok(false, $label);
};
$approvalId = 'APPROVAL-UC090-NM-001';
$requestId = 'REQUEST-UC090-NM-001';
$sourceRef = 'GRANT-UC090-NM-001';
$anchor = uc090CoverageUuid(1);
$decision = [
    'approval_id' => $approvalId, 'request_id' => $requestId, 'source_ref' => $sourceRef,
    'id_insc' => 99, 'idpag' => 77, 'uuid_payment' => $anchor,
    'approval_stage' => 'AFTER_CONFIRMED_CHARGE', 'commercial_permission_verified' => true,
    'eligibility_verified' => true, 'retroactivity_verified' => true, 'stacking_verified' => true,
    'approved_at' => '2026-10-26 10:00:00', 'approved_by' => 'SECRETARIA_001',
    'line_ref' => 'LINE-99', 'rule_ref' => 'DOC-TYPE-5', 'rule_version' => 'UC019-v01',
    'reason_code' => 'LATE_EVIDENCE_APPROVED', 'original_quote_hash' => str_repeat('a',64),
    'evidence_ref' => 'private/uc090/decision-nm-001', 'evidence_hash' => str_repeat('b',64),
    'source_snapshot_hash' => str_repeat('c',64), 'before_net_cents' => 10000, 'after_net_cents' => 8000,
];
$journal = new LateDiscountPostpaymentApprovalJournal(static fn() => $decision);
$reader = new LateDiscountPostpaymentApprovalEvidenceReader();
$coverage = new LateDiscountPostpaymentCoverageJournal();
$record = static fn(Uc090CoverageDb $db) => $journal->recordWithCoverage($db,$approvalId,$requestId,$sourceRef,99,$anchor);
$inspect = static fn(Uc090CoverageDb $db) => $reader->inspectWithCoverage($db,$approvalId,$sourceRef,$anchor,99);
$grant = static fn(Uc090CoverageDb $db) => $reader->inspect($db,$approvalId,$sourceRef,$anchor,99);

$db = uc090CoverageFixture();
$created = $record($db);
$ok($created['reused'] === false && $created['sif_coverage']['reused'] === false, 'new approval and attachment recorded');
$ok($db->approvalInserts === 1 && $db->coverageInserts === 1, 'one durable write per journal');
$ok(str_starts_with($db->sql[0], 'INSERT IGNORE INTO enrollment_payment_flow_lock'), 'canonical enrollment coordination acquired first');
$ok($created['sif_coverage']['invoice_count'] === 4, 'direct, correcting, and shared-payment invoices captured');
$ok($created['sif_coverage']['payment_count'] === 4, 'two CHARGE and two REFUND sources captured');
$ok(in_array(uc090CoverageUuid(4),$created['sif_coverage']['payment_uuids'],true), 'fund-only refund included without invoice allocation');
$ok($created['sif_coverage']['fund_movement_count'] === 6, 'shared participant, cross-enrollment refund/provenance and reversal captured');
$ok($created['sif_coverage']['current_matches_recorded'] === null, 'capture does not claim subsequent reconciliation');
$ok($created['sif_coverage']['financial_effect_authorized'] === false && $created['sif_coverage']['fiscal_effect_authorized'] === false, 'record never authorizes money or fiscal mutation');
$snapshot = json_decode($db->coverages[$approvalId]['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
$ok(count($snapshot['evidence']['fund_provenance']) === 2, 'both provenance edges are frozen');
$ok(isset($snapshot['evidence']['fund_movements'][uc090CoverageUuid(206)]), 'reversal with another ID_INSC included');
$ok(isset($snapshot['evidence']['invoices'][uc090CoverageUuid(103)]), 'rectifying invoice with no inscription relation included');
$ok(isset($snapshot['evidence']['invoices'][uc090CoverageUuid(104)]), 'shared-payment invoice outside this enrollment is captured in full');
$ok(count($snapshot['evidence']['global_confirmed_charge_scopes']) === 2, 'every confirmed charge has a global scope');
$ok(isset($snapshot['evidence']['global_confirmed_charge_scopes'][$anchor]['by_enrollment_recorded'][200]), 'other participant of shared charge is captured');
$ok(count($snapshot['evidence']['rectification_relations']) === 1, 'rectification link retained once');
$ok($snapshot['approval']['approval_snapshot_hash'] === $db->approvals[$approvalId]['SNAPSHOT_HASH'], 'attachment bound to exact immutable commercial approval');
$originalRow = $db->coverages[$approvalId];
$validated = $inspect($db);
$ok($validated['sif_coverage']['current_matches_recorded'] === true, 'real record-to-reader wiring sees unchanged locked graph');
$ok($validated['sif_coverage']['reconciliation_complete'] === false, 'unchanged graph does not certify liquidable surplus');
$ok($validated['sif_coverage']['payer_party_key'] === null && $validated['sif_coverage']['available_surplus_cents'] === null, 'graph cannot infer payer or money');
$replayed = $record($db);
$ok($replayed['reused'] && $replayed['sif_coverage']['reused'], 'equivalent retry recovers both journals');
$ok($db->coverages[$approvalId] === $originalRow && $db->coverageInserts === 1 && $db->approvalInserts === 1, 'replay leaves exact bytes and timestamps unchanged');

// A global shared-payment edit outside this enrollment must invalidate the
// observed graph, while recovery of a previous record never rewrites history.
$db->funds[uc090CoverageUuid(204)]['ID_INSC_DESTI'] = '201';
$changed = $inspect($db)['sif_coverage'];
$ok($changed['status'] === 'SIF_COVERAGE_CHANGED_REVIEW' && $changed['current_matches_recorded'] === false, 'other participant of original charge changed => review');
$ok($changed['recorded_evidence_hash'] !== $changed['current_evidence_hash'], 'recorded and live hashes remain separate');
$ok($changed['financial_effect_authorized'] === false && $changed['available_surplus_cents'] === null, 'changed evidence has no financial authorization');
$record($db);
$ok($db->coverages[$approvalId] === $originalRow, 'retry after ledger change preserves old evidence bytes');
$db->funds[uc090CoverageUuid(204)]['ID_INSC_DESTI'] = '200';

$db->invoices[uc090CoverageUuid(104)]['ESTAT_AEAT'] = 'ACCEPTED';
$ok($inspect($db)['sif_coverage']['current_matches_recorded'] === false, 'state change on shared invoice outside enrollment is detected');
$db->invoices[uc090CoverageUuid(104)]['ESTAT_AEAT'] = 'PENDING';
$sharedCorrector = uc090CoverageUuid(105);
$db->invoices[$sharedCorrector] = ['UUID_FACTURA'=>$sharedCorrector,'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'UNPAID','ESTAT_AEAT'=>'PENDING'];
$db->lines[] = ['ID'=>'105','UUID_FACTURA'=>$sharedCorrector,'SOURCE_TYPE'=>null,'SOURCE_ID'=>null,'TOTAL'=>'-5.00'];
$db->rectifications[] = ['ID'=>'2','UUID_FACTURA_RECTIFICATIVA'=>$sharedCorrector,'UUID_FACTURA_RECTIFICADA'=>uc090CoverageUuid(104),'MOTIU'=>'SHARED_CORRECTION','MODE_RECTIFICACIO'=>'I'];
$ok($inspect($db)['sif_coverage']['current_matches_recorded'] === false, 'new correction of shared invoice reached transitively');
unset($db->invoices[$sharedCorrector]); array_pop($db->lines); array_pop($db->rectifications);
$db->payments[uc090CoverageUuid(4)]['ESTAT'] = 'REVIEW';
$ok($inspect($db)['sif_coverage']['current_matches_recorded'] === false, 'fund-only refund status change is detected');
$db->payments[uc090CoverageUuid(4)]['ESTAT'] = 'CONFIRMED';

// PDO connection options can return integer columns as strings or native
// integers; these are the same evidence, including opaque charge fingerprints.
$nativeIntegers = static function ($value) use (&$nativeIntegers) {
    if (is_array($value)) return array_map($nativeIntegers,$value);
    return is_string($value) && preg_match('/^[0-9]+$/D',$value) === 1 && strlen($value)<16 ? (int)$value : $value;
};
$db->overrideSelect = static fn($sql,$p,$rows) => $nativeIntegers($rows);
$ok($inspect($db)['sif_coverage']['current_matches_recorded'] === true, 'PDO int/string fetch modes produce the same evidence hash');
$db->overrideSelect = null;

// Credit consumption is connected by UUID_CREDIT even where the compensating
// payment has no provenance edge and belongs to another enrollment entirely.
$creditDb=uc090CoverageFixture();
$creditId=uc090CoverageUuid(401);
$creditInvoice=uc090CoverageUuid(105);
$compensationId=uc090CoverageUuid(5);
$creditDb->credits[$creditId]=[
    'UUID_CREDIT'=>$creditId,'HOLDER_TYPE'=>'ALUMNE','HOLDER_ID'=>'99',
    'IMPORT_ORIGINAL'=>'10.00','IMPORT_DISPONIBLE'=>'5.00','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'99',
    'UUID_FACTURA_ORIGEN'=>uc090CoverageUuid(101),'UUID_FACTURA_RECTIFICATIVA'=>null,'ESTAT'=>'AVAILABLE',
];
$creditDb->payments[$compensationId]=[
    'UUID_PAYMENT'=>$compensationId,'TIPUS_MOVIMENT'=>'COMPENSATION','ESTAT'=>'CONFIRMED',
    'IMPORT'=>'5.00','IDPAG'=>null,'DATA_MOVIMENT'=>'2026-10-25 11:00:00','PROVIDER_REF'=>$creditId,
];
$creditDb->invoices[$creditInvoice]=[
    'UUID_FACTURA'=>$creditInvoice,'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PARTIAL','ESTAT_AEAT'=>'PENDING',
];
$creditDb->lines[]=['ID'=>'105','UUID_FACTURA'=>$creditInvoice,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'300','TOTAL'=>'30.00'];
$creditDb->allocations[]=['ID'=>'5','UUID_PAYMENT'=>$compensationId,'UUID_FACTURA'=>$creditInvoice,'IMPORT_ASSIGNAT'=>'5.00','TIPUS_ASSIGNACIO'=>'COMPENSATION_PAYMENT'];
$creditDb->funds[uc090CoverageUuid(207)]=[
    'ID'=>'207','UUID_MOVEMENT'=>uc090CoverageUuid(207),'MOVEMENT_TYPE'=>'CREDIT_CREATE',
    'UUID_PAYMENT'=>null,'UUID_CREDIT'=>$creditId,'UUID_FACTURA'=>uc090CoverageUuid(101),'ID_FACTURA_LINIA'=>'101',
    'ID_INSC_ORIGEN'=>'99','ID_INSC_DESTI'=>null,'IMPORT'=>'10.00','CURRENCY'=>'EUR','REVERSES_UUID_MOVEMENT'=>null,
];
$creditDb->funds[uc090CoverageUuid(208)]=[
    'ID'=>'208','UUID_MOVEMENT'=>uc090CoverageUuid(208),'MOVEMENT_TYPE'=>'COMPENSATION_ALLOCATION',
    'UUID_PAYMENT'=>$compensationId,'UUID_CREDIT'=>$creditId,'UUID_FACTURA'=>$creditInvoice,'ID_FACTURA_LINIA'=>'105',
    'ID_INSC_ORIGEN'=>null,'ID_INSC_DESTI'=>'300','IMPORT'=>'5.00','CURRENCY'=>'EUR','REVERSES_UUID_MOVEMENT'=>null,
];
$creditDb->provenance[]=['ID'=>'3','UUID_MOVEMENT'=>uc090CoverageUuid(207),'UUID_SOURCE_MOVEMENT'=>uc090CoverageUuid(201),'RELATION_TYPE'=>'CONSUMES','ORDRE'=>'3','IMPORT'=>'10.00'];
$creditCreated=$record($creditDb)['sif_coverage'];
$ok($creditCreated['credit_balance_count'] === 1, 'credit balance attached to source is captured');
$ok($creditCreated['payment_count'] === 5 && $creditCreated['invoice_count'] === 5, 'credit consumption reaches another payment and invoice');
$ok($creditCreated['fund_movement_count'] === 8, 'credit creation and distant compensation captured without provenance between them');
$creditSnapshot=json_decode($creditDb->coverages[$approvalId]['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
$ok(isset($creditSnapshot['evidence']['fund_movements'][uc090CoverageUuid(208)]), 'compensation outside enrollment linked through UUID_CREDIT');
$ok($creditSnapshot['evidence']['credit_balances'][$creditId]['IMPORT_DISPONIBLE'] === '5.00', 'original and available credit amounts frozen as exact decimals');
$ok($inspect($creditDb)['sif_coverage']['current_matches_recorded'] === true, 'credit graph replay is stable');
$creditRow=$creditDb->coverages[$approvalId];
$creditDb->credits[$creditId]['IMPORT_DISPONIBLE']='4.00';
$ok($inspect($creditDb)['sif_coverage']['current_matches_recorded'] === false, 'changed available credit requires review');
$ok($creditDb->coverages[$approvalId] === $creditRow, 'credit drift never rewrites captured history');
$creditDb->credits[$creditId]['IMPORT_DISPONIBLE']='5.00';
$creditDb->funds[uc090CoverageUuid(208)]['ID_INSC_DESTI']='301';
$ok($inspect($creditDb)['sif_coverage']['current_matches_recorded'] === false, 'credit consumption destination outside enrollment is tracked');
$creditDb->funds[uc090CoverageUuid(208)]['ID_INSC_DESTI']='300';
$creditRecord=$creditDb->credits[$creditId];
$creditDb->credits=[];
$reject(static fn() => $inspect($creditDb), 'missing referenced credit blocks evidence', 'referenced credit balance is missing');

// Older compensation can exist before a matching fund lot. The canonical
// payment PROVIDER_REF still binds its source credit and must enter coverage.
$allocationOnly=uc090CoverageFixture();
$allocationOnly->payments[$compensationId]=$creditDb->payments[$compensationId];
$allocationOnly->credits[$creditId]=$creditRecord;
$allocationOnly->allocations[]=['ID'=>'5','UUID_PAYMENT'=>$compensationId,
    'UUID_FACTURA'=>uc090CoverageUuid(101),'IMPORT_ASSIGNAT'=>'5.00','TIPUS_ASSIGNACIO'=>'COMPENSATION_PAYMENT'];
$allocationCreated=$record($allocationOnly)['sif_coverage'];
$ok($allocationCreated['credit_balance_count'] === 1 && $allocationCreated['payment_count'] === 5,
    'allocation-only compensation finds credit through PROVIDER_REF');
$ok($allocationCreated['fund_movement_count'] === 6, 'credit discovery does not invent a missing compensation fund lot');
$allocationSnapshot=json_decode($allocationOnly->coverages[$approvalId]['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
$ok(isset($allocationSnapshot['evidence']['credit_balances'][$creditId]), 'allocation-only source credit is frozen');
$ok($inspect($allocationOnly)['sif_coverage']['current_matches_recorded'] === true, 'allocation-only compensation coverage revalidates');
$allocationOnly->credits[$creditId]['IMPORT_DISPONIBLE']='4.00';
$ok($inspect($allocationOnly)['sif_coverage']['current_matches_recorded'] === false, 'allocation-only compensation tracks later credit consumption');
$allocationOnly->credits[$creditId]['IMPORT_DISPONIBLE']='5.00';
foreach ([null,'','legacy-credit-123'] as $invalidProviderRef) {
    $allocationOnly->payments[$compensationId]['PROVIDER_REF']=$invalidProviderRef;
    $reject(static fn() => $inspect($allocationOnly), 'missing or invalid compensation credit reference rejected', 'invalid evidence UUID');
}
unset($allocationOnly->payments[$compensationId]['PROVIDER_REF']);
$reject(static fn() => $inspect($allocationOnly), 'absent compensation provider reference rejected', 'invalid evidence UUID');

// Real WEB reader -> canonical locks for ALL IDPAG members -> SIF payment
// reader -> recorded N:M coverage, using the same ordering as group writers.
$groupDb=uc090CoverageFixture(); $record($groupDb);
$webDb=new Uc090CoverageDb(); $webDb->role='WEB';
$timeline=[]; $groupDb->events=&$timeline; $webDb->events=&$timeline;
$groupService=new LateDiscountPaymentGroupEvidenceService(
    new LateDiscountWebEnrollmentEvidenceReader(), new LateDiscountPaymentScopeReader(), new LateDiscountPaymentGroupBinding()
);
$postpayGroup=new LateDiscountPostpaymentGroupEvidenceService($groupService,$reader);
$groupResult=$postpayGroup->inspectWithRecordedCoverage($webDb,$groupDb,99,$anchor,$approvalId,$sourceRef);
$ok($groupResult['status'] === 'POSTPAY_RECORDED_COVERAGE_PAYER_FISCAL_REVIEW', 'real WEB/group/approval/coverage wiring returns review');
$ok($groupResult['sif_coverage']['current_matches_recorded'] === true, 'group wiring consumes recorded evidence');
$ok($groupResult['financial_effect_authorized'] === false && $groupResult['bank_payer_verified'] === false, 'full inspection does not establish payer or money');
$firstSif=null; $lastWeb=null; $firstPayment=null; $locksBeforePayment=[];
foreach ($timeline as $index=>$event) {
    if ($event['role'] === 'WEB') $lastWeb=$index;
    if ($event['role'] === 'SIF' && $firstSif === null) $firstSif=$index;
    if ($event['role'] === 'SIF' && str_contains($event['sql'],'FROM payment_transaction') && $firstPayment === null) $firstPayment=$index;
    if ($firstPayment === null && $event['role'] === 'SIF' && str_contains($event['sql'],'FROM enrollment_payment_flow_lock')) $locksBeforePayment[]=$event['params'][1];
}
$ok(is_int($lastWeb) && is_int($firstSif) && $lastWeb<$firstSif, 'all WEB evidence is read before SIF lock acquisition');
$ok($locksBeforePayment === [99,200], 'all group enrollment locks held in numeric order before payment lock');
$groupDb->invoices[uc090CoverageUuid(104)]['ESTAT_AEAT']='ACCEPTED';
$ok($postpayGroup->inspectWithRecordedCoverage($webDb,$groupDb,99,$anchor,$approvalId,$sourceRef)['status'] === 'POSTPAY_RECORDED_COVERAGE_CHANGED_REVIEW', 'group propagates shared invoice drift instead of stale approval');

$mutateStored = static function (callable $mutate, string $label) use ($db,$approvalId,$originalRow,$inspect,$reject): void {
    $db->coverages[$approvalId] = $originalRow;
    $mutate($db->coverages[$approvalId]);
    $reject(static fn() => $inspect($db), $label);
    $db->coverages[$approvalId] = $originalRow;
};
$mutateStored(static function (&$r) { $r['APPROVAL_SNAPSHOT_HASH'] = str_repeat('d',64); }, 'mismatched parent hash rejected');
$mutateStored(static function (&$r) { $r['SNAPSHOT_JSON'] .= ' '; }, 'snapshot bytes cannot change under old hash');
$mutateStored(static function (&$r) { $r['CAPTURED_AT'] = '2026-01-01 00:00:00.000000'; }, 'timestamp binding cannot change');
$mutateStored(static function (&$r) { $r['CONTRACT_VERSION'] = 'UNSUPPORTED'; }, 'unknown coverage contract rejected');
$mutateStored(static function (&$r) { $r['SNAPSHOT_JSON'] = '{'; $r['SNAPSHOT_HASH'] = hash('sha256','{'); }, 'malformed JSON rejected even with matching outer hash');
$mutateStored(static function (&$r) {
    $s=json_decode($r['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR); $s['evidence_hash']=str_repeat('e',64);
    $r['SNAPSHOT_JSON']=json_encode($s,JSON_THROW_ON_ERROR); $r['SNAPSHOT_HASH']=hash('sha256',$r['SNAPSHOT_JSON']);
}, 'inner evidence hash binds all rows');
$parent = $db->approvals[$approvalId];
$db->approvals[$approvalId]['AFTER_NET_CENTS'] = 7000;
$reject(static fn() => $inspect($db), 'commercial parent tampering rejected before coverage');
$db->approvals[$approvalId] = $parent;
$db->coverages = [];
$reject(static fn() => $record($db), 'historical approval without coverage cannot be backfilled by retry', 'existing approval has no frozen N:M coverage');
$ok($db->coverages === [] && $db->coverageInserts === 1, 'missing historic coverage remains missing');
$reject(static fn() => $inspect($db), 'reader rejects missing historic coverage');
$db->coverages[$approvalId] = $originalRow;

foreach ([['failPrepareOn','FROM uc090_postpayment_coverage'],['failExecuteOn','FROM uc090_postpayment_coverage'],
    ['failPrepareOn','FROM enrollment_fund_movement_provenance'],['failExecuteOn','FROM enrollment_fund_movement_provenance'],
    ['failPrepareOn','INSERT INTO uc090_postpayment_coverage'],['failExecuteOn','INSERT INTO uc090_postpayment_coverage']] as [$flag,$fragment]) {
    $broken=uc090CoverageFixture(); $broken->{$flag}=$fragment;
    $reject(static fn() => $record($broken), $flag . ' ' . $fragment);
}
$broken=uc090CoverageFixture(); $broken->failCoverageRowCount=true;
$reject(static fn() => $record($broken), 'coverage insert must affect exactly one row');
$broken=uc090CoverageFixture(); $broken->active=false;
$reject(static fn() => $record($broken), 'record requires caller transaction');
$reject(static fn() => $inspect($broken), 'inspect requires caller transaction');
$broken=uc090CoverageFixture(); $broken->missingFlowLock=true;
$reject(static fn() => $record($broken), 'missing canonical enrollment lock fails closed');
$broken=uc090CoverageFixture(); unset($broken->funds[uc090CoverageUuid(205)]);
$reject(static fn() => $record($broken), 'provenance endpoint missing fails closed');
$broken=uc090CoverageFixture(); unset($broken->payments[uc090CoverageUuid(4)]);
$reject(static fn() => $record($broken), 'fund-only transaction missing fails closed');
$broken=uc090CoverageFixture(); unset($broken->invoices[uc090CoverageUuid(103)]);
$reject(static fn() => $record($broken), 'rectifying invoice missing fails closed');
$broken=uc090CoverageFixture(); $broken->provenance[0]['RELATION_TYPE']='ASSUMED';
$reject(static fn() => $record($broken), 'unknown provenance relation not accepted');
$broken=uc090CoverageFixture(); $broken->provenance[0]['UUID_SOURCE_MOVEMENT']=$broken->provenance[0]['UUID_MOVEMENT'];
$reject(static fn() => $record($broken), 'self-consuming provenance rejected when graph reaches it');
$broken=uc090CoverageFixture(); $broken->rectifications[0]['UUID_FACTURA_RECTIFICATIVA']=uc090CoverageUuid(101);
$reject(static fn() => $record($broken), 'self-correcting fiscal relation rejected');
$broken=uc090CoverageFixture(); $broken->funds[uc090CoverageUuid(205)]['IMPORT']=5.0;
$reject(static fn() => $record($broken), 'floating point evidence rejected');
$broken=uc090CoverageFixture();
$unrelated=uc090CoverageUuid(9);
$broken->payments[$unrelated]=$broken->payments[$anchor];
$broken->payments[$unrelated]['UUID_PAYMENT']=$unrelated;
$foreignDecision=$decision; $foreignDecision['uuid_payment']=$unrelated;
$foreignJournal=new LateDiscountPostpaymentApprovalJournal(static fn() => $foreignDecision);
$reject(static fn() => $foreignJournal->recordWithCoverage($broken,$approvalId,$requestId,$sourceRef,99,$unrelated), 'anchor CHARGE must belong to the observed enrollment graph', 'approval anchor is not a confirmed CHARGE');
$broken=uc090CoverageFixture(); $broken->funds[uc090CoverageUuid(205)]['CURRENCY']=str_repeat('X',1048577);
$reject(static fn() => $record($broken), 'oversized immutable attachment rejected');
$broken=uc090CoverageFixture(); $broken->overrideSelect=static function($sql,$p,$rows) {
    return str_contains($sql,'FROM uc090_postpayment_coverage') && $rows !== [] ? [$rows[0],$rows[0]] : $rows;
};
$record($broken);
$reject(static fn() => $inspect($broken), 'ambiguous duplicate coverage identity rejected');

// Expand a chain across different enrollments. Each query is small, but the
// total reachable graph must still be bounded rather than silently truncated.
$broken=uc090CoverageFixture();
$previous=201;
for ($n=1000;$n<1300;$n++) {
    $id=uc090CoverageUuid($n);
    $broken->funds[$id]=['ID'=>(string)$n,'UUID_MOVEMENT'=>$id,'MOVEMENT_TYPE'=>'CREDIT_CREATE',
        'UUID_PAYMENT'=>null,'UUID_CREDIT'=>null,'UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null,
        'ID_INSC_ORIGEN'=>'900','ID_INSC_DESTI'=>null,'IMPORT'=>'0.01','CURRENCY'=>'EUR','REVERSES_UUID_MOVEMENT'=>null];
    $broken->provenance[]=['ID'=>(string)$n,'UUID_MOVEMENT'=>$id,'UUID_SOURCE_MOVEMENT'=>uc090CoverageUuid($previous),
        'RELATION_TYPE'=>'CONSUMES','ORDRE'=>'1','IMPORT'=>'0.01'];
    $previous=$n;
}
$reject(static fn() => $record($broken), 'transitive graph over 300 nodes rejected', 'evidence graph exceeds the review limit');
$ok($broken->coverageInserts === 0, 'oversized graph never produces a persisted attachment');

echo "UC090 immutable N:M coverage real-reader fake-PDO: {$assertions} PASS / 0 FAIL\n";
