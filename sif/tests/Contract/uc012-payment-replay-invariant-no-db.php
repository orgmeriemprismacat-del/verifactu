<?php

declare(strict_types=1);

require __DIR__ . '/../../src/Exception/SifException.php';
require __DIR__ . '/../../src/Domain/DebtClaimPaymentReplayInvariant.php';

use Prisma\Sif\Domain\DebtClaimPaymentReplayInvariant as Invariant;
use Prisma\Sif\Exception\SifException;

$case = ['SOURCE_TYPE' => 'LEGACY_INSCRIPTION', 'SOURCE_ID' => '47'];
$event = [
    'UUID_CASE' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'EVENT_TYPE' => 'PAYMENT_LINK',
    'PAYLOAD_HASH' => hash('sha256', 'the-immutable-economic-payload'),
];
$pass = 0;
$failed = [];

function uc012InvariantTest(string $label, callable $action, ?int $errorCode = null): void
{
    global $pass, $failed;
    try {
        $action();
        if ($errorCode !== null) {
            $failed[] = "$label: expected HTTP $errorCode but accepted";
        } else {
            ++$pass;
        }
    } catch (Throwable $exception) {
        if ($exception instanceof SifException
            && $errorCode !== null
            && $exception->getCode() === $errorCode
        ) {
            ++$pass;
        } else {
            $failed[] = "$label: unexpected " . $exception->getMessage();
        }
    }
}

uc012InvariantTest('same claim source', static fn () => Invariant::assertCaseSource($case, '47'));
foreach ([
    'changed inscription' => [['SOURCE_ID' => '48'], '47'],
    'changed source type' => [['SOURCE_TYPE' => 'LEGACY_GROUP'], '47'],
    'missing source type' => [['SOURCE_TYPE' => null], '47'],
    'missing source id' => [['SOURCE_ID' => null], '47'],
    'numeric source id not silently coerced' => [['SOURCE_ID' => 47], '47'],
] as $label => [$changes, $sourceId]) {
    uc012InvariantTest($label, static fn () => Invariant::assertCaseSource(
        array_replace($case, $changes), $sourceId
    ), 409);
}

uc012InvariantTest('same event and canonical hash', static fn () =>
    Invariant::assertEventIdentity($event, $event['UUID_CASE'], $event['PAYLOAD_HASH'])
);
foreach ([
    'different case UUID' => [['UUID_CASE' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'], null],
    'different event type' => [['EVENT_TYPE' => 'NOTICE'], null],
    'different payload hash' => [['PAYLOAD_HASH' => hash('sha256', 'other')], null],
    'missing case UUID' => [['UUID_CASE' => null], null],
    'missing event type' => [['EVENT_TYPE' => null], null],
    'missing payload hash' => [['PAYLOAD_HASH' => null], null],
    'malformed stored hash type' => [['PAYLOAD_HASH' => []], null],
    'changed expected payload hash' => [[], hash('sha256', 'other')],
] as $label => [$changes, $overrideHash]) {
    uc012InvariantTest($label, static fn () => Invariant::assertEventIdentity(
        array_replace($event, $changes),
        $event['UUID_CASE'],
        $overrideHash ?? $event['PAYLOAD_HASH']
    ), 409);
}

foreach ($failed as $error) fwrite(STDERR, $error . PHP_EOL);
echo sprintf("UC-012 pure replay invariants: %d passed, %d failed\n", $pass, count($failed));
exit($failed === [] ? 0 : 1);
