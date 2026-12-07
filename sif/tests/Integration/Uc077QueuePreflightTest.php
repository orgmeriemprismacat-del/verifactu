<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Tests\Support\{Assert, Fixtures, TestDatabase};

/** Real loopback HTTP and synthetic MySQL. No AEAT/SMTP/hosting connection. */
final class Uc077QueuePreflightTest
{
    private const PATH = '/api/aeat/operations.php';
    private const SECRET = 'uc077-synthetic-loopback-hmac-only';

    public function testHttpPreflightMatchesWorkerHoldsAndEnforcesSignaturesRolesAndReplay(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC077|HTTP|PREFLIGHT']));
        $db->exec("UPDATE fiscal_queue SET STATUS='REVIEW'");
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) { throw new \RuntimeException('Cannot reserve loopback test port'); }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $log = tmpfile(); $process = null;
        if ($log === false || $address === false) { throw new \RuntimeException('Cannot create HTTP test resources'); }
        try {
            $command = $this->phpCommand();
            array_push($command, '-S', $address, '-t', dirname(__DIR__, 2) . '/public');
            $environment = array_replace(getenv(), [
                'SIF_RUNTIME_SECRETS_FILE' => sys_get_temp_dir() . '/uc077-absent-' . bin2hex(random_bytes(8)) . '.ini',
                'SIF_INTERNAL_API_KEY_ID' => 'uc077-local-http',
                'SIF_INTERNAL_API_SECRET' => self::SECRET,
                'SIF_AEAT_READ_ROLES' => 'AEAT_READER',
                'SIF_AEAT_RECONCILE_ROLES' => 'AEAT_RECONCILER',
                'SIF_AEAT_DEAD_LETTER_ALERT' => '5',
                'SIF_AEAT_DUE_ALERT' => '100',
                'SIF_AEAT_STALE_LOCK_SECONDS' => '900',
                'SIF_AEAT_MODE' => 'disabled',
            ]);
            $process = proc_open($command, [0 => ['pipe', 'r'], 1 => $log, 2 => $log], $pipes, null, $environment);
            if (!is_resource($process)) { throw new \RuntimeException('Cannot start loopback HTTP server'); }
            fclose($pipes[0]);
            $deadline = microtime(true) + 5;
            do {
                $connection = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
                if ($connection !== false) { fclose($connection); break; }
                if (microtime(true) > $deadline) { throw new \RuntimeException('HTTP server did not start'); }
                usleep(20000);
            } while (true);

            $body = '{"action":"preflight"}';
            Assert::same(405, $this->request($address, 'GET', '', [])['status']);
            Assert::same(401, $this->request($address, 'POST', $body, [])['status']);
            Assert::same(403, $this->request($address, 'POST', $body, $this->headers($body, 'OTHER_ROLE'))['status']);
            $headers = $this->headers($body, 'AEAT_READER');
            $response = $this->request($address, 'POST', $body, $headers);
            Assert::same(200, $response['status']);
            Assert::same(false, $response['json']['data']['ready']);
            Assert::same(false, $response['json']['data']['checks']['queue_operationally_ready']);
            Assert::same(['AEAT_REVIEW_REQUIRED'], $response['json']['data']['queue_alerts']);
            Assert::same('REVIEW', $response['json']['data']['queue_head']['status']);
            Assert::same(false, array_key_exists('PAYLOAD_JSON', $response['json']['data']['queue_head']));
            Assert::same(409, $this->request($address, 'POST', $body, $headers)['status']);
            Assert::same(401, $this->request($address, 'POST', '{"action":"summary"}', $headers)['status']);
            $mutation = '{"action":"reconcile","queue_id":1}';
            Assert::same(403, $this->request($address, 'POST', $mutation, $this->headers($mutation, 'AEAT_READER'))['status']);

            $db->exec("UPDATE fiscal_queue SET STATUS='DEAD_LETTER'");
            $db->exec("INSERT INTO aeat_worker_state (ID, NEXT_SEND_AT) VALUES (1, '9999-12-31 23:59:59') ON DUPLICATE KEY UPDATE NEXT_SEND_AT=VALUES(NEXT_SEND_AT)");
            $response = $this->request($address, 'POST', $body, $this->headers($body, 'AEAT_READER'));
            Assert::same(200, $response['status']);
            Assert::same(['AEAT_DEAD_LETTER_HEAD_BLOCKED', 'AEAT_FLOW_CONTROL_HOLD'], $response['json']['data']['queue_alerts']);
            Assert::same(false, $response['json']['data']['ready']);
            Assert::same('DEAD_LETTER', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT ATTEMPTS FROM fiscal_queue')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM aeat_submission_attempt')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        } finally {
            if (is_resource($process)) { proc_terminate($process); proc_close($process); }
            fclose($log);
        }
    }

    public function testCliPreflightReportsReviewAndRejectsZeroThresholdWithoutFiscalMutation(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC077|CLI|PREFLIGHT']));
        $db->exec("UPDATE fiscal_queue SET STATUS='REVIEW'");
        $result = $this->cli([]);
        Assert::same(false, $result['ready_to_send']);
        Assert::same(['AEAT_REVIEW_REQUIRED'], $result['alerts']);
        Assert::same('REVIEW', $result['queue']['head']['status']);
        $invalid = $this->cli(['SIF_AEAT_DEAD_LETTER_ALERT' => '0']);
        Assert::same(false, $invalid['ready_to_send']);
        Assert::same('DATABASE_OR_SCHEMA_CHECK_FAILED', $invalid['database_error']);
        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT ATTEMPTS FROM fiscal_queue')->fetchColumn());
    }

    private function phpCommand(): array
    {
        $command = [PHP_BINARY];
        $ini = php_ini_loaded_file();
        if (is_string($ini)) { array_push($command, '-c', $ini); }
        return $command;
    }

    private function cli(array $overrides): array
    {
        $command = $this->phpCommand();
        $command[] = dirname(__DIR__, 2) . '/scripts/preflight-aeat-worker.php';
        $environment = array_replace(getenv(), [
            'SIF_AEAT_MODE' => 'disabled', 'SIF_AEAT_DEAD_LETTER_ALERT' => '1',
            'SIF_AEAT_DUE_ALERT' => '100', 'SIF_AEAT_STALE_LOCK_SECONDS' => '900',
        ], $overrides);
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        if (!is_resource($process)) { throw new \RuntimeException('Cannot start preflight CLI'); }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        Assert::same(1, proc_close($process)); // Disabled AEAT is deliberately not ready.
        Assert::same('', $stderr);
        return json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
    }

    private function headers(string $body, string $role): array
    {
        $time = (string) time(); $id = (new UuidGenerator())->generate(); $actor = 'uc077-test-reader';
        $canonical = implode("\n", ['POST', self::PATH, $time, $id, $actor, $role, hash('sha256', $body)]);
        return [
            'X-SIF-Key-Id: uc077-local-http', 'X-SIF-Timestamp: ' . $time,
            'X-SIF-Request-Id: ' . $id, 'X-SIF-Actor-Id: ' . $actor,
            'X-SIF-Actor-Roles: ' . $role, 'X-SIF-Signature: ' . hash_hmac('sha256', $canonical, self::SECRET),
        ];
    }

    private function request(string $address, string $method, string $body, array $headers): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method, 'content' => $body, 'timeout' => 5, 'ignore_errors' => true,
            'follow_location' => 0, 'header' => implode("\r\n", array_merge(['Content-Type: application/json'], $headers)),
        ]]);
        $response = file_get_contents('http://' . $address . self::PATH, false, $context);
        $headers = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? []);
        if (!is_string($response) || preg_match('/^HTTP\/\S+ (\d{3})/', $headers[0] ?? '', $match) !== 1) {
            throw new \RuntimeException('Invalid loopback API response');
        }
        return ['status' => (int) $match[1], 'json' => json_decode($response, true, 512, JSON_THROW_ON_ERROR)];
    }
}
