<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Service\InvoiceOperationDate;

final class OperationDateSpyPDO extends PDO
{
    public string $sql = '';
    public array $params = [];

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql = $query;
        return new OperationDateSpyStatement($this);
    }
}

final class OperationDateSpyStatement extends PDOStatement
{
    public function __construct(private OperationDateSpyPDO $spy) {}

    public function execute(?array $params = null): bool
    {
        $this->spy->params = $params ?? [];
        return true;
    }
}

$checks = 0;
$test = static function (string $name, bool $condition) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $name);
    }
    ++$checks;
    echo 'PASS: ', $name, PHP_EOL;
};
$reject = static function (string $name, callable $fn) use ($test): void {
    try {
        $fn();
    } catch (SifException $error) {
        $test($name, $error->getCode() === 422);
        return;
    }
    throw new RuntimeException('Expected a fiscal validation error: ' . $name);
};

$issue = new DateTimeImmutable('2026-11-13 10:00:00', new DateTimeZone('Europe/Madrid'));
$test('null remains null; never invent operation date', InvoiceOperationDate::normalize(null, $issue) === null);
$test('date of same-day advance is preserved internally', InvoiceOperationDate::normalize('2026-11-13', $issue) === '2026-11-13');
$test('verified payment date before invoice is preserved', InvoiceOperationDate::normalize('2026-11-12', $issue) === '2026-11-12');
$test('signed advance movement preserves provider day', InvoiceOperationDate::fromConfirmedAdvance('2026-11-12 23:59:00') === '2026-11-12');
$test('verified manual advance keeps bank calendar day', InvoiceOperationDate::fromVerifiedManualAdvance('2026-11-12') === '2026-11-12');
$test('verified manual advance accepts attested timestamp', InvoiceOperationDate::fromVerifiedManualAdvance('2026-11-12 23:59:00') === '2026-11-12');
$reject('impossible attested bank calendar day is rejected', static fn () => InvoiceOperationDate::fromVerifiedManualAdvance('2026-02-30'));
$reject('invalid attested bank timestamp is rejected', static fn () => InvoiceOperationDate::fromVerifiedManualAdvance('2026-11-12 29:00:00'));
$reject('future operation date is rejected', static fn () => InvoiceOperationDate::normalize('2026-11-14', $issue));
$reject('impossible calendar day is rejected', static fn () => InvoiceOperationDate::normalize('2026-02-30', $issue));
$reject('timestamp is not silently used instead of date', static fn () => InvoiceOperationDate::normalize('2026-11-12 15:00:00', $issue));
$reject('invalid provider timestamp is rejected', static fn () => InvoiceOperationDate::fromConfirmedAdvance('2026-02-30 10:00:00'));
$reject('callback arrival without signed provider time is not sufficient', static fn () => InvoiceOperationDate::fromConfirmedAdvance(null));

$payload = [
    'idempotency_key' => 'TEST|ADVANCE|1', 'series' => 'A', 'type' => 'F1',
    'source_channel' => 'REDSYS', 'operation_date' => '2026-11-13',
    'billing' => ['name' => 'Persona de prova', 'nif' => '12345678Z', 'country' => 'ES'],
    'totals' => [
        'import_base' => '60.00', 'discount' => '0.00', 'taxable_base' => '60.00',
        'iva_regim' => 'EXEMPT', 'iva_pct' => '0.00', 'iva_import' => '0.00',
        'exemption_reason' => 'E1', 'total' => '60.00',
    ],
];
$invoice = (new ReflectionClass(InvoiceRepository::class))->newInstanceWithoutConstructor();
$writer = new ReflectionMethod(InvoiceRepository::class, 'insertInvoice');
$spy = new OperationDateSpyPDO();
$uuid = '11111111-1111-4111-8111-111111111111';
$writer->invoke(
    $invoice, $spy, $payload, $uuid, 2026, 123, 'A2026/000123', $issue,
    ['invoice' => ['operation_date' => '2026-11-12']],
    [
        'issuer_nif' => 'G00000000',
        'issuer_name' => 'Associacio Exemple',
        'description' => 'Bestreta curs',
        'sif_code' => 'PM',
        'sif_version' => 'test',
        'producer_nif' => 'G00000000',
        'generated_timezone' => 'Europe/Madrid (+01:00)',
    ]
);

if (preg_match('/INSERT INTO factura\s*\((.*?)\)\s*VALUES\s*\((.*?)\)/s', $spy->sql, $parts) !== 1) {
    throw new RuntimeException('No canonical INSERT INTO factura found');
}
$columns = array_map('trim', explode(',', $parts[1]));
$values = array_map('trim', explode(',', $parts[2]));
$test('SQL columns match SQL values (no shifted invoices)', count($columns) === count($values));
$test('SQL placeholders match exact execute arguments', substr_count($parts[2], '?') === count($spy->params));

$index = array_search('DATA_OPERACIO', $columns, true);
if ($index === false) {
    throw new RuntimeException('DATA_OPERACIO not written to factura');
}
$bindBefore = substr_count(implode(',', array_slice($values, 0, $index)), '?');
$test('persisted date uses frozen fiscal snapshot, not mutable request', $values[$index] === '?'
    && ($spy->params[$bindBefore] ?? null) === '2026-11-12 00:00:00');

$fiscal = [
    'version' => 1,
    'invoice' => [
        'number' => 'A2026/000123', 'type' => 'F1',
        'issued_at' => '2026-11-13T10:00:00+01:00',
        'operation_date' => substr($spy->params[$bindBefore], 0, 10),
        'description' => 'Bestreta curs',
        'billing' => ['name' => 'Persona de prova', 'nif' => '12345678Z', 'country' => 'ES'],
        'totals' => $payload['totals'],
        'lines' => [[
            'concept' => 'Curs', 'base' => '60.00', 'taxable_base' => '60.00',
            'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1',
            'iva_pct' => '0.00', 'iva_import' => '0.00', 'total' => '60.00',
        ]],
        'rectification' => null, 'source_channel' => 'REDSYS', 'source_type' => 'CURS',
    ],
    'issuer' => ['name' => 'Associacio Exemple', 'nif' => 'G00000000'],
    'system' => [
        'producer_name' => 'Associacio Exemple', 'producer_nif' => 'G00000000',
        'name' => 'SIF test', 'id' => 'PM', 'version' => 'test', 'installation_id' => 'TEST',
    ],
];
$record = (new FiscalMapper())->map($fiscal);
$test('AEAT carries same frozen date as persisted factura',
    ($record['aeat_fields']['FechaOperacion'] ?? null) === '12-11-2026');
unset($fiscal['invoice']['operation_date']);
$withoutDate = (new FiscalMapper())->map($fiscal);
$test('unproven later-service date is not fabricated for AEAT',
    !array_key_exists('FechaOperacion', $withoutDate['aeat_fields']));

// Existing UC023 invoice-family architecture: common enrollment/source, not
// FacturasRectificadas or an overwrite of the first linked invoice.
$repoCode = file_get_contents(dirname(__DIR__) . '/src/Repository/InvoiceRepository.php');
$coverageCode = file_get_contents(dirname(__DIR__) . '/src/Repository/CommercialCourseInvoiceCoverageRepository.php');
$test('each installment keeps original IDPAG/source relation', is_string($repoCode)
    && str_contains($repoCode, 'INSERT INTO fact_rels')
    && str_contains($repoCode, 'IDPAG, DS_ORDER, VISIBLE_ALUMNE'));
$test('each installment keeps its own immutable coverage UUID', is_string($coverageCode)
    && str_contains($coverageCode, 'INSERT INTO commercial_course_invoice_coverage')
    && str_contains($coverageCode, 'UUID_FACTURA, UUID_OPERATION, SOURCE_TYPE, SOURCE_ID,'));
echo $checks, ' UC023 operation-date / invoice-family no-DB checks passed', PHP_EOL;
