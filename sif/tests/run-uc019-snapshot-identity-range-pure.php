<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocIntentSnapshotValidator;

// Exercise the public validation boundary: overflowing IDs must not collapse
// onto PHP_INT_MAX and bind an intent to a different enrollment or price.
$snapshot = [
    'inscription' => [
        'ID' => 501, 'IDPAG' => 800, 'ANY' => 2026, 'MES' => '10',
        'CURS' => 'U1', 'NOM' => 'Persona de prova', 'DNI' => '12345678Z',
        'TIPUS_DESC' => 4, 'VALID_DESC' => 1, 'A_PAGAR' => '10.00',
        'USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING',
    ],
    'course' => ['NOM_CURS' => 'Curs de prova', 'ID_PREU' => 77],
    'payment' => ['idpag' => 800, 'amount' => '10.00'],
    'usoc_checkout_model' => 'ENTITY_FINANCING',
    'usoc' => [
        'tipus_desc' => 4, 'valid_desc' => 1, 'price_id' => 77,
        'contract_ref' => 'TEST-CONTRACT', 'approval_ref' => 'TEST-APPROVAL',
        'base_amount' => '100.00', 'discount_amount' => '20.00',
        'contract_amount' => '80.00', 'student_amount' => '10.00',
        'entity_amount' => '70.00',
    ],
];
$validator = new UsocIntentSnapshotValidator();
$passed = 0;
$reject = static function (callable $run, string $label) use (&$passed): void {
    try {
        $run();
    } catch (SifException $exception) {
        if ($exception->getCode() !== 422) {
            throw new RuntimeException($label . ': expected validation 422', 0, $exception);
        }
        ++$passed;
        return;
    }
    throw new RuntimeException($label . ': invalid identity was accepted');
};

// A string outside the native integer range; independent of 32/64-bit PHP.
$overflow = (string) PHP_INT_MAX . '0';
$bad = $snapshot;
$bad['inscription']['ID'] = $overflow;
$reject(static fn () => $validator->validate($bad, 800, (string) PHP_INT_MAX, '10.00'),
    'different enrollment collapsed to native maximum');

foreach ([['inscription', 'IDPAG'], ['payment', 'idpag']] as [$section, $field]) {
    $bad = $snapshot;
    $bad['inscription']['IDPAG'] = PHP_INT_MAX;
    $bad['payment']['idpag'] = PHP_INT_MAX;
    $bad[$section][$field] = $overflow;
    $reject(static fn () => $validator->validate($bad, PHP_INT_MAX, '501', '10.00'),
        $section . '.' . $field . ' overflow');
}
foreach ([['course', 'ID_PREU'], ['usoc', 'price_id']] as [$section, $field]) {
    $bad = $snapshot;
    $bad['course']['ID_PREU'] = PHP_INT_MAX;
    $bad['usoc']['price_id'] = PHP_INT_MAX;
    $bad[$section][$field] = $overflow;
    $reject(static fn () => $validator->validate($bad, 800, '501', '10.00'),
        $section . '.' . $field . ' overflow');
}
foreach ([$overflow, substr((string) PHP_INT_MAX, 0, -1) . '8', str_repeat('9', 100)] as $identity) {
    $bad = $snapshot;
    $bad['inscription']['ID'] = $identity;
    $reject(static fn () => $validator->validateFrozenForEmission($bad), 'emission overflow');
}
foreach ([501.0, true, false, [], null, '-1', '0', '1e3', '501.1'] as $identity) {
    $bad = $snapshot;
    $bad['inscription']['ID'] = $identity;
    $reject(static fn () => $validator->validateFrozenForEmission($bad), 'unsupported identity type/value');
}

$validator->validate($snapshot, 800, '501', '10.00');
++ $passed;
$validator->validateFrozenForEmission($snapshot);
++ $passed;
// Preserve the existing compatibility for exact decimal strings/leading zeros.
$valid = $snapshot;
foreach ([['inscription', 'ID'], ['inscription', 'IDPAG'], ['payment', 'idpag'],
          ['course', 'ID_PREU'], ['usoc', 'price_id']] as [$section, $field]) {
    $valid[$section][$field] = ' 00' . $valid[$section][$field] . ' ';
}
$validator->validateFrozenForEmission($valid);
++ $passed;
$valid = $snapshot;
$valid['inscription']['ID'] = (string) PHP_INT_MAX;
$valid['inscription']['IDPAG'] = (string) PHP_INT_MAX;
$valid['payment']['idpag'] = (string) PHP_INT_MAX;
$valid['course']['ID_PREU'] = (string) PHP_INT_MAX;
$valid['usoc']['price_id'] = (string) PHP_INT_MAX;
$validator->validateFrozenForEmission($valid);
++ $passed;
echo "UC019 snapshot exact identity: {$passed} PASS / 0 FAIL (no SQL/HTTP)\n";
