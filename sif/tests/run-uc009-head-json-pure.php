<?php

declare(strict_types=1);

// Pure PHP only: no PDO, HTTP, worker, AEAT, files or secrets.
require dirname(__DIR__) . '/src/Service/AeatQueueHeadJsonProjection.php';

use Prisma\Sif\Service\AeatQueueHeadJsonProjection;

$cases = [
    ['empty head', null, null],
    ['minimum positive ID', ['queue_id' => 1, 'status' => 'REVIEW', 'attempts' => 1],
        ['queue_id' => '1', 'status' => 'REVIEW', 'attempts' => 1]],
    ['over JS safe integer', ['queue_id' => 9007199254740993, 'status' => 'PENDING'],
        ['queue_id' => '9007199254740993', 'status' => 'PENDING']],
    ['PHP INT MAX', ['queue_id' => PHP_INT_MAX, 'status' => 'PROCESSING', 'attempts' => 3],
        ['queue_id' => (string) PHP_INT_MAX, 'status' => 'PROCESSING', 'attempts' => 3]],
    ['zero ID rejected', ['queue_id' => 0], false],
    ['negative ID rejected', ['queue_id' => -1], false],
    ['string input rejected', ['queue_id' => '1'], false],
    ['float input rejected', ['queue_id' => 1.0], false],
    ['missing ID rejected', ['status' => 'REVIEW'], false],
    ['null ID rejected', ['queue_id' => null], false],
];

$passed = 0;
$failed = 0;
foreach ($cases as [$label, $input, $expected]) {
    try {
        $actual = AeatQueueHeadJsonProjection::project($input);
        if ($expected === false || $actual !== $expected) {
            throw new \RuntimeException('Incorrect head JSON projection');
        }
        ++$passed;
        echo "[PASS] {$label}\n";
    } catch (\UnexpectedValueException $error) {
        if ($expected !== false) {
            ++$failed;
            fwrite(STDERR, "[FAIL] {$label}: unexpected rejection\n");
        } else {
            ++$passed;
            echo "[PASS] {$label} rejected\n";
        }
    } catch (\Throwable $error) {
        ++$failed;
        fwrite(STDERR, "[FAIL] {$label}: {$error->getMessage()}\n");
    }
}

echo "UC009 queue head JSON projection: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
