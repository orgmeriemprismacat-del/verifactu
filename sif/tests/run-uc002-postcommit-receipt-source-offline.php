<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc002PostcommitReceiptSourceGuard;
use Prisma\Sif\Exception\SifException;

$payload = [
    'movement_type' => 'CHARGE',
    'method' => 'TRANSFERENCIA',
    'reference' => 'TRANSF-001',
    'bank' => 'Bank A',
];
$row = [
    'METODE' => 'TRANSFERENCIA',
    'REFERENCIA_BANCARIA' => 'TRANSF-001',
    'BANK_NAME' => 'Bank A',
];
$cases = [
    'ordinary transfer matches durable payment' => [[], [], true],
    'ordinary manual payment with bank' => [['method' => 'MANUAL'], ['METODE' => 'MANUAL'], true],
    'ordinary manual payment without bank' => [['method' => 'MANUAL', 'bank' => null], ['METODE' => 'MANUAL', 'BANK_NAME' => null], true],
    'original reference may contain Unicode' => [['reference' => 'Transferència núm. ①'], ['REFERENCIA_BANCARIA' => 'Transferència núm. ①'], true],
    'source movement is not CHARGE' => [['movement_type' => 'COMPENSATION'], [], false],
    'source movement absent' => [['movement_type' => null], [], false],
    'Redsys is not an ordinary manual origin' => [['method' => 'REDSYS'], ['METODE' => 'REDSYS'], false],
    'method absent in request' => [['method' => null], [], false],
    'request reference absent' => [['reference' => null], [], false],
    'request reference empty' => [['reference' => ''], [], false],
    'request reference whitespace only' => [['reference' => '  '], [], false],
    'request bank absent for transfer' => [['bank' => null], [], false],
    'request bank empty for transfer' => [['bank' => ''], [], false],
    'request bank malformed for transfer' => [['bank' => ['bank']], [], false],
    'request method string case must be exact' => [['method' => 'transferencia'], [], false],
    'durable method foreign' => [[], ['METODE' => 'MANUAL'], false],
    'durable method missing' => [[], ['METODE' => null], false],
    'durable reference foreign' => [[], ['REFERENCIA_BANCARIA' => 'OTHER'], false],
    'durable reference missing' => [[], ['REFERENCIA_BANCARIA' => null], false],
    'durable bank foreign' => [[], ['BANK_NAME' => 'Bank B'], false],
    'durable bank missing' => [[], ['BANK_NAME' => null], false],
    'durable reference string-number is not coerced' => [['reference' => '12345'], ['REFERENCIA_BANCARIA' => 12345], false],
    'durable method numeric is not coerced' => [[], ['METODE' => 1], false],
    'manual optional bank absent in request' => [['method' => 'MANUAL', 'bank' => null], ['METODE' => 'MANUAL', 'BANK_NAME' => 'legacy optional bank'], true],
];
$passed = 0;
foreach ($cases as $label => [$payloadChanges, $rowChanges, $allowed]) {
    $request = array_replace($payload, $payloadChanges);
    $persisted = array_replace($row, $rowChanges);
    try {
        Uc002PostcommitReceiptSourceGuard::assertPayload($request);
        Uc002PostcommitReceiptSourceGuard::assertPersisted($persisted, $request);
        $actual = true;
    } catch (SifException $exception) {
        if ($exception->getCode() !== 409) throw $exception;
        $actual = false;
    }
    if ($actual !== $allowed) {
        echo 'FAIL ' . $label . PHP_EOL;
        exit(1);
    }
    ++$passed;
    echo 'PASS ' . $label . PHP_EOL;
}
echo 'UC002 postcommit source: ' . $passed . '/' . count($cases) . ' PASS' . PHP_EOL;
