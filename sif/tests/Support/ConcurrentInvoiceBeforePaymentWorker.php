<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Tests\Integration\IssueInvoiceTest;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(2);
}

$barrierDir = (string) ($argv[1] ?? '');
$worker = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($argv[2] ?? 'worker')) ?: 'worker';
$sourceId = isset($argv[3]) ? (int) $argv[3] : 0;
$idempotencyKey = trim((string) ($argv[4] ?? ''));
$holdTransaction = ((string) ($argv[5] ?? '0')) === '1';

if ($barrierDir === '' || $sourceId <= 0 || $idempotencyKey === '') {
    fwrite(STDERR, "Invalid UC-004 concurrency worker arguments\n");
    exit(2);
}

try {
    $db = TestDatabase::connect();

    if (!is_dir($barrierDir) && !mkdir($barrierDir, 0700, true) && !is_dir($barrierDir)) {
        throw new RuntimeException('Could not create UC-004 concurrency barrier');
    }

    file_put_contents($barrierDir . '/started-' . $worker, (string) getmypid());

    $payload = (new InvoiceBeforePaymentPayloadBuilder())->build(
        Fixtures::invoicePayload([
            'idempotency_key' => $idempotencyKey,
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => $sourceId,
                'relation_type' => 'ORIGIN',
            ]],
            'lines' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => $sourceId,
            ]],
        ])
    );

    $beforeCommit = null;
    if ($holdTransaction) {
        $beforeCommit = static function () use ($barrierDir, $worker): void {
            file_put_contents($barrierDir . '/locked-' . $worker, (string) getmypid());

            $deadline = microtime(true) + 10;
            while (!is_file($barrierDir . '/release-' . $worker)) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('UC-004 concurrency lock hold timed out');
                }
                usleep(10000);
            }
        };
    }

    try {
        $result = IssueInvoiceTest::serviceFor($db)->issueInvoice($payload, $beforeCommit);

        echo json_encode([
            'ok' => true,
            'worker' => $worker,
            'uuid_factura' => (string) $result['uuid_factura'],
            'num_visible' => (string) $result['num_visible'],
            'idempotency_reused' => (bool) ($result['idempotency_reused'] ?? false),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    } catch (SifException $exception) {
        echo json_encode([
            'ok' => false,
            'worker' => $worker,
            'code' => (int) $exception->getCode(),
            'error' => $exception->getMessage(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    }

    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class . ': ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
