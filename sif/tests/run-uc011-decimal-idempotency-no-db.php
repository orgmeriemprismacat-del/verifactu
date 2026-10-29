<?php

declare(strict_types=1);

// UC-011 real Builder/Repository decimal methods, no DB or external services.
// Full build() + MySQL import must also run in the integration suite (mbstring required).
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Service\HistoricalInvoiceDecimal;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

final class Uc011DecimalRejectSqlPdo extends PDO
{
    public int $queries = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries++;
        throw new RuntimeException('INVALID_DECIMAL_REACHED_DATABASE');
    }
}

$passed = 0;
$failed = 0;
$run = static function (string $label, callable $fn) use (&$passed, &$failed): void {
    try {
        $fn();
        $passed++;
        echo "[PASS] {$label}\n";
    } catch (Throwable $error) {
        $failed++;
        echo "[FAIL] {$label}: " . get_class($error) . "\n";
    }
};
$equal = static function (mixed $a, mixed $b): void {
    if ($a !== $b) throw new RuntimeException('Expected canonical equivalence');
};
$reject = static function (callable $fn): void {
    try {
        $fn();
    } catch (SifException $error) {
        if ($error->getCode() === 422) return;
        throw $error;
    }
    throw new RuntimeException('Expected decimal validation 422');
};
$builder = new HistoricalInvoicePayloadBuilder();
$repository = new HistoricalInvoiceMigrationRepository(new UuidGenerator());
$toCents = new ReflectionMethod($builder, 'toCents');
$assertNumeric = new ReflectionMethod($builder, 'assertNumeric');
$material = new ReflectionMethod($repository, 'idempotencyPayload');
$validator = new PayloadIdempotencyValidator();
$fixture = [
    'num_visible'=>'A2024/123', 'series'=>'A', 'year'=>2024, 'num_seq'=>123,
    'type'=>'F1', 'issue_date'=>'2024-03-15 00:00:00', 'idempotency_key'=>'HISTORIC|FACT:A2024/123',
    'payment_status'=>'UNKNOWN', 'invoice_status'=>'HISTORICAL',
    'aeat_status'=>'NO_VERIFACTU', 'source_channel'=>'MIGRACIO',
    'source_type'=>'HISTORIC_WEB_FACTURES',
    'billing'=>['name'=>'Synthetic recipient', 'nif'=>'TEST0001'],
    'totals'=>[
        'import_base'=>'10.00', 'taxable_base'=>'10.00', 'total'=>'10.00',
        'iva_pct'=>'0.00', 'iva_import'=>'0.00', 'discount'=>'0.00',
    ],
    'lines'=>[[
        'concept'=>'Synthetic historical service', 'quantity'=>'1.00', 'unit_price'=>'10.00',
        'import_base'=>'10.00', 'taxable_base'=>'10.00', 'total'=>'10.00',
        'iva_pct'=>'0.00', 'discount_amount'=>'0.00',
    ]],
    'relations'=>[['source_type'=>'HISTORIC_WEB_FACTURES',
        'source_id'=>9123, 'relation_type'=>'HISTORIC_LINK']],
];
foreach (['10', '10.0', '10.00', '00010.00', '+10.00', 10, 10.0] as $i => $valid) {
    $run('canonical-amount-' . $i, static fn () =>
        $equal('10.00', HistoricalInvoiceDecimal::canonical($valid)));
}
foreach (['-10.5', '-0.00', '.50', '10.'] as $i => $valid) {
    $run('compatibility-normalization-' . $i, static fn () =>
        $equal(number_format((float) $valid, 2, '.', ''),
            HistoricalInvoiceDecimal::canonical($valid)));
}
foreach (['10.001','10.004','10.000','10.999','1e1','0.0001','10000000000.00',
    '999999999999999999.00','invalid', '10,00', true, []] as $i => $invalid) {
    $run('reject-unrepresentable-decimal-' . $i, static fn () =>
        $reject(static fn () => HistoricalInvoiceDecimal::canonical($invalid)));
}
foreach (['10.001','10.004'] as $invalid) {
    $run('builder-rejects-line-cents-' . $invalid, static fn () =>
        $reject(static fn () => $toCents->invoke($builder, $invalid)));
    $run('builder-rejects-line-numeric-' . $invalid, static fn () =>
        $reject(static fn () => $assertNumeric->invoke($builder, $invalid, 'line total', 10)));
    foreach (['total','import_base','taxable_base','unit_price','quantity'] as $field) {
        $run('repository-rejects-line-'.$field.'-'.$invalid, static function () use (
            $fixture,$repository,$material,$reject,$field,$invalid
        ): void {
            $input = $fixture;
            $input['lines'][0][$field] = $invalid;
            $reject(static fn () => $material->invoke($repository, $input));
        });
    }
    $run('importer-rejects-before-first-SQL-'.$invalid, static function () use (
        $fixture, $repository, $reject, $invalid
    ): void {
        $bad = $fixture;
        $bad['lines'][0]['total'] = $invalid;
        $db = new Uc011DecimalRejectSqlPdo();
        try {
            $repository->importHistoricalInvoice($db, $bad);
            throw new RuntimeException('Overprecise amount was accepted');
        } catch (SifException $error) {
            if ($error->getCode() !== 422
                || !str_contains(strtolower($error->getMessage()), 'decimal')) {
                throw new RuntimeException('Expected decimal precision rejection, got unrelated validation');
            }
        }
        if ($db->queries !== 0) throw new RuntimeException('Importer queried before validation');
    });
}
foreach (['iva_pct','rec_equivalence_pct','discount_pct'] as $field) {
    $run('reject-5-2-overflow-'.$field, static function () use ($fixture,$repository,$material,$reject,$field): void {
        $input=$fixture;
        if ($field==='discount_pct') $input['lines'][0][$field]='1000.00';
        else $input['totals'][$field]='1000.00';
        $reject(static fn () => $material->invoke($repository,$input));
    });
    $run('reject-5-2-third-decimal-'.$field, static function () use ($fixture,$repository,$material,$reject,$field): void {
        $input=$fixture;
        if ($field==='discount_pct') $input['lines'][0][$field]='5.001';
        else $input['totals'][$field]='5.001';
        $reject(static fn () => $material->invoke($repository,$input));
    });
}
$run('maximum-money-decimal', static fn () =>
    $equal('9999999999.99', HistoricalInvoiceDecimal::canonical('9999999999.99')));
$run('maximum-percentage-decimal', static fn () =>
    $equal('999.99', HistoricalInvoiceDecimal::canonical('999.99',3)));
$run('reject-percentage-out-of-range', static fn () =>
    $reject(static fn () => HistoricalInvoiceDecimal::canonical('1000.00',3)));
$run('negative-cents-exact', static fn () =>
    $equal(-1001, HistoricalInvoiceDecimal::cents('-10.01')));
$run('idempotency-valid-aliases-stable', static function () use ($fixture,$repository,$material,$validator,$equal): void {
    $a=$fixture;
    $b=$fixture;
    $a['lines'][0]['total']='10.0';
    $b['lines'][0]['total']='10.00';
    $equal($validator->calculateHash($material->invoke($repository,$a)),
           $validator->calculateHash($material->invoke($repository,$b)));
});
echo json_encode([
    'suite'=>'uc011-exact-decimal-idempotency',
    'passed'=>$passed, 'failed'=>$failed, 'source'=>'REAL_BUILDER_AND_REPOSITORY',
    'mysql'=>'NOT_EXECUTED', 'full_build'=>'SEPARATE_MYSQL_SUITE',
], JSON_THROW_ON_ERROR), "\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
