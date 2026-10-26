<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

/** Loopback HTTP + real HMAC + real MySQL; synthetic TPV rows, no bank calls. */
final class PaymentAuditHttpTest
{
    public function testTpvHttpAuthorizationValidationAndReplayAreAudited(): void
    {
        $db = TestDatabase::fresh();
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $error);
        if (!is_resource($socket)) { throw new \RuntimeException('Could not reserve HTTP port'); }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $environment = array_merge(getenv(), [
            'SIF_INTERNAL_API_KEY_ID' => 'uc086-synthetic-key',
            'SIF_INTERNAL_API_SECRET' => 'uc086-synthetic-secret-only-for-local-tests',
            'SIF_PAYMENT_RECONCILE_ROLES' => 'FACTURACIO',
        ]);
        $process = proc_open([PHP_BINARY, '-S', $address, '-t', dirname(__DIR__, 2) . '/public'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        if (!is_resource($process)) { throw new \RuntimeException('Could not start HTTP test server'); }
        fclose($pipes[0]);
        try {
            $ready = false;
            for ($i = 0; $i < 100; $i++) {
                $probe = @stream_socket_client('tcp://' . $address, $code, $message, 0.1);
                if (is_resource($probe)) { fclose($probe); $ready = true; break; }
                usleep(25000);
            }
            if (!$ready) { throw new \RuntimeException('HTTP test server unavailable'); }
            $body = json_encode(['action' => 'reconcile_tpv_file', 'input_hash' => str_repeat('a', 64),
                'idempotency_key' => str_repeat('K', 140), 'correlation_id' => 'uc086-http',
                'rows' => [['ds_order' => '063000000401', 'amount' => '80.00', 'movement_type' => 'CHARGE']]], JSON_THROW_ON_ERROR);
            [$status] = $this->post($address, $body, 'SUPORT');
            Assert::same(403, $status);
            Assert::same(['REQUESTED', 'REJECTED'], $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN));
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM reconciliation_run')->fetchColumn());
            [$status, $first] = $this->post($address, $body, 'FACTURACIO');
            Assert::same(200, $status);
            Assert::same(false, $first['idempotency_reused']);
            [$status, $replay] = $this->post($address, $body, 'FACTURACIO');
            Assert::same(200, $status);
            Assert::same(true, $replay['idempotency_reused']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM reconciliation_run')->fetchColumn());
            Assert::same('REUSED', $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID DESC LIMIT 1')->fetchColumn());
            [$status] = $this->post($address, '{broken', 'FACTURACIO');
            Assert::same(422, $status);
            Assert::same('REJECTED', $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID DESC LIMIT 1')->fetchColumn());
            $before = (int) $db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn();
            [$status] = $this->post($address, $body, 'FACTURACIO', false);
            Assert::same(401, $status);
            Assert::same($before, (int) $db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        } finally {
            proc_terminate($process);
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            proc_close($process);
        }
    }

    private function post(string $address, string $body, string $role, bool $signed = true): array
    {
        $path = '/api/payments/reconcile.php';
        $requestId = (new UuidGenerator())->generate();
        $timestamp = (string) time();
        $canonical = implode("\n", ['POST', $path, $timestamp, $requestId, 'uc086-http-actor', $role, hash('sha256', $body)]);
        $signature = $signed ? hash_hmac('sha256', $canonical, 'uc086-synthetic-secret-only-for-local-tests') : str_repeat('0', 64);
        $context = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true,
            'timeout' => 10, 'content' => $body, 'header' => implode("\r\n", [
                'Content-Type: application/json', 'X-SIF-Key-Id: uc086-synthetic-key',
                'X-SIF-Timestamp: ' . $timestamp, 'X-SIF-Request-Id: ' . $requestId,
                'X-SIF-Actor-Id: uc086-http-actor', 'X-SIF-Actor-Roles: ' . $role,
                'X-SIF-Signature: ' . $signature])]]);
        $raw = file_get_contents('http://' . $address . $path, false, $context);
        if (!is_string($raw)) { throw new \RuntimeException('HTTP test request failed'); }
        preg_match('/\s([0-9]{3})\s/', $http_response_header[0] ?? '', $match);
        return [(int) ($match[1] ?? 0), json_decode($raw, true, 512, JSON_THROW_ON_ERROR)];
    }
}
