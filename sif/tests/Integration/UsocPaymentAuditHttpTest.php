<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/** Real HMAC/HTTP and MySQL; no legacy connection, bank, or external service. */
final class UsocPaymentAuditHttpTest
{
    public function testEntityPaymentDenialValidationReplayAndConflictHaveExactPairs(): void
    {
        $db = TestDatabase::fresh();
        $uuidInvoice = $this->case($db);
        $this->withServer(function (string $address) use ($db, $uuidInvoice): void {
            $payload = $this->payment($uuidInvoice);
            [$status] = $this->post($address, $payload, 'SUPORT');
            Assert::same(403, $status);
            Assert::same(['REQUESTED', 'REJECTED'], $this->results($db));
            [$status] = $this->post($address, ['action' => 'register_entity_payment'], 'FACTURACIO');
            Assert::same(422, $status);
            Assert::same(['REQUESTED', 'REJECTED', 'REQUESTED', 'REJECTED'], $this->results($db));
            Assert::same(0, $this->countPayments($db));
            $outside = $payload;
            $outside['uuid_entity_invoice'] = (new UuidGenerator())->generate();
            [$status] = $this->post($address, $outside, 'FACTURACIO');
            Assert::same(409, $status);
            Assert::same(0, $this->countPayments($db));
            [$status, $first] = $this->post($address, $payload, 'FACTURACIO');
            Assert::same(200, $status);
            Assert::same(false, $first['payment']['idempotency_reused']);
            Assert::same(false, $first['payment']['reconciliation_pending']);
            [$status, $replay] = $this->post($address, $payload, 'FACTURACIO');
            Assert::same(200, $status);
            Assert::same(true, $replay['payment']['idempotency_reused']);
            Assert::same($first['payment']['uuid_payment'], $replay['payment']['uuid_payment']);
            Assert::same(1, $this->countPayments($db));
            $payload['payment']['amount'] = '31.00';
            [$status] = $this->post($address, $payload, 'FACTURACIO');
            Assert::same(409, $status);
            Assert::same('REJECTED', $this->results($db)[array_key_last($this->results($db))]);
            Assert::same(1, $this->countPayments($db));
            Assert::same('30.00', $db->query('SELECT IMPORT FROM payment_transaction')->fetchColumn());
            Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM payment_action_event WHERE ACTION='CREATE' AND RESULT='REUSED'")->fetchColumn());
            $trace = json_decode($db->query("SELECT CHANGESET_JSON FROM payment_action_event WHERE ACTION='CREATE' AND RESULT='SUCCEEDED'")->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
            Assert::same($uuidInvoice, $trace['uuid_entity_invoice']);
            $this->assertExactPairs($db);
            $events = $db->query('SELECT * FROM payment_action_event')->fetchAll(\PDO::FETCH_ASSOC);
            foreach (['synthetic-private-bank', 'synthetic-private-reference', 'synthetic-private-notes'] as $secret) {
                Assert::same(false, str_contains(json_encode($events), $secret));
            }
            foreach ($events as $event) {
                Assert::same('INTRANET', $event['SOURCE_CHANNEL']);
                Assert::same('HUMAN', $event['ACTOR_TYPE']);
                Assert::same('uc086-usoc-http-actor', $event['ACTOR_ID']);
                Assert::same('TEST', $event['SOURCE_ENVIRONMENT']);
            }
        });
    }

    public function testFinancingReadAndReconciliationEnforceTheirExistingRolesAndAudit(): void
    {
        $db = TestDatabase::fresh(); $this->case($db);
        $this->withServer(function (string $address) use ($db): void {
            $payload = ['action' => 'view', 'id_insc' => 880, 'idpag' => 980];
            [$status] = $this->post($address, $payload, 'SUPORT');
            Assert::same(403, $status);
            [$status, $read] = $this->post($address, $payload, 'LECTURA');
            Assert::same(200, $status);
            Assert::same(['read' => true, 'manage' => false], $read['capabilities']);
            $payload['action'] = 'reconcile';
            [$status] = $this->post($address, $payload, 'LECTURA');
            Assert::same(403, $status);
            [$status, $reconciled] = $this->post($address, $payload, 'FACTURACIO');
            Assert::same(200, $status);
            Assert::same('REVIEW_REQUIRED', $reconciled['case']['STATUS']);
            $payload['idpag'] = 981;
            [$status] = $this->post($address, $payload, 'FACTURACIO');
            Assert::same(409, $status);
            Assert::same(['REQUESTED', 'REJECTED', 'REQUESTED', 'SUCCEEDED', 'REQUESTED', 'REJECTED',
                'REQUESTED', 'SUCCEEDED', 'REQUESTED', 'REJECTED'], $this->results($db));
            Assert::same(0, $this->countPayments($db));
            foreach ($db->query('SELECT CHANGESET_JSON FROM payment_action_event')->fetchAll(\PDO::FETCH_COLUMN) as $json) {
                $trace = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
                Assert::same(880, $trace['id_insc']);
                Assert::same(true, in_array($trace['idpag'], [980, 981], true));
            }
            $this->assertExactPairs($db);
        });
    }

    public function testRequestedStorageOutageBlocksPaymentAndReadRelease(): void
    {
        $db = TestDatabase::fresh(); $uuidInvoice = $this->case($db);
        $this->withAuditFault($db, "NEW.RESULT = 'REQUESTED'", function () use ($db, $uuidInvoice): void {
            $this->withServer(function (string $address) use ($db, $uuidInvoice): void {
                [$status, $result] = $this->post($address, $this->payment($uuidInvoice), 'FACTURACIO');
                Assert::same(500, $status); Assert::same(false, $result['ok']);
                Assert::same(0, $this->countPayments($db));
                [$status, $result] = $this->post($address, ['action' => 'view', 'id_insc' => 880, 'idpag' => 980], 'LECTURA');
                Assert::same(500, $status); Assert::same(false, isset($result['case']));
                Assert::same([], $this->results($db));
            });
        });
    }

    public function testPaymentTerminalOutageRollsBackChargeAndRetryCreatesOnlyOne(): void
    {
        $db = TestDatabase::fresh(); $uuidInvoice = $this->case($db);
        $this->withServer(function (string $address) use ($db, $uuidInvoice): void {
            $this->withAuditFault($db, "NEW.ACTION = 'CREATE' AND NEW.RESULT = 'SUCCEEDED'", function () use ($db, $uuidInvoice, $address): void {
                [$status] = $this->post($address, $this->payment($uuidInvoice), 'FACTURACIO');
                Assert::same(500, $status);
                Assert::same(0, $this->countPayments($db));
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
                Assert::same('PENDING', $db->query("SELECT ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA='$uuidInvoice'")->fetchColumn());
                Assert::same(['REQUESTED', 'FAILED'], $this->results($db));
            });
            [$status, $result] = $this->post($address, $this->payment($uuidInvoice), 'FACTURACIO');
            Assert::same(200, $status); Assert::same(false, $result['payment']['idempotency_reused']);
            Assert::same(1, $this->countPayments($db));
            $this->assertExactPairs($db);
        });
    }

    public function testReadAndExplicitReconcileCannotReleaseSuccessWithoutTerminal(): void
    {
        $db = TestDatabase::fresh(); $this->case($db);
        $before = $db->query('SELECT STATUS FROM usoc_financing_case')->fetchColumn();
        $this->withAuditFault($db, "NEW.RESULT = 'SUCCEEDED'", function () use ($db, $before): void {
            $this->withServer(function (string $address) use ($db, $before): void {
                foreach (['view', 'reconcile'] as $action) {
                    [$status, $result] = $this->post($address, ['action' => $action, 'id_insc' => 880, 'idpag' => 980], 'FACTURACIO');
                    Assert::same(500, $status); Assert::same(false, isset($result['case']));
                    Assert::same($before, $db->query('SELECT STATUS FROM usoc_financing_case')->fetchColumn());
                }
                Assert::same(['REQUESTED', 'FAILED', 'REQUESTED', 'FAILED'], $this->results($db));
                $this->assertExactPairs($db);
            });
        });
    }

    public function testReconciliationTerminalOutagePreservesCommittedPaymentAndRetriesSafely(): void
    {
        $db = TestDatabase::fresh(); $uuidInvoice = $this->case($db);
        $before = $db->query('SELECT STATUS FROM usoc_financing_case')->fetchColumn();
        $this->withServer(function (string $address) use ($db, $uuidInvoice, $before): void {
            $this->withAuditFault($db, "NEW.ACTION = 'RECONCILE' AND NEW.RESULT = 'SUCCEEDED'", function () use ($db, $uuidInvoice, $before, $address): void {
                [$status, $result] = $this->post($address, $this->payment($uuidInvoice), 'FACTURACIO');
                Assert::same(200, $status); Assert::same(true, $result['payment']['reconciliation_pending']);
                Assert::same(1, $this->countPayments($db));
                Assert::same($before, $db->query('SELECT STATUS FROM usoc_financing_case')->fetchColumn());
                Assert::same(['REQUESTED', 'SUCCEEDED', 'REQUESTED', 'FAILED'], $this->results($db));
            });
            [$status, $result] = $this->post($address, $this->payment($uuidInvoice), 'FACTURACIO');
            Assert::same(200, $status); Assert::same(true, $result['payment']['idempotency_reused']);
            Assert::same(false, $result['payment']['reconciliation_pending']);
            Assert::same(1, $this->countPayments($db));
            $this->assertExactPairs($db);
        });
    }

    public function testUntrustedHmacDoesNotCreateAnAttributedPaymentEvent(): void
    {
        $db = TestDatabase::fresh(); $uuidInvoice = $this->case($db);
        $this->withServer(function (string $address) use ($db, $uuidInvoice): void {
            [$status] = $this->post($address, $this->payment($uuidInvoice), 'FACTURACIO', false);
            Assert::same(401, $status); Assert::same([], $this->results($db));
            Assert::same(0, $this->countPayments($db));
        });
    }

    public function testReconciliationCliRollsBackTerminalFailureAndKeepsOutputContract(): void
    {
        $db = TestDatabase::fresh(); $this->case($db);
        $before = $db->query('SELECT STATUS FROM usoc_financing_case')->fetchColumn();
        $this->withAuditFault($db, "NEW.RESULT = 'SUCCEEDED'", function () use ($db, $before): void {
            [$exit, $result] = $this->cli();
            Assert::same(1, $exit); Assert::same(false, $result['ok']);
            Assert::same($before, $db->query('SELECT STATUS FROM usoc_financing_case')->fetchColumn());
            Assert::same(['REQUESTED', 'FAILED'], $this->results($db));
        });
        [$exit, $result] = $this->cli();
        Assert::same(0, $exit); Assert::same(true, $result['ok']);
        Assert::same(880, $result['id_insc']); Assert::same(980, $result['idpag']);
        Assert::same('REVIEW_REQUIRED', $result['case']['STATUS']);
        Assert::same(0, $this->countPayments($db));
        Assert::same(['CLI'], $db->query('SELECT DISTINCT SOURCE_CHANNEL FROM payment_action_event')->fetchAll(\PDO::FETCH_COLUMN));
        $trace = json_decode($db->query('SELECT CHANGESET_JSON FROM payment_action_event ORDER BY ID DESC LIMIT 1')->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        Assert::same(880, $trace['id_insc']); Assert::same(980, $trace['idpag']);
        $this->assertExactPairs($db);
    }

    private function cli(): array
    {
        $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/scripts/reconcile-usoc-case.php', '--id-insc=880', '--idpag=980'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) { throw new \RuntimeException('Could not start reconciliation CLI'); }
        fclose($pipes[0]);
        try { $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]); }
        finally { fclose($pipes[1]); fclose($pipes[2]); }
        $exit = proc_close($process);
        Assert::same('', $error);
        return [$exit, json_decode($output, true, 512, JSON_THROW_ON_ERROR)];
    }

    private function case(\PDO $db): string
    {
        $invoices = IssueInvoiceTest::serviceFor($db);
        $student = $invoices->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC086-HTTP-STUDENT', 'emesa_abans_cobrament' => 1,
            'lines' => [['source_id' => 880]], 'relations' => [['source_id' => 880, 'idpag' => 980]]]));
        $entity = $invoices->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC086-HTTP-ENTITY', 'emesa_abans_cobrament' => 1]));
        $cases = new UsocFinancingCaseRepository(new UuidGenerator());
        $cases->recordStudentInvoice($db, 880, 980, $student['uuid_factura'], '120.00', '120.00', 'UC086HTTPORDER');
        $cases->recordEntityInvoice($db, 880, 980, $student['uuid_factura'], $entity['uuid_factura'], '120.00', '120.00', 'UC086HTTPORDER');
        return $entity['uuid_factura'];
    }

    private function payment(string $uuidInvoice): array
    {
        return ['action' => 'register_entity_payment', 'uuid_entity_invoice' => $uuidInvoice,
            'payment' => ['amount' => '30.00', 'movement_date' => '2026-10-26',
                'reference' => 'synthetic-private-reference', 'bank' => 'synthetic-private-bank', 'notes' => 'synthetic-private-notes']];
    }

    private function withAuditFault(\PDO $db, string $condition, callable $operation): void
    {
        $db->exec("CREATE TRIGGER uc086_usoc_http_fault BEFORE INSERT ON payment_action_event FOR EACH ROW
            BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic UC086 audit outage'; END IF; END");
        try { $operation(); } finally { $db->exec('DROP TRIGGER uc086_usoc_http_fault'); }
    }

    private function assertExactPairs(\PDO $db): void
    {
        $requests = [];
        foreach ($db->query('SELECT UUID_EVENT, ACTION, REQUEST_ID, CHANGESET_JSON, RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $trace = json_decode($row['CHANGESET_JSON'], true, 512, JSON_THROW_ON_ERROR)['_uc086'];
            Assert::same(1, $trace['version']);
            if ($row['RESULT'] === 'REQUESTED') { $requests[$row['UUID_EVENT']] = $row; continue; }
            $request = $requests[$trace['request_event_uuid']] ?? null;
            Assert::same(true, is_array($request));
            Assert::same($request['ACTION'], $row['ACTION']);
            Assert::same($request['REQUEST_ID'], $row['REQUEST_ID']);
            unset($requests[$trace['request_event_uuid']]);
        }
        Assert::same([], $requests);
    }

    private function results(\PDO $db): array { return $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN); }
    private function countPayments(\PDO $db): int { return (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn(); }

    private function withServer(callable $operation): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $code, $error);
        if (!is_resource($socket)) { throw new \RuntimeException('Could not reserve HTTP port'); }
        $address = stream_socket_get_name($socket, false); fclose($socket);
        $environment = array_merge(getenv(), ['SIF_INTERNAL_API_KEY_ID' => 'uc086-usoc-key',
            'SIF_INTERNAL_API_SECRET' => 'uc086-usoc-synthetic-secret',
            'SIF_USOC_READ_ROLES' => 'LECTURA', 'SIF_USOC_MANAGE_ROLES' => 'FACTURACIO']);
        $process = proc_open([PHP_BINARY, '-S', $address, '-t', dirname(__DIR__, 2) . '/public'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        if (!is_resource($process)) { throw new \RuntimeException('Could not start HTTP test server'); }
        fclose($pipes[0]);
        try {
            $ready = false;
            for ($i = 0; $i < 100; $i++) {
                $probe = @stream_socket_client('tcp://' . $address, $code, $error, 0.1);
                if (is_resource($probe)) { fclose($probe); $ready = true; break; }
                usleep(25000);
            }
            if (!$ready) { throw new \RuntimeException('HTTP test server unavailable'); }
            $operation($address);
        } finally {
            proc_terminate($process);
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            proc_close($process);
        }
    }

    private function post(string $address, array $payload, string $role, bool $signed = true): array
    {
        $path = '/api/usoc/manage.php';
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $requestId = (new UuidGenerator())->generate(); $timestamp = (string) time();
        $canonical = implode("\n", ['POST', $path, $timestamp, $requestId, 'uc086-usoc-http-actor', $role, hash('sha256', $body)]);
        $signature = $signed ? hash_hmac('sha256', $canonical, 'uc086-usoc-synthetic-secret') : str_repeat('0', 64);
        $context = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true,
            'timeout' => 10, 'content' => $body, 'header' => implode("\r\n", [
                'Content-Type: application/json', 'X-SIF-Key-Id: uc086-usoc-key',
                'X-SIF-Timestamp: ' . $timestamp, 'X-SIF-Request-Id: ' . $requestId,
                'X-SIF-Actor-Id: uc086-usoc-http-actor', 'X-SIF-Actor-Roles: ' . $role,
                'X-SIF-Signature: ' . $signature])]]);
        $raw = file_get_contents('http://' . $address . $path, false, $context);
        if (!is_string($raw)) { throw new \RuntimeException('HTTP test request failed'); }
        preg_match('/\s([0-9]{3})\s/', $http_response_header[0] ?? '', $match);
        return [(int) ($match[1] ?? 0), json_decode($raw, true, 512, JSON_THROW_ON_ERROR)];
    }
}
