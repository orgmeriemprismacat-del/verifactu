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
    'RESULT' => 'APPLIED',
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
    'unapplied payment event' => [['RESULT' => 'REQUESTED'], null],
    'failed payment event' => [['RESULT' => 'FAILED'], null],
    'missing payment result' => [['RESULT' => null], null],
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


// Historical receipt: identity/hash must match the ORIGINAL committed
// PAYMENT_LINK, not the current balance after later economic movements.
$historicPaymentUuid = '33333333-3333-4333-8333-333333333333';
$historicInvoiceUuid = '44444444-4444-4444-8444-444444444444';
$historicPayload = [
    'outstanding_after' => '25.50',
    'uuid_factura' => $historicInvoiceUuid,
    'uuid_payment' => $historicPaymentUuid,
];
$historicJson = json_encode(
    $historicPayload,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
);
$historicHash = hash('sha256', $historicJson);
$historicEvent = [
    'UUID_CASE' => $event['UUID_CASE'],
    'EVENT_TYPE' => 'PAYMENT_LINK',
    'RESULT' => 'APPLIED',
    'PAYLOAD_JSON' => $historicJson,
    'PAYLOAD_HASH' => $historicHash,
];

uc012InvariantTest('verified historical receipt retains original balance', static fn () =>
    Invariant::assertRecordedPaymentFact(
        $historicEvent,
        $event['UUID_CASE'],
        $historicPaymentUuid,
        $historicInvoiceUuid,
        $historicHash
    )
);
foreach ([
    'different historic invoice' => [['uuid_factura' => '99999999-9999-4999-8999-999999999999'], [], null, null, null],
    'different historic payment' => [['uuid_payment' => '99999999-9999-4999-8999-999999999999'], [], null, null, null],
    'missing historic balance' => [['outstanding_after' => null], [], null, null, null],
    'bad historic balance format' => [['outstanding_after' => '25.500'], [], null, null, null],
    'historic invoice missing' => [['uuid_factura' => null], [], null, null, null],
    'historic extra field' => [['trace' => 'client'], [], null, null, null],
    'historic event wrong case' => [[], ['UUID_CASE' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'], null, null, null],
    'historic event wrong type' => [[], ['EVENT_TYPE' => 'NOTICE'], null, null, null],
    'historic event result not applied' => [[], ['RESULT' => 'REQUESTED'], null, null, null],
    'historic event wrong stored hash' => [[], ['PAYLOAD_HASH' => str_repeat('0', 64)], null, null, null],
    'historic event wrong calculated hash' => [[], [], null, null, str_repeat('1', 64)],
    'historic event malformed JSON' => [[], ['PAYLOAD_JSON' => '[broken'], null, null, null],
    'historic event missing JSON' => [[], ['PAYLOAD_JSON' => null], null, null, null],
    'historic event expected invoice differs' => [[], [], null, '55555555-5555-4555-8555-555555555555', null],
    'historic event expected payment differs' => [[], [], '66666666-6666-4666-8666-666666666666', null, null],
] as $label => [$payloadDelta, $eventDelta, $expectedPayment, $expectedInvoice, $hashOverride]) {
    uc012InvariantTest($label, static function () use (
        $historicEvent,
        $historicPayload,
        $payloadDelta,
        $eventDelta,
        $expectedPayment,
        $expectedInvoice,
        $hashOverride,
        $historicPaymentUuid,
        $historicInvoiceUuid,
        $historicHash
    ): void {
        $candidateEvent = array_replace($historicEvent, $eventDelta);
        if ($payloadDelta !== []) {
            $candidateEvent['PAYLOAD_JSON'] = json_encode(
                array_replace($historicPayload, $payloadDelta),
                JSON_THROW_ON_ERROR
            );
        }
        Invariant::assertRecordedPaymentFact(
            $candidateEvent,
            $historicEvent['UUID_CASE'],
            $expectedPayment ?? $historicPaymentUuid,
            $expectedInvoice ?? $historicInvoiceUuid,
            $hashOverride ?? $historicHash
        );
    }, 409);
}

foreach ($failed as $error) fwrite(STDERR, $error . PHP_EOL);
echo sprintf("UC-012 pure replay invariants + historic receipts: %d passed, %d failed\n", $pass, count($failed));
exit($failed === [] ? 0 : 1);
