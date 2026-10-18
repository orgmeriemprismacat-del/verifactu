<?php

declare(strict_types=1);

// UC-087 / F-01: real frozen fiscal-recipient guard, no payments, PDO,
// Redsys, AEAT, or mutations. International issuance remains disabled.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\PackMultiRecipientFrozenRecipientGuard as Guard;
use Prisma\Sif\Exception\SifException;

$keys = [701 => 'NIF:12345678Z', 702 => 'NIF:B12345678'];
$freeze = static fn(array $rows): array => [
    'billing_confirmed_at' => '2026-10-14T00:00:00Z',
    'confirmed_pack_scope' => [
        'idpag' => 940, 'pack_id' => 21,
        'snapshot_sha256' => str_repeat('a', 64),
        'inscription_ids' => [701, 702],
    ],
    'confirmed_pack_recipients' => [
        'idpag' => 940, 'pack_id' => 21,
        'snapshot_sha256' => str_repeat('a', 64),
        'recipients' => array_map(
            static fn(int $id, string $key): array =>
                ['id_insc' => $id, 'recipient_key' => $key],
            array_keys($rows), array_values($rows)
        ),
    ],
];
$commercial = static function (array $rows): array {
    $out = [];
    foreach ($rows as $id => $key) {
        $out['synthetic-line-'.$id] = ['id_insc' => $id, 'recipient_key' => $key];
    }
    return $out;
};
$checks = 0;
Guard::assertMatches($freeze($keys), $commercial($keys), 940);
++$checks;

foreach ([
    'too short' => 'NIF:ABCDE',
    'too long' => 'NIF:ABCDEFGHIJ',
    'non-ASCII' => 'NIF:é12345678',
    'unapproved foreign document' => 'IDOtro:03:DE:pA123',
] as $label => $badKey) {
    $changed = $keys;
    $changed[701] = $badKey;
    foreach ([
        'commercial' => [$freeze($keys), $commercial($changed)],
        'frozen consent' => [$freeze($changed), $commercial($keys)],
    ] as $location => [$snapshot, $lines]) {
        try {
            Guard::assertMatches($snapshot, $lines, 940);
        } catch (SifException $error) {
            if ($error->getCode() === 409) {
                ++$checks;
                continue;
            }
            throw $error;
        }
        throw new RuntimeException('F-01 admitted invalid '.$location.' key: '.$label);
    }
}
// Immutable SIF scope aliases must not be collapsed by PHP numeric casts.
// The prior guard accepted "940junk" as IDPAG 940; reject both consent sides.
$unsafeIds = ['940junk', '0940', '9.4e2', '9223372036854775808',
    '940.0', 940.0, true, [], 0, -1, null];
foreach ([
    'idpag' => $unsafeIds,
    'pack_id' => ['21junk', '021', '2.1e1', '9223372036854775808',
        '21.0', 21.0, true, [], 0, -1, null],
] as $field => $invalid) {
    foreach ($invalid as $bad) {
        foreach (['confirmed_pack_scope', 'confirmed_pack_recipients'] as $scope) {
            $frozen = $freeze($keys);
            $frozen[$scope][$field] = $bad;
            try {
                Guard::assertMatches($frozen, $commercial($keys), 940);
            } catch (SifException $error) {
                if ($error->getCode() === 409) {
                    ++$checks;
                    continue;
                }
                throw $error;
            }
            throw new RuntimeException('F-01 accepted invalid immutable '.$scope.'.'.$field);
        }
    }
}
$canonical = $freeze($keys);
foreach (['confirmed_pack_scope', 'confirmed_pack_recipients'] as $scope) {
    $canonical[$scope]['idpag'] = '940';
    $canonical[$scope]['pack_id'] = '21';
}
Guard::assertMatches($canonical, $commercial($keys), 940);
++$checks;
$mixedType = $canonical;
$mixedType['confirmed_pack_recipients']['pack_id'] = 21;
try {
    Guard::assertMatches($mixedType, $commercial($keys), 940);
} catch (SifException $error) {
    if ($error->getCode() === 409) {
        ++$checks;
    } else {
        throw $error;
    }
}
if ($checks !== 55) {
    throw new RuntimeException('UC087 F-01 55-assertion contract changed');
}
echo "UC087 F-01 canonical NIF/scope preflight: {$checks}/55 PASS\n";
