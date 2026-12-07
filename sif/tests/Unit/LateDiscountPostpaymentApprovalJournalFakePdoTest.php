<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountPostpaymentApprovalJournal.php';

use Prisma\Sif\Service\LateDiscountPostpaymentApprovalJournal;

final class Uc090PostpayPdo extends PDO
{
    public function __construct() {}
    public bool $active = true;
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public bool $failInsertRowCount = false;
    public bool $multiCharge = false;
    public int $inserts = 0;
    /** @var array<string,array<string,mixed>> */
    public array $approvalRows = [];
    public array $charge = [
        'UUID_PAYMENT' => 'aaaa0000-1111-2222-3333-444455556666',
        'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED',
        'IDPAG' => '77', 'DATA_MOVIMENT' => '2026-10-25 10:00:00',
    ];
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->failPrepare) return false;
        return new Uc090PostpayStatement($this, $query);
    }
}

final class Uc090PostpayStatement extends PDOStatement
{
    private array $results = [];
    private int $affected = 0;
    public function __construct(private Uc090PostpayPdo $db, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        if ($this->db->failExecute) return false;
        $params ??= [];
        if (str_contains($this->sql, 'FROM payment_transaction')) {
            $this->results = $this->db->charge['UUID_PAYMENT'] === $params[0]
                ? [$this->db->charge] : [];
            if ($this->db->multiCharge) $this->results[] = $this->db->charge;
        } elseif (str_contains($this->sql, 'WHERE APPROVAL_ID = ?')) {
            $this->results = isset($this->db->approvalRows[$params[0]])
                ? [$this->db->approvalRows[$params[0]]] : [];
        } elseif (str_contains($this->sql, 'WHERE SOURCE_REF = ? OR REQUEST_ID = ?')) {
            $this->results = [];
            foreach ($this->db->approvalRows as $entry) {
                if ($entry['SOURCE_REF'] === $params[0] || $entry['REQUEST_ID'] === $params[1]) {
                    $this->results[] = ['APPROVAL_ID' => $entry['APPROVAL_ID']];
                }
            }
        } elseif (str_starts_with($this->sql, 'INSERT INTO uc090_postpayment_commercial_approval')) {
            [$approval, $request, $source] = $params;
            if (isset($this->db->approvalRows[$approval])) {
                throw new PDOException('Duplicate approval ID');
            }
            foreach ($this->db->approvalRows as $row) {
                if ($row['SOURCE_REF'] === $source || $row['REQUEST_ID'] === $request) {
                    throw new PDOException('Duplicate approval source/request');
                }
            }
            $this->db->approvalRows[$approval] = [
                'APPROVAL_ID' => $approval, 'REQUEST_ID' => $request,
                'SOURCE_REF' => $source, 'SNAPSHOT_HASH' => $params[19],
                'STATUS' => 'PENDING_FISCAL_REVIEW',
            ];
            $this->db->inserts++;
            $this->affected = $this->db->failInsertRowCount ? 0 : 1;
        } else {
            throw new RuntimeException('Unexpected SQL in UC090 fake PDO: ' . $this->sql);
        }
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->results;
    }
    public function rowCount(): int { return $this->affected; }
}

$count = 0;
$check = static function (bool $ok, string $label) use (&$count): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    $count++;
};
$reject = static function (callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (DomainException|InvalidArgumentException|LogicException|RuntimeException|PDOException $e) {
        $check(true, $label); return;
    }
    $check(false, $label);
};

$db = new Uc090PostpayPdo();
$approval = 'APPROVAL-UC090-001';
$request = 'REQUEST-UC090-001';
$source = 'GRANT-UC090-001';
$uuidPayment = $db->charge['UUID_PAYMENT'];
$decision = [
    'approval_id' => $approval, 'request_id' => $request,
    'source_ref' => $source, 'id_insc' => 99,
    'idpag' => 77, 'uuid_payment' => $uuidPayment,
    'approval_stage' => 'AFTER_CONFIRMED_CHARGE',
    'commercial_permission_verified' => true, 'eligibility_verified' => true,
    'retroactivity_verified' => true, 'stacking_verified' => true,
    'approved_at' => '2026-10-26 10:00:00', 'approved_by' => 'SECRETARIA_001',
    'line_ref' => 'LINE-99', 'rule_ref' => 'DOC-TYPE-5',
    'rule_version' => 'UC019-v01', 'reason_code' => 'LATE_EVIDENCE_APPROVED',
    'original_quote_hash' => str_repeat('a', 64),
    'evidence_ref' => 'private/uc090/decision-001',
    'evidence_hash' => str_repeat('b', 64),
    'source_snapshot_hash' => str_repeat('c', 64),
    'before_net_cents' => 10000, 'after_net_cents' => 8000,
];
$seenReads = 0;
$reader = static function (PDO $db, string $a, string $r, string $s, int $i, string $p)
    use (&$decision, &$seenReads): array {
    $seenReads++;
    return $decision;
};
$journal = new LateDiscountPostpaymentApprovalJournal($reader);
$record = static fn() => $journal->record($db, $approval, $request, $source, 99, $uuidPayment);
$db->active = false;
$reject($record, 'transaction required');
$db->active = true;
$db->failPrepare = true;
$reject($record, 'read prepare failure');
$db->failPrepare = false;
$db->failExecute = true;
$reject($record, 'read execute failure');
$db->failExecute = false;
$db->multiCharge = true;
$reject($record, 'duplicate charge results');
$db->multiCharge = false;
$db->charge['ESTAT'] = 'PENDING';
$reject($record, 'only confirmed CHARGE');
$db->charge['ESTAT'] = 'CONFIRMED';
$db->charge['TIPUS_MOVIMENT'] = 'REFUND';
$reject($record, 'REFUND is not an original CHARGE');
$db->charge['TIPUS_MOVIMENT'] = 'CHARGE';

$change = static function (string $field, mixed $replacement, string $label)
    use (&$decision, $record, $reject): void {
    $original = $decision[$field] ?? null;
    $decision[$field] = $replacement;
    $reject($record, $label);
    $decision[$field] = $original;
};
$change('approval_id', 'APPROVAL-UC090-999', 'wrong approval binding');
$change('request_id', 'REQUEST-UC090-999', 'wrong request binding');
$change('source_ref', 'GRANT-UC090-999', 'wrong source binding');
$change('id_insc', 123, 'wrong enrollment binding');
$change('uuid_payment', 'bbbb0000-1111-2222-3333-444455556666', 'wrong payment binding');
$change('approval_stage', 'PREPAYMENT', 'prepayment projection cannot approve late discount');
$change('commercial_permission_verified', false, 'unverified permissions');
$change('eligibility_verified', false, 'unverified eligibility');
$change('retroactivity_verified', false, 'unverified retroactivity');
$change('stacking_verified', false, 'unverified stacking');
$change('idpag', 88, 'wrong payment group');
$change('approved_at', '2026-10-25 09:59:59', 'approval precedes charge');
$change('approved_at', '2026-10-25 10:00:00', 'same-second approval needs review');
$change('approved_at', '2026-02-30 10:00:00', 'invalid timestamp');
$change('before_net_cents', '10000', 'string money is rejected');
$change('before_net_cents', 0, 'zero-price discount impossible');
$change('after_net_cents', 10000, 'no reduction is not a postpay approval');
$change('after_net_cents', 10500, 'amount increase must be rejected');
$change('after_net_cents', -10, 'negative price rejected');
$change('after_net_cents', 99999999999999, 'unbounded amount rejected');
$change('evidence_hash', str_repeat('z', 64), 'invalid proof digest');
$change('evidence_ref', 'https://example.com/proof', 'external proof URL is rejected');
$change('evidence_ref', 'private/../secret', 'private path traversal rejected');
$change('evidence_ref', '/absolute/private/evidence', 'absolute evidence location rejected');
$change('original_quote_hash', str_repeat('X',64), 'invalid original quote SHA');
$change('rule_version', '', 'rule version mandatory');
$change('approved_by', 'X', 'qualified approver token required');
$db->charge['IDPAG'] = '78';
$reject($record, 'payment and decision IDPAG must match');
$db->charge['IDPAG'] = '77';
$check($db->approvalRows === [], 'invalid proof does not persist an approval');

$created = $record();
$check($created['status'] === 'PENDING_FISCAL_REVIEW', 'approved commercial discount requires fiscal review');
$check($created['candidate_reduction_cents'] === 2000, '100 euros to 80 euros produces a 20-euro reduction');
$check($created['financial_effect_authorized'] === false, 'no refund or balance authorized');
$check($created['fiscal_effect_authorized'] === false, 'no tax correction authorized');
$check($created['reused'] === false, 'first request is new');
$check($db->inserts === 1, 'one durable insert only');
$check(strlen($db->approvalRows[$approval]['SNAPSHOT_HASH']) === 64, 'fingerprint recorded');
$check($record()['reused'] === true && $db->inserts === 1, 'identical replay is idempotent');
$change('evidence_hash', str_repeat('d',64), 'changed evidence on replay rejected');
$change('after_net_cents', 7999, 'changed price on replay rejected');
$change('source_snapshot_hash', str_repeat('e',64), 'changed source version on replay rejected');

// A new approval cannot claim the same source or request under a new ID.
$decision['approval_id'] = 'APPROVAL-UC090-002';
$reject(static fn() => $journal->record($db, 'APPROVAL-UC090-002', $request, $source, 99, $uuidPayment),
    'duplicate approved source is rejected');
$decision['approval_id'] = $approval;
$change('request_id', 'REQUEST-UC090-002', 'request replay differs');

// Nullable payment group is supported for a separately registered manual CHARGE,
// but only when the trusted decision explicitly says it has no IDPAG.
$db2 = new Uc090PostpayPdo();
$db2->charge['IDPAG'] = null;
$secondDecision = $decision;
$secondDecision['approval_id'] = 'APPROVAL-UC090-003';
$secondDecision['source_ref'] = 'GRANT-UC090-003';
$secondDecision['request_id'] = 'REQUEST-UC090-003';
$secondDecision['idpag'] = null;
$reader2 = static fn(PDO $db, string $a, string $r, string $s, int $id, string $p): array => $secondDecision;
$journal2 = new LateDiscountPostpaymentApprovalJournal($reader2);
$manual = $journal2->record($db2, $secondDecision['approval_id'], $secondDecision['request_id'],
    $secondDecision['source_ref'], 99, $uuidPayment);
$check($manual['candidate_reduction_cents'] === 2000, 'charge without IDPAG is not silently invented');

// A bad return count must fail closed even if fake PDO simulated an insert.
$db3 = new Uc090PostpayPdo();
$db3->failInsertRowCount = true;
$reject(static fn() => $journal->record($db3, $approval, $request, $source, 99, $uuidPayment),
    'failed insert row count is not accepted');

$check($seenReads > 10, 'evidence callback is exercised by negative cases');
echo "UC090 postpayment commercial approval fake-PDO: {$count} PASS / 0 FAIL\n";
