<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

use Prisma\Sif\Domain\UuidGenerator;

/** Loopback server with synthetic HMAC credentials; never contacts a bank. */
final class PaymentApiHttpServer
{
    private const KEY = 'uc086-payment-api-test';
    private const SECRET = 'uc086-payment-api-synthetic-secret';

    private function __construct(private string $address) {}

    public static function run(callable $operation, array $environment = []): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $code, $error);
        if (!is_resource($socket)) { throw new \RuntimeException('Could not reserve test HTTP port'); }
        $address = stream_socket_get_name($socket, false); fclose($socket);
        $environment = array_merge(getenv(), [
            'SIF_INTERNAL_API_KEY_ID' => self::KEY, 'SIF_INTERNAL_API_SECRET' => self::SECRET,
            'SIF_PAYMENT_WRITE_ROLES' => 'FACTURACIO', 'SIF_PAYMENT_RECONCILE_ROLES' => 'FACTURACIO',
            'SIF_UC002_ORDINARY_CORE_ENABLED' => '0',
        ], $environment);
        $process = proc_open([PHP_BINARY, '-S', $address, '-t', dirname(__DIR__, 2) . '/public'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        if (!is_resource($process)) { throw new \RuntimeException('Could not start test HTTP server'); }
        fclose($pipes[0]);
        try {
            $ready = false;
            for ($i = 0; $i < 100; $i++) {
                $probe = @stream_socket_client('tcp://' . $address, $code, $error, 0.1);
                if (is_resource($probe)) { fclose($probe); $ready = true; break; }
                usleep(25000);
            }
            if (!$ready) { throw new \RuntimeException('Test HTTP server unavailable'); }
            $operation(new self($address));
        } finally {
            proc_terminate($process);
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            proc_close($process);
        }
    }

    public function post(string $path, array|string $payload, string $role = 'FACTURACIO', bool $signed = true): array
    {
        $body = is_string($payload) ? $payload : json_encode($payload, JSON_THROW_ON_ERROR);
        $requestId = (new UuidGenerator())->generate(); $timestamp = (string) time();
        $canonical = implode("\n", ['POST', $path, $timestamp, $requestId, 'uc086-api-actor', $role, hash('sha256', $body)]);
        $signature = $signed ? hash_hmac('sha256', $canonical, self::SECRET) : str_repeat('0', 64);
        $context = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true,
            'timeout' => 10, 'content' => $body, 'header' => implode("\r\n", [
                'Content-Type: application/json', 'X-SIF-Key-Id: ' . self::KEY,
                'X-SIF-Timestamp: ' . $timestamp, 'X-SIF-Request-Id: ' . $requestId,
                'X-SIF-Actor-Id: uc086-api-actor', 'X-SIF-Actor-Roles: ' . $role,
                'X-SIF-Signature: ' . $signature])]]);
        $raw = file_get_contents('http://' . $this->address . $path, false, $context);
        if (!is_string($raw)) { throw new \RuntimeException('Test HTTP request failed'); }
        preg_match('/\s([0-9]{3})\s/', $http_response_header[0] ?? '', $match);
        return [(int) ($match[1] ?? 0), json_decode($raw, true, 512, JSON_THROW_ON_ERROR)];
    }
}
