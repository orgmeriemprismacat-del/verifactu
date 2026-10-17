<?php

declare(strict_types=1);

// Pure deterministic diagnostic. No PDO, HTTP, AEAT credentials or flags.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\SpanishNifControlDiagnostic as Control;

$cases = [
    ['12345678Z', 'DNI', 'MATCH'],
    ['12345678A', 'DNI', 'MISMATCH'],
    ['00000000T', 'DNI', 'MATCH'],
    ['00000000Z', 'DNI', 'MISMATCH'],
    ['X1234567L', 'NIE', 'MATCH'],
    ['X1234567A', 'NIE', 'MISMATCH'],
    ['Y2345678Z', 'NIE', 'MATCH'],
    ['Y2345678A', 'NIE', 'MISMATCH'],
    ['Z3456789D', 'NIE', 'MATCH'],
    ['Z3456789Z', 'NIE', 'MISMATCH'],
    ['B12345674', 'ENTITY', 'MATCH'],
    ['B12345678', 'ENTITY', 'MISMATCH'],
    ['G1234567D', 'ENTITY', 'MATCH'],
    ['G12345674', 'ENTITY', 'MATCH'],
    ['G12345679', 'ENTITY', 'MISMATCH'],
    ['P1234567D', 'ENTITY', 'MATCH'],
    ['W0000000J', 'ENTITY', 'MATCH'],
    ['M1234567A', 'UNCLASSIFIED', 'NOT_CHECKED'],
    ['K1234567A', 'UNCLASSIFIED', 'NOT_CHECKED'],
    ['L1234567A', 'UNCLASSIFIED', 'NOT_CHECKED'],
    ['1234567Z', 'UNCLASSIFIED', 'NOT_CHECKED'],
    ['12345678z', 'UNCLASSIFIED', 'NOT_CHECKED'],
    [' 12345678Z ', 'UNCLASSIFIED', 'NOT_CHECKED'],
    ["\xFF", 'UNCLASSIFIED', 'NOT_CHECKED'],
    [null, 'UNCLASSIFIED', 'NOT_CHECKED'],
    [true, 'UNCLASSIFIED', 'NOT_CHECKED'],
    [123456789, 'UNCLASSIFIED', 'NOT_CHECKED'],
    [['nif' => '12345678Z'], 'UNCLASSIFIED', 'NOT_CHECKED'],
];

$passed = 0;
foreach ($cases as $index => [$value, $family, $control]) {
    $actual = Control::inspect($value);
    if ($actual !== ['family' => $family, 'control' => $control, 'census' => 'NOT_CHECKED']) {
        throw new RuntimeException('UC087 checksum diagnostic failed case ' . $index
            . ' (result: ' . json_encode($actual) . ')');
    }
    if (array_key_exists('identifier', $actual) || array_key_exists('nif', $actual)) {
        throw new RuntimeException('UC087 diagnostic leaked fiscal identifier');
    }
    ++$passed;
}
if ($passed !== 28) {
    throw new RuntimeException('UC087 NIF diagnostic assertion count changed');
}
echo "UC087 Spanish NIF control diagnostic: {$passed}/28 PASS; census NOT_CHECKED\n";
