<?php

declare(strict_types=1);

/**
 * No MySQL, AEAT, certificate or private files required.
 * Run: php sif/tests/run-uc009-terminal-response-pure.php
 * Does not replace the MySQL-backed UC-009 integration suite.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatTerminalResponseConsistency;

$valid = [
    ['ACCEPTED', 'Correcto'],
    ['ACCEPTED_WITH_ERRORS', 'AceptadoConErrores'],
    ['REJECTED', 'Incorrecto'],
];
$passed = 0;
$failed = 0;

function uc009TerminalCase(string $label, bool $shouldPass, callable $check): void
{
    global $passed, $failed;
    try {
        $check();
        if (!$shouldPass) {
            throw new \RuntimeException('Inconsistent AEAT result was accepted');
        }
        echo "[PASS] {$label}\n";
        $passed++;
    } catch (\Throwable $error) {
        if (!$shouldPass && $error instanceof SifException && $error->getCode() === 409) {
            echo "[PASS] {$label} blocked (409)\n";
            $passed++;
            return;
        }
        fwrite(STDERR, "[FAIL] {$label}: {$error->getMessage()}\n");
        $failed++;
    }
}

foreach ($valid as [$status, $line]) {
    uc009TerminalCase("{$status} matches {$line}", true,
        static fn (): mixed => AeatTerminalResponseConsistency::assertConsistent(
            ['STATUS' => $status, 'RESPONSE_CODE' => $line, 'RESPONSE_CSV' => 'CSV-TEST'],
            ['estado_registro' => $line, 'csv' => 'CSV-TEST']
        ));
}
foreach ([
    ['ACCEPTED', 'Incorrecto', 'reject false acceptance'],
    ['REJECTED', 'Correcto', 'reject contradictory rejection'],
    ['ACCEPTED', 'Desconocido', 'reject unknown line state'],
    ['ACCEPTED', 1, 'reject non-string line state'],
] as [$status, $line, $name]) {
    uc009TerminalCase($name, false, static fn (): mixed =>
        AeatTerminalResponseConsistency::assertConsistent(
            ['STATUS' => $status], ['estado_registro' => $line]
        ));
}
uc009TerminalCase('reject contradictory RESPONSE_CODE', false,
    static fn (): mixed => AeatTerminalResponseConsistency::assertConsistent(
        ['STATUS' => 'ACCEPTED', 'RESPONSE_CODE' => 'Incorrecto'],
        ['estado_registro' => 'Correcto']
    ));
uc009TerminalCase('reject contradictory RESPONSE_CSV', false,
    static fn (): mixed => AeatTerminalResponseConsistency::assertConsistent(
        ['STATUS' => 'ACCEPTED', 'RESPONSE_CSV' => 'CSV-A'],
        ['estado_registro' => 'Correcto', 'csv' => 'CSV-B']
    ));
uc009TerminalCase('preserve legacy record without line state', true,
    static fn (): mixed => AeatTerminalResponseConsistency::assertConsistent(
        ['STATUS' => 'ACCEPTED', 'RESPONSE_CODE' => null], ['csv' => 'CSV-LEGACY']
    ));
uc009TerminalCase('reject non-terminal attempt', false,
    static fn (): mixed => AeatTerminalResponseConsistency::assertConsistent(
        ['STATUS' => 'UNCERTAIN'], ['estado_registro' => 'Correcto']
    ));

uc009TerminalCase('reject legacy contradicting RESPONSE_CODE without line state', false,
    static fn (): mixed => AeatTerminalResponseConsistency::assertConsistent(
        ['STATUS' => 'ACCEPTED', 'RESPONSE_CODE' => 'Incorrecto'],
        ['csv' => 'CSV-LEGACY']
    ));
uc009TerminalCase('reject legacy contradicting RESPONSE_CSV without line state', false,
    static fn (): mixed => AeatTerminalResponseConsistency::assertConsistent(
        ['STATUS' => 'ACCEPTED', 'RESPONSE_CSV' => 'CSV-A'],
        ['csv' => 'CSV-B']
    ));
uc009TerminalCase('accept legacy matching optional fields without line state', true,
    static fn (): mixed => AeatTerminalResponseConsistency::assertConsistent(
        ['STATUS' => 'ACCEPTED_WITH_ERRORS', 'RESPONSE_CODE' => 'AceptadoConErrores', 'RESPONSE_CSV' => 'CSV-A'],
        ['csv' => 'CSV-A']
    ));
uc009TerminalCase('reject missing response CSV with anchored ledger CSV', false,
    static fn (): mixed => AeatTerminalResponseConsistency::assertConsistent(
        ['STATUS' => 'REJECTED', 'RESPONSE_CSV' => 'CSV-EXISTS'],
        ['estado_registro' => 'Incorrecto']
    ));

echo "UC-009 terminal response pure checks: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed === 15 ? 0 : 1);
