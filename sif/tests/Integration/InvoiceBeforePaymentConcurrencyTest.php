<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InvoiceBeforePaymentConcurrencyTest
{
    public function testConcurrentDifferentKeysCannotCoverSameInscriptionTwice(): void
    {
        $db = TestDatabase::fresh();
        $barrier = $this->barrier();
        $processes = [];

        try {
            $processes['a'] = $this->startWorker(
                $barrier,
                'a',
                9901,
                'INTRANET|FACTURA_ABANS_COBRAR|CONCURRENT:A',
                true
            );
            $this->waitFor($barrier . '/locked-a', 'first UC-004 worker did not hold transaction');

            $processes['b'] = $this->startWorker(
                $barrier,
                'b',
                9901,
                'INTRANET|FACTURA_ABANS_COBRAR|CONCURRENT:B',
                false
            );
            $this->waitFor($barrier . '/started-b', 'second UC-004 worker did not start');

            usleep(200000);
            touch($barrier . '/release-a');

            $a = $this->finishWorker('a', $processes['a']);
            $b = $this->finishWorker('b', $processes['b']);

            Assert::same(true, $a['ok']);
            Assert::same(false, $b['ok']);
            Assert::same(409, (int) ($b['code'] ?? 0));

            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(
                1,
                (int) $db->query('SELECT COUNT(*) FROM invoice_before_payment_coverage')->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query(
                    "SELECT LAST_NUM FROM fiscal_sequence WHERE TIPUS_SERIE='A' AND ANY_FACT=2026"
                )->fetchColumn()
            );
        } finally {
            $this->cleanup($barrier, $processes);
        }
    }

    public function testConcurrentSameKeyReusesSingleUc004Invoice(): void
    {
        $db = TestDatabase::fresh();
        $barrier = $this->barrier();
        $processes = [];
        $key = 'INTRANET|FACTURA_ABANS_COBRAR|CONCURRENT:SAME';

        try {
            $processes['a'] = $this->startWorker($barrier, 'a', 9902, $key, true);
            $this->waitFor($barrier . '/locked-a', 'first UC-004 retry worker did not hold transaction');

            $processes['b'] = $this->startWorker($barrier, 'b', 9902, $key, false);
            $this->waitFor($barrier . '/started-b', 'second UC-004 retry worker did not start');

            usleep(200000);
            touch($barrier . '/release-a');

            $a = $this->finishWorker('a', $processes['a']);
            $b = $this->finishWorker('b', $processes['b']);

            Assert::same(true, $a['ok']);
            Assert::same(true, $b['ok']);
            Assert::same($a['uuid_factura'], $b['uuid_factura']);

            $reuse = [(bool) $a['idempotency_reused'], (bool) $b['idempotency_reused']];
            sort($reuse);
            Assert::same([false, true], $reuse);

            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(
                1,
                (int) $db->query('SELECT COUNT(*) FROM invoice_before_payment_coverage')->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query(
                    "SELECT LAST_NUM FROM fiscal_sequence WHERE TIPUS_SERIE='A' AND ANY_FACT=2026"
                )->fetchColumn()
            );
        } finally {
            $this->cleanup($barrier, $processes);
        }
    }

    private function barrier(): string
    {
        $barrier = sys_get_temp_dir() . '/uc004-' . bin2hex(random_bytes(8));
        if (!mkdir($barrier, 0700, true) && !is_dir($barrier)) {
            throw new \RuntimeException('Could not create UC-004 concurrency barrier');
        }

        return $barrier;
    }

    private function startWorker(
        string $barrier,
        string $name,
        int $sourceId,
        string $idempotencyKey,
        bool $holdTransaction
    ): array {
        $command = [
            PHP_BINARY,
            dirname(__DIR__) . '/Support/ConcurrentInvoiceBeforePaymentWorker.php',
            $barrier,
            $name,
            (string) $sourceId,
            $idempotencyKey,
            $holdTransaction ? '1' : '0',
        ];

        $pipes = [];
        $process = proc_open(
            $command,
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            dirname(__DIR__, 3),
            getenv(),
            ['bypass_shell' => true]
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Could not start UC-004 concurrency worker ' . $name);
        }
        fclose($pipes[0]);

        return ['process' => $process, 'pipes' => $pipes];
    }

    private function finishWorker(string $name, array $entry): array
    {
        $stdout = trim((string) stream_get_contents($entry['pipes'][1]));
        $stderr = trim((string) stream_get_contents($entry['pipes'][2]));
        fclose($entry['pipes'][1]);
        fclose($entry['pipes'][2]);

        $exitCode = proc_close($entry['process']);
        if ($exitCode !== 0) {
            Assert::fail('UC-004 concurrency worker ' . $name . ' failed: ' . $stderr);
        }

        $payload = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($payload)) {
            Assert::fail('UC-004 concurrency worker returned invalid JSON');
        }

        return $payload;
    }

    private function waitFor(string $path, string $message): void
    {
        $deadline = microtime(true) + 10;
        while (!is_file($path)) {
            if (microtime(true) >= $deadline) {
                throw new \RuntimeException($message);
            }
            usleep(10000);
        }
    }

    private function cleanup(string $barrier, array $processes): void
    {
        foreach ($processes as $entry) {
            if (is_resource($entry['process'])) {
                @proc_terminate($entry['process']);
            }
            foreach ($entry['pipes'] as $pipe) {
                if (is_resource($pipe)) {
                    @fclose($pipe);
                }
            }
        }
        foreach (glob($barrier . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($barrier);
    }
}
