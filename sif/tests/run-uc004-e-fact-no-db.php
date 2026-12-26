<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__, 2) . '/intranet/app/SifUc004IssueRequestValidator.php';

use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

function check(bool $value, string $label): void {
    if (!$value) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
function rejects(callable $action, string $label): void {
    try { $action(); } catch (Throwable $e) { check((int) $e->getCode() === 422, $label); return; }
    throw new RuntimeException('Accepted invalid input: ' . $label);
}
$builder = new InvoiceBeforePaymentPayloadBuilder();
$hash = new PayloadIdempotencyValidator();
$input = ['idempotency_key' => 'UC004-EFACT-TEST', 'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 11]]];
$old = $builder->build($input);
$ordinary = $builder->build($input + ['e_fact' => 0]);
$electronic = $builder->build($input + ['e_fact' => 1]);
check($old === $ordinary, 'ordinary preserves historic payload');
check($hash->calculateHash($ordinary) === $hash->calculateHash($old), 'ordinary preserves historic hash');
check($electronic['emesa_abans_cobrament'] === 1 && $ordinary['emesa_abans_cobrament'] === 1, 'both before payment');
check($electronic['e_fact'] === 1 && !array_key_exists('e_fact', $ordinary), 'only marked electronic persists flag');
check($electronic['idempotency_key'] === $ordinary['idempotency_key'], 'unchanged idempotency key');
check($hash->calculateHash($ordinary) !== $hash->calculateHash($electronic), 'flag is bound to preview hash');
check(!isset($electronic['payment']) && !isset($ordinary['payment']), 'no fictitious payment');
$wire = ['action' => 'preview', 'inscription_ids' => [11], 'entity_id' => 51, 'billing_country' => 'ES'];
foreach ([0, 1] as $flag) {
    $payload = $wire + ['e_fact' => $flag];
    check(SifUc004IssueRequestValidator::normalize($payload)['e_fact'] === $flag, "proxy flag $flag");
    check(InvoiceBeforePaymentHttpInputValidator::normalize($payload + ['contract_version' => 'UC004-V3'])['context']['e_fact'] === $flag, "SIF flag $flag");
    $confirm = array_replace($payload, ['contract_version' => 'UC004-V3', 'action' => 'confirm', 'confirmed_fiscal_snapshot' => true, 'expected_fingerprint' => str_repeat('a',64)]);
    check(InvoiceBeforePaymentHttpInputValidator::normalize($confirm)['context']['e_fact'] === $flag, "SIF confirm $flag");
}
foreach ([null, true, false, '1', '0', -1, 2, 1.0, [], ['value' => 1]] as $bad) {
    rejects(fn() => $builder->build($input + ['e_fact' => $bad]), 'builder invalid ' . json_encode($bad));
    rejects(fn() => SifUc004IssueRequestValidator::normalize($wire + ['e_fact' => $bad]), 'proxy invalid ' . json_encode($bad));
    rejects(fn() => InvoiceBeforePaymentHttpInputValidator::normalize($wire + ['contract_version' => 'UC004-V3', 'e_fact' => $bad]), 'SIF invalid ' . json_encode($bad));
}
rejects(fn() => InvoiceBeforePaymentHttpInputValidator::normalize($wire + ['contract_version' => 'UC004-V3']), 'V3 missing flag');
rejects(fn() => InvoiceBeforePaymentHttpInputValidator::normalize($wire + ['contract_version' => 'UC004-V2', 'e_fact' => 1]), 'V2 may not drop marker');
check(!isset(InvoiceBeforePaymentHttpInputValidator::normalize($wire + ['contract_version' => 'UC004-V2'])['context']['e_fact']), 'existing V2 remains ordinary');

final class EFactStatement extends PDOStatement {
    public array $params = [];
    public function __construct() {}
    public function execute(?array $params = null): bool {
        $this->params = $params ?? [];
        return true;
    }
}
final class EFactPdo extends PDO {
    public string $sql = '';
    public EFactStatement $statement;
    public function __construct() { $this->statement = new EFactStatement(); }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->sql = $query;
        return $this->statement;
    }
}
$reflection = new ReflectionClass(Prisma\Sif\Repository\InvoiceRepository::class);
$repo = $reflection->newInstanceWithoutConstructor();
$method = $reflection->getMethod('insertInvoice');
$invoiceFields = ['series'=>'A','type'=>'F1', 'billing'=>['name'=>'TEST','nif'=>'B12345674'],
    'totals'=>['import_base'=>'10.00','taxable_base'=>'10.00','iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','total'=>'10.00']];
$metadata = array_fill_keys(['issuer_nif','issuer_name','description','sif_code','sif_version','producer_nif','generated_timezone'],'TEST');
foreach ([$ordinary, $electronic, array_replace($electronic, ['uc004_invoice_before_payment'=>0,'emesa_abans_cobrament'=>0])] as $index => $candidate) {
    $db = new EFactPdo();
    $method->invoke($repo,$db,$candidate+$invoiceFields,'12345678-0000-4000-8000-000000000001',2026,1,'A2026/1',
        new DateTimeImmutable('2026-12-24T00:00:00+01:00'), ['invoice'=>['operation_date'=>null]],$metadata);
    check(substr_count($db->sql,'?') === count($db->statement->params), "SQL bind count $index");
    check($db->statement->params[10] === ($index === 2 ? 0 : 1), "SQL issued-before-payment flag $index");
    check($db->statement->params[11] === ($index === 1 ? 1 : 0), "SQL electronic marker $index");
    check($db->statement->params[12] === 'PENDING', "SQL no initial receipt $index");
}
