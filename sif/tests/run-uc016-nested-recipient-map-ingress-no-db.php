<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedPaymentFractionIngressBoundary as Boundary;
use Prisma\Sif\Service\SharedSingleRecipientWorkerBoundary as WorkerBoundary;
use Prisma\Sif\Service\PackBillingConfirmationPolicy;

// UC-016 ordinary GRUP/PACK one-recipient ingress. No SQL, TPV, flags or real money.
$pass = 0;
$fail = 0;
$check = static function (string $label, callable $probe) use (&$pass, &$fail): void {
    try { $probe(); ++$pass; echo "[PASS] {$label}\n"; }
    catch (Throwable $error) { ++$fail; echo "[FAIL] {$label}: {$error->getMessage()}\n"; }
};
$reject = static function (array $payload, int $status): void {
    try { Boundary::assertNoIgnoredSelection($payload); }
    catch (SifException $error) {
        if ($error->getCode() !== $status) {
            throw new RuntimeException("Expected {$status}, received {$error->getCode()}");
        }
        return;
    }
    throw new RuntimeException('Unsupported nested fiscal recipient selection was accepted');
};

$base = [
    'source_type' => 'GRUP', 'idpag' => 1500, 'requested_amount' => '80.00',
    'billing_confirmation' => [
        'group_scope' => ['idpag' => 1500, 'inscription_ids' => [701, 702]],
        'billing' => ['name' => 'Company', 'nif' => 'A11111111'],
    ],
];
$check('legitimate full GRUP scope remains accepted', static fn () => Boundary::assertNoIgnoredSelection($base));
$pack = $base;
$pack['source_type'] = 'PACK';
$pack['billing_confirmation']['pack_scope'] = $pack['billing_confirmation']['group_scope'];
unset($pack['billing_confirmation']['group_scope']);
$check('legitimate full PACK scope remains accepted', static fn () => Boundary::assertNoIgnoredSelection($pack));
$check('ordinary unrelated nested metadata remains accepted', static function () use ($base): void {
    $safe = $base;
    $safe['audit_context'] = ['route' => ['node' => ['discount' => '0.00', 'language' => 'ca']]];
    Boundary::assertNoIgnoredSelection($safe);
});

foreach (['GRUP' => $base, 'PACK' => $pack] as $type => $input) {
    foreach ([
        'recipient_map' => [],
        'recipient_partitions' => null,
        'billing_by_inscription' => false,
        'recipient_by_inscription' => [],
        'confirmed_fiscal_recipients' => null,
        'recipient_scoped_protocol' => 'UC088_V1',
        'uc088_scope' => [],
    ] as $field => $value) {
        $check($type . ' nested ' . $field . ' never silently discarded', static function () use ($input, $field, $value, $reject): void {
            $candidate = $input;
            $candidate['audit_context']['signed_input']['fiscal_selection'][$field] = $value;
            $reject($candidate, 409);
        });
    }
}
$check('existing nested payment selector remains rejected', static function () use ($base, $reject): void {
    $candidate = $base;
    $candidate['audit_context']['signed_input']['fiscal_selection']['selected_payment_scope'] = null;
    $reject($candidate, 409);
});
$check('deep input still fails closed 422', static function () use ($base, $reject): void {
    $nested = ['unrelated' => true];
    for ($i = 0; $i < 22; ++$i) $nested = ['nested' => $nested];
    $candidate = $base;
    $candidate['metadata'] = $nested;
    $reject($candidate, 422);
});

// A signed frozen snapshot must apply the SAME boundary, independently of PAY.
foreach (['GRUP', 'PACK'] as $type) {
    $frozen = [
        'confirmed_billing' => ['name' => 'Company', 'nif' => 'A11111111'],
        $type === 'GRUP' ? 'confirmed_group_scope' : 'confirmed_pack_scope' => [
            'idpag' => 1500, 'amount' => '80.00', 'inscription_ids' => [701, 702],
        ],
        'items' => [['inscription' => ['ID' => 701]], ['inscription' => ['ID' => 702]]],
    ];
    $check($type . ' ordinary frozen snapshot remains accepted',
        static fn () => WorkerBoundary::assertSupported($frozen, $type));
    foreach (['recipient_map' => null, 'recipient_scoped_protocol' => 'UC088_V1',
              'billing_by_inscription' => []] as $field => $value) {
        $check($type . ' frozen nested ' . $field . ' rejected', static function () use ($frozen, $type, $field, $value): void {
            $snapshot = $frozen;
            $snapshot['audit_context']['client']['fiscal_selection'][$field] = $value;
            try { WorkerBoundary::assertSupported($snapshot, $type); }
            catch (SifException $error) {
                if ($error->getCode() === 409) return;
                throw new RuntimeException('Expected 409 from frozen worker, got ' . $error->getCode());
            }
            throw new RuntimeException('Frozen worker accepted nested fiscal map');
        });
    }
}

// The ordinary PACK billing confirmation must not normalize a hidden map away.
$check('PACK fiscal confirmation rejects nested selector before normalization', static function (): void {
    $raw = ['billing' => ['name' => 'Company', 'nif' => 'A11111111'],
        'audit_context' => ['fiscal_selection' => ['recipient_map' => null]]];
    try { PackBillingConfirmationPolicy::normalize($raw, [], 1500, 1, '80.00'); }
    catch (SifException $error) {
        if ($error->getCode() === 409) return;
        throw new RuntimeException('Expected 409 before PACK fiscal normalization');
    }
    throw new RuntimeException('PACK confirmation silently ignored the recipient map');
});

echo "UC-016 nested recipient-map preflight: {$pass} PASS / {$fail} FAIL (pure PHP, no DB)\n";
exit($fail === 0 ? 0 : 1);
