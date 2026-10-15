<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Service/RedsysWorkerResultClassifier.php';

use Prisma\Sif\Service\RedsysWorkerResultClassifier;

$classifier = new RedsysWorkerResultClassifier();
$passed = 0;
$failed = 0;

$valid = [
    'success without explicit status' => [
        ['ok' => true, 'uuid_factura' => 'invoice-1', 'uuid_payment' => 'payment-1'],
        'PROCESSED',
    ],
    'success with explicit processed status' => [
        ['ok' => true, 'status' => 'PROCESSED', 'uuid_factura' => 'invoice-1', 'uuid_payment' => 'payment-1'],
        'PROCESSED',
    ],
    'retry is counted only as retry' => [
        ['ok' => false, 'status' => 'RETRY'],
        'RETRY',
    ],
    'incident is counted only as incident' => [
        ['ok' => false, 'status' => 'INCIDENT', 'incident_id' => 4],
        'INCIDENT',
    ],
];

foreach ($valid as $name => [$result, $expected]) {
    try {
        $actual = $classifier->classify($result);
        if ($actual !== $expected) {
            throw new RuntimeException("expected {$expected}, got {$actual}");
        }
        echo 'PASS ', $name, PHP_EOL;
        ++$passed;
    } catch (Throwable $exception) {
        echo 'FAIL ', $name, ': ', $exception->getMessage(), PHP_EOL;
        ++$failed;
    }
}

$invalid = [
    'missing ok is not processed' => ['uuid_factura' => 'invoice-1', 'uuid_payment' => 'payment-1'],
    'ok false without status is not processed' => ['ok' => false, 'uuid_factura' => 'invoice-1', 'uuid_payment' => 'payment-1'],
    'success missing invoice uuid is not processed' => ['ok' => true, 'uuid_payment' => 'payment-1'],
    'success missing payment uuid is not processed' => ['ok' => true, 'uuid_factura' => 'invoice-1'],
    'unknown status is rejected' => ['ok' => true, 'status' => 'DONE', 'uuid_factura' => 'invoice-1', 'uuid_payment' => 'payment-1'],
    'retry with ok true is rejected' => ['ok' => true, 'status' => 'RETRY'],
    'incident without ok false is rejected' => ['status' => 'INCIDENT'],
    'lowercase terminal status is rejected' => ['ok' => false, 'status' => 'retry'],
];

foreach ($invalid as $name => $result) {
    try {
        $classifier->classify($result);
        echo 'FAIL ', $name, ': expected rejection', PHP_EOL;
        ++$failed;
    } catch (UnexpectedValueException) {
        echo 'PASS ', $name, PHP_EOL;
        ++$passed;
    } catch (Throwable $exception) {
        echo 'FAIL ', $name, ': wrong exception ', $exception::class, PHP_EOL;
        ++$failed;
    }
}

echo "UC-003 result classifier: {$passed} passed, {$failed} failed", PHP_EOL;
exit($failed === 0 && $passed === 12 ? 0 : 1);
