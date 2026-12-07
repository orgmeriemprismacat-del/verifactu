<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\FiscalInvoiceMetadata;
use Prisma\Sif\Repository\InvoiceRepository;

final class FiscalMetadataSpyPdo extends PDO
{
    public string $sql = '';
    public array $params = [];

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql = $query;
        return new FiscalMetadataSpyStatement($this);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return '77';
    }
}

final class FiscalMetadataSpyStatement extends PDOStatement
{
    public function __construct(private FiscalMetadataSpyPdo $spy) {}

    public function execute(?array $params = null): bool
    {
        $this->spy->params = $params ?? [];
        return true;
    }
}

$checks = 0;
$assert = static function (string $name, bool $ok) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $name);
    }
    ++$checks;
    echo "PASS: {$name}\n";
};
$mustReject = static function (string $name, callable $fn) use ($assert): void {
    try {
        $fn();
    } catch (RuntimeException) {
        $assert($name, true);
        return;
    }
    throw new RuntimeException('FAIL: expected rejection for ' . $name);
};

$frozen = [
    'fiscal_snapshot' => [
        'issuer' => ['nif' => 'G00000000', 'name' => 'Associacio Exemple'],
        'system' => ['producer_nif' => 'G00000000', 'id' => 'PM', 'version' => '1.0'],
    ],
    'aeat' => ['record' => [
        'IDFactura' => ['IDEmisorFactura' => 'G00000000'],
        'NombreRazonEmisor' => 'Associacio Exemple',
        'DescripcionOperacion' => 'Curs La Neuroeducacio',
        'SistemaInformatico' => [
            'NIF' => 'G00000000', 'IdSistemaInformatico' => 'PM', 'Version' => '1.0',
        ],
        'FechaHoraHusoGenRegistro' => '2026-11-13T23:20:01+01:00',
    ]],
];
$expected = [
    'issuer_nif' => 'G00000000',
    'issuer_name' => 'Associacio Exemple',
    'description' => 'Curs La Neuroeducacio',
    'sif_code' => 'PM',
    'sif_version' => '1.0',
    'producer_nif' => 'G00000000',
    'generated_timezone' => 'Europe/Madrid (+01:00)',
];
$metadata = FiscalInvoiceMetadata::fromFrozenRecord($frozen);
$assert('sealed invoice metadata extracted verbatim', $metadata === $expected);

$summer = $frozen;
$summer['aeat']['record']['FechaHoraHusoGenRegistro'] = '2026-07-13T23:20:01+02:00';
$assert('summer offset is retained', FiscalInvoiceMetadata::fromFrozenRecord($summer)['generated_timezone']
    === 'Europe/Madrid (+02:00)');
$badZone = $summer;
$badZone['aeat']['record']['FechaHoraHusoGenRegistro'] = '2026-07-13T23:20:01+01:00';
$mustReject('invalid summer offset cannot masquerade as Madrid time',
    static fn () => FiscalInvoiceMetadata::fromFrozenRecord($badZone));
$badIssuer = $frozen;
$badIssuer['aeat']['record']['IDFactura']['IDEmisorFactura'] = 'G99999999';
$mustReject('ALTA issuer identity mismatch blocks persistence',
    static fn () => FiscalInvoiceMetadata::fromFrozenRecord($badIssuer));
$badVersion = $frozen;
$badVersion['aeat']['record']['SistemaInformatico']['Version'] = '2.0';
$mustReject('ALTA system version mismatch blocks persistence',
    static fn () => FiscalInvoiceMetadata::fromFrozenRecord($badVersion));
$missing = $frozen;
unset($missing['aeat']['record']['DescripcionOperacion']);
$mustReject('empty official operation description blocks persistence',
    static fn () => FiscalInvoiceMetadata::fromFrozenRecord($missing));

$repo = (new ReflectionClass(InvoiceRepository::class))->newInstanceWithoutConstructor();
$payload = [
    'idempotency_key' => 'METADATA|TEST|1', 'series' => 'A', 'type' => 'F1',
    'source_channel' => 'REDSYS',
    'billing' => ['name' => 'Persona prova', 'nif' => '12345678Z', 'country' => 'ES'],
    'totals' => [
        'import_base' => '20.00', 'discount' => '0.00',
        'taxable_base' => '20.00', 'iva_regim' => 'EXEMPT',
        'iva_pct' => '0.00', 'iva_import' => '0.00',
        'exemption_reason' => 'E1', 'total' => '20.00',
    ],
];
$spy = new FiscalMetadataSpyPdo();
$issue = new DateTimeImmutable('2026-11-13 23:20:01', new DateTimeZone('Europe/Madrid'));
(new ReflectionMethod(InvoiceRepository::class, 'insertInvoice'))->invoke(
    $repo, $spy, $payload, '11111111-1111-4111-8111-111111111111',
    2026, 2933, 'A2026/002933', $issue,
    ['invoice' => ['operation_date' => null]], $metadata
);
$verifyInsert = static function (string $table, FiscalMetadataSpyPdo $spy, array $wanted) use ($assert): void {
    if (preg_match('/INSERT INTO ' . preg_quote($table, '/') . '\\s*\\((.*?)\\)\\s*VALUES\\s*\\((.*?)\\)/s', $spy->sql, $parts) !== 1) {
        throw new RuntimeException('FAIL: missing INSERT into ' . $table);
    }
    $columns = array_map('trim', explode(',', $parts[1]));
    $values = array_map('trim', explode(',', $parts[2]));
    $assert($table . ' SQL columns/values align', count($columns) === count($values));
    $assert($table . ' bind arguments align', substr_count($parts[2], '?') === count($spy->params));
    $actual = [];
    $bind = 0;
    foreach ($columns as $index => $column) {
        if ($values[$index] === '?') {
            $actual[$column] = $spy->params[$bind++];
        }
    }
    foreach ($wanted as $name => $value) {
        $assert($table . ' persists frozen ' . $name,
            array_key_exists($name, $actual) && $actual[$name] === $value);
    }
};
$verifyInsert('factura', $spy, [
    'EMISSOR_NIF' => $metadata['issuer_nif'],
    'EMISSOR_NOM' => $metadata['issuer_name'],
    'DESCRIPCIO_OPERACIO' => $metadata['description'],
    'SIF_CODE' => $metadata['sif_code'],
    'SIF_VERSION' => $metadata['sif_version'],
    'PRODUCTOR_NIF' => $metadata['producer_nif'],
    'GENERATED_TIMEZONE' => $metadata['generated_timezone'],
]);

$spy = new FiscalMetadataSpyPdo();
(new ReflectionMethod(InvoiceRepository::class, 'insertFiscalRecord'))->invoke(
    $repo, $spy, '11111111-1111-4111-8111-111111111111', 77,
    str_repeat('a', 64), null, '{"frozen":"unchanged"}', $metadata
);
$verifyInsert('factura_registres', $spy, [
    'SIF_CODE' => $metadata['sif_code'],
    'SIF_VERSION' => $metadata['sif_version'],
    'PRODUCTOR_NIF' => $metadata['producer_nif'],
    'GENERATED_TIMEZONE' => $metadata['generated_timezone'],
]);
$assert('ALTA hash and PAYLOAD_JSON passed without change',
    $spy->params[3] === str_repeat('a', 64)
    && $spy->params[5] === '{"frozen":"unchanged"}');

$paymentWriter = file_get_contents(dirname(__DIR__) . '/src/Repository/PaymentRepository.php');
$assert('cash date only after PAID/OVERPAID state', is_string($paymentWriter)
    && str_contains($paymentWriter, "in_array(\$status, ['PAID', 'OVERPAID'], true)"));
$assert('refunds and compensation are not inferred as cash receipt', is_string($paymentWriter)
    && str_contains($paymentWriter, "WHEN pt.TIPUS_MOVIMENT = 'REFUND' THEN -pa.IMPORT_ASSIGNAT")
    && str_contains($paymentWriter, 'cash.NET_CASH >= f.TOTAL')
    && str_contains($paymentWriter, 'f.DATA_PAGAMENT IS NULL'));

$repairScript = file_get_contents(dirname(__DIR__) . '/scripts/reconcile-invoice-projections.php');
$assert('repair cannot write outside physical sif_dev', is_string($repairScript)
    && str_contains($repairScript, "SELECT DATABASE()")
    && str_contains($repairScript, "\$physicalDatabase !== 'sif_dev'")
    && str_contains($repairScript, 'SIF_PROJECTION_REPAIR_DEV_APPROVED'));
$assert('repair verifies hash and does not rewrite fiscal payload', is_string($repairScript)
    && str_contains($repairScript, "new HashCalculator()")
    && str_contains($repairScript, 'HASH_FACT_ANT')
    && str_contains($repairScript, 'PAYLOAD_JSON')
    && !str_contains($repairScript, 'SET HASH_FACT =')
    && !str_contains($repairScript, 'SET PAYLOAD_JSON ='));

echo "{$checks} SIF fiscal projection no-DB checks passed\n";
