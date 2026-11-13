<?php

declare(strict_types=1);

// Offline AEAT 2004 regression: no DB, certificate, SOAP, clock change or writes.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\AeatError2004Policy;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatTerminalResponseConsistency;

$checks = 0;
$assert = static function (bool $condition, string $name) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('AEAT 2004 regression failed: ' . $name);
    }
    ++$checks;
    echo '[PASS] ', $name, PHP_EOL;
};

$base = [
    'estado_envio' => 'ParcialmenteCorrecto',
    'estado_registro' => 'AceptadoConErrores',
    'csv' => 'SYNTHETIC-CSV',
    'error_code' => '2004',
    'duplicate' => false,
    'requires_review' => false,
];

$assert(AeatError2004Policy::isNonSubsanable('ACCEPTED_WITH_ERRORS', $base), '2004 is exempt');
$assert(!AeatError2004Policy::requiresReview('ACCEPTED_WITH_ERRORS', $base), '2004 does not require fiscal review');

$cases = [
    'other AEAT error' => ['ACCEPTED_WITH_ERRORS', array_replace($base, ['error_code' => '2003'])],
    'remote rejection' => ['REJECTED', $base],
    'duplicate' => ['ACCEPTED_WITH_ERRORS', array_replace($base, ['duplicate' => true])],
    'duplicate flag missing' => ['ACCEPTED_WITH_ERRORS', array_diff_key($base, ['duplicate' => true])],
    'global status differs' => ['ACCEPTED_WITH_ERRORS', array_replace($base, ['estado_envio' => 'Correcto'])],
    'line state differs' => ['ACCEPTED_WITH_ERRORS', array_replace($base, ['estado_registro' => 'Correcto'])],
    'CSV absent' => ['ACCEPTED_WITH_ERRORS', array_replace($base, ['csv' => ''])],
    'explicit review remains' => ['ACCEPTED_WITH_ERRORS', array_replace($base, ['requires_review' => true])],
    'flow control warning remains' => ['ACCEPTED_WITH_ERRORS', array_replace($base, ['flow_control_warning' => 'FLOW_WAIT_PERSIST_FAILED'])],
];
foreach ($cases as $name => [$status, $response]) {
    $assert(AeatError2004Policy::requiresReview($status, $response), $name . ' requires review');
}
$assert(!AeatError2004Policy::requiresReview('ACCEPTED', [
    'estado_registro' => 'Correcto', 'duplicate' => false, 'requires_review' => false,
]), 'normal ACCEPTED stays clear');

$attempt = [
    'STATUS' => 'ACCEPTED_WITH_ERRORS',
    'RESPONSE_CODE' => 'AceptadoConErrores',
    'RESPONSE_CSV' => 'SYNTHETIC-CSV',
];
AeatTerminalResponseConsistency::assertConsistent($attempt, $base);
$assert(true, 'coherent 2004 terminal proof accepts review=false');

$invalid = array_replace($base, ['error_code' => '2003']);
try {
    AeatTerminalResponseConsistency::assertConsistent($attempt, $invalid);
    throw new RuntimeException('Non-exempt terminal inconsistency was not rejected');
} catch (SifException) {
    $assert(true, 'non-exempt accepted-with-errors cannot suppress review');
}

$invalid = array_replace($base, [
    'flow_control_warning' => 'INVALID_FLOW_WAIT',
]);
try {
    AeatTerminalResponseConsistency::assertConsistent($attempt, $invalid);
    throw new RuntimeException('Flow warning was suppressed');
} catch (SifException) {
    $assert(true, 'flow warning cannot suppress review');
}

echo 'AEAT 2004: ', $checks, ' PASS / 0 FAIL (NO MYSQL / NO SOAP)', PHP_EOL;
