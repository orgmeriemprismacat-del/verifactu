<?php

declare(strict_types=1);

// Pure classification test of the exact production service. No DB/network/HTTP.
require dirname(__DIR__) . '/src/Service/IdpagInspectionService.php';
$service = (new ReflectionClass(\Prisma\Sif\Service\IdpagInspectionService::class))->newInstanceWithoutConstructor();
$method = (new ReflectionClass($service))->getMethod('findings');
$base = ['enrollments' => [['ID' => 1], ['ID' => 2]], 'payments' => [],
    'intents' => [['UUID_INTENT' => 'intent-15']], 'relations' => []];
$find = static fn (array $changes): array => $method->invoke($service, array_replace($base, $changes));
$passed = 0;
$check = static function (bool $condition, string $title) use (&$passed): void {
    if (!$condition) { throw new RuntimeException('[FAIL] ' . $title); }
    ++$passed;
    echo '[PASS] ', $title, PHP_EOL;
};
$pending = $find([]);
$check(in_array('REDSYS_INTENT_WITHOUT_CONFIRMED_CHARGE', $pending, true), 'pending intent visible without confirmed SIF charge');
$check(in_array('MULTIPLE_ENROLLMENTS_FOR_IDPAG', $pending, true), 'grouped enrollments retain shared-IDPAG clue');
$check(!in_array('MULTIPLE_CONFIRMED_CHARGES_SAME_ORDER', $pending, true), 'pending intent is not classified as duplicate charge');
$check(in_array('NO_CONFIRMED_SIF_CHARGE_IN_SCOPE', $pending, true), 'absence of confirmed money remains explicit');
$two = [['TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED', 'DS_ORDER' => '00015'],
    ['TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED', 'DS_ORDER' => '00016']];
$different = $find(['payments' => $two]);
$check(!in_array('MULTIPLE_CONFIRMED_CHARGES_SAME_ORDER', $different, true), 'different orders do not assert duplication');
$check(!in_array('REDSYS_INTENT_WITHOUT_CONFIRMED_CHARGE', $different, true), 'confirmed money removes pending-only clue');
$same = $two; $same[1]['DS_ORDER'] = '00015';
$duplicates = $find(['payments' => $same]);
$check(in_array('MULTIPLE_CONFIRMED_CHARGES_SAME_ORDER', $duplicates, true), 'same confirmed order is marked for review');
$empty = $find(['enrollments' => [], 'intents' => []]);
$check(in_array('WEB_ENROLLMENT_MISSING', $empty, true), 'missing WEB identity remains visible');
$check(!in_array('REDSYS_INTENT_WITHOUT_CONFIRMED_CHARGE', $empty, true), 'no invented Redsys intent finding');
$notConfirmed = $find(['payments' => [['TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'PENDING', 'DS_ORDER' => '00015']]]);
$check(in_array('REDSYS_INTENT_WITHOUT_CONFIRMED_CHARGE', $notConfirmed, true), 'nonconfirmed transaction does not imply settlement');
echo "UC025a IDPAG findings: $passed PASS / 0 FAIL (pure real method; no DB)\n";
