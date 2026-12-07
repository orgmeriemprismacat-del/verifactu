<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacyUsocPriceSnapshotResolver;
use Prisma\Sif\Service\UsocCheckoutModelPolicy;

final class Uc019ContractFakePdo extends PDO
{
    public array $prepared = [];
    public function __construct(public array $rows) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->prepared[] = $query;
        return new Uc019ContractFakeStmt($this);
    }
}
final class Uc019ContractFakeStmt extends PDOStatement
{
    public function __construct(private Uc019ContractFakePdo $db) {}
    public function execute(?array $params = null): bool
    {
        if ($params !== [10]) {
            throw new RuntimeException('Unexpected price lookup');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->rows;
    }
}

$pass = 0;
$eq = static function (mixed $expected, mixed $actual, string $label) use (&$pass): void {
    if ($expected !== $actual) {
        throw new RuntimeException($label . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
    ++$pass;
};
$reject409 = static function (callable $action, string $label) use (&$pass): void {
    try {
        $action();
    } catch (SifException $exception) {
        if ($exception->getCode() !== 409) {
            throw new RuntimeException($label . ': incorrect code ' . $exception->getCode());
        }
        ++$pass;
        return;
    }
    throw new RuntimeException($label . ': expected fail-closed 409');
};

$context = [
    'inscription' => [
        'ID' => 101, 'IDPAG' => 201, 'TIPUS_DESC' => 4, 'VALID_DESC' => 1,
        'USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING', 'A_PAGAR' => '10.00',
        'ANY' => 2026, 'MES' => '10', 'CURS' => 'EX',
        'NOM' => 'Persona', 'COGNOMS' => 'Exemple', 'DNI' => '12345678Z',
    ],
    'course' => ['ID_PREU' => 10, 'NOM_CURS' => 'Curs USOC'],
    'usoc_checkout_model' => 'ENTITY_FINANCING',
    'usoc_approved_terms' => [
        'source' => 'WEB_USOC_CONTRACT', 'contract_ref' => 'TEST-2026',
        'approval_ref' => 'APPROVAL-TEST-2026', 'base_amount' => '100.00',
        'entity_amount' => '70.00', 'price_id' => 10, 'discount_amount' => '20.00',
        'contract_amount' => '80.00', 'student_amount' => '10.00',
    ],
];
$resolver = new LegacyUsocPriceSnapshotResolver();
$db = new Uc019ContractFakePdo([['BASE_AMOUNT' => '100.00']]);
$amounts = $resolver->resolve($db, $context);
foreach ([
    'base_amount' => '100.00', 'discount_amount' => '20.00',
    'contract_amount' => '80.00', 'student_amount' => '10.00',
    'entity_amount' => '70.00', 'contract_ref' => 'TEST-2026',
] as $field => $expected) {
    $eq($expected, $amounts[$field], $field);
}
$eq(1, count($db->prepared), 'one select');
$eq(false, str_contains($db->prepared[0], 'descomptes'), 'no affiliate tariff lookup');

$invoiceContext = $context;
$invoiceContext['payment'] = ['idpag' => 201, 'amount' => '10.00'];
$invoiceContext['usoc'] = $amounts;
$builder = new LegacyUsocInvoicePayloadBuilder();
$student = $builder->buildStudentPayload($invoiceContext);
$entity = $builder->buildEntityPayload($invoiceContext, [
    'idpag' => 201, 'id_insc' => 101, 'amount' => '70.00',
    'student_invoice_uuid' => '11111111-2222-4333-8444-555555555555',
    'billing' => ['name' => 'USOC', 'nif' => 'G00000000'],
]);
$eq('10.00', $student['totals']['total'], 'student invoice');
$eq('70.00', $entity['totals']['total'], 'entity invoice');
$eq('0.00', $student['totals']['discount'], 'no repeated contract discount on student leg');
$eq('0.00', $entity['totals']['discount'], 'no repeated contract discount on entity leg');

$without = $context;
unset($without['usoc_approved_terms']);
$db = new Uc019ContractFakePdo([['BASE_AMOUNT' => '100.00']]);
$reject409(static fn () => $resolver->resolve($db, $without), 'missing approved terms');
$eq([], $db->prepared, 'no query before approved terms');
foreach ([
    ['source' => 'BROWSER'],
    ['contract_amount' => '90.00'],
    ['discount_amount' => '0.00'],
    ['discount_amount' => '19.00'],
    ['price_id' => 11],
    ['student_amount' => '11.00'],
] as $change) {
    $tampered = $context;
    $tampered['usoc_approved_terms'] = array_replace($context['usoc_approved_terms'], $change);
    $reject409(static fn () => $resolver->resolve(
        new Uc019ContractFakePdo([['BASE_AMOUNT' => '100.00']]), $tampered
    ), 'invalid contract terms');
}
$bad = $invoiceContext;
$bad['usoc']['entity_amount'] = '90.00';
$reject409(static fn () => $builder->buildStudentPayload($bad), 'overbill entity');

$affiliate = $context;
$affiliate['inscription']['USOC_PAYMENT_MODEL'] = 'AFFILIATE_DISCOUNT';
$affiliate['usoc_checkout_model'] = 'AFFILIATE_DISCOUNT';
$eq(UsocCheckoutModelPolicy::AFFILIATE_DISCOUNT,
    (new UsocCheckoutModelPolicy())->resolve($affiliate), 'affiliate classification');
$reject409(static fn () => $resolver->resolve(
    new Uc019ContractFakePdo([['BASE_AMOUNT' => '100.00']]), $affiliate
), 'affiliate must not create financed debt');

echo "UC019 discounted financing pure: {$pass} PASS / 0 FAIL\n";
