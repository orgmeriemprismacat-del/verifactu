<?php

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualFirstFractionFiscalRecordIntegrity;

function uc023HashFixture(): array
{
    $payload = [
        'uuid_factura' => '11111111-1111-4111-8111-111111111111',
        'num_visible' => 'A2026/000001',
        'fiscal_order' => 1,
        'type' => 'F1',
        'billing' => ['nif' => 'B12345678'],
        'totals' => ['total' => '40.00'],
        'lines' => [['concept' => 'Curs', 'total' => '40.00']],
    ];
    $invoice = [
        'UUID_FACTURA' => $payload['uuid_factura'],
        'NUM_VISIBLE' => $payload['num_visible'],
        'BILLING_NIF_CIF' => 'B12345678',
        'TOTAL' => '40.00',
    ];
    return [$invoice, uc023HashRecord($payload), $payload];
}
function uc023HashRecord(array $payload, ?string $previous = null): array
{
    return [
        'PAYLOAD_JSON' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR),
        'HASH_FACT' => (new HashCalculator())->calculate($payload, $previous),
        'HASH_FACT_ANT' => $previous,
        'FISCAL_ORDER' => (string) $payload['fiscal_order'],
    ];
}
function uc023Rehash(array &$invoice, array &$record, array &$payload): void
{
    $record = uc023HashRecord($payload, $record['HASH_FACT_ANT']);
}
$tests = [
    'valid new fiscal F1' => [true, static function (&$invoice,&$record,&$payload):void {}],
    'reordered JSON object keys keep the same canonical hash' => [true, static function (&$invoice,&$record,&$payload):void {
        $payload = array_reverse($payload, true);
        $record['PAYLOAD_JSON'] = json_encode($payload, JSON_THROW_ON_ERROR);
    }],
    'valid F1 after a prior fiscal ALTA' => [true, static function (&$invoice,&$record,&$payload):void {
        $payload['fiscal_order'] = 2;
        $record = uc023HashRecord($payload, str_repeat('a', 64));
    }],
    'incorrect fiscal hash' => [false, static function (&$invoice,&$record,&$payload):void {$record['HASH_FACT'] = str_repeat('b',64);}],
    'fiscal payload mutated after hashing' => [false, static function (&$invoice,&$record,&$payload):void {
        $payload['lines'][0]['total'] = '41.00';
        $record['PAYLOAD_JSON'] = json_encode($payload, JSON_THROW_ON_ERROR);
    }],
    'foreign fiscal invoice UUID despite valid hash' => [false, static function (&$invoice,&$record,&$payload):void {
        $payload['uuid_factura'] = '99999999-9999-4999-8999-999999999999';uc023Rehash($invoice,$record,$payload);
    }],
    'different fiscal visible invoice number' => [false, static function (&$invoice,&$record,&$payload):void {
        $payload['num_visible'] = 'A2026/000002';uc023Rehash($invoice,$record,$payload);
    }],
    'different frozen fiscal recipient' => [false, static function (&$invoice,&$record,&$payload):void {
        $payload['billing']['nif'] = 'B00000000';uc023Rehash($invoice,$record,$payload);
    }],
    'changed fiscal total despite valid hash' => [false, static function (&$invoice,&$record,&$payload):void {
        $payload['totals']['total'] = '40.01';uc023Rehash($invoice,$record,$payload);
    }],
    'wrong fiscal invoice type with a valid hash' => [false, static function (&$invoice,&$record,&$payload):void {
        $payload['type'] = 'F2';uc023Rehash($invoice,$record,$payload);
    }],
    'fiscal record order mismatch with F1 header' => [false, static function (&$invoice,&$record,&$payload):void {
        $record['FISCAL_ORDER'] = '2';
    }],
    'invalid fiscal registration JSON' => [false, static function (&$invoice,&$record,&$payload):void {$record['PAYLOAD_JSON'] = '{invalid';}],
    'missing fiscal hash' => [false, static function (&$invoice,&$record,&$payload):void {$record['HASH_FACT'] = ''; }],
    'invalid previous fiscal hash' => [false, static function (&$invoice,&$record,&$payload):void {$record['HASH_FACT_ANT'] = 'not-a-sha'; }],
    'missing fiscal billing snapshot' => [false, static function (&$invoice,&$record,&$payload):void {
        unset($payload['billing']);uc023Rehash($invoice,$record,$payload);
    }],
    'fiscal root is not a JSON object' => [false, static function (&$invoice,&$record,&$payload):void {
        $record['PAYLOAD_JSON'] = '[1,2,3]';
    }],
];
$passed = $failed = 0;
foreach ($tests as $name => [$accept, $change]) {
    [$invoice,$record,$payload] = uc023HashFixture();
    $change($invoice,$record,$payload);
    try {
        (new ManualFirstFractionFiscalRecordIntegrity())->assertMatches($record,$invoice);
        if (!$accept) throw new RuntimeException('Invalid fiscal registration accepted');
        echo "PASS $name\n"; ++$passed;
    } catch (SifException $e) {
        if ($accept || $e->getCode() !== 409) {
            echo "FAIL $name: {$e->getMessage()}\n"; ++$failed;
        } else {
            echo "PASS $name (rejected)\n"; ++$passed;
        }
    } catch (Throwable $e) {
        echo "FAIL $name: {$e->getMessage()}\n"; ++$failed;
    }
}
printf("UC023 canonical fiscal record hash: %d PASS / %d FAIL\n", $passed, $failed);
exit($passed === 16 && $failed === 0 ? 0 : 1);
