<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\LegacyReconciliationDetailReader;

/** Real reader, balance reader, decimal and status calculator; PDO only is simulated. */
final class Uc053DetailStatement extends PDOStatement
{
    private array $result = [];
    public function __construct(private Uc053DetailPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->result = $this->db->answer($this->sql, $params ?? []);
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->result; }
}

final class Uc053DetailPdo extends PDO
{
    public bool $active = true;
    public array $queries = [];
    public function __construct(public array $fixture, private bool $web) {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false { return new Uc053DetailStatement($this, $query); }
    public function beginTransaction(): bool { throw new RuntimeException('Reader must not start a transaction'); }
    public function commit(): bool { throw new RuntimeException('Reader must not commit'); }
    public function rollBack(): bool { throw new RuntimeException('Reader must not roll back caller state'); }
    public function exec(string $statement): int|false { throw new RuntimeException('Unexpected exec'); }
    public function answer(string $query, array $params): array
    {
        $sql = preg_replace('/\s+/', ' ', trim($query));
        $this->queries[] = ['sql' => $sql, 'params' => $params];
        if (!str_starts_with($sql, 'SELECT ')) throw new RuntimeException('Unexpected mutation');
        if (str_contains($sql, 'information_schema.TABLES')) {
            return array_values(array_map(fn(string $table): array => ['TABLE_NAME' => $table,
                'ENGINE' => $this->fixture['engines'][$table] ?? 'InnoDB'],
                array_filter($params, fn(string $table): bool => !in_array($table, $this->fixture['missing_tables'] ?? [], true))));
        }
        if ($this->fixture['fail_source'] ?? false) throw new PDOException('Synthetic unavailable source');
        if ($this->web) {
            if (str_contains($sql, 'FROM inscripcions WHERE ID=?')) {
                if ($params !== [7]) throw new RuntimeException('Unexpected enrollment scope');
                return $this->fixture['legacy'];
            }
            if (str_contains($sql, 'FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA)=?')) return $this->fixture['links'][$params[0]] ?? [];
            throw new RuntimeException('Unexpected WEB query: ' . $sql);
        }
        if (str_contains($sql, "FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=?")) {
            if ($params !== [7]) throw new RuntimeException('Unexpected source scope');
            return $this->fixture['selected'];
        }
        if (str_contains($sql, 'FROM factura WHERE UUID_FACTURA=?')) return isset($this->fixture['invoices'][$params[0]]) ? [$this->fixture['invoices'][$params[0]]] : [];
        if (str_contains($sql, 'FROM fact_rels r LEFT JOIN factura_linia')) return $this->fixture['relations'][$params[0]] ?? [];
        if (str_contains($sql, 'FROM fact_rels WHERE UUID_FACTURA=?')) return $this->fixture['relations'][$params[0]] ?? [];
        if (str_contains($sql, 'FROM factura_linia WHERE ID=?')) return [['ID' => $params[0]]];
        if (str_contains($sql, 'FROM factura_rectificacio')) return $this->fixture['rectifications'][$params[0]] ?? [];
        if (str_contains($sql, 'FROM enrollment_fund_movement')) return $this->fixture['movements'];
        if (str_contains($sql, 'FROM payment_transaction pt') && str_contains($sql, 'NOT EXISTS')) return $this->fixture['unallocated'] ?? [];
        if (str_contains($sql, 'FROM payment_allocation pa')) return $this->fixture['allocations'][$params[0]] ?? [];
        if (str_contains($sql, 'FROM payment_transaction WHERE IDPAG=?')) {
            $payments = [];
            foreach ($this->fixture['allocations'] as $rows) foreach ($rows as $row) $payments[$row['UUID_PAYMENT']] = ['UUID_PAYMENT' => $row['UUID_PAYMENT']];
            return array_values($payments);
        }
        if (str_contains($sql, 'FROM payment_allocation WHERE UUID_PAYMENT=?')) {
            $rows = [];
            foreach ($this->fixture['allocations'] as $allocations) foreach ($allocations as $row) {
                if ($row['UUID_PAYMENT'] === $params[0]) $rows[] = ['ID' => $row['ID']];
            }
            return $rows;
        }
        throw new RuntimeException('Unexpected SIF query: ' . $sql);
    }
}

$invoice = '11111111-1111-4111-8111-111111111111';
$second = '22222222-2222-4222-8222-222222222222';
$payment = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$fixture = static function () use ($invoice, $payment): array {
    return [
        'selected' => [['ID' => '1', 'UUID_FACTURA' => $invoice]],
        'legacy' => [['ID' => '7', 'IDPAG' => '77', 'FACTURA_RELACIONADA' => '88', 'A_PAGAR' => '100.00', 'PAGAMENT' => '100.00']],
        'invoices' => [$invoice => ['UUID_FACTURA' => $invoice, 'NUM_VISIBLE' => 'F1-TEST-1', 'TIPUS_FACTURA' => 'F1',
            'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_COBRAMENT' => 'PAID', 'ESTAT_AEAT' => 'PENDING', 'SOURCE_CHANNEL' => 'INTRANET', 'TOTAL' => '100.00']],
        'relations' => [$invoice => [['ID' => '1', 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '7', 'RELATION_TYPE' => 'ORIGIN',
            'ID_FACTURA_LINIA' => '10', 'IDPAG' => '77', 'DS_ORDER' => '123456789012', 'FACTURA_RELACIONADA' => '88',
            'LINE_UUID' => $invoice, 'LINE_SOURCE_TYPE' => 'INSCRIPCIO', 'LINE_SOURCE_ID' => '7']]],
        'links' => [$invoice => [['FACTURA_RELACIONADA' => '88', 'SIF_UUID_FACTURA' => $invoice, 'TIPUS_DOCUMENT' => 'INVOICE', 'SYNC_STATE' => 'VERIFIED']]],
        'rectifications' => [],
        'allocations' => [$invoice => [['ID' => '1', 'UUID_PAYMENT' => $payment, 'ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT_ASSIGNAT' => '100.00']]],
        'movements' => [['ID' => '1', 'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'CURRENCY' => 'EUR']],
    ];
};
$passed = 0; $failed = 0;
$check = static function (bool $condition, string $label) use (&$passed, &$failed): void {
    if ($condition) { $passed++; echo "PASS $label\n"; }
    else { $failed++; echo "FAIL $label\n"; }
};
$capture = static function (array $data): array {
    $sif = new Uc053DetailPdo($data, false); $web = new Uc053DetailPdo($data, true);
    return [(new LegacyReconciliationDetailReader($sif, $web))->capture(7), $sif, $web];
};
$throws = static function (callable $action, int $code, string $label) use ($check): void {
    try { $action(); $check(false, $label); }
    catch (Throwable $error) { $check($error->getCode() === $code, $label); }
};
$codes = static fn(array $result): array => $result['diagnostic_codes'];

[$good, $sif, $web] = $capture($fixture());
$check($codes($good) === [] && $good['invoices'][0]['economic_scope'] === 'SIMPLE', 'simple origin and verified WEB link have no invented discrepancy');
$check($good['invoices'][0]['confirmed_paid_amount'] === '100.00' && $good['invoices'][0]['calculated_payment_state'] === 'PAID', 'real canonical confirmed-balance and payment-state calculators are used');
$check($sif->active && $web->active, 'caller transactions remain active');
$check(!str_contains(json_encode([$sif->queries, $web->queries]), 'OBSERVACIONS'), 'capture never reads personal notes');
$check(!str_contains(json_encode($good), 'actor') && !str_contains(json_encode($good), 'email'), 'public detail contains only operational evidence');
$check($good['invoices'][0]['source_relations'][0]['ds_order'] === '123456789012', 'order reference stays separate from IDPAG and invoice UUID');

$data = $fixture(); $data['invoices'][$invoice]['ESTAT_COBRAMENT'] = 'PENDING';
[$result] = $capture($data);
$check($codes($result) === ['SIF_PAYMENT_STATE_CONFLICT'], 'confirmed paid balance contradicting stored PENDING is detected');
$data = $fixture(); $data['legacy'][0]['PAGAMENT'] = '50.00';
[$result] = $capture($data);
$check($codes($result) === ['PAYMENT_AMOUNT_CONFLICT'], 'simple legacy paid amount is compared with confirmed invoice money');
$check($result['recommendations'] === [['code' => 'PAYMENT_AMOUNT_CONFLICT', 'use_case' => 'UC-056']], 'money discrepancy is referred to its corrective use case');
$data = $fixture(); $data['legacy'][0]['A_PAGAR'] = '80.00';
[$result] = $capture($data);
$check($codes($result) === [] && $result['legacy']['due_amount'] === '80.00', 'different legacy due amount is exposed without inventing a fiscal mismatch');
$data = $fixture(); $data['legacy'][0]['PAGAMENT'] = '50.00'; $data['allocations'][$invoice][0]['IMPORT_ASSIGNAT'] = '50.00'; $data['invoices'][$invoice]['ESTAT_COBRAMENT'] = 'PARTIAL';
[$result] = $capture($data);
$check($codes($result) === [] && $result['invoices'][0]['calculated_payment_state'] === 'PARTIAL', 'fractional confirmed payment is coherent');
$data = $fixture(); $data['legacy'][0]['PAGAMENT'] = '0.00'; $data['allocations'][$invoice][0]['ESTAT'] = 'PENDING'; $data['invoices'][$invoice]['ESTAT_COBRAMENT'] = 'PENDING';
[$result] = $capture($data);
$check($codes($result) === [] && $result['invoices'][0]['confirmed_paid_amount'] === '0.00', 'pending receipt is excluded from canonical confirmed money');
$data = $fixture(); $data['legacy'][0]['PAGAMENT'] = '120.00'; $data['allocations'][$invoice][0]['IMPORT_ASSIGNAT'] = '120.00'; $data['invoices'][$invoice]['ESTAT_COBRAMENT'] = 'OVERPAID';
[$result] = $capture($data);
$check($codes($result) === [], 'a coherently recorded overpayment is not a fabricated discrepancy');
$data = $fixture(); $data['invoices'][$invoice]['TOTAL'] = '0.00'; $data['legacy'][0]['PAGAMENT'] = '0.00'; $data['allocations'][$invoice] = []; $data['invoices'][$invoice]['ESTAT_COBRAMENT'] = 'PENDING';
[$result] = $capture($data);
$check($codes($result) === [], 'zero total follows the existing payment-state rule');
$data = $fixture(); $data['legacy'][0]['IDPAG'] = null; $data['relations'][$invoice][0]['IDPAG'] = null;
$data['legacy'][0]['PAGAMENT'] = '0.00'; $data['allocations'][$invoice] = []; $data['invoices'][$invoice]['ESTAT_COBRAMENT'] = 'PENDING';
[$result] = $capture($data);
$check($codes($result) === [], 'invoice before payment does not require a fictitious IDPAG or receipt');

$data = $fixture(); $data['links'][$invoice] = [];
[$result] = $capture($data); $check($codes($result) === ['WEB_LINK_MISSING'], 'missing WEB bridge link is detected');
$data = $fixture(); $data['links'][$invoice][] = $data['links'][$invoice][0];
[$result] = $capture($data); $check($codes($result) === ['WEB_LINK_DUPLICATE'], 'duplicate group and UUID link is detected');
$data = $fixture(); $data['links'][$invoice][0]['TIPUS_DOCUMENT'] = 'RECTIFICATIVA';
[$result] = $capture($data); $check($codes($result) === ['WEB_LINK_CONFLICT'], 'A and R documents are never equated by their shared group');
$data = $fixture(); $data['links'][$invoice][0]['SYNC_STATE'] = 'REVIEW_REQUIRED';
[$result] = $capture($data); $check($codes($result) === ['WEB_LINK_CONFLICT'], 'pending review link is not declared verified');
$data = $fixture(); $data['links'][$invoice][0]['FACTURA_RELACIONADA'] = '99';
[$result] = $capture($data); $check($codes($result) === ['WEB_LINK_CONFLICT', 'WEB_LINK_MISSING'], 'single-origin invoice linked to another group is not a matching bridge');
$data = $fixture(); $data['invoices'][$invoice]['SOURCE_CHANNEL'] = 'MIGRACIO'; $data['links'][$invoice] = [];
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW'], 'historic migration is reviewed without imposing the current-document bridge');
$data = $fixture(); $data['invoices'][$invoice]['ESTAT_AEAT'] = 'NO_VERIFACTU'; $data['links'][$invoice] = [];
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW'], 'non-Verifactu history is not silently converted to a current bridge requirement');

$data = $fixture(); $data['relations'][$invoice][0]['LINE_UUID'] = $second;
[$result] = $capture($data); $check(in_array('SIF_RELATION_INVALID', $codes($result), true) && $result['invoices'][0]['calculated_payment_state'] === null, 'line belonging to another invoice blocks simple attribution');
$data = $fixture(); $extra = $data['relations'][$invoice][0]; $extra['ID'] = '2'; $data['relations'][$invoice][] = $extra; $data['selected'][] = ['ID' => '2', 'UUID_FACTURA' => $invoice];
[$result] = $capture($data); $check(in_array('SIF_RELATION_AMBIGUOUS', $codes($result), true), 'multiple target relations are explicit ambiguity');
$data = $fixture(); $extra = $data['relations'][$invoice][0]; $extra['ID'] = '2'; $extra['SOURCE_ID'] = '8'; $extra['LINE_SOURCE_ID'] = '8'; $data['relations'][$invoice][] = $extra; $data['links'][$invoice][] = ['FACTURA_RELACIONADA' => '99', 'SIF_UUID_FACTURA' => $invoice, 'TIPUS_DOCUMENT' => 'INVOICE', 'SYNC_STATE' => 'VERIFIED'];
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW'] && $result['invoices'][0]['enrollment_count'] === 2, 'shared invoice does not divide a receipt or reject another legitimate group');
$data = $fixture(); $extra = $data['relations'][$invoice][0]; $extra['ID'] = '2'; $extra['SOURCE_TYPE'] = 'GRUP'; $data['relations'][$invoice][] = $extra;
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW'], 'additional non-enrollment origins prevent a false one-enrollment financial match');
$data = $fixture(); unset($data['invoices'][$invoice]);
[$result] = $capture($data); $check($codes($result) === ['SIF_INVOICE_MISSING'], 'orphan SIF relation survives a missing invoice as an explicit diagnostic');
$data = $fixture(); $data['selected'] = [];
[$result] = $capture($data); $check($result['sources']['sif_relations_present'] === false && $result['invoices'] === [], 'missing source is exposed for the canonical SIF_SOURCE_MISSING cause');
$data = $fixture(); $data['legacy'] = [];
[$result] = $capture($data); $check($result['sources']['web_enrollment_present'] === false && $result['legacy'] === null, 'missing WEB enrollment is never fabricated from a relation');
$data = $fixture();
$data['selected'] = [['ID' => '2', 'UUID_FACTURA' => $second], $data['selected'][0]];
$data['invoices'][$second] = array_replace($data['invoices'][$invoice], ['UUID_FACTURA' => $second, 'NUM_VISIBLE' => 'F1-TEST-2']);
$data['relations'][$second] = [array_replace($data['relations'][$invoice][0], ['ID' => '2', 'LINE_UUID' => $second])];
$data['links'][$second] = [array_replace($data['links'][$invoice][0], ['SIF_UUID_FACTURA' => $second])];
$data['allocations'][$second] = $data['allocations'][$invoice];
[$result] = $capture($data);
$check(array_column($result['invoices'], 'uuid_factura') === [$invoice, $second]
    && $codes($result) === ['ECONOMIC_HISTORY_REVIEW'], 'multiple invoices stay ordered and separate without assigning a shared legacy amount twice');

$data = $fixture(); $data['rectifications'][$invoice] = [['UUID_FACTURA_RECTIFICATIVA' => $second, 'UUID_FACTURA_RECTIFICADA' => $invoice]];
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW'] && $result['invoices'][0]['related_invoice_uuids'] === [$second], 'rectification stays an explicit separate UUID and requires history review');
$data = $fixture(); $data['invoices'][$invoice]['TIPUS_FACTURA'] = 'R1'; $data['invoices'][$invoice]['TOTAL'] = '-100.00'; $data['links'][$invoice][0]['TIPUS_DOCUMENT'] = 'RECTIFICATIVA'; $data['allocations'][$invoice] = [];
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW'], 'legitimate negative rectification total is not called a payment balance defect');
$data = $fixture(); $data['movements'][0]['MOVEMENT_TYPE'] = 'TRANSFER_OUT';
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW'] && $result['invoices'][0]['calculated_payment_state'] === null, 'lifecycle movement prevents a misleading simple comparison');
$data = $fixture(); $data['movements'][0]['CURRENCY'] = 'USD';
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW'], 'non-EUR attribution is not silently compared to a currency-free legacy summary');
$data = $fixture(); $data['unallocated'] = [['UUID_PAYMENT' => $payment]];
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW'], 'another receipt with the same IDPAG is not attributed by numeric equality');
$data = $fixture(); $data['allocations'][$invoice][] = ['ID' => '2', 'UUID_PAYMENT' => $second, 'ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'REFUND', 'IMPORT_ASSIGNAT' => '40.00']; $data['legacy'][0]['PAGAMENT'] = '60.00'; $data['invoices'][$invoice]['ESTAT_COBRAMENT'] = 'PARTIALLY_REFUNDED';
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW'] && $result['invoices'][0]['confirmed_paid_amount'] === '60.00', 'refund uses the canonical net balance but is not mislabeled as a simple charge-only state');
$data = $fixture(); $data['allocations'][$invoice][0]['TIPUS_MOVIMENT'] = 'COMPENSATION';
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW'] && $result['invoices'][0]['confirmed_paid_amount'] === '100.00', 'compensation remains canonical money with explicit review of legacy attribution');
$data = $fixture(); $data['allocations'][$invoice][0]['IMPORT_ASSIGNAT'] = '100.001';
[$result] = $capture($data); $check($codes($result) === ['ECONOMIC_HISTORY_REVIEW', 'PAYMENT_BALANCE_REVIEW'] && $result['invoices'][0]['confirmed_paid_amount'] === null, 'invalid canonical allocation precision is reviewed without rounding');
$data = $fixture(); $data['allocations'][$invoice][0]['TIPUS_MOVIMENT'] = 'UNKNOWN';
[$result] = $capture($data); $check(in_array('PAYMENT_BALANCE_REVIEW', $codes($result), true), 'unknown confirmed movement cannot yield verified money');

$data = $fixture(); $data['missing_tables'] = ['factura_linia'];
$throws(static fn() => $capture($data), 503, 'partial SIF schema blocks detail before a false match');
$data = $fixture(); $data['engines']['fact_rels'] = 'MyISAM';
$throws(static fn() => $capture($data), 503, 'nontransactional source tables block capture');
$data = $fixture(); $data['selected'] = array_fill(0, 101, $data['selected'][0]);
$throws(static fn() => $capture($data), 409, 'selected relation scope is bounded and never silently truncated');
$data = $fixture(); $data['allocations'][$invoice] = array_fill(0, 501, $data['allocations'][$invoice][0]);
$throws(static fn() => $capture($data), 409, 'allocation bound is checked before calling the canonical balance reader');
$data = $fixture(); $data['links'][$invoice] = array_fill(0, 501, $data['links'][$invoice][0]);
$throws(static fn() => $capture($data), 409, 'WEB link scope cannot be silently truncated');
$sif = new Uc053DetailPdo($fixture(), false); $web = new Uc053DetailPdo($fixture(), true); $web->active = false;
$throws(static fn() => (new LegacyReconciliationDetailReader($sif, $web))->capture(7), 409, 'caller must start the WEB snapshot');
$throws(static fn() => (new LegacyReconciliationDetailReader($sif, $sif))->capture(7), 409, 'shared SIF/WEB PDO is rejected');
$throws(static fn() => (new LegacyReconciliationDetailReader($sif, $web))->capture(0), 409, 'invalid source identity is rejected before reads');
$data = $fixture(); $data['fail_source'] = true;
try { $capture($data); $check(false, 'source outage propagates instead of returning zero differences'); }
catch (PDOException $error) { $check($error->getMessage() === 'Synthetic unavailable source', 'source outage propagates instead of returning zero differences'); }

$reorder = static function (mixed $value) use (&$reorder): mixed {
    if (!is_array($value)) return $value;
    if (!array_is_list($value)) ksort($value, SORT_STRING);
    foreach ($value as &$item) $item = $reorder($item);
    return $value;
};
try { LegacyReconciliationDetailReader::validate($reorder($good), 7); $check(true, 'frozen validation accepts semantically reordered MySQL JSON keys'); }
catch (Throwable) { $check(false, 'frozen validation accepts semantically reordered MySQL JSON keys'); }
$bad = $good; $bad['source_id'] = 8;
$throws(static fn() => LegacyReconciliationDetailReader::validate($bad, 7), 409, 'detail cannot be substituted from another enrollment');
$bad = $good; $bad['legacy']['private_note'] = 'unexpected';
$throws(static fn() => LegacyReconciliationDetailReader::validate($bad, 7), 409, 'unreviewed personal fields cannot enter frozen detail');
$bad = $good; $bad['diagnostic_codes'] = ['GLOBAL_VERIFIED'];
$throws(static fn() => LegacyReconciliationDetailReader::validate($bad, 7), 409, 'unknown diagnostic cannot masquerade as a supported cause');
$bad = $good; $bad['invoices'][0]['source_relations'][0]['source_id'] = 8;
$throws(static fn() => LegacyReconciliationDetailReader::validate($bad, 7), 409, 'relation proof is bound to the selected enrollment');
$bad = $good; $bad['sources']['sif_relations_present'] = false;
$throws(static fn() => LegacyReconciliationDetailReader::validate($bad, 7), 409, 'presence flag must agree with captured evidence');
$bad = $good; $bad['invoices'][0]['calculated_payment_state'] = null;
$throws(static fn() => LegacyReconciliationDetailReader::validate($bad, 7), 409, 'SIMPLE evidence requires its calculated payment state');
$data = $fixture(); $data['links'][$invoice] = [];
[$bad] = $capture($data); $bad['recommendations'][0]['use_case'] = 'UC-NEW-FISCAL-WRITER';
$throws(static fn() => LegacyReconciliationDetailReader::validate($bad, 7), 409, 'frozen referral cannot silently change its corrective owner');

$sif = new Uc053DetailPdo($fixture(), false); $web = new Uc053DetailPdo($fixture(), true); $web->active = false;
(new LegacyReconciliationDetailReader($sif, $web))->lockForVerification(7);
$lockSql = implode("\n", array_column($sif->queries, 'sql'));
$check($web->queries === [] && $sif->active, 'final locks touch only SIF and leave its transaction owned by the caller');
foreach (['fact_rels', 'factura WHERE', 'factura_linia', 'factura_rectificacio', 'payment_allocation', 'payment_transaction', 'enrollment_fund_movement'] as $table) {
    $check(str_contains($lockSql, $table), 'terminal verification locks ' . $table);
}
$check(count(array_filter($sif->queries, static fn(array $row): bool => !str_ends_with($row['sql'], 'FOR UPDATE'))) === 0, 'every final SIF detail query requests a row/range lock');
$sif->active = false;
$throws(static fn() => (new LegacyReconciliationDetailReader($sif, $web))->lockForVerification(7), 409, 'final source locks require the caller transaction');

echo "RESULT $passed PASS / $failed FAIL\n";
exit($failed === 0 ? 0 : 1);
