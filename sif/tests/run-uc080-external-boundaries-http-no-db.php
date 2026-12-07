<?php

declare(strict_types=1);

// Deferred QA asset for #1376. Run only when post-upload validation is authorized.
// REAL external endpoints, private INI loader, HMAC/replay and audit repositories.
// HTTP stays on loopback; only config/ConnectionFactory/PDO are synthetic. This
// does not validate MySQL transactions, Moodle, TLS, grant delivery or hosting.
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')
    || !function_exists('stream_socket_server') || !class_exists('PDO')) {
    fwrite(STDERR, "[NOT EXECUTED] PHP CLI/process/socket/PDO required\n");
    exit(2);
}

$sif = dirname(__DIR__);
$autoload = $sif . '/src/autoload.php';
foreach ([
    'src/autoload.php', 'config/load-runtime-secrets.php',
    'public/api/documents/external-admin.php', 'public/api/documents/external-download.php',
    'src/Service/InternalApiAuthenticator.php', 'src/Repository/InternalApiRequestRepository.php',
    'src/Repository/SifAuditEventRepository.php', 'src/Domain/UuidGenerator.php',
    'src/Exception/SifException.php', 'src/Http/JsonResponse.php',
    'src/Service/ExternalDocumentGrantAdministrationService.php',
    'src/Repository/DocumentAccessRepository.php', 'src/Repository/InvoiceReadRepository.php',
    'src/Repository/FiscalDocumentAccessRepository.php',
    'src/Contract/DocumentAuthorizationPolicyInterface.php',
    'src/Service/ResolvedDocumentAuthorizationPolicy.php',
    'src/Service/InvoiceDocumentAccessService.php', 'src/Service/PrivateDocumentStore.php',
] as $relative) {
    if (!is_file($sif . '/' . $relative)) {
        fwrite(STDERR, "[NOT EXECUTED] Incomplete source checkout: {$relative}\n");
        exit(2);
    }
}
$root = sys_get_temp_dir() . '/uc080-external-boundaries-' . bin2hex(random_bytes(7));
$public = $root . '/public';
$runtimeFile = $root . '/private/config/runtime-secrets.ini';
$auditFile = $root . '/audit.ndjson';
$claimsFile = $root . '/claims.txt';
$traceFile = $root . '/trace.txt';
$directories = [$root, $public, $public . '/api', $public . '/api/documents',
    $root . '/src', $root . '/config', $root . '/private', $root . '/private/config'];
$files = [];
$process = null;
$pipes = [];
$pass = 0;
$write = static function (string $path, string $bytes) use (&$files): void {
    if (file_put_contents($path, $bytes) !== strlen($bytes)) {
        throw new RuntimeException('Cannot write synthetic fixture');
    }
    $files[$path] = true;
};
$check = static function (bool $ok, string $name) use (&$pass): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $name);
    ++$pass;
    echo "[PASS] {$name}\n";
};
$lines = static function (string $path): array {
    return file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
};
$baseIni = [
    'SIF_ENV' => 'test',
    'SIF_UC080_EXTERNAL_ENABLED' => '1',
    'SIF_UC080_GRANT_ADMIN_ENABLED' => '1',
    'SIF_UC080_ADMIN_KEY_ID' => 'uc080-synthetic-admin',
    'SIF_UC080_ADMIN_HMAC_SECRET' => 'UC080-SYNTHETIC-ADMIN-SECRET-NOT-FOR-REAL-USE',
    'SIF_UC080_GRANT_ADMIN_ROLES' => 'FACTURACIO',
    'SIF_UC080_PORTAL_KEY_ID' => 'uc080-synthetic-portal',
    'SIF_UC080_PORTAL_HMAC_SECRET' => 'UC080-SYNTHETIC-PORTAL-SECRET-NOT-FOR-REAL-USE',
    'SIF_UC080_CAMPUS_ORIGIN' => 'https://uc080.example.test',
];
$configure = static function (array $overrides = []) use ($baseIni, $runtimeFile, $write): void {
    $ini = '';
    foreach (array_replace($baseIni, $overrides) as $name => $value) {
        $ini .= $name . '="' . $value . '"' . "\n";
    }
    $write($runtimeFile, $ini);
};

try {
    foreach ($directories as $dir) {
        if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create synthetic fixture');
    }
    foreach (['external-admin.php', 'external-download.php'] as $name) {
        $target = $public . '/api/documents/' . $name;
        if (!copy($sif . '/public/api/documents/' . $name, $target)) {
            throw new RuntimeException('Cannot stage canonical endpoint');
        }
        $files[$target] = true;
    }
    $loader = $root . '/config/load-runtime-secrets.php';
    if (!copy($sif . '/config/load-runtime-secrets.php', $loader)) {
        throw new RuntimeException('Cannot stage canonical private INI loader');
    }
    $files[$loader] = true;
    $stub = <<<'STUB'
<?php
namespace {
    final class Uc080ExternalSyntheticPDO extends \PDO
    {
        public function __construct() {}
        public function inTransaction(): bool { return false; }
        public function getAttribute(int $attribute): mixed { return \PDO::ERRMODE_EXCEPTION; }
        public function beginTransaction(): bool
        {
            // Deliberate plain exception after authenticated admin input.
            // No real or simulated administrative write is allowed here.
            throw new \RuntimeException('PRIVATE-UC080-TRANSACTION-DETAIL');
        }
        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            if (str_contains($query, 'INSERT INTO internal_api_request')) {
                if (($_SERVER['HTTP_X_UC080_CASE'] ?? '') === 'auth-error') {
                    throw new \RuntimeException('PRIVATE-UC080-REPLAY-DETAIL');
                }
                return new Uc080ExternalClaimStatement();
            }
            if (str_contains($query, 'INSERT INTO sif_audit_event')) {
                return new Uc080ExternalAuditStatement();
            }
            throw new \RuntimeException('Fixture permits only replay and audit INSERTs');
        }
    }
    final class Uc080ExternalClaimStatement extends \PDOStatement
    {
        private string $state = '00000';
        public function execute(?array $params = null): bool
        {
            $path = getenv('UC080_FIXTURE_ROOT') . '/claims.txt';
            $id = (string) ($params[0] ?? '');
            if (in_array($id, file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], true)) {
                $this->state = '23000';
                return false;
            }
            return file_put_contents($path, $id . "\n", FILE_APPEND | LOCK_EX) !== false;
        }
        public function errorCode(): ?string { return $this->state; }
    }
    final class Uc080ExternalAuditStatement extends \PDOStatement
    {
        public function execute(?array $params = null): bool
        {
            if (($_SERVER['HTTP_X_UC080_CASE'] ?? '') === 'audit-error') return false;
            return file_put_contents(getenv('UC080_FIXTURE_ROOT') . '/audit.ndjson',
                json_encode($params, JSON_THROW_ON_ERROR) . "\n", FILE_APPEND | LOCK_EX) !== false;
        }
    }
}
namespace Prisma\Sif\Database {
    final class ConnectionFactory
    {
        public static function make(array $config): \PDO
        {
            file_put_contents(getenv('UC080_FIXTURE_ROOT') . '/trace.txt', "db\n", FILE_APPEND | LOCK_EX);
            return new \Uc080ExternalSyntheticPDO();
        }
    }
}
namespace { require __REAL_AUTOLOAD__; }
STUB;
    $write($root . '/src/autoload.php', str_replace('__REAL_AUTOLOAD__', var_export($autoload, true), $stub));
    $write($root . '/config/sif.php', <<<'CONFIG'
<?php
require_once __DIR__ . '/load-runtime-secrets.php';
file_put_contents(getenv('UC080_FIXTURE_ROOT') . '/trace.txt', "config\n", FILE_APPEND | LOCK_EX);
return [
    'env' => getenv('SIF_ENV') ?: 'UNKNOWN',
    'documents' => ['root' => __DIR__ . '/../private/' .
        (($_SERVER['HTTP_X_UC080_CASE'] ?? '') === 'storage-error' ? 'missing-document-root' : '')],
];
CONFIG);
    foreach ([$auditFile, $claimsFile, $traceFile] as $file) $write($file, '');
    $configure();
    $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!is_resource($listener)) throw new RuntimeException('Cannot reserve loopback port');
    preg_match('/:(\d+)$/D', (string) stream_socket_get_name($listener, false), $match);
    $port = (int) ($match[1] ?? 0);
    fclose($listener);
    if ($port <= 0) throw new RuntimeException('Invalid loopback port');
    // No inherited SIF variables: both feature flags and all credentials must
    // come from the private INI discovered by the REAL endpoint bootstrap.
    $logFile = $root . '/http.log';
    $files[$logFile] = true;
    $process = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-S', '127.0.0.1:' . $port, '-t', $public],
        [['pipe', 'r'], ['file', $logFile, 'a'], ['file', $logFile, 'a']], $pipes,
        $root, ['UC080_FIXTURE_ROOT' => $root]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start fixture server');
    fclose($pipes[0]);
    $ready = false;
    for ($i = 0; $i < 60; ++$i) {
        $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $ec, $em, 0.1);
        if (is_resource($socket)) { fclose($socket); $ready = true; break; }
        usleep(50000);
    }
    if (!$ready) throw new RuntimeException('Fixture server unavailable');

    $request = static function (string $channel, string $method, string $body,
        string $case = '', ?string $fixedId = null) use ($port, $baseIni): array {
        $path = '/api/documents/external-' . ($channel === 'admin' ? 'admin' : 'download') . '.php';
        $prefix = $channel === 'admin' ? 'ADMIN' : 'PORTAL';
        $key = $baseIni['SIF_UC080_' . $prefix . '_KEY_ID'];
        $secret = $baseIni['SIF_UC080_' . $prefix . '_HMAC_SECRET'];
        $actor = $channel === 'admin' ? 'trusted-test-operator' : '42';
        $roles = $channel === 'admin' ? 'FACTURACIO' : 'EXTERNAL_CAMPUS';
        if ($case === 'auth-deny') { $key = 'PRIVATE-UNTRUSTED-KEY'; $actor = 'PRIVATE-UNTRUSTED-ACTOR'; }
        $hex = bin2hex(random_bytes(16));
        $id = $fixedId ?? substr($hex, 0, 8) . '-' . substr($hex, 8, 4)
            . '-4' . substr($hex, 13, 3) . '-8' . substr($hex, 17, 3) . '-' . substr($hex, 20, 12);
        $time = (string) time();
        $signature = hash_hmac('sha256', implode("\n", [
            $method, $path, $time, $id, $actor, $roles, hash('sha256', $body),
        ]), $secret);
        $socket = stream_socket_client('tcp://127.0.0.1:' . $port, $ec, $em, 2);
        if (!is_resource($socket)) throw new RuntimeException('Cannot connect to fixture');
        stream_set_timeout($socket, 5);
        $wire = $method . ' ' . $path . " HTTP/1.1\r\nHost: localhost\r\nConnection: close\r\n"
            . "Content-Type: application/json\r\nX-Uc080-Case: {$case}\r\n"
            . "X-Sif-Key-Id: {$key}\r\nX-Sif-Timestamp: {$time}\r\nX-Sif-Request-Id: {$id}\r\n"
            . "X-Sif-Actor-Id: {$actor}\r\nX-Sif-Actor-Roles: {$roles}\r\nX-Sif-Signature: {$signature}\r\n"
            . 'Content-Length: ' . strlen($body) . "\r\n\r\n" . $body;
        try {
            for ($offset = 0; $offset < strlen($wire);) {
                $written = fwrite($socket, substr($wire, $offset));
                if (!is_int($written) || $written <= 0) throw new RuntimeException('Fixture send failed');
                $offset += $written;
            }
            $response = stream_get_contents($socket, 262144);
        } finally { fclose($socket); }
        preg_match('/^HTTP\/1\.[01] (\d{3})/', (string) $response, $m);
        [$headers, $json] = array_pad(explode("\r\n\r\n", (string) $response, 2), 2, '');
        return ['status' => (int) ($m[1] ?? 0), 'payload' => json_decode($json, true),
            'raw' => (string) $response, 'headers' => $headers, 'id' => $id, 'actor' => $actor];
    };
    $expect = static function (array $response, int $status, string $name) use ($check, $baseIni): void {
        $check($response['status'] === $status, $name . ': HTTP ' . $status);
        $check(($response['payload']['ok'] ?? null) === false, $name . ': JSON failure');
        $check(str_contains(strtolower($response['headers']), 'no-store'), $name . ': no-store');
        foreach (['PRIVATE-', $baseIni['SIF_UC080_ADMIN_HMAC_SECRET'], $baseIni['SIF_UC080_PORTAL_HMAC_SECRET']] as $marker) {
            $check(!str_contains($response['raw'], $marker), $name . ': no private diagnostics');
        }
    };
    $expectAudit = static function (string $channel, array $response, int $before,
        bool $trusted, string $result) use ($lines, $auditFile, $check, $baseIni): void {
        $all = $lines($auditFile);
        $check(count($all) === $before + 1, $channel . ': one committed transversal event');
        $row = json_decode((string) end($all), true, 32, JSON_THROW_ON_ERROR);
        $check(($row[5] ?? null) === $result, $channel . ': audit result ' . $result);
        $check(($row[6] ?? null) === 'FISCAL_DOCUMENT' && array_key_exists(7, $row)
            && $row[7] === null, $channel . ': no invented fiscal document');
        $check(($row[8] ?? null) === 'TEST', $channel . ': environment loaded from private INI');
        $check(($row[9] ?? null) === ($channel === 'admin' ? 'INTERNAL_API' : 'EXTERNAL_PORTAL'),
            $channel . ': correct audit channel');
        if ($trusted) {
            $check(($row[10] ?? null) === ($channel === 'admin' ? 'INTERNAL_USER' : 'EXTERNAL_USER')
                && ($row[11] ?? null) === $response['actor'], $channel . ': authenticated actor retained');
            $check(($row[1] ?? null) === $response['id'] && ($row[2] ?? null) === $response['id'],
                $channel . ': signed request correlation retained');
        } else {
            $check(($row[10] ?? null) === 'UNAUTHENTICATED' && array_key_exists(11, $row)
                && $row[11] === null, $channel . ': unsigned identity rejected');
            $check(($row[1] ?? '') !== $response['id'], $channel . ': server correlation for rejected HMAC');
        }
        foreach (['PRIVATE-', $baseIni['SIF_UC080_ADMIN_HMAC_SECRET'], $baseIni['SIF_UC080_PORTAL_HMAC_SECRET']] as $marker) {
            $check(!str_contains((string) end($all), $marker), $channel . ': audit excludes untrusted/private input');
        }
    };

    foreach (['admin', 'portal'] as $channel) {
        $flag = $channel === 'admin' ? 'SIF_UC080_GRANT_ADMIN_ENABLED' : 'SIF_UC080_EXTERNAL_ENABLED';
        $configure([$flag => '0']);
        $beforeTrace = count($lines($traceFile));
        $beforeAudit = count($lines($auditFile));
        $expect($request($channel, 'POST', '{}'), 503, $channel . ' OFF');
        $check(count($lines($traceFile)) === $beforeTrace && count($lines($auditFile)) === $beforeAudit,
            $channel . ': OFF before config/DB/audit');

        $configure();
        foreach ([['GET', '', 405], ['POST', str_repeat('x', 131073), 413]] as [$method, $body, $status]) {
            $expect($request($channel, $method, $body), $status, $channel . ' early boundary');
            $check(count($lines($traceFile)) === $beforeTrace && count($lines($auditFile)) === $beforeAudit,
                $channel . ': method/size rejected before config/DB/audit');
        }

        foreach ([['', 422, true, 'DENIED'], ['auth-deny', 403, false, 'DENIED'],
            ['auth-error', 503, false, 'FAILED']] as [$case, $status, $trusted, $result]) {
            $before = count($lines($auditFile));
            $response = $request($channel, 'POST', '{PRIVATE-invalid-json', $case);
            $expect($response, $status, $channel . '/' . ($case ?: 'authenticated JSON'));
            $expectAudit($channel, $response, $before, $trusted, $result);
        }

        $before = count($lines($auditFile));
        $expect($request($channel, 'POST', '{PRIVATE-invalid-json', 'audit-error'), 503,
            $channel . ' failed journal INSERT');
        $check(count($lines($auditFile)) === $before, $channel . ': no fabricated audit success');

        $first = $request($channel, 'POST', '{PRIVATE-invalid-json');
        $expect($first, 422, $channel . ' initial replay claim');
        $beforeClaims = $lines($claimsFile);
        $before = count($lines($auditFile));
        $replay = $request($channel, 'POST', '{PRIVATE-invalid-json', '', $first['id']);
        $expect($replay, 409, $channel . ' replay');
        $check($lines($claimsFile) === $beforeClaims, $channel . ': no duplicate replay claim');
        $expectAudit($channel, $replay, $before, false, 'DENIED');

        $body = $channel === 'admin'
            ? '{"operation":"REVOKE_GRANT","uuid_grant":"123e4567-e89b-42d3-a456-426614174000"}'
            : json_encode(['document_id' => 17, 'token' => str_repeat('a', 64),
                'campus_origin' => $baseIni['SIF_UC080_CAMPUS_ORIGIN']], JSON_THROW_ON_ERROR);
        $before = count($lines($auditFile));
        $response = $request($channel, 'POST', $body, $channel === 'portal' ? 'storage-error' : 'operation-error');
        $expect($response, 503, $channel . ' authenticated runtime exception');
        $expectAudit($channel, $response, $before, true, 'FAILED');

        foreach (['KEY_ID', 'HMAC_SECRET'] as $field) {
            $configure(['SIF_UC080_PORTAL_' . $field => $baseIni['SIF_UC080_ADMIN_' . $field]]);
            $beforeDb = count(array_filter($lines($traceFile), static fn(string $line): bool => $line === 'db'));
            $before = count($lines($auditFile));
            $expect($request($channel, 'POST', '{}'), 503, $channel . ' reused ' . $field);
            $afterDb = count(array_filter($lines($traceFile), static fn(string $line): bool => $line === 'db'));
            $check($afterDb === $beforeDb && count($lines($auditFile)) === $before,
                $channel . ': peer credential collision rejected before DB');
        }
        $configure();
    }
    echo "UC-080 external endpoint boundaries: {$pass} PASS, 0 FAIL (synthetic PDO only)\n";
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        proc_close($process);
    }
    foreach (array_keys($files) as $file) if (is_file($file)) unlink($file);
    foreach (array_reverse($directories) as $dir) if (is_dir($dir)) rmdir($dir);
}
