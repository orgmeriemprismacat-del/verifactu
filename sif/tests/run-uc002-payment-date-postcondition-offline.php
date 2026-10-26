<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/Uc002WebPaymentDatePostcondition.php';

use Prisma\Sif\Service\Uc002WebPaymentDatePostcondition as Guard;
use Prisma\Sif\Exception\SifException;

$cases = [
    'new date stored as DATE' => [null, '2026-10-16', true, '2026-10-16', true],
    'new date stored as DATETIME' => [null, '2026-10-16 00:00:00', true, '2026-10-16', true],
    'new timestamp stored as DATETIME' => ['', '2026-10-16 13:15:00', true, '2026-10-16 13:15:00', true],
    'date absent after successful amount update' => [null, null, true, '2026-10-16', false],
    'empty date after successful amount update' => [null, '', true, '2026-10-16', false],
    'wrong calendar day after update' => [null, '2026-10-15', true, '2026-10-16', false],
    'malformed date after update' => [null, '16/10/2026', true, '2026-10-16', false],
    'missing expected movement date with actual date' => [null, '2026-10-16', true, null, false],
    'zero-net enrollment does not invent date' => [null, null, true, null, true],
    'zero-net enrollment tolerates empty date' => ['', '', true, null, true],
    'retain old date when already paid' => ['2026-10-15', '2026-10-15', true, '2026-10-16', true],
    'do not overwrite original date on replay' => ['2026-10-15', '2026-10-16', true, '2026-10-16', false],
    'partial enrollment retains empty date' => [null, null, false, '2026-10-16', true],
    'partial enrollment cannot acquire fake date' => [null, '2026-10-16', false, '2026-10-16', false],
    'partial enrollment retains existing date after refund' => ['2026-10-15', '2026-10-15', false, '2026-10-16', true],
    'malformed WEB date type rejected' => [null, 20261016, true, '2026-10-16', false],
    'malformed expected movement date rejected' => [null, '2026-10-16', true, 'invalid', false],
];
$passed = 0;
foreach ($cases as $title => [$before, $after, $paid, $movement, $allowed]) {
    try {
        Guard::assert($before, $after, $paid, $movement);
        $accepted = true;
    } catch (SifException $e) {
        if ($e->getCode() !== 409) throw $e;
        $accepted = false;
    }
    if ($accepted !== $allowed) {
        fwrite(STDERR, 'FAIL ' . $title . PHP_EOL);
        exit(1);
    }
    ++$passed;
}
echo 'UC002 WEB DATA PAG postcondition: ' . $passed . '/' . count($cases) . ' PASS' . PHP_EOL;
