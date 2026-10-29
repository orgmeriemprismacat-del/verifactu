<?php

declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountPostpaymentApprovalEvidenceReader.php';

use Prisma\Sif\Service\LateDiscountPostpaymentApprovalEvidenceReader;

final class Uc090ApprovalReadDb extends PDO
{
    public function __construct() {}
    public bool $tx = true;
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public bool $extraApproval = false;
    public ?array $row = null;
    public ?array $charge = null;
    public function inTransaction(): bool { return $this->tx; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->failPrepare) return false;
        return new Uc090ApprovalReadStatement($this, $query);
    }
}
final class Uc090ApprovalReadStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private Uc090ApprovalReadDb $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if ($this->db->failExecute) return false;
        if (str_contains($this->sql, 'FROM uc090_postpayment_commercial_approval')) {
            $this->rows = $this->db->row !== null && $this->db->row['APPROVAL_ID'] === $params[0]
                ? [$this->db->row] : [];
            if ($this->db->extraApproval) $this->rows[] = $this->db->row;
        } elseif (str_contains($this->sql, 'FROM payment_transaction')) {
            $this->rows = $this->db->charge !== null && $this->db->charge['UUID_PAYMENT'] === $params[0]
                ? [$this->db->charge] : [];
        } else throw new RuntimeException('Unexpected UC090 locked reader SQL');
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

$n = 0;
$check = static function (bool $good, string $label) use (&$n): void {
    if (!$good) throw new RuntimeException('FAIL '.$label);
    ++$n;
};
$reject = static function (callable $fn, string $label) use ($check): void {
    try { $fn(); } catch (DomainException|InvalidArgumentException|LogicException|RuntimeException $e) {
        $check(true, $label); return;
    }
    $check(false, $label);
};

$db = new Uc090ApprovalReadDb();
$uuid = 'aaaa0000-1111-2222-3333-444455556666';
$approval = 'APPROVAL-UC090-001';
$source = 'GRANT-UC090-001';
$payload = [
    'approval_id' => $approval,
    'request_id' => 'REQUEST-UC090-001',
    'source_ref' => $source,
    'id_insc' => 99,
    'idpag' => 77,
    'uuid_payment' => $uuid,
    'line_ref' => 'LINE-99',
    'rule_ref' => 'DOC-TYPE-5',
    'rule_version' => 'UC019-v01',
    'reason_code' => 'LATE_EVIDENCE_APPROVED',
    'approved_by' => 'SECRETARIA_001',
    'approved_at' => '2026-10-26 10:00:00',
    'original_quote_hash' => str_repeat('a', 64),
    'evidence_ref' => 'private/uc090/decision-001',
    'evidence_hash' => str_repeat('b', 64),
    'source_snapshot_hash' => str_repeat('c', 64),
    'before_net_cents' => 10000,
    'after_net_cents' => 8000,
    'candidate_reduction_cents' => 2000,
];
$db->row = [
    'APPROVAL_ID' => $approval, 'REQUEST_ID' => $payload['request_id'],
    'SOURCE_REF' => $source, 'ID_INSC' => '99', 'IDPAG' => '77',
    'UUID_PAYMENT' => $uuid, 'LINE_REF' => $payload['line_ref'],
    'RULE_REF' => $payload['rule_ref'], 'RULE_VERSION' => $payload['rule_version'],
    'REASON_CODE' => $payload['reason_code'], 'APPROVED_BY' => $payload['approved_by'],
    'APPROVED_AT' => $payload['approved_at'],
    'ORIGINAL_QUOTE_HASH' => $payload['original_quote_hash'],
    'EVIDENCE_REF' => $payload['evidence_ref'],
    'EVIDENCE_HASH' => $payload['evidence_hash'],
    'SOURCE_SNAPSHOT_HASH' => $payload['source_snapshot_hash'],
    'BEFORE_NET_CENTS' => '10000', 'AFTER_NET_CENTS' => '8000',
    'CANDIDATE_REDUCTION_CENTS' => '2000',
    'SNAPSHOT_HASH' => hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
    'STATUS' => 'PENDING_FISCAL_REVIEW',
];
$db->charge = [
    'UUID_PAYMENT' => $uuid, 'TIPUS_MOVIMENT' => 'CHARGE',
    'ESTAT' => 'CONFIRMED', 'IDPAG' => '77', 'DATA_MOVIMENT' => '2026-10-25 10:00:00',
];
$reader = new LateDiscountPostpaymentApprovalEvidenceReader();
$read = static fn()=> $reader->inspect($db, $approval, $source, $uuid, 99);
$result = $read();
$check($result['status'] === 'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW', 'recorded approval still awaits fiscal decision');
$check($result['candidate_reduction_cents'] === 2000, 'candidate reduction is exactly 2000 cents');
$check($result['before_net_cents'] === 10000 && $result['after_net_cents'] === 8000, 'frozen prices read in cents');
$check($result['idpag'] === 77 && $result['id_insc'] === 99, 'group and enrollment preserved');
$check($result['uuid_payment'] === $uuid, 'original charge preserved');
$check($result['snapshot_fingerprint'] === $db->row['SNAPSHOT_HASH'], 'source fingerprint recomputed');
$check($result['reconciliation_complete'] === false, 'never reconciled by a commercial reader');
$check($result['available_surplus_cents'] === null, 'no liquidable surplus inferred');
$check($result['payer_party_key'] === null && $result['bank_payer_verified'] === false, 'no banking payer inferred');
$check($result['fiscal_effect_authorized'] === false && $result['financial_effect_authorized'] === false,
    'no fiscal or monetary effects ever authorized');
$db->tx = false;
$reject($read, 'requires external SIF transaction');
$db->tx = true;
$db->failPrepare = true;
$reject($read, 'prepare error closes inspection');
$db->failPrepare = false;
$db->failExecute = true;
$reject($read, 'execute error closes inspection');
$db->failExecute = false;
$db->extraApproval = true;
$reject($read, 'ambiguous approval query fails');
$db->extraApproval = false;
$reject(static fn()=> $reader->inspect($db, $approval, $source, $uuid, 100), 'different enrollment fails');
$reject(static fn()=> $reader->inspect($db, $approval, 'GRANT-UC090-002', $uuid, 99), 'different source fails');
$reject(static fn()=> $reader->inspect($db, $approval, $source, 'aaaa0000-1111-2222-3333-444455556667', 99),
    'different CHARGE fails');
$reject(static fn()=> $reader->inspect($db, 'x', $source, $uuid, 99), 'short approval rejected');
$reject(static fn()=> $reader->inspect($db, $approval, $source, $uuid, 0), 'invalid enrollment rejected');
$change = static function (string $column, mixed $different, string $label)
    use ($db, $read, $reject): void {
    $prior = $db->row[$column];
    $db->row[$column] = $different;
    $reject($read, $label);
    $db->row[$column] = $prior;
};
$change('STATUS', 'FISCAL_APPROVED', 'unapproved status transition rejected');
$change('ID_INSC', '100', 'enrollment evidence is immutable');
$change('IDPAG', '78', 'group mismatch fails closed');
$change('SOURCE_REF', 'GRANT-UC090-002', 'source substitution rejected');
$change('BEFORE_NET_CENTS', '10001', 'tampered old price digest fails');
$change('AFTER_NET_CENTS', '7999', 'tampered target price digest fails');
$change('CANDIDATE_REDUCTION_CENTS', '1999', 'tampered discount arithmetic fails');
$change('SNAPSHOT_HASH', str_repeat('0',64), 'changed or fake snapshot fingerprint rejected');
$change('EVIDENCE_HASH', str_repeat('d',64), 'changed evidence digest rejected');
$change('EVIDENCE_REF', 'https://example.com/sensitive', 'external proof location rejected');
$change('EVIDENCE_REF', 'private/../evidence', 'private traversal rejected');
$change('EVIDENCE_REF', '/absolute/private/evidence', 'absolute evidence location rejected');
$change('APPROVED_AT', '2026-10-25 09:00:00', 'approval must be after charge');
$change('APPROVED_AT', '2026-02-31 09:00:00', 'impossible timestamp rejected');
$change('REQUEST_ID', 'REQUEST-UC090-999', 'request id tampering detected');
$change('APPROVED_BY', 'OTHER_EMPLOYEE', 'commercial author cannot change');
$change('RULE_VERSION', 'UC019-v02', 'rule version change detected');
$change('BEFORE_NET_CENTS', '999999999999', 'unbounded monetary amount fails');
$change('BEFORE_NET_CENTS', '10.00', 'floating-like string not cents');
$db->charge['ESTAT'] = 'PENDING';
$reject($read, 'unconfirmed payment rejected');
$db->charge['ESTAT'] = 'CONFIRMED';
$db->charge['TIPUS_MOVIMENT'] = 'REFUND';
$reject($read, 'refund is not source charge');
$db->charge['TIPUS_MOVIMENT'] = 'CHARGE';
$db->charge['IDPAG'] = '88';
$reject($read, 'payment group changed');
$db->charge['IDPAG'] = '77';
$db->charge['DATA_MOVIMENT'] = '2026-10-27 10:00:00';
$reject($read, 'bank date after approval rejected');
$db->charge['DATA_MOVIMENT'] = '2026-10-25 10:00:00';
$check($read()['candidate_reduction_cents']===2000, 'clean snapshot remains reusable');

// An ungrouped manual CHARGE is not silently transformed to a shared group.
$db->charge['IDPAG'] = null;
$db->row['IDPAG'] = null;
$manualPayload = $payload;
$manualPayload['idpag'] = null;
$db->row['SNAPSHOT_HASH'] = hash('sha256', json_encode($manualPayload,
    JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
$check($read()['idpag'] === null, 'manual CHARGE with null IDPAG retains null');
$db->charge['IDPAG'] = '77';
$reject($read, 'null manual source cannot claim an IDPAG CHARGE');
echo "UC090 postpayment approval reader fake-PDO: {$n} PASS / 0 FAIL\n";
