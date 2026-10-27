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
// DEC-UC088: a persisted signed intent can predate ingress #1208, so the
// single-recipient worker must reject the new per-payment selection itself.
foreach ([
    'recipient_payment_scope','confirmed_recipient_payment_scope',
    'selected_inscription_ids','recipient_key','fiscal_recipients',
] as $field) {
    $scope = $normal;
    $scope[$field] = null;
    $reject('frozen root selected payment ' . $field, 409, $scope);
    $scope = $normal;
    $scope['confirmed_pack_scope'][$field] = null;
    $reject('frozen nested selected payment ' . $field, 409, $scope);
    $scope = $normal;
    $scope['items'][0][$field] = null;
    $reject('frozen item selected payment ' . $field, 409, $scope);
    $scope = $normal;
    $scope['items'][0]['inscription'][$field] = null;
    $reject('frozen inscription selected payment ' . $field, 409, $scope);
}
$reject('frozen null items cannot bypass inspection', 422,
    array_merge($normal, ['items' => null]));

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
// Both shared sources must reject the same unsupported selection, even NULL.
foreach (['PACK' => $normal, 'GRUP' => $group] as $type => $base) {
    foreach ([
        'recipient_payment_scope', 'confirmed_recipient_payment_scope',
        'selected_inscription_ids', 'recipient_key', 'fiscal_recipients',
        'billing_by_inscription', 'recipient_by_inscription',
        'recipient_map', 'recipient_partitions', 'billing_recipients',
    ] as $field) {
        foreach (['root', 'scope', 'item', 'inscription'] as $location) {
            $candidate = $base;
            if ($location === 'root') $candidate[$field] = null;
            if ($location === 'scope') {
                $scopeKey = $type === 'PACK' ? 'confirmed_pack_scope' : 'confirmed_group_scope';
                $candidate[$scopeKey][$field] = null;
            }
            if ($location === 'item') $candidate['items'][0][$field] = null;
            if ($location === 'inscription') $candidate['items'][0]['inscription'][$field] = null;
            $reject("{$type} {$location} null {$field}", 409, $candidate, $type);
        }
    }
}
foreach (['PACK' => $normal, 'GRUP' => $group] as $type => $base) {
    foreach (['uc088_scope', 'recipient_scoped_protocol'] as $marker) {
        $base[$marker] = 'UC088_V1';
        $reject("{$type} legacy worker cannot interpret {$marker}", 409, $base, $type);
        unset($base[$marker]);
    }
}
$malformedInscription = $normal;
$malformedInscription['items'][1]['inscription'] = 'invalid-scope';
$reject('malformed nested inscription', 422, $malformedInscription);
// A present-but-null nested inscription is NOT the same as an omitted
// legacy wrapper. The worker must reject it for both PACK and GRUP.
foreach (['PACK' => $normal, 'GRUP' => $group] as $sourceType => $snapshot) {
    $nullMember = $snapshot;
    $nullMember['items'][0]['inscription'] = null;
    $reject($sourceType . ' explicit null enrollment wrapper', 422, $nullMember, $sourceType);

    $absentMember = $snapshot;
    unset($absentMember['items'][0]['inscription']);
    $ok($sourceType . ' absent historical enrollment wrapper', static function () use ($absentMember, $sourceType): void {
        SharedSingleRecipientWorkerBoundary::assertSupported($absentMember, $sourceType);
    });

    $confirmedSelection = $snapshot;
    $confirmedSelection['items'][1]['inscription']['confirmed_recipient_payment_scope'] = null;
    $reject($sourceType . ' ignored confirmed payment scope inside frozen enrollment',
        409, $confirmedSelection, $sourceType);
}
echo "UC-088 worker fiscal scope guard: {$passed} PASS, 0 FAIL (pure, no DB)\n";
