<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Service\WebInvoiceRelationProjectionPlan;

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
}

function mustReject(callable $callback): void
{
    try {
        $callback();
    } catch (DomainException $exception) {
        return;
    }
    throw new RuntimeException('Expected fail-closed DomainException');
}

$policy = new WebInvoiceRelationProjectionPlan();
$uuid = 'aaaaaaaa-0000-4000-8000-000000000001';
$invoice = [
    'UUID_FACTURA' => $uuid,
    'TIPUS_FACTURA' => 'F1',
    'ESTAT_FACTURA' => 'ISSUED',
    'ESTAT_AEAT' => 'PENDING',
];
$rel1 = ['UUID_FACTURA' => $uuid, 'SOURCE_TYPE' => 'INSCRIPCIO',
         'SOURCE_ID' => 100, 'FACTURA_RELACIONADA' => 501];
$rel2 = ['UUID_FACTURA' => $uuid, 'SOURCE_TYPE' => 'INSCRIPCIO',
         'SOURCE_ID' => 101, 'FACTURA_RELACIONADA' => 501];

$plan = $policy->build($invoice, [$rel1, $rel2]);
expect(count($plan['bridges']) === 1, 'two inscriptions map to one group/document bridge');
expect($plan['bridges'][0]['FACTURA_RELACIONADA'] === 501, 'group retained');
expect($plan['bridges'][0]['SIF_UUID_FACTURA'] === $uuid, 'SIF identity retained');
expect($plan['bridges'][0]['INSCRIPCIONS_SIF'] === [100, 101], 'all origins retained');
expect($plan['ready_to_write'] === false, 'never write without WEB reconciliation');

$r = $invoice;
$r['TIPUS_FACTURA'] = 'R4';
$rect = $policy->build($r, [$rel1]);
expect($rect['bridges'][0]['TIPUS_DOCUMENT'] === 'RECTIFICATIVA',
       'R4 is a rectification, independent of cash refund');

$r['ESTAT_FACTURA'] = 'HISTORICAL';
$r['ESTAT_AEAT'] = 'NO_VERIFACTU';
$historical = $policy->build($r, [$rel1]);
expect($historical['requires_historical_approval'] === true,
       'historical invoice requires explicit approval');

$unmapped = $policy->build($invoice, [
    ['UUID_FACTURA' => $uuid, 'SOURCE_TYPE' => 'REGAL',
     'SOURCE_ID' => 9, 'FACTURA_RELACIONADA' => null],
]);
expect(count($unmapped['bridges']) === 0, 'no fabricated WEB group for REGAL');
expect(count($unmapped['unmapped_relations']) === 1, 'unmapped relation is visible');

$other = $rel1;
$other['UUID_FACTURA'] = 'bbbbbbbb-0000-4000-8000-000000000002';
mustReject(fn () => $policy->build($invoice, [$other]));

$conflict = $rel1;
$conflict['FACTURA_RELACIONADA'] = 999;
mustReject(fn () => $policy->build($invoice, [$rel1, $conflict]));

$draft = $invoice;
$draft['ESTAT_FACTURA'] = 'DRAFT';
mustReject(fn () => $policy->build($draft, [$rel1]));

foreach (['F3', 'R2', 'R5', 'F4', 'F5'] as $excluded) {
    $outsideScope = $invoice;
    $outsideScope['TIPUS_FACTURA'] = $excluded;
    mustReject(fn () => $policy->build($outsideScope, [$rel1]));
}

echo "PASS: grouped invoices, rectifications, historical gate, unrelated origins\n";
