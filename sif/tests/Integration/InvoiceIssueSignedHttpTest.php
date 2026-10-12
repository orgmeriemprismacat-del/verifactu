<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/** Loopback PHP HTTP server and synthetic local MySQL; no hosting access. */
final class InvoiceIssueSignedHttpTest
{
    private const SECRET = 'synthetic-uc001-http-test-secret';
    private const PATH = '/api/factures/issue.php';

    public function testSignedHttpIssuancePermissionsReplayAndConflict(): void
    {
        $db = TestDatabase::fresh();
        $socket = stream_socket_server('tcp://127.0.0.1:0', $error, $message);
        if ($socket === false) {
            throw new \RuntimeException('Cannot reserve loopback HTTP port');
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $logs = tmpfile();
        if ($logs === false || $address === false) {
            throw new \RuntimeException('Cannot create local HTTP test resources');
        }
        $process = null;
        try {
            $environment = array_replace(getenv(), [
                'SIF_ENV' => 'test',
                'SIF_RUNTIME_SECRETS_FILE' => sys_get_temp_dir() . '/uc001-absent-' . bin2hex(random_bytes(12)) . '.ini',
                'SIF_INTERNAL_API_KEY_ID' => 'uc001-http-fixture',
                'SIF_INTERNAL_API_SECRET' => self::SECRET,
                'SIF_INVOICE_ISSUE_WRITE_ROLES' => 'FACTURACIO',
                'SIF_ISSUER_NIF' => 'G12345678',
                'SIF_ISSUER_NAME' => 'Synthetic test issuer',
            ]);
            $process = proc_open([
                PHP_BINARY, '-S', $address, '-t', dirname(__DIR__, 2) . '/public',
            ], [0 => ['pipe', 'r'], 1 => $logs, 2 => $logs], $pipes,
                dirname(__DIR__, 3), $environment, ['bypass_shell' => true]);
            if (!is_resource($process)) {
                throw new \RuntimeException('Cannot launch loopback HTTP server');
            }
            fclose($pipes[0]);
            $deadline = microtime(true) + 5;
            do {
                $connection = @stream_socket_client('tcp://' . $address, $error, $message, 0.1);
                if ($connection !== false) {
                    fclose($connection);
                    break;
                }
                if (microtime(true) >= $deadline) {
                    throw new \RuntimeException('Loopback HTTP server did not become ready');
                }
                usleep(10000);
            } while (true);

            $body = json_encode(Fixtures::invoicePayload([
                'idempotency_key' => 'UC001|REAL-LOCAL-HTTP|ISSUE',
                'source_channel' => 'INTRANET',
                'created_by' => 'untrusted-browser-actor',
            ]), JSON_THROW_ON_ERROR);
            Assert::same(405, $this->request($address, 'GET', '', [])['status']);
            Assert::same(401, $this->request($address, 'POST', $body, [])['status']);
            Assert::same(403, $this->request($address, 'POST', $body,
                $this->signedHeaders($body, 'LECTURA'))['status']);
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());

            $headers = $this->signedHeaders($body, 'FACTURACIO');
            $first = $this->request($address, 'POST', $body, $headers);
            Assert::same(200, $first['status']);
            Assert::same(false, $first['json']['idempotency_reused']);
            Assert::same('PENDING', $first['json']['status']['pdf']);
            Assert::same(409, $this->request($address, 'POST', $body, $headers)['status']);
            $retry = $this->request($address, 'POST', $body, $this->signedHeaders($body, 'FACTURACIO'));
            Assert::same(200, $retry['status']);
            Assert::same(true, $retry['json']['idempotency_reused']);
            Assert::same($first['json']['uuid_factura'], $retry['json']['uuid_factura']);
            Assert::same($first['json']['num_visible'], $retry['json']['num_visible']);

            $changed = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            $changed['billing']['name'] = 'Changed synthetic recipient';
            $changedBody = json_encode($changed, JSON_THROW_ON_ERROR);
            Assert::same(409, $this->request($address, 'POST', $changedBody,
                $this->signedHeaders($changedBody, 'FACTURACIO'))['status']);
            $native = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            $native['aeat_fields'] = [];
            $nativeBody = json_encode($native, JSON_THROW_ON_ERROR);
            Assert::same(422, $this->request($address, 'POST', $nativeBody,
                $this->signedHeaders($nativeBody, 'FACTURACIO'))['status']);
            foreach (['factura', 'factura_registres', 'fiscal_queue', 'document_job'] as $table) {
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
            }
            Assert::same('uc001-http-actor', $db->query('SELECT CREATED_BY FROM factura LIMIT 1')->fetchColumn());
        } finally {
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
            fclose($logs);
        }
    }

    private function signedHeaders(string $body, string $roles): array
    {
        $timestamp = (string) time();
        $requestId = (new UuidGenerator())->generate();
        $actor = 'uc001-http-actor';
        $canonical = implode("\n", ['POST', self::PATH, $timestamp, $requestId,
            $actor, $roles, hash('sha256', $body)]);
        return [
            'X-SIF-Key-Id: uc001-http-fixture', 'X-SIF-Timestamp: ' . $timestamp,
            'X-SIF-Request-Id: ' . $requestId, 'X-SIF-Actor-Id: ' . $actor,
            'X-SIF-Actor-Roles: ' . $roles,
            'X-SIF-Signature: ' . hash_hmac('sha256', $canonical, self::SECRET),
        ];
    }

    private function request(string $address, string $method, string $body, array $headers): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method, 'content' => $body, 'timeout' => 5,
            'ignore_errors' => true, 'follow_location' => 0,
            'header' => implode("\r\n", array_merge(['Content-Type: application/json'], $headers)),
        ]]);
        $response = file_get_contents('http://' . $address . self::PATH, false, $context);
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? http_get_last_response_headers() : ($http_response_header ?? null);
        if ($response === false || !is_array($responseHeaders)
            || preg_match('/^HTTP\/\S+ (\d{3})/', $responseHeaders[0] ?? '', $match) !== 1) {
            throw new \RuntimeException('Invalid loopback HTTP response');
        }
        return ['status' => (int) $match[1], 'json' => json_decode($response, true, 512, JSON_THROW_ON_ERROR)];
    }
}
