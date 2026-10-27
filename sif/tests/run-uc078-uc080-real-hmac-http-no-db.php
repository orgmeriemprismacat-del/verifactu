<?php

declare(strict_types=1);

// TEST-ONLY UC-078 + UC-080: actual signed HTTP endpoint, authenticator,
// scope resolver, document service, policy, private reader and both audit
// repositories. Only the PDO connection is replaced by a file-backed
// synthetic adapter. All case data and HMAC secrets are local and temporary.
// No real MySQL, fiscal issuance, payment, SMTP, AEAT, host or flags.
if (PHP_SAPI !== 'cli' || !function_exists('proc_open') || !function_exists('stream_socket_server')) {
    fwrite(STDERR, "[NOT EXECUTED] CLI/process/loopback sockets needed\n");
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;

$srcRoot = dirname(__DIR__);
$endpointSource = $srcRoot . '/public/api/documents/download.php';
$sourceAutoload = $srcRoot . '/src/autoload.php';
$root = sys_get_temp_dir() . '/uc078-http-hmac-' . bin2hex(random_bytes(8));
$web = $root . '/public';
$private = $root . '/private';
$endpoint = $web . '/api/documents/download.php';
$stateFile = $root . '/state.json';
$journalFile = $root . '/journal.ndjson';
$secret = bin2hex(random_bytes(32));
$keyId = 'synthetic-uc078-test-key';
$uuid = '8c2e0c4a-0478-4f3a-afe1-ef078f1a9bcd';
$pdf = "%PDF-1.4\nUC-078 actual HMAC/HTTP test bytes, NOT a fiscal invoice\n%%EOF\n";

foreach ([$root, $web, $web . '/api', dirname($endpoint), $root . '/src', $root . '/config', $private] as $dir) {
    if (!is_dir($dir) && !mkdir($dir, 0700)) throw new RuntimeException('Fixture mkdir failed');
}
file_put_contents($private . '/invoice.pdf', $pdf);
file_put_contents($stateFile, json_encode(['type' => 'PDF', 'status' => 'READY'], JSON_THROW_ON_ERROR));
file_put_contents($journalFile, '');
if (!copy($endpointSource, $endpoint)) throw new RuntimeException('Missing exact document endpoint');

// Load real application classes unmodified, overriding ONLY DB connection.
// PDOStatement methods model SELECT/INSERT effects from a temp state file.
$bootstrap = <<<'STUB'
<?php
namespace {
    final class Uc078HttpFakePDO extends \PDO
    {
        public function __construct() {}
        public function inTransaction(): bool { return false; }
        public function getAttribute(int $attribute): mixed {
            if ($attribute === \PDO::ATTR_ERRMODE) return \PDO::ERRMODE_EXCEPTION;
            throw new \RuntimeException('Unsupported PDO attribute');
        }
        public function scenario(): array {
            return json_decode(file_get_contents(getenv('UC078_HMAC_STATE')), true, 512, JSON_THROW_ON_ERROR);
        }
        public function rows(): array {
            $text = trim((string) file_get_contents(getenv('UC078_HMAC_JOURNAL')));
            return $text === '' ? [] : array_map(static fn ($l) => json_decode($l, true), explode("\n", $text));
        }
        public function append(string $table, array $params): void {
            file_put_contents(getenv('UC078_HMAC_JOURNAL'),
                json_encode(['table' => $table, 'values' => $params], JSON_THROW_ON_ERROR) . "\n",
                FILE_APPEND | LOCK_EX);
        }
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            $state = $this->scenario();
            if (($state['claim_error'] ?? '') === 'PREPARE'
                && str_contains($query, 'INSERT INTO internal_api_request')) return false;
            if (($state['document_audit_error'] ?? '') === 'PREPARE'
                && str_contains($query, 'INSERT INTO fiscal_document_access')) return false;
            if (($state['unresolved_audit_error'] ?? '') === 'PREPARE'
                && str_contains($query, 'INSERT INTO sif_audit_event')) return false;
            return new Uc078HttpFakeStmt($this, $query);
        }
    }
    final class Uc078HttpFakeStmt extends \PDOStatement
    {
        private array $params = [];
        private string $sqlState = '00000';
        public function __construct(private Uc078HttpFakePDO $db, private string $sql) {}
        public function execute(?array $params = null): bool {
            $this->params = $params ?? [];
            $state = $this->db->scenario();
            if (str_contains($this->sql, 'INSERT INTO internal_api_request')) {
                if (($state['claim_error'] ?? '') === 'EXECUTE') return false;
                foreach ($this->db->rows() as $row) {
                    if ($row['table'] === 'claim' && $row['values'][0] === $this->params[0]) {
                        $this->sqlState = '23000'; return false;
                    }
                }
                $this->db->append('claim', $this->params); return true;
            }
            if (str_contains($this->sql, 'INSERT INTO fiscal_document_access')) {
                if (($state['document_audit_error'] ?? '') === 'EXECUTE') return false;
                $this->db->append('document_audit', $this->params); return true;
            }
            if (str_contains($this->sql, 'INSERT INTO sif_audit_event')) {
                if (($state['unresolved_audit_error'] ?? '') === 'EXECUTE') return false;
                $this->db->append('unresolved_audit', $this->params); return true;
            }
            if (!str_starts_with(ltrim($this->sql), 'SELECT')) throw new \RuntimeException('Unexpected synthetic SQL');
            return true;
        }
        public function errorCode(): ?string { return $this->sqlState; }
        public function fetch(int $mode = \PDO::FETCH_DEFAULT,
            int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
            $state = $this->db->scenario();
            $uuid = '8c2e0c4a-0478-4f3a-afe1-ef078f1a9bcd';
            if (str_contains($this->sql, 'FROM factura_documents')) {
                if (($state['missing_document'] ?? false) || (int) ($this->params[0] ?? 0) !== 8) return false;
                $bytes = file_get_contents(getenv('UC078_HMAC_PRIVATE') . '/invoice.pdf');
                return [
                    'ID' => 8, 'UUID_FACTURA' => $uuid,
                    'TIPUS' => (string) ($state['type'] ?? 'PDF'),
                    'ESTAT' => (string) ($state['status'] ?? 'READY'),
                    'PATH_FITXER' => (string) ($state['file'] ?? 'invoice.pdf'),
                    'STORAGE_REF' => null,
                    'HASH_FITXER' => ($state['tamper_hash'] ?? false) ? str_repeat('0', 64) : hash('sha256', $bytes),
                ];
            }
            if (str_contains($this->sql, 'FROM factura WHERE')) {
                return ($this->params[0] ?? '') === $uuid
                    ? ['UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => 'SYNTHETIC-001'] : false;
            }
            throw new \RuntimeException('Unexpected SELECT');
        }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array {
            if (str_contains($this->sql, 'FROM fact_rels')) return [];
            throw new \RuntimeException('Unexpected SELECT collection');
        }
    }
}
namespace Prisma\Sif\Database {
    final class ConnectionFactory {
        public static function make(array $config): \PDO { return new \Uc078HttpFakePDO(); }
    }
}
namespace {
    require __REAL_AUTOLOAD__;
}
STUB;
$bootstrap = str_replace('__REAL_AUTOLOAD__', var_export($sourceAutoload, true), $bootstrap);
file_put_contents($root . '/src/autoload.php', $bootstrap);
$config = '<?php return ' . var_export([
    'env' => 'test',
    'internal_api' => [
        'key_id' => $keyId, 'secret' => $secret, 'max_clock_skew_seconds' => 300,
        'document_signed_path' => '/api/documents/download.php',
    ],
    'invoice_query' => ['full_read_roles' => ['FACTURACIO'], 'minimal_read_roles' => ['SUPORT']],
    'documents' => ['root' => $private, 'max_bytes' => 1024],
], true) . ";\n";
file_put_contents($root . '/config/sif.php', $config);

$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (!is_resource($listener)) throw new RuntimeException('Unable to reserve ephemeral loopback port');
preg_match('/:(\d+)$/D', (string) stream_socket_get_name($listener, false), $match);
$port = (int) ($match[1] ?? 0);
fclose($listener);
if ($port <= 0) throw new RuntimeException('Invalid loopback port');
$process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $web],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root,
    [
        'UC078_HMAC_STATE' => $stateFile,
        'UC078_HMAC_JOURNAL' => $journalFile,
        'UC078_HMAC_PRIVATE' => $private,
    ]);
if (!is_resource($process)) throw new RuntimeException('Unable to start synthetic PHP server');
fclose($pipes[0]);

$pass = 0;
$check = static function (bool $valid, string $label) use (&$pass): void {
    if (!$valid) throw new RuntimeException('[FAIL] ' . $label);
    ++$pass;
    echo '[PASS] ', $label, PHP_EOL;
};
$rows = static function () use ($journalFile): array {
    $data = trim((string) file_get_contents($journalFile));
    return $data === '' ? [] : array_map(static fn ($line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), explode("\n", $data));
};
$setState = static function (array $state) use ($stateFile): void {
    file_put_contents($stateFile, json_encode($state, JSON_THROW_ON_ERROR));
};
$invoke = static function (string $method, string $body, string $role = 'FACTURACIO',
    ?string $reuseId = null, bool $tamper = false, array $state = []) use (
        $port, $secret, $keyId, $setState
    ): array {
    $setState($state);
    $id = $reuseId ?? (new UuidGenerator())->generate();
    $at = (string) time();
    $canonical = implode("\n", [
        'POST', '/api/documents/download.php', $at, strtolower($id), 'test-operator',
        $role, hash('sha256', $body),
    ]);
    $mac = hash_hmac('sha256', $canonical, $secret);
    if ($tamper) $mac = str_repeat('0', 64);
    $request = $method . " /api/documents/download.php HTTP/1.1\r\n"
        . "Host: localhost\r\nConnection: close\r\nContent-Type: application/json\r\n"
        . 'X-Sif-Key-Id: ' . $keyId . "\r\n"
        . 'X-Sif-Timestamp: ' . $at . "\r\n"
        . 'X-Sif-Request-Id: ' . $id . "\r\n"
        . "X-Sif-Actor-Id: test-operator\r\n"
        . 'X-Sif-Actor-Roles: ' . $role . "\r\n"
        . 'X-Sif-Signature: ' . $mac . "\r\n"
        . 'Content-Length: ' . strlen($body) . "\r\n\r\n" . $body;
    $sock = stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $errstr, 3);
    if (!is_resource($sock)) throw new RuntimeException('No local HTTP socket');
    stream_set_timeout($sock, 5);
    $offset = 0;
    while ($offset < strlen($request)) {
        $sent = fwrite($sock, substr($request, $offset));
        if (!is_int($sent) || $sent <= 0) throw new RuntimeException('Partial HTTP send failed');
        $offset += $sent;
    }
    $response = stream_get_contents($sock);
    fclose($sock);
    if (!is_string($response)) throw new RuntimeException('No HTTP response');
    [$head, $bytes] = array_pad(explode("\r\n\r\n", $response, 2), 2, '');
    preg_match('/^HTTP\/1\.[01] (\d{3})/D', $head, $parts);
    $headers = [];
    foreach (explode("\r\n", $head) as $line) {
        if (!str_contains($line, ':')) continue;
        [$key, $val] = explode(':', $line, 2);
        $headers[strtolower(trim($key))] = trim($val);
    }
    return [
        'status' => (int) ($parts[1] ?? 0),
        'headers' => $headers,
        'bytes' => $bytes,
        'json' => json_decode($bytes, true),
        'request_id' => $id,
    ];
};
$lastOf = static function (array $entries, string $table): ?array {
    for ($i = count($entries) - 1; $i >= 0; --$i) {
        if ($entries[$i]['table'] === $table) return $entries[$i]['values'];
    }
    return null;
};

try {
    $ready = false;
    for ($i = 0; $i < 60; $i++) {
        $sock = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $errstr, 0.1);
        if (is_resource($sock)) { fclose($sock); $ready = true; break; }
        usleep(50000);
    }
    if (!$ready) throw new RuntimeException('Loopback PHP server not ready');

    $get = $invoke('GET', '');
    $check($get['status'] === 405, 'GET blocked before SQL/HMAC');
    $check(count($rows()) === 0, 'GET does not write audit data');

    $large = $invoke('POST', str_repeat('x', 131073));
    $check($large['status'] === 413, 'oversized POST rejected before SQL/HMAC');
    $check(count($rows()) === 0, 'oversized POST creates no journal');

    $body = '{"document_id":8}';
    $ok = $invoke('POST', $body);
    $check($ok['status'] === 200, 'valid real HMAC downloads PDF');
    $check($ok['bytes'] === $pdf, 'exact immutable PDF bytes returned over HTTP');
    $check(($ok['headers']['content-type'] ?? '') === 'application/pdf', 'PDF MIME only');
    $check(str_contains(($ok['headers']['cache-control'] ?? ''), 'no-store'), 'no-store on PDF success');
    $check(count($rows()) === 2, 'one durable claim + one allowed document audit');
    $access = $lastOf($rows(), 'document_audit');
    $check(($access[4] ?? '') === 'ALLOWED' && ($access[12] ?? '') === 'OK', 'download ALLOWED audit is recorded');
    $check($lastOf($rows(), 'unresolved_audit') === null, 'known document does not create second generic audit');

    $before = count($rows());
    $replay = $invoke('POST', $body, 'FACTURACIO', $ok['request_id']);
    $check($replay['status'] === 409, 'replayed request id rejected by real authenticator/claim');
    $check(count($rows()) === $before + 1, 'replay recorded as unresolved denial, no second claim or PDF audit');
    $check(($lastOf($rows(), 'unresolved_audit')[13] ?? '') === 'AUTHENTICATION_REJECTED', 'replay reason classified');

    $before = count($rows());
    $badMac = $invoke('POST', $body, 'FACTURACIO', null, true);
    $check($badMac['status'] === 401, 'tampered MAC rejected');
    $check(count($rows()) === $before + 1, 'bad MAC creates only unresolved audit');
    $bad = $lastOf($rows(), 'unresolved_audit');
    $check(($bad[10] ?? '') === 'UNAUTHENTICATED' && array_key_exists(11, $bad) && $bad[11] === null, 'bad MAC does not trust actor');
    $check(($bad[1] ?? '') !== $badMac['request_id'], 'bad MAC does not copy unsigned request id');

    $before = count($rows());
    $invalidJson = $invoke('POST', '{not-json');
    $check($invalidJson['status'] === 422, 'signed malformed JSON refused');
    $check(count($rows()) === $before + 2, 'invalid JSON claims once and audits denial');
    $check(($lastOf($rows(), 'unresolved_audit')[13] ?? '') === 'INVALID_JSON', 'invalid JSON audit reason');

    $invalidId = $invoke('POST', '{"document_id":"008"}');
    $check($invalidId['status'] === 422, 'signed noncanonical document ID refused');
    $check(($lastOf($rows(), 'unresolved_audit')[13] ?? '') === 'INVALID_DOCUMENT_ID', 'invalid ID audited');

    $minimal = $invoke('POST', $body, 'SUPORT');
    $check($minimal['status'] === 403, 'signed MINIMAL role forbidden document');
    $check(($lastOf($rows(), 'document_audit')[4] ?? '') === 'DENIED', 'MINIMAL denied with document audit');

    foreach (['XML', 'QR', 'BIN'] as $type) {
        $result = $invoke('POST', $body, 'FACTURACIO', null, false, ['type' => $type]);
        $check($result['status'] === 403, $type . ' forbidden by UC078 policy');
        $check(($lastOf($rows(), 'document_audit')[4] ?? '') === 'DENIED', $type . ' denial audited');
    }

    $created = $invoke('POST', $body, 'FACTURACIO', null, false, ['status' => 'CREATED']);
    $check($created['status'] === 503, 'CREATED document unavailable');
    $check(($lastOf($rows(), 'document_audit')[12] ?? '') === 'DOCUMENT_STATUS', 'CREATED failure reason audited');

    $hash = $invoke('POST', $body, 'FACTURACIO', null, false, ['tamper_hash' => true]);
    $check($hash['status'] === 409, 'altered SHA256 document rejected');
    $check(($lastOf($rows(), 'document_audit')[12] ?? '') === 'HASH_MISMATCH', 'hash mismatch audit reason');

    $missing = $invoke('POST', '{"document_id":99}');
    $check($missing['status'] === 404, 'signed unknown document returns 404');
    $check(($lastOf($rows(), 'unresolved_audit')[13] ?? '') === 'DOCUMENT_NOT_FOUND', 'unknown document audited without fiscal UUID');

    $noClaim = $invoke('POST', $body, 'FACTURACIO', null, false, ['claim_error' => 'PREPARE']);
    $check($noClaim['status'] === 503, 'claim SQL failure forbids document');
    $check(($lastOf($rows(), 'unresolved_audit')[13] ?? '') === 'AUTHENTICATION_UNAVAILABLE', 'claim failure audited without claim');

    $noAccessAudit = $invoke('POST', $body, 'FACTURACIO', null, false, ['document_audit_error' => 'PREPARE']);
    $check($noAccessAudit['status'] >= 500, 'document audit SQL failure blocks downloaded bytes');
    $check(($noAccessAudit['json']['error'] ?? '') === 'Document service unavailable', 'audit SQL failure is redacted');

    $noUnresolvedAudit = $invoke('POST', '{"document_id":99}', 'FACTURACIO', null, false, ['unresolved_audit_error' => 'PREPARE']);
    $check($noUnresolvedAudit['status'] === 503, 'unresolved audit SQL failure forbids delivery');
    $check(($noUnresolvedAudit['json']['error'] ?? '') === 'Document service unavailable', 'unresolved audit SQL failure is redacted');

    echo "UC078/UC080 real signed HTTP loopback (fake PDO): {$pass} PASS, 0 FAIL\n";
} finally {
    proc_terminate($process);
    foreach ([$pipes[1], $pipes[2]] as $p) if (is_resource($p)) fclose($p);
    proc_close($process);
    foreach ([$endpoint, $root . '/src/autoload.php', $root . '/config/sif.php',
              $private . '/invoice.pdf', $stateFile, $journalFile] as $f) {
        if (is_file($f)) unlink($f);
    }
    foreach ([dirname($endpoint), $web . '/api', $web, $root . '/src', $root . '/config', $private, $root] as $dir) {
        if (is_dir($dir)) rmdir($dir);
    }
}
