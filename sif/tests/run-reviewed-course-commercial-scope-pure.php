<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseCommercialReceiptScope;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;

$passes = 0;
$eq = static function (mixed $expected, mixed $actual): void {
    if ($actual !== $expected) { throw new RuntimeException('Unexpected commercial receipt scope'); }
};
$check = static function (callable $fn) use (&$passes): void { $fn(); ++$passes; };
$reject = static function (callable $fn): void {
    try { $fn(); } catch (SifException) { return; }
    throw new RuntimeException('Invalid commercial receipt was accepted');
};
$scope = new CourseCommercialReceiptScope();
$event = static function (string $amount, string $before): array {
    return ['SOURCE_TYPE' => 'CURS_PAYMENT',
        'SOURCE_ID' => 'ID_INSC:410|IDPAG:700|PAID_BEFORE:' . $before,
        'NET_AMOUNT' => $amount, 'CURRENCY' => 'EUR',
        'PRICE_SNAPSHOT_JSON' => json_encode(['source' => 'legacy_pending_balance',
            'contract_total' => '90.00', 'paid_before' => $before === '0' ? '0.00' : '50.00',
            'requested_amount' => $amount], JSON_THROW_ON_ERROR)];
};
$check(static function () use ($scope, $event, $eq): void {
    $eq(['source_type' => 'CURS', 'source_id' => '410', 'contract_total' => '90.00'],
        $scope->resolve($event('50.00', '0'), 410, 700, '50.00'));
});
$check(static function () use ($scope, $event, $eq): void {
    $eq('90.00', $scope->resolve($event('40.00', '5000'), 410, 700, '40.00')['contract_total']);
});
$check(static function () use ($scope, $eq): void {
    $eq('90.00', $scope->resolve(['SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '410',
        'NET_AMOUNT' => '90.00', 'CURRENCY' => 'EUR'], 410, 700, '50.00')['contract_total']);
});
foreach ([[411,700,'50.00'], [410,701,'50.00'], [410,700,'49.00'], [410,700,'50.001']] as $input) {
    $check(static fn () => $reject(static fn () => $scope->resolve($event('50.00','0'), ...$input)));
}
$check(static function () use ($scope, $event, $reject): void {
    $bad = $event('40.00', '0');
    $bad['PRICE_SNAPSHOT_JSON'] = '{}';
    $reject(static fn () => $scope->resolve($bad, 410, 700, '40.00'));
});
$check(static function () use ($eq): void {
    $policy = new ConfirmedReceiptInvoiceRoutingPolicy();
    $first = '00000000-0000-4000-8000-000000000001';
    $plan = $policy->plan('90.00', '50.00', '40.00', [[
        'uuid_factura' => $first, 'issue_order' => 1,
        'covered_amount' => '50.00', 'allocated_before' => '50.00',
    ]], 700, '123400000002');
    $eq('40.00', $plan['new_invoice_amount']);
    $eq([], $plan['invoice_allocations']);
});
$check(static function () use ($eq): void {
    $policy = new ConfirmedReceiptInvoiceRoutingPolicy();
    $first = '00000000-0000-4000-8000-000000000001';
    $plan = $policy->plan('120.00','20.00','50.00', [[
        'uuid_factura' => $first, 'issue_order' => 1,
        'covered_amount' => '50.00','allocated_before' => '20.00',
    ]],700,'123400000003');
    $eq([['uuid_factura'=>$first,'amount'=>'30.00']],$plan['invoice_allocations']);
    $eq('20.00',$plan['new_invoice_amount']);
});
echo "Reviewed course receipt scope: $passes passed\n";
exit($passes === 10 ? 0 : 1);
