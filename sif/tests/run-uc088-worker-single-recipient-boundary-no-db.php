<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedSingleRecipientWorkerBoundary;

$passed = 0;
$ok = static function (string $name, callable $fn) use (&$passed): void {
    $fn();
    ++$passed;
    echo "PASS {$name}\n";
};
$reject = static function (string $name, int $expectedCode, array $snapshot, string $sourceType = 'PACK') use ($ok): void {
    $ok($name, static function () use ($name, $expectedCode, $snapshot, $sourceType): void {
        try {
            SharedSingleRecipientWorkerBoundary::assertSupported($snapshot, $sourceType);
        } catch (SifException $error) {
            if ($error->getCode() !== $expectedCode) {
                throw new RuntimeException("{$name}: wrong code " . $error->getCode());
            }
            return;
        }
        throw new RuntimeException("{$name}: invalid scope accepted");
    });
};

$normal = [
    'confirmed_billing' => ['nif' => 'A11111111', 'name' => 'Entitat'],
    'confirmed_pack_scope' => ['idpag' => 42, 'amount' => '200.00', 'inscription_ids' => [11, 12]],
    'items' => [['inscription' => ['ID' => 11]], ['inscription' => ['ID' => 12]]],
];
$ok('existing single-receiver PACK unchanged', static function () use ($normal): void {
    SharedSingleRecipientWorkerBoundary::assertSupported($normal, 'PACK');
});
$group = $normal;
$group['confirmed_group_scope'] = $group['confirmed_pack_scope'];
unset($group['confirmed_pack_scope']);
$ok('existing single-receiver GRUP unchanged', static function () use ($group): void {
    SharedSingleRecipientWorkerBoundary::assertSupported($group, 'GRUP');
});

foreach ([
    'confirmed_pack_recipients', 'confirmed_group_recipients',
    'confirmed_recipients', 'confirmed_fiscal_recipients',
    'billing_recipients', 'recipient_partitions', 'recipient_map',
] as $key) {
    $scope = $normal;
    $scope[$key] = ['NIF:A11111111', 'NIF:B22222222'];
    $reject('top-level ' . $key, 409, $scope);
}
foreach (['recipients', 'billing_recipients', 'recipient_partitions', 'recipient_map'] as $key) {
    $scope = $normal;
    $scope['confirmed_pack_scope'][$key] = [];
    $reject('nested PACK ' . $key, 409, $scope);
    $groupScope = $group;
    $groupScope['confirmed_group_scope'][$key] = [];
    $reject('nested GRUP ' . $key, 409, $groupScope, 'GRUP');
}
foreach (['billing_recipient', 'fiscal_recipient', 'recipient_key'] as $key) {
    $scope = $normal;
    $scope['items'][1][$key] = 'NIF:B22222222';
    $reject('item ' . $key, 409, $scope);
}
$reject('invalid frozen items', 422, array_merge($normal, ['items' => 'not-an-array']));
$reject('invalid item entry', 422, array_merge($normal, ['items' => ['bad']]));
$reject('invalid source type', 422, $normal, 'COURSE');

foreach (['confirmed_pack_recipients', 'confirmed_group_recipients', 'confirmed_fiscal_recipients'] as $key) {
    $scope = $normal;
    $scope['confirmed_pack_scope'][$key] = ['NIF:A11111111', 'NIF:B22222222'];
    $reject('nested PACK explicit ' . $key, 409, $scope);
    $groupScope = $group;
    $groupScope['confirmed_group_scope'][$key] = ['NIF:A11111111', 'NIF:B22222222'];
    $reject('nested GRUP explicit ' . $key, 409, $groupScope, 'GRUP');
}
foreach (['billing_recipient', 'fiscal_recipient', 'recipient_key'] as $key) {
    $scope = $normal;
    $scope['items'][1]['inscription'][$key] = 'NIF:B22222222';
    $reject('nested inscription ' . $key, 409, $scope);
}
$malformedInscription = $normal;
$malformedInscription['items'][1]['inscription'] = 'invalid-scope';
$reject('malformed nested inscription', 422, $malformedInscription);
// Explicit null and missing wrappers must not be confused.
foreach (['PACK' => $normal, 'GRUP' => $group] as $sourceType => $valid) {
    $nullItems = $valid;
    $nullItems['items'] = null;
    $reject($sourceType . ' explicit null items', 422, $nullItems, $sourceType);

    $nullInscription = $valid;
    $nullInscription['items'][0]['inscription'] = null;
    $reject($sourceType . ' explicit null inscription', 422, $nullInscription, $sourceType);

    $missingItems = $valid;
    unset($missingItems['items']);
    $ok($sourceType . ' omitted legacy items compatible', static function () use ($missingItems, $sourceType): void {
        SharedSingleRecipientWorkerBoundary::assertSupported($missingItems, $sourceType);
    });

    $missingInscription = $valid;
    unset($missingInscription['items'][0]['inscription']);
    $ok($sourceType . ' omitted legacy inscription compatible', static function () use ($missingInscription, $sourceType): void {
        SharedSingleRecipientWorkerBoundary::assertSupported($missingInscription, $sourceType);
    });
}

// PACK must never accept per-enrollment billing injected into a frozen item.
// GRUP's historical invoice selector shape is intentionally left unchanged.
$packBilling = $normal;
$packBilling['items'][0]['billing'] = ['nif' => 'B12345678'];
$reject('PACK untrusted per-item billing denied', 409, $packBilling);
$groupBilling = $group;
$groupBilling['items'][0]['billing'] = ['nif' => 'B12345678'];
$ok('GRUP legacy billing item compatibility', static function () use ($groupBilling): void {
    SharedSingleRecipientWorkerBoundary::assertSupported($groupBilling, 'GRUP');
});

$packRecipient = $normal;
$packRecipient['items'][0]['inscription']['recipient'] = 'NIF:B12345678';
$reject('PACK untrusted inscription recipient denied', 409, $packRecipient);
$groupRecipient = $group;
$groupRecipient['items'][0]['inscription']['recipient'] = 'NIF:B12345678';
$ok('GRUP existing inscription recipient shape preserved', static function () use ($groupRecipient): void {
    SharedSingleRecipientWorkerBoundary::assertSupported($groupRecipient, 'GRUP');
});

// Frozen intents can outlive a newer ingress guard. Their per-payment
// selection must also be refused before the one-recipient worker settles.
foreach (['PACK' => $normal, 'GRUP' => $group] as $sourceType => $oldSnapshot) {
    $partial = $oldSnapshot;
    $partial['selected_inscription_ids'] = null;
    $reject($sourceType . ' frozen per-payment selection at root', 409, $partial, $sourceType);

    $partial = $oldSnapshot;
    $partial['items'][0]['inscription']['payment_scope'] = ['id_insc' => 11];
    $reject($sourceType . ' frozen per-payment selection in item', 409, $partial, $sourceType);

    $partial = $oldSnapshot;
    $scope = $sourceType === 'PACK' ? 'confirmed_pack_scope' : 'confirmed_group_scope';
    $partial[$scope]['confirmed_payment_scope'] = [];
    $reject($sourceType . ' frozen per-payment selection in scope', 409, $partial, $sourceType);
}

echo "UC-088 worker fiscal scope guard: {$passed} PASS, 0 FAIL (pure, no DB)\n";
