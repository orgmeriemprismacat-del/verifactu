<?php

declare(strict_types=1);

/** No MySQL, HTTP, certificates or AEAT calls. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatQueueIdInput;

$cases = [
    ['integer 1', 1, 1],
    ['decimal string', '100', 100],
    ['leading zeroes', '00100', 100],
    ['trimmed decimal', ' 7 ', 7],
    ['maximum platform integer', (string) PHP_INT_MAX, PHP_INT_MAX],
    ['zero int', 0, null],
    ['zero string', '0000', null],
    ['negative int', -1, null],
    ['negative string', '-3', null],
    ['scientific notation', '1e2', null],
    ['decimal fraction', '1.9', null],
    ['float number', 2.5, null],
    ['null input', null, null],
    ['boolean', true, null],
    ['array input', ['7'], null],
    ['empty string', '', null],
    ['whitespace only', ' ', null],
    ['overflow decimal', (string) PHP_INT_MAX . '0', null],
    ['unicode digits', '١٢', null],
    ['unsigned plus', '+2', null],
    ['hex notation', '0x10', null],
];
$failures = 0;
foreach ($cases as [$name, $raw, $expected]) {
    try {
        $actual = AeatQueueIdInput::parse($raw);
        if ($expected === null || $actual !== $expected) {
            throw new RuntimeException('Incorrectly accepted or transformed queue id');
        }
        echo "[PASS] $name\n";
    } catch (SifException $e) {
        if ($expected !== null || $e->getCode() !== 422) {
            ++$failures;
            fwrite(STDERR, "[FAIL] $name: unexpected validation error\n");
        } else {
            echo "[PASS] $name rejected 422\n";
        }
    } catch (Throwable $e) {
        ++$failures;
        fwrite(STDERR, "[FAIL] $name: " . $e->getMessage() . "\n");
    }
}
echo "UC009 queue id input: " . (count($cases) - $failures) . '/' . count($cases) . " passed\n";
exit($failures === 0 ? 0 : 1);
