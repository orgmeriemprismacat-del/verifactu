<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RecipientScopedCheckoutFixture as Fixture;
use Prisma\Sif\Tests\Support\TestDatabase;

/** Actual loopback HTTP/HMAC, authoritative synthetic WEB reads and MySQL. */
final class RecipientScopedSignedHttpTest
{
    private const KEY = 'uc088-http-synthetic';
    private const SECRET = 'synthetic-uc088-http-secret-with-no-external-account';

    public function testSignedScopeIntentStatusAndBankWorkerShareOneFrozenSelection(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            [$legacyName, $legacyDsn] = $this->legacy($db);
            $socket = stream_socket_server('tcp://127.0.0.1:0', $number, $message);
            if ($socket === false) throw new \RuntimeException('Cannot reserve isolated HTTP port');
            $address = stream_socket_get_name($socket, false); fclose($socket);
            $logs = tmpfile(); $process = null;
            if (!is_string($address) || $logs === false) throw new \RuntimeException('Cannot create local HTTP resources');
            try {
                $environment = array_replace(getenv(), [
                    'SIF_ENV' => 'test', 'SIF_UC088_RECIPIENT_PAYMENTS_ENABLED' => '1',
                    'PRISMA_UC130_ENABLED' => '0',
                    'SIF_LEGACY_DB_DSN' => $legacyDsn,
                    'SIF_LEGACY_DB_USER' => (string) getenv('SIF_DB_USER'),
                    'SIF_LEGACY_DB_PASSWORD' => (string) getenv('SIF_DB_PASSWORD'),
                    'SIF_RUNTIME_SECRETS_FILE' => sys_get_temp_dir() . '/uc088-nonexistent-' . bin2hex(random_bytes(8)) . '.ini',
                    'SIF_INTERNAL_API_KEY_ID' => self::KEY, 'SIF_INTERNAL_API_SECRET' => self::SECRET,
                ]);
                $process = proc_open([PHP_BINARY, '-S', $address, '-t', dirname(__DIR__, 2) . '/public'],
                    [0 => ['pipe', 'r'], 1 => $logs, 2 => $logs], $pipes, dirname(__DIR__, 3), $environment);
                if (!is_resource($process)) throw new \RuntimeException('Cannot start loopback HTTP server');
                fclose($pipes[0]);
                $deadline = microtime(true) + 5;
                do {
                    $connection = @stream_socket_client('tcp://' . $address, $number, $message, 0.1);
                    if ($connection !== false) { fclose($connection); break; }
                    if (microtime(true) > $deadline) throw new \RuntimeException('HTTP server did not become ready');
                    usleep(10000);
                } while (true);

                $scopeBody = json_encode(['source_type' => 'GRUP', 'idpag' => 950], JSON_THROW_ON_ERROR);
                Assert::same(405, $this->request($address, 'scope', 'GET', '', [])['status']);
                Assert::same(401, $this->request($address, 'scope', 'POST', $scopeBody, [])['status']);
                Assert::same(403, $this->request($address, 'scope', 'POST', $scopeBody,
                    $this->headers('scope', $scopeBody, 'LECTURA'))['status']);
                Assert::same(413, $this->request($address, 'scope', 'POST', str_repeat('x', 4097), [])['status']);
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());

                $bad = json_encode(['source_type' => 'GRUP', 'idpag' => 950, 'snapshot' => []], JSON_THROW_ON_ERROR);
                Assert::same(422, $this->request($address, 'scope', 'POST', $bad, $this->headers('scope', $bad))['status']);
                Assert::same(401, $this->request($address, 'scope', 'POST', $scopeBody,
                    $this->headers('intent', $scopeBody))['status']);
                $headers = $this->headers('scope', $scopeBody);
                $scope = $this->request($address, 'scope', 'POST', $scopeBody, $headers);
                Assert::same(200, $scope['status']);
                Assert::same(true, $scope['json']['ok']);
                Assert::same(2, count($scope['json']['scope']['lines']));
                Assert::same('200.00', $scope['json']['scope']['total_amount']);
                Assert::same(409, $this->request($address, 'scope', 'POST', $scopeBody, $headers)['status']);
                $hash = $scope['json']['scope']['scope_sha256'];
                $input = [
                    'source_type' => 'GRUP', 'idpag' => 950,
                    'requested_amount' => '120.00', 'selected_inscription_ids' => [751],
                    'request_key' => hash('sha256', 'UC088|SIGNED-HTTP'), 'terminal' => '1',
                    'billing_confirmation' => [
                        'billing' => Fixture::billing(),
                        'payer' => ['name' => 'Pagador de prova independent', 'document' => '44444444G', 'source' => 'PAY_CHECKOUT_DECLARED'],
                        'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
                        'recipient_payment_scope' => [
                            'source_type' => 'GRUP', 'idpag' => 950, 'recipient_key' => 'NIF:12345678Z',
                            'receipt_amount' => '120.00', 'inscription_ids' => [751], 'snapshot_sha256' => $hash,
                        ],
                    ],
                ];
                $body = json_encode($input, JSON_THROW_ON_ERROR);
                $created = $this->request($address, 'intent', 'POST', $body, $this->headers('intent', $body));
                Assert::same(200, $created['status']);
                $intent = $created['json']['intent'];
                Assert::same('120.00', $intent['expected_amount']);
                Assert::same([751], $intent['selected_inscription_ids']);
                $replayed = $this->request($address, 'intent', 'POST', $body, $this->headers('intent', $body));
                Assert::same(200, $replayed['status']);
                Assert::same($intent['ds_order'], $replayed['json']['intent']['ds_order']);
                $statusInput = ['source_type' => 'GRUP', 'idpag' => 950, 'ds_order' => $intent['ds_order'], 'uuid_intent' => $intent['uuid_intent']];
                $read = function (array $selector) use ($address): array {
                    $raw = json_encode($selector, JSON_THROW_ON_ERROR);
                    return $this->request($address, 'status', 'POST', $raw, $this->headers('status', $raw));
                };
                Assert::same('PENDING', $read($statusInput)['json']['payment']['status']);
                Fixture::approvedReceipt($db, $intent['ds_order'], 950, '120.00');
                Assert::same('PROCESSING', $read($statusInput)['json']['payment']['status']);
                Fixture::runWorker($db, $intent['ds_order']);
                $confirmed = $read($statusInput);
                Assert::same(200, $confirmed['status']);
                Assert::same('CONFIRMED', $confirmed['json']['payment']['status']);
                Assert::same('COMPLETE', $confirmed['json']['payment']['projection_status']);
                Assert::same(1, $confirmed['json']['payment']['invoice_count']);
                Assert::same(false, str_contains(json_encode($confirmed['json'], JSON_THROW_ON_ERROR), '@example.test'));
                $other = $statusInput; $other['idpag'] = 951;
                Assert::same(404, $read($other)['status']);
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            } finally {
                if (is_resource($process)) { proc_terminate($process); proc_close($process); }
                fclose($logs);
                $db->exec('DROP DATABASE `' . $legacyName . '`');
            }
        });
    }

    public function legacy(\PDO $sif): array
    {
        $name = 'sif_test_uc088_http_' . bin2hex(random_bytes(4));
        $sif->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $dsn = preg_replace('/dbname=[^;]+/', 'dbname=' . $name, (string) getenv('SIF_DB_DSN'));
        $db = new \PDO($dsn, (string) getenv('SIF_DB_USER'), (string) getenv('SIF_DB_PASSWORD'), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE inscripcions(ID BIGINT PRIMARY KEY,IDPAG BIGINT,`ANY` INT,MES VARCHAR(16),CURS VARCHAR(64),`Grup` VARCHAR(10),TIPUS_INSC VARCHAR(2),NOM VARCHAR(80),COGNOMS VARCHAR(80),DNI VARCHAR(30),CORREU VARCHAR(180),FACTURA_RELACIONADA BIGINT,A_PAGAR DECIMAL(12,2),`INSC CURS` VARCHAR(2),PAGAMENT DECIMAL(12,2),FRACCIO INT,FRACCIONAT INT,pag_observacions TEXT) ENGINE=InnoDB');
        $db->exec("INSERT INTO inscripcions VALUES
            (751,950,2026,'06','COM','A','G','Anna','Participant de prova','11111111A','anna@example.test',NULL,120,'0',0,0,0,NULL),
            (752,950,2026,'06','COM','A','G','Biel','Participant de prova','22222222B','biel@example.test',NULL,80,'0',0,0,0,NULL)");
        $db->exec('CREATE TABLE respGrups(IDPAG BIGINT PRIMARY KEY,NOM VARCHAR(80),COGNOMS VARCHAR(80),DNI VARCHAR(30),CORREU VARCHAR(180),ADRECA VARCHAR(180),Codi_Postal VARCHAR(20),Poblacio VARCHAR(80)) ENGINE=InnoDB');
        $db->exec("INSERT INTO respGrups VALUES(950,'Responsable de prova','Grup','44444444G','responsable@example.test','Carrer Prova 4','08004','Barcelona')");
        $db->exec('CREATE TABLE curs(`ANY` INT,MES VARCHAR(16),CURS VARCHAR(64),NOM_CURS VARCHAR(180),DATAI DATE,DATAF DATE,HORES INT) ENGINE=InnoDB');
        $db->exec("INSERT INTO curs VALUES(2026,'06','COM','Curs sintetic de prova','2026-06-10','2026-06-20',12)");
        return [$name, $dsn];
    }

    private function headers(string $action, string $body, string $roles = 'PAYMENT_CHANNEL'): array
    {
        $timestamp = (string) time(); $id = (new UuidGenerator())->generate();
        $actor = 'uc088-synthetic-http-actor';
        $canonical = implode("\n", ['POST', '/api/redsys/recipient-' . $action . '.php', $timestamp,
            $id, $actor, $roles, hash('sha256', $body)]);
        return ['X-SIF-Key-Id: ' . self::KEY, 'X-SIF-Timestamp: ' . $timestamp,
            'X-SIF-Request-Id: ' . $id, 'X-SIF-Actor-Id: ' . $actor,
            'X-SIF-Actor-Roles: ' . $roles, 'X-SIF-Signature: ' . hash_hmac('sha256', $canonical, self::SECRET)];
    }

    private function request(string $address, string $action, string $method, string $body, array $headers): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method, 'content' => $body, 'timeout' => 8, 'ignore_errors' => true,
            'follow_location' => 0, 'header' => implode("\r\n", array_merge(['Content-Type: application/json'], $headers)),
        ]]);
        $response = file_get_contents('http://' . $address . '/api/redsys/recipient-' . $action . '.php', false, $context);
        $responseHeaders = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? null);
        if (!is_string($response) || !is_array($responseHeaders)
            || preg_match('/^HTTP\/\S+ (\d{3})/', $responseHeaders[0] ?? '', $match) !== 1) throw new \RuntimeException('Invalid local HTTP response');
        return ['status' => (int) $match[1], 'json' => json_decode($response, true, 512, JSON_THROW_ON_ERROR)];
    }
}
