<?php

declare(strict_types=1);

// The REAL document download endpoint + REAL SifAuditEventRepository,
// HTTP on loopback, synthetic PDO and authentication only. Never live MySQL.
if (PHP_SAPI !== 'cli' || !function_exists('proc_open') || !function_exists('stream_socket_server')) {
    fwrite(STDERR, "[NOT EXECUTED] PHP CLI/process/socket required\n");
    exit(2);
}

$source = dirname(__DIR__) . '/public/api/documents/download.php';
$autoload = dirname(__DIR__) . '/src/autoload.php';
$root = sys_get_temp_dir() . '/uc080-denial-audit-' . bin2hex(random_bytes(7));
$public = $root . '/public';
$endpoint = $public . '/api/documents/download.php';
$journalFile = $root . '/journal.ndjson';
$directoryPaths = [$root, $public, $public . '/api', dirname($endpoint), $root . '/src', $root . '/config', $root . '/private'];
foreach ($directoryPaths as $dir) {
    if (!is_dir($dir) && !mkdir($dir, 0700)) throw new RuntimeException('Test fixture mkdir failed');
}
if (!copy($source, $endpoint)) throw new RuntimeException('Cannot stage canonical endpoint');

$stub = <<<'STUB'
<?php
namespace {
    final class Uc080SyntheticPDO extends \PDO
    {
        private bool $transactionFromInsert = false;
        public function __construct() {}
        public function inTransaction(): bool
        {
            return ($_SERVER['HTTP_X_UC080_AUDIT_MODE'] ?? '') === 'already-in-tx'
                || $this->transactionFromInsert;
        }
        public function getAttribute(int $attribute): mixed
        {
            return ($_SERVER['HTTP_X_UC080_AUDIT_MODE'] ?? '') === 'silent'
                ? \PDO::ERRMODE_SILENT : \PDO::ERRMODE_EXCEPTION;
        }
        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            if (!str_contains($query, 'INSERT INTO sif_audit_event')) {
                throw new \RuntimeException('Only the existing audit event INSERT is allowed');
            }
            return new Uc080SyntheticAuditStatement($this);
        }
        public function markTransactionStarted(): void { $this->transactionFromInsert = true; }
    }
    final class Uc080SyntheticAuditStatement extends \PDOStatement
    {
        public function __construct(private Uc080SyntheticPDO $pdo) {}
        public function execute(?array $params = null): bool
        {
            if (($_SERVER['HTTP_X_UC080_AUDIT_MODE'] ?? '') === 'sql-error') {
                throw new \PDOException('private SQL SENTINEL-PDO');
            }
            if (($_SERVER['HTTP_X_UC080_AUDIT_MODE'] ?? '') === 'implicit-tx') {
                // A pending INSERT can appear successful but is not durable.
                // Simulate rollback by never publishing it to the committed journal.
                $this->pdo->markTransactionStarted();
                return true;
            }
            file_put_contents(getenv('UC080_SYNTHETIC_AUDIT_PATH'),
                json_encode($params, JSON_THROW_ON_ERROR) . "\n", FILE_APPEND | LOCK_EX);
            return true;
        }
    }
}
namespace Prisma\Sif\Database {
    final class ConnectionFactory {
        public static function make(array $config): \PDO { return new \Uc080SyntheticPDO(); }
    }
}
namespace Prisma\Sif\Service {
    final class InternalApiAuthenticator {
        public function __construct(...$args) {}
        public function authenticate(array $server, string $body, string $method, string $path): array {
            $kind = $server['HTTP_X_UC080_CASE'] ?? '';
            if ($kind === 'auth-deny') throw \Prisma\Sif\Exception\SifException::unauthorized('Invalid internal API key');
            if ($kind === 'auth-unavailable') throw \Prisma\Sif\Exception\SifException::unavailable('Replay claim unavailable');
            return ['actor_id' => 'trusted-test-operator', 'roles' => ['FACTURACIO'],
                'request_id' => '123e4567-e89b-42d3-a456-426614174000', 'source_channel' => 'INTERNAL_API'];
        }
    }
    final class InternalInvoiceScopeResolver {
        public function __construct(...$args) {}
        public function resolve(array $actor): array {
            $kind = $_SERVER['HTTP_X_UC080_CASE'] ?? '';
            if ($kind === 'scope-deny') throw \Prisma\Sif\Exception\SifException::forbidden('Scope denied');
            if ($kind === 'scope-unavailable') throw \Prisma\Sif\Exception\SifException::unavailable('Scope unavailable');
            return $actor;
        }
    }
    final class InvoiceDocumentAccessService {
        public function __construct(...$args) {}
        public function download(array $actor, int $documentId): array {
            if (($_SERVER['HTTP_X_UC080_CASE'] ?? '') === 'known-denied') {
                throw \Prisma\Sif\Exception\SifException::forbidden('Document access denied');
            }
            throw \Prisma\Sif\Exception\SifException::notFound('Document not found');
        }
    }
}
namespace {
    require __REAL_AUTOLOAD__;
}
STUB;
$stub = str_replace('__REAL_AUTOLOAD__', var_export($autoload, true), $stub);
file_put_contents($root . '/src/autoload.php', $stub);
file_put_contents($root . '/config/sif.php', "<?php return [ 'env' => 'test', 'internal_api' => ['document_signed_path' => '/api/documents/download.php'], 'invoice_query' => [], 'documents' => ['root' => __DIR__ . '/../private'] ];\n");
file_put_contents($journalFile, '');
$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (!is_resource($listener)) throw new RuntimeException('Cannot get loopback port');
preg_match('/:(\d+)$/D', (string) stream_socket_get_name($listener, false), $match);
$port = (int) ($match[1] ?? 0);
fclose($listener);
if ($port <= 0) throw new RuntimeException('No test port');
$process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $public],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root,
    ['UC080_SYNTHETIC_AUDIT_PATH' => $journalFile]);
if (!is_resource($process)) throw new RuntimeException('Cannot start local test server');
fclose($pipes[0]);
$pass = 0;
$check = static function (bool $ok, string $name) use (&$pass): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $name);
    ++$pass;
    echo "[PASS] {$name}\n";
};
$request = static function (string $method, string $body, string $case = '', string $auditMode = '') use ($port): array {
    $sock = stream_socket_client('tcp://127.0.0.1:' . $port, $ec, $em, 2);
    if (!is_resource($sock)) throw new RuntimeException('Unable to make loopback HTTP request');
    stream_set_timeout($sock, 5);
    $wire = $method . " /api/documents/download.php HTTP/1.1\r\nHost: localhost\r\nConnection: close\r\n"
        . "Content-Type: application/json\r\nX-Uc080-Case: {$case}\r\nX-Uc080-Audit-Mode: {$auditMode}\r\n"
        . "X-Sif-Actor-Id: PRIVATE-UNTRUSTED-ACTOR\r\nX-Sif-Request-Id: PRIVATE-UNTRUSTED-TOKEN\r\n"
        . "Content-Length: " . strlen($body) . "\r\n\r\n" . $body;
    for ($offset = 0; $offset < strlen($wire); ) {
        $n = fwrite($sock, substr($wire, $offset));
        if (!is_int($n) || $n <= 0) throw new RuntimeException('Socket send failed');
        $offset += $n;
    }
    $response = stream_get_contents($sock);
    fclose($sock);
    preg_match('/^HTTP\/1\.[01] (\d{3})/', (string) $response, $m);
    $parts = explode("\r\n\r\n", (string) $response, 2);
    return [(int) ($m[1] ?? 0), json_decode($parts[1] ?? '', true)];
};
$allRows = static function () use ($journalFile): array {
    $text = trim((string) file_get_contents($journalFile));
    return $text === '' ? [] : array_map(static fn ($line) => json_decode($line, true), explode("\n", $text));
};
$tests = [
    ['GET', '', '', '', 405, null],
    ['POST', str_repeat('x', 131073), '', '', 413, null],
    ['POST', '{"document_id":17}', 'auth-deny', '', 401, 'AUTHENTICATION_REJECTED'],
    ['POST', '{"document_id":17}', 'auth-unavailable', '', 503, 'AUTHENTICATION_UNAVAILABLE'],
    ['POST', '{bad-json', '', '', 422, 'INVALID_JSON'],
    ['POST', '{"document_id":"0001"}', '', '', 422, 'INVALID_DOCUMENT_ID'],
    ['POST', '{"document_id":17}', 'scope-deny', '', 403, 'SCOPE_REJECTED'],
    ['POST', '{"document_id":17}', 'scope-unavailable', '', 503, 'SCOPE_UNAVAILABLE'],
    ['POST', '{"document_id":999}', 'not-found', '', 404, 'DOCUMENT_NOT_FOUND'],
    ['POST', '{"document_id":999}', 'known-denied', '', 403, null],
    ['POST', '{"document_id":999}', 'auth-deny', 'silent', 503, null],
    ['POST', '{"document_id":999}', 'auth-deny', 'sql-error', 503, null],
    ['POST', '{"document_id":999}', 'auth-deny', 'already-in-tx', 503, null],
    ['POST', '{"document_id":999}', 'auth-deny', 'implicit-tx', 503, null],
];
try {
    $ready = false;
    for ($i = 0; $i < 60; $i++) {
        $c = @stream_socket_client('tcp://127.0.0.1:' . $port, $ec, $em, 0.1);
        if (is_resource($c)) { fclose($c); $ready = true; break; }
        usleep(50000);
    }
    if (!$ready) throw new RuntimeException('Local HTTP test server unavailable');
    foreach ($tests as [$method, $body, $case, $mode, $status, $reason]) {
        $before = $allRows();
        [$actual, $payload] = $request($method, $body, $case, $mode);
        $check($actual === $status, $case . '/' . $mode . ' expected HTTP ' . $status);
        $check(($payload['ok'] ?? null) === false, 'response has safe failure shape');
        $after = $allRows();
        $new = count($after) - count($before);
        $check($new === ($reason !== null ? 1 : 0), 'only committed transversal events counted');
        if ($reason !== null) {
            $row = end($after);
            $check(($row[13] ?? null) === $reason, 'classified reason: ' . $reason);
            $check(array_key_exists(7, $row) && $row[7] === null && ($row[6] ?? null) === 'FISCAL_DOCUMENT', 'no forged fiscal document key');
            $check(($row[4] ?? null) === 'DOCUMENT_DOWNLOAD_ATTEMPT', 'distinct security event action');
            $check(!str_contains(json_encode($row), 'PRIVATE-UNTRUSTED'), 'unsigned headers are never copied into the journal');
            if (str_starts_with($reason, 'AUTHENTICATION')) {
                $check(($row[10] ?? null) === 'UNAUTHENTICATED' && array_key_exists(11, $row) && $row[11] === null, 'invalid HMAC does not assign actor identity');
                $check(($row[1] ?? '') !== 'PRIVATE-UNTRUSTED-TOKEN', 'untrusted request ID not correlated');
            } else {
                $check(($row[10] ?? null) === 'INTERNAL_USER' && ($row[11] ?? null) === 'trusted-test-operator', 'authenticated actor retained');
                $check(($row[1] ?? null) === '123e4567-e89b-42d3-a456-426614174000', 'signed request ID used for correlation');
            }
        }
        if ($mode !== '' && $mode !== 'implicit-tx') {
            $check(($payload['error'] ?? null) === 'Document service unavailable', 'SQL audit failure has generic output');
        }
    }
    echo "UC-080 unresolved audit HTTP: {$pass} PASS, 0 FAIL\n";
} finally {
    proc_terminate($process);
    foreach ([$pipes[1], $pipes[2]] as $pipe) if (is_resource($pipe)) fclose($pipe);
    proc_close($process);
    foreach ([$endpoint, $root . '/src/autoload.php', $root . '/config/sif.php', $journalFile] as $file) {
        if (is_file($file)) unlink($file);
    }
    foreach (array_reverse($directoryPaths) as $dir) if (is_dir($dir)) rmdir($dir);
}
