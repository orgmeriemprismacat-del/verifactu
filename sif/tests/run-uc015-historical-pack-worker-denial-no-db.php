<?php

declare(strict_types=1);

// UC-015: exercise the REAL shared worker's single-F1 fiscal boundary.
// No MySQL, bank callback, invoice, worker settlement or external service.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedSingleRecipientWorkerBoundary as Boundary;

$passes = 0;
$check = static function (bool $ok, string $why) use (&$passes): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $why);
    ++$passes;
};
$reject = static function (array $snapshot, string $why) use ($check): void {
    try {
        Boundary::assertSupported($snapshot, 'PACK');
    } catch (SifException $error) {
        $check($error->getCode() === 409
            && str_contains($error->getMessage(), 'N-invoice/one-CHARGE'),
            'historical fiscal map denied: ' . $why);
        return;
    }
    throw new RuntimeException('Accepted historical untrusted fiscal map: ' . $why);
};
$base = [
    'pack' => ['ID_PACK' => 21],
    'confirmed_pack_scope' => ['idpag' => 940],
    'confirmed_billing' => ['name' => 'Sole recipient', 'nif' => 'B12345678'],
    'items' => [
        ['ordinal' => 1, 'inscription' => ['ID' => 701], 'course' => ['NOM_CURS' => 'A']],
        ['ordinal' => 2, 'inscription' => ['ID' => 702], 'course' => ['NOM_CURS' => 'B']],
    ],
];
$check(Boundary::assertSupported($base, 'PACK') === null,
    'legitimate single-recipient PACK still allowed');

foreach ([
    'confirmed_pack_recipients', 'confirmed_group_recipients',
    'confirmed_recipients', 'confirmed_fiscal_recipients',
    'billing_recipients', 'recipient_partitions', 'recipient_map',
    'recipients', 'fiscal_recipients', 'billing_by_inscription',
    'recipient_by_inscription',
] as $field) {
    $forged = $base;
    $forged[$field] = null; // Key presence alone is a fiscal signal.
    $reject($forged, 'root.' . $field);
}
foreach ([
    'recipients', 'billing_recipients', 'recipient_partitions', 'recipient_map',
    'confirmed_pack_recipients', 'confirmed_group_recipients',
    'confirmed_fiscal_recipients', 'fiscal_recipients',
    'billing_by_inscription', 'recipient_by_inscription', 'recipient_key',
] as $field) {
    $forged = $base;
    $forged['confirmed_pack_scope'][$field] = [];
    $reject($forged, 'confirmed_pack_scope.' . $field);
}
foreach ([
    'billing_recipient', 'fiscal_recipient', 'recipient_key',
    'billing', 'recipient', 'recipients', 'fiscal_recipients',
    'billing_recipients', 'billing_by_inscription',
    'recipient_by_inscription', 'recipient_map', 'recipient_partitions',
] as $field) {
    foreach (['item', 'inscription'] as $level) {
        $forged = $base;
        if ($level === 'item') {
            $forged['items'][1][$field] = null;
        } else {
            $forged['items'][1]['inscription'][$field] = null;
        }
        $reject($forged, $level . '.' . $field);
    }
}
// The GRUP channel continues with its historical single-recipient shape.
$check(Boundary::assertSupported([
    'confirmed_group_scope' => ['idpag' => 940],
    'confirmed_billing' => ['name' => 'One school', 'nif' => 'B12345678'],
    'items' => [['inscription' => ['ID' => 701]]],
], 'GRUP') === null, 'GRUP unchanged with no beneficiary map');

echo "UC015 historical PACK single-F1 worker boundary: {$passes}/{$passes} PASS (no DB)\n";
