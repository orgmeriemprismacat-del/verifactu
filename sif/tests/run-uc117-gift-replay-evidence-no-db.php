<?php

declare(strict_types=1);
/** UC-117 real pure helper; no database, financial writes or browser. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\CommercialEntitlementReplayEvidence as Evidence;
use Prisma\Sif\Exception\SifException;

$entitlement = [
    'UUID_ENTITLEMENT' => '00000000-0000-4000-8000-000000000001',
    'ENTITLEMENT_TYPE' => 'GIFT',
    'STATUS' => 'RESERVED',
    'RESERVED_AT' => '2026-10-17 11:59:59',
    'CONSUMED_AT' => null,
    'CONSUMED_UUID_OPERATION' => null,
];
$reservation = [
    'UUID_ENTITLEMENT' => $entitlement['UUID_ENTITLEMENT'],
    'ACTION' => 'RESERVE', 'RESULT' => 'SUCCESS',
    'FROM_STATUS' => 'ACTIVE', 'TO_STATUS' => 'RESERVED',
    'UUID_OPERATION' => null, 'CAUSATION_ID' => 'synthetic-idempotency',
];
$consumed = array_replace($entitlement, [
    'STATUS' => 'CONSUMED',
    'CONSUMED_AT' => '2026-10-17 12:00:00',
    'CONSUMED_UUID_OPERATION' => '00000000-0000-4000-8000-000000000002',
]);
$consume = array_replace($reservation, [
    'ACTION' => 'CONSUME', 'FROM_STATUS' => 'RESERVED',
    'TO_STATUS' => 'CONSUMED', 'UUID_OPERATION' => $consumed['CONSUMED_UUID_OPERATION'],
]);
$cases = [
    ['valid reservation', static fn() => Evidence::assertReserved($entitlement, $reservation, 'synthetic-idempotency'), true],
    ['reservation missing timestamp', static fn() => Evidence::assertReserved(array_replace($entitlement, ['RESERVED_AT'=>null]), $reservation, 'synthetic-idempotency'), false],
    ['reservation missing event', static fn() => Evidence::assertReserved($entitlement, null, 'synthetic-idempotency'), false],
    ['reservation wrong causation', static fn() => Evidence::assertReserved($entitlement, $reservation, 'another-intent'), false],
    ['reservation failed event', static fn() => Evidence::assertReserved($entitlement, array_replace($reservation, ['RESULT'=>'FAILED']), 'synthetic-idempotency'), false],
    ['reservation wrong from state', static fn() => Evidence::assertReserved($entitlement, array_replace($reservation, ['FROM_STATUS'=>'CONSUMED']), 'synthetic-idempotency'), false],
    ['reservation cannot have operation', static fn() => Evidence::assertReserved($entitlement, array_replace($reservation, ['UUID_OPERATION'=>'other']), 'synthetic-idempotency'), false],
    ['valid consumed', static fn() => Evidence::assertConsumed($consumed, $consume, $consumed['CONSUMED_UUID_OPERATION'], 'synthetic-idempotency'), true],
    ['consume missing event', static fn() => Evidence::assertConsumed($consumed, null, $consumed['CONSUMED_UUID_OPERATION'], 'synthetic-idempotency'), false],
    ['consume wrong operation event', static fn() => Evidence::assertConsumed($consumed, array_replace($consume,['UUID_OPERATION'=>'different']), $consumed['CONSUMED_UUID_OPERATION'], 'synthetic-idempotency'), false],
    ['consume wrong destination', static fn() => Evidence::assertConsumed($consumed, $consume, 'different', 'synthetic-idempotency'), false],
    ['consume missing timestamp', static fn() => Evidence::assertConsumed(array_replace($consumed,['CONSUMED_AT'=>null]), $consume, $consumed['CONSUMED_UUID_OPERATION'], 'synthetic-idempotency'), false],
    ['consume failed event', static fn() => Evidence::assertConsumed($consumed, array_replace($consume,['RESULT'=>'FAILED']), $consumed['CONSUMED_UUID_OPERATION'], 'synthetic-idempotency'), false],
    ['consume wrong from state', static fn() => Evidence::assertConsumed($consumed, array_replace($consume,['FROM_STATUS'=>'ACTIVE']), $consumed['CONSUMED_UUID_OPERATION'], 'synthetic-idempotency'), false],
    ['consume duplicate idempotency changed', static fn() => Evidence::assertConsumed($consumed, $consume, $consumed['CONSUMED_UUID_OPERATION'], 'another-idempotency'), false],
    ['consume wrong entitlement', static fn() => Evidence::assertConsumed(array_replace($consumed,['UUID_ENTITLEMENT'=>'other']), $consume, $consumed['CONSUMED_UUID_OPERATION'], 'synthetic-idempotency'), false],
    ['consume non gift refused', static fn() => Evidence::assertConsumed(array_replace($consumed,['ENTITLEMENT_TYPE'=>'PROMO']), $consume, $consumed['CONSUMED_UUID_OPERATION'], 'synthetic-idempotency'), false],
    ['consume wrong target status', static fn() => Evidence::assertConsumed(array_replace($consumed,['STATUS'=>'RESERVED']), $consume, $consumed['CONSUMED_UUID_OPERATION'], 'synthetic-idempotency'), false],
    ['consume missing causation', static fn() => Evidence::assertConsumed($consumed, $consume, $consumed['CONSUMED_UUID_OPERATION'], ''), false],
];
$pass = 0;
foreach ($cases as [$name,$run,$accept]) {
    try {
        $run();
        if (!$accept) throw new LogicException('Forbidden replay accepted: '.$name);
    } catch (SifException $e) {
        if ($accept || $e->getCode() !== 409) throw $e;
    }
    ++$pass;
    echo "PASS $name\n";
}
echo "UC117 GIFT replay proof: $pass/".count($cases)." PASS (no DB)\n";
