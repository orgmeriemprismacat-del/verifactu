<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Aeat\SerialWorker;
use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Tests\Support\{Assert, Fixtures, TestDatabase};

final class Uc077WorkerConcurrencyTest
{
    public function testKilledWorkerRetainsUncertainAttemptAndNeverResendsOnRecovery(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC077|PROCESS-CRASH']));
        $original = $db->query('SELECT PAYLOAD_JSON FROM fiscal_queue')->fetchColumn();
        $directory = (getenv('SIF_TEST_WORK_ROOT') ?: sys_get_temp_dir()) . '/uc077-concurrency-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0700)) { throw new \RuntimeException('Cannot create crash fixture'); }
        $child = null;
        try {
            $child = $this->start($directory);
            $deadline = microtime(true) + 10;
            while (!is_file($directory . '/transport-started')) {
                if (microtime(true) > $deadline) { throw new \RuntimeException('Worker did not reach crash barrier'); }
                usleep(20000);
            }
            // Fake remote delivery has started; kill the real PHP process before
            // any response/local completion. No SOAP request is sent by this test.
            proc_terminate($child['process'], 9);
            $deadline = microtime(true) + 5;
            while (proc_get_status($child['process'])['running']) {
                if (microtime(true) > $deadline) { throw new \RuntimeException('Crash worker did not terminate'); }
                usleep(20000);
            }
            foreach ($child['pipes'] as $pipe) { fclose($pipe); }
            proc_close($child['process']);
            $child['process'] = null;
            Assert::same('PROCESSING', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same('STARTED', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
            Assert::same('9999-12-31 23:59:59', $db->query('SELECT NEXT_SEND_AT FROM aeat_worker_state')->fetchColumn());
            $db->exec('UPDATE fiscal_queue SET LOCKED_AT=DATE_SUB(NOW(), INTERVAL 1000 SECOND)');
            $transport = new class implements AeatTransport {
                public int $calls = 0;
                public function send(array $payload): array { ++$this->calls; throw new \LogicException('Must not resend'); }
            };
            $worker = new SerialWorker($db, $transport);
            Assert::same('HEAD_REQUIRES_REVIEW', $worker->runOnce(true)['reason']);
            Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same('UNCERTAIN', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
            Assert::same($original, $db->query('SELECT PAYLOAD_JSON FROM fiscal_queue')->fetchColumn());
            Assert::same('HEAD_REQUIRES_REVIEW', $worker->runOnce()['reason']);
            Assert::same(0, $transport->calls);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM aeat_submission_attempt')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
            Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'")->fetchColumn());
        } finally {
            if ($child !== null && is_resource($child['process'])) {
                proc_terminate($child['process'], 9);
                foreach ($child['pipes'] as $pipe) { if (is_resource($pipe)) fclose($pipe); }
                proc_close($child['process']);
            }
            foreach (glob($directory . '/*') ?: [] as $file) { unlink($file); }
            rmdir($directory);
        }
    }

    public function testTwoProcessesPermitOnlyOneTransportAndOnePersistentAttempt(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC077|CONCURRENT']));
        $root = getenv('SIF_TEST_WORK_ROOT') ?: sys_get_temp_dir();
        $directory = $root . '/uc077-concurrency-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0700)) {
            throw new \RuntimeException('Cannot create synthetic concurrency fixture');
        }
        $children = [];
        try {
            $children[] = $this->start($directory);
            $deadline = microtime(true) + 10;
            while (!is_file($directory . '/transport-started')) {
                if (microtime(true) > $deadline) {
                    throw new \RuntimeException('First worker did not reach synthetic transport');
                }
                usleep(20000);
            }
            $children[] = $this->start($directory);
            $second = $this->collect($children[1]);
            Assert::same('WORKER_BUSY', $second['reason']);
            Assert::same(false, $second['processed']);
            file_put_contents($directory . '/release-transport', 'release');
            $first = $this->collect($children[0]);
            Assert::same('ACCEPTED', $first['aeat_status']);
            Assert::same(1, (int) $db->query('SELECT ATTEMPTS FROM fiscal_queue')->fetchColumn());
            Assert::same('SENT', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM aeat_submission_attempt')->fetchColumn());
            Assert::same('ACCEPTED', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        } finally {
            foreach ($children as &$child) {
                if (is_resource($child['process'])) {
                    proc_terminate($child['process']);
                    foreach ($child['pipes'] as $pipe) { if (is_resource($pipe)) fclose($pipe); }
                    proc_close($child['process']);
                }
            }
            foreach (glob($directory . '/*') ?: [] as $file) { unlink($file); }
            rmdir($directory);
        }
    }

    private function start(string $directory): array
    {
        $command = [PHP_BINARY];
        $ini = php_ini_loaded_file();
        if (is_string($ini)) { array_push($command, '-c', $ini); }
        array_push($command, dirname(__DIR__) . '/Support/Uc077ConcurrentAeatWorker.php', $directory);
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) { throw new \RuntimeException('Cannot start test worker'); }
        fclose($pipes[0]);
        unset($pipes[0]);
        foreach ($pipes as $pipe) { stream_set_blocking($pipe, false); }
        return ['process' => $process, 'pipes' => $pipes];
    }

    private function collect(array &$child): array
    {
        $stdout = ''; $stderr = ''; $deadline = microtime(true) + 20;
        do {
            $stdout .= stream_get_contents($child['pipes'][1]);
            $stderr .= stream_get_contents($child['pipes'][2]);
            $status = proc_get_status($child['process']);
            if (!$status['running']) { break; }
            if (microtime(true) > $deadline) { throw new \RuntimeException('Test worker did not exit'); }
            usleep(20000);
        } while (true);
        foreach ($child['pipes'] as $pipe) { fclose($pipe); }
        proc_close($child['process']);
        $child['process'] = null;
        Assert::same(0, $status['exitcode']);
        if ($stderr !== '') { throw new \RuntimeException('Test worker stderr: ' . $stderr); }
        $result = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        return $result;
    }
}
