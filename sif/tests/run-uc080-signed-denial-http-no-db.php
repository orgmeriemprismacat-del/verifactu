<?php

declare(strict_types=1);

// The REAL download endpoint, HMAC authenticator, replay and audit repos,
// HTTP on 127.0.0.1 with synthetic PDO, no live MySQL or external network.
if (PHP_SAPI !== 'cli' || !function_exists('proc_open') || !function_exists('stream_socket_server')) {
    fwrite(STDERR, "[NOT EXECUTED] PHP CLI/process/socket required\n");
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

$source = dirname(__DIR__) . '/public/api/documents/download.php';
$autoload = dirname(__DIR__) . '/src/autoload.php';
$root = sys_get_temp_dir() . '/uc080-denial-audit-' . bin2hex(random_bytes(7));
$public = $root . '/public';
$endpoint = $public . '/api/documents/download.php';
$journalFile = $root . '/journal.ndjson';
$claimsFile = $root . '/claims.ndjson';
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
            if (str_contains($query, 'INSERT INTO internal_api_request')) {
                if (($_SERVER['HTTP_X_UC080_CASE'] ?? '') === 'auth-unavailable') return false;
                return new Uc080SyntheticClaimStatement();
            }
            if (!str_contains($query, 'INSERT INTO sif_audit_event')) {
                throw new \RuntimeException('Only audit and replay INSERTs are allowed');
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
    final class Uc080SyntheticClaimStatement extends \PDOStatement
    {
        private string $sqlState = '00000';
        public function execute(?array $params = null): bool
        {
            $file = getenv('UC080_SYNTHETIC_CLAIM_PATH');
            $requestId = (string) ($params[0] ?? '');
            $claims = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            if (in_array($requestId, $claims, true)) {
                $this->sqlState = '23000';
                return false;
            }
            file_put_contents($file, $requestId . "\n", FILE_APPEND | LOCK_EX);
            return true;
        }
        public function errorCode(): ?string { return $this->sqlState; }
    }
}
namespace Prisma\Sif\Database {
    final class ConnectionFactory {
        public static function make(array $config): \PDO { return new \Uc080SyntheticPDO(); }
    }
}
namespace Prisma\Sif\Service {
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
file_put_contents($root . '/config/sif.php', "<?php return [ 'env' => 'test', 'internal_api' => ['key_id' => 'uc080-synthetic-key', 'secret' => 'UC080-ONLY-SYNTHETIC-NOT-A-REAL-SECRET', 'document_signed_path' => '/api/documents/download.php'], 'invoice_query' => ['full_read_roles' => ['FACTURACIO'], 'minimal_read_roles' => ['SUPORT']], 'documents' => ['root' => __DIR__ . '/../private'] ];\n");
file_put_contents($journalFile, '');
file_put_contents($claimsFile, '');
$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (!is_resource($listener)) throw new RuntimeException('Cannot get loopback port');
preg_match('/:(\d+)$/D', (string) stream_socket_get_name($listener, false), $match);
$port = (int) ($match[1] ?? 0);
fclose($listener);
if ($port <= 0) throw new RuntimeException('No test port');
$process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $public],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root,
    ['UC080_SYNTHETIC_AUDIT_PATH' => $journalFile, 'UC080_SYNTHETIC_CLAIM_PATH' => $claimsFile]);
if (!is_resource($process)) throw new RuntimeException('Cannot start local test server');
fclose($pipes[0]);
$pass = 0;
$check = static function (bool $ok, string $name) use (&$pass): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $name);
    ++$pass;
    echo "[PASS] {$name}\n";
};
$request = static function (string $method, string $body, string $case = '', string $auditMode = '', ?string $fixedId = null, bool $badSignature = false) use ($port): array {
    $id = $fixedId ?? (new \Prisma\Sif\Domain\UuidGenerator())->generate();
    $actor = 'trusted-test-operator';
    $roles = $case === 'scope-deny' ? 'NO_SUCH_ROLE' : 'FACTURACIO';
    $timestamp = (string) ($case === 'auth-expired' ? time() - 1000 : time());
    $canonical = implode("\n", ['POST', '/api/documents/download.php', $timestamp, strtolower($id), $actor, $roles, hash('sha256', $body)]);
    $signature = hash_hmac('sha256', $canonical, 'UC080-ONLY-SYNTHETIC-NOT-A-REAL-SECRET');
    if ($badSignature) $signature = str_repeat('0', 64);
    $keyId = $case === 'auth-deny' ? 'WRONG-KEY' : 'uc080-synthetic-key';
    $sock = stream_socket_client('tcp://127.0.0.1:' . $port, $ec, $em, 2);
    if (!is_resource($sock)) throw new RuntimeException('Unable to make loopback HTTP request');
    stream_set_timeout($sock, 5);
    $wire = $method . " /api/documents/download.php HTTP/1.1\r\nHost: localhost\r\nConnection: close\r\n"
        . "Content-Type: application/json\r\nX-Uc080-Case: {$case}\r\nX-Uc080-Audit-Mode: {$auditMode}\r\n"
        . "X-Sif-Key-Id: {$keyId}\r\nX-Sif-Timestamp: {$timestamp}\r\nX-Sif-Request-Id: {$id}\r\n"
        . "X-Sif-Actor-Id: {$actor}\r\nX-Sif-Actor-Roles: {$roles}\r\nX-Sif-Signature: {$signature}\r\n"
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
    return [(int) ($m[1] ?? 0), json_decode($parts[1] ?? '', true), $id];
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
    ['POST', '{"document_id":17}', 'auth-expired', '', 401, 'AUTHENTICATION_REJECTED'],
    ['POST', '{bad-json', '', '', 422, 'INVALID_JSON'],
    ['POST', '{"document_id":"0001"}', '', '', 422, 'INVALID_DOCUMENT_ID'],
    ['POST', '{"document_id":17}', 'scope-deny', '', 403, 'SCOPE_REJECTED'],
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
        [$actual, $payload, $sentId] = $request($method, $body, $case, $mode);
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
            $check(!str_contains(json_encode($row), 'WRONG-KEY') && !str_contains(json_encode($row), 'SYNTHETIC-NOT-A-REAL-SECRET'), 'secret and untrusted key absent from journal');
            if (str_starts_with($reason, 'AUTHENTICATION')) {
                $check(($row[10] ?? null) === 'UNAUTHENTICATED' && array_key_exists(11, $row) && $row[11] === null, 'invalid HMAC does not assign actor identity');
                $check(($row[1] ?? '') !== $sentId, 'rejected request ID not trusted for correlation');
            } else {
                $check(($row[10] ?? null) === 'INTERNAL_USER' && ($row[11] ?? null) === 'trusted-test-operator', 'authenticated actor retained');
                $check(($row[1] ?? null) === $sentId, 'signed request ID used for correlation');
            }
        }
        if ($mode !== '' && $mode !== 'implicit-tx') {
            $check(($payload['error'] ?? null) === 'Document service unavailable', 'SQL audit failure has generic output');
        }
    }
    $replayId = (new \Prisma\Sif\Domain\UuidGenerator())->generate();
    $beforeClaims = trim((string) file_get_contents($claimsFile));
    [$firstStatus] = $request('POST', '{"document_id":999}', 'not-found', '', $replayId);
    $check($firstStatus === 404, 'first correctly signed request passes HMAC and reaches document lookup');
    $afterFirstClaims = trim((string) file_get_contents($claimsFile));
    $check(strlen($afterFirstClaims) > strlen($beforeClaims), 'first request claims ID durably in synthetic ledger');
    [$replayStatus] = $request('POST', '{"document_id":999}', 'not-found', '', $replayId);
    $check($replayStatus === 409, 'real authenticator rejects exact HTTP replay');
    $check(trim((string) file_get_contents($claimsFile)) === $afterFirstClaims, 'replayed HTTP request does not create a second claim');
    echo "UC-080 signed-denial HTTP: {$pass} PASS, 0 FAIL\n";
} finally {
    proc_terminate($process);
    foreach ([$pipes[1], $pipes[2]] as $pipe) if (is_resource($pipe)) fclose($pipe);
    proc_close($process);
    foreach ([$endpoint, $root . '/src/autoload.php', $root . '/config/sif.php', $journalFile, $claimsFile] as $file) {
        if (is_file($file)) unlink($file);
    }
    foreach (array_reverse($directoryPaths) as $dir) if (is_dir($dir)) rmdir($dir);
}
