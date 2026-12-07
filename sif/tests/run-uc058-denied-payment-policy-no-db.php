<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\RedsysDeniedPaymentNoticePolicy as Policy;
use Prisma\Sif\Service\RedsysDeniedPaymentNoticePlanner as Planner;
use Prisma\Sif\Exception\SifException;

$checks = 0;
$assert = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
    echo 'PASS ' . $label . PHP_EOL;
};
$reject = static function (callable $fn, string $label) use ($assert): void {
    try {
        $fn();
    } catch (SifException) {
        $assert(true, $label);
        return;
    }
    throw new RuntimeException('Expected refusal: ' . $label);
};
$idpag = 123;
$base = [
    'payment' => ['idpag' => $idpag, 'amount' => '50.00'],
];
$course = $base + [
    'inscription' => ['ID' => 10, 'CORREU' => 'alumne@example.test'],
    'course' => ['NOM_CURS' => 'Curs de prova'],
];
$pack = $base + [
    'pack' => ['ID_PACK' => 4, 'TITOL' => 'Pack de prova'],
    'items' => [
        ['inscription' => ['ID' => 10, 'IDPAG' => 123, 'CORREU' => 'alumne@example.test']],
        ['inscription' => ['ID' => 11, 'IDPAG' => 123, 'CORREU' => 'alumne@example.test']],
    ],
];
$group = $base + [
    'responsible' => ['CORREU' => 'responsable@example.test'],
    'items' => [
        ['inscription' => ['ID' => 10], 'course' => ['NOM_CURS' => 'Curs de grup']],
        ['inscription' => ['ID' => 11], 'course' => ['NOM_CURS' => 'Curs de grup']],
    ],
    'confirmed_group_scope' => ['idpag' => 123, 'inscription_ids' => [10,11]],
];
$assert(count(Policy::codes()) === 9
    && count(array_unique(Policy::codes())) === 9
    && count(Policy::codesFor('CURS')) === 3
    && count(Policy::codesFor('PACK')) === 3
    && count(Policy::codesFor('GRUP')) === 3,
    'one denied worker owns exactly nine distinct templates');
$assert(Policy::recipient('COURSE_TPV_DENEGAT_COMPRADOR', $course, $idpag, '10')['email']
    === 'alumne@example.test', 'CURS uses frozen inscription buyer');
$assert(Policy::recipient('PACK_TPV_DENEGAT_COMPRADOR', $pack, $idpag, '4')['email']
    === 'alumne@example.test', 'PACK uses original unique purchaser contact');
$assert(Policy::recipient('GROUP_TPV_DENEGAT_RESPONSABLE', $group, $idpag,
    'IDPAG:123|PAID_BEFORE:0')['email'] === 'responsable@example.test',
    'GRUP uses frozen responsible, not participating students');
foreach (['CURS','PACK','GRUP'] as $type) {
    $roles = Policy::codesFor($type);
    $assert(Policy::recipient($roles[0], match ($type) {
        'CURS' => $course, 'PACK' => $pack, 'GRUP' => $group,
    }, $idpag, match ($type) {
        'CURS' => '10','PACK' => '4','GRUP' => 'IDPAG:123|PAID_BEFORE:0',
    })['email'] === 'gestio@prisma.cat'
    && Policy::recipient($roles[1], match ($type) {
        'CURS' => $course, 'PACK' => $pack, 'GRUP' => $group,
    }, $idpag, match ($type) {
        'CURS' => '10','PACK' => '4','GRUP' => 'IDPAG:123|PAID_BEFORE:0',
    })['email'] === 'resguard.gestio@formacio.prisma.cat',
    $type . ' contains Gestio and mandatory Resguard original roles');
}
$assert(str_starts_with(Policy::key('COURSE_TPV_DENEGAT_COMPRADOR', '123456789012'),
    'NOTIFY|COURSE_LEGACY|')
    && Policy::key('PACK_TPV_DENEGAT_COMPRADOR','123456789012')
       !== Policy::key('GROUP_TPV_DENEGAT_RESPONSABLE','123456789012'),
    'CURS old idempotency keys preserved and other types never collide');
$wrongPack = $pack;
$wrongPack['items'][1]['inscription']['CORREU'] = 'other@example.test';
$reject(static fn () => Policy::recipient(
    'PACK_TPV_DENEGAT_COMPRADOR', $wrongPack, 123, '4'
), 'mixed PACK buyer emails fail closed');
$wrongGroup = $group;
$wrongGroup['confirmed_group_scope']['inscription_ids'] = [10];
$reject(static fn () => Policy::recipient(
    'GROUP_TPV_DENEGAT_RESPONSABLE', $wrongGroup, 123, 'IDPAG:123|PAID_BEFORE:0'
), 'GRUP requires complete frozen participant scope');
$reject(static fn () => Policy::recipient(
    'GROUP_TPV_DENEGAT_RESPONSABLE', $group, 123, 'IDPAG:124|PAID_BEFORE:0'
), 'group source scope mismatch rejected');

$bank = [
    'DS_ORDER' => '123456789012', 'BANK_ID' => 4, 'BANK_STATUS' => 'ERROR',
    'SIGNATURE_VALID' => 1, 'RESPONSE_CODE' => '0190',
    'BANK_AMOUNT' => '50.00', 'EXPECTED_AMOUNT' => '50.00',
    'IDPAG' => 123, 'SOURCE_TYPE' => 'PACK', 'SOURCE_ID' => '4',
    'SNAPSHOT_JSON' => json_encode($pack, JSON_THROW_ON_ERROR),
    'PAYLOAD_HASH' => str_repeat('a',64),
    'EVIDENCE_HASH' => str_repeat('a',64),
    'EVIDENCE_STATUS' => 'CAPTURED', 'EVIDENCE_RESPONSE' => '0190',
    'EVIDENCE_AMOUNT' => '50.00', 'INTENT_CURRENCY' => 'EUR',
    'CURRENCY_CODE' => '978','TERMINAL' => '1','INTENT_TERMINAL' => '1',
];
$assert(Policy::verifyBankRow($bank) === $pack,
    'coherent original signed refusal can stage messages');
$messages = Planner::messages($bank, $pack);
$assert(count($messages) === 3
    && $messages[0]['uuid_payment'] === null
    && $messages[0]['uuid_factura'] === null
    && $messages[0]['correlation_id'] === 'REDSYS|123456789012',
    'denial outbox has three roles and no fiscal/payment identity');
foreach ([
    ['RESPONSE_CODE','9998'],
    ['EVIDENCE_STATUS','REVIEW_REQUIRED'],
    ['BANK_AMOUNT','55.00'],
    ['EVIDENCE_HASH',str_repeat('b',64)],
    ['CURRENCY_CODE','840'],
] as [$field, $value]) {
    $wrong = $bank;
    $wrong[$field] = $value;
    $reject(static fn () => Policy::verifyBankRow($wrong),
        $field . ' contradiction blocks denied-email staging');
}
$assert(Policy::codesFor('REGAL') === [],
    'unapproved gift path cannot be picked up by denial worker');
echo "UC058 denied CURS/PACK/GRUP policy {$checks} checks PASS (no DB/SMTP)\n";
