<?php

declare(strict_types=1);

// Pure HTTP entrypoint gates. Runs synthetic requests in isolated PHP processes;
// no real MySQL/HTTP/FTP connection, runtime secrets or release mutation.
if (PHP_SAPI !== 'cli') {
    exit(2);
}

$root = sys_get_temp_dir() . '/uc010-dev-check-' . bin2hex(random_bytes(8));
$public = $root . '/public';
$private = $root . '/private/config';
mkdir($public, 0700, true);
mkdir($private, 0700, true);
mkdir($root . '/src', 0700, true);
mkdir($root . '/config', 0700, true);
copy(dirname(__DIR__) . '/tools/uc010-dev-readiness.php', $public . '/uc010-dev-readiness.php');
$token = str_repeat('S', 40);
$tokenPath = $private . '/uc010-readiness.token';
file_put_contents($tokenPath, $token);
file_put_contents($root . '/src/autoload.php', <<<'STUB'
<?php
namespace Prisma\Sif\Database;
class ConnectionFactory { public static function make(array $config): object { return new FakeDb(); } }
class MigrationRunner { public function __construct(string $root) {} public function files(): array { return ['synthetic-one.sql', 'synthetic-two.sql']; } }
class Uc010MigrationReadinessInspector {
    public function inspect(object $db, array $files, string $schema, string $expectedUuid): array {
        if ($schema !== 'sif_dev' || $expectedUuid !== 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee') {
            throw new \RuntimeException('Synthetic identity mismatch');
        }
        return ['ok' => true, 'status' => 'READY_FOR_MANUAL_REVIEW',
            'pending_count' => 1, 'next_pending' => 'synthetic-two.sql'];
    }
}
class FakeDb {
    public static bool $readOnlyStarted = false;
    public static bool $rolledBack = false;
    public static bool $unexpectedSqlWrite = false;
    private bool $nextReadOnly = false;
    private bool $active = false;
    public function exec(string $sql): int|false {
        if ($sql !== 'SET TRANSACTION READ ONLY') {
            self::$unexpectedSqlWrite = true;
            throw new \RuntimeException('Unexpected SQL execution by read-only diagnostic');
        }
        if (getenv('UC010_DENY_READONLY_TX') === '1') {
            return false;
        }
        $this->nextReadOnly = true;
        return 0;
    }
    public function beginTransaction(): bool {
        if (!$this->nextReadOnly) {
            throw new \RuntimeException('Read-only isolation was not requested');
        }
        $this->active = true;
        self::$readOnlyStarted = true;
        return true;
    }
    public function inTransaction(): bool { return $this->active; }
    public function rollBack(): bool {
        if (!$this->active) {
            throw new \RuntimeException('Unexpected rollback without transaction');
        }
        $this->active = false;
        self::$rolledBack = true;
        return true;
    }
    public function query(string $sql): FakeStatement {
        if (!$this->active) { throw new \RuntimeException('Query outside read-only transaction'); }
        return new FakeStatement($sql);
    }
    public function prepare(string $sql): FakeStatement {
        if (!$this->active) { throw new \RuntimeException('Prepare outside read-only transaction'); }
        return new FakeStatement($sql);
    }
}
class FakeStatement {
    private string $sql;
    private string $table = '';
    public function __construct(string $sql) { $this->sql = $sql; }
    public function execute(array $params): bool { $this->table = (string) ($params[0] ?? ''); return true; }
    public function fetchColumn(): mixed { return $this->sql === 'SELECT DATABASE()' ? 'sif_dev' : 1; }
}
namespace Prisma\Sif\Service;
class RuntimeVersionInspector {
    public function __construct(string $root, object $runner) {}
    public function inspect(object $db, array $config): array {
        return [
            'manifest' => ['ok' => true], 'git_revision' => str_repeat('a', 40),
            'schema_verified' => true, 'complete' => true,
            'schema_checks' => ['migration:one.sql' => true, 'migration:two.sql' => false],
        ];
    }
}
STUB);
$settings = ['env' => 'development', 'db' => ['dsn' => 'mysql:host=localhost;dbname=sif_dev;charset=utf8mb4'],
    'version_governance' => ['activation_enabled' => false]];
$writeConfig = static function (array $input) use ($root): void {
    file_put_contents($root . '/config/sif.php', "<?php return " . var_export($input, true) . ';');
};
$writeConfig($settings);

$run = static function (string $method, bool $https, string $host, mixed $provided = null, bool $secretsLoaded = true, string $expectedServerUuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', bool $denyReadonly = false) use ($public): array {
    $server = ['REQUEST_METHOD' => $method, 'HTTPS' => $https ? 'on' : 'off',
        'SERVER_PORT' => $https ? '443' : '80', 'HTTP_HOST' => $host];
    $code = 'putenv(' . var_export('SIF_UC010_DEV_EXPECTED_SERVER_UUID=' . $expectedServerUuid, true) . ');'
        . '$_SERVER = ' . var_export($server, true) . ';'
        . '$_POST = ' . var_export($provided === null ? [] : ['token' => $provided], true) . ';'
        . "putenv('SIF_RUNTIME_SECRETS_LOADED=" . ($secretsLoaded ? '1' : '0') . "');"
        . "putenv('UC010_DENY_READONLY_TX=" . ($denyReadonly ? '1' : '0') . "');"
        . 'ob_start(); include ' . var_export($public . '/uc010-dev-readiness.php', true) . ';'
        . '$body = ob_get_clean();'
        . '$dbProbe = class_exists(\Prisma\Sif\Database\FakeDb::class, false) ? ['
        . "'readonly_started' => \Prisma\Sif\Database\FakeDb::\$readOnlyStarted,"
        . "'rolled_back' => \Prisma\Sif\Database\FakeDb::\$rolledBack,"
        . "'unexpected_sql_write' => \Prisma\Sif\Database\FakeDb::\$unexpectedSqlWrite"
        . '] : null; echo json_encode(['
        . "'status' => http_response_code(), 'body' => \$body, 'db_probe' => \$dbProbe], JSON_THROW_ON_ERROR);";
    $pipes = [];
    $process = proc_open([PHP_BINARY, '-r', $code],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start synthetic PHP request');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0) {
        throw new RuntimeException('Synthetic request failed: ' . trim((string) $stderr));
    }
    return json_decode((string) $stdout, true, 512, JSON_THROW_ON_ERROR);
};

$cases = [
    'reject_http' => static fn (): bool => ($run('POST', false, 'pay-dev.prisma.cat', $token)['status'] ?? null) === 403,
    'reject_other_host' => static fn (): bool => ($run('POST', true, 'pay.prisma.cat', $token)['status'] ?? null) === 403,
    'allow_get_form_without_token_disclosure' => static function () use ($run, $token): bool {
        $result = $run('GET', true, 'pay-dev.prisma.cat');
        return $result['status'] === 200 && str_contains($result['body'], '<form')
            && !str_contains($result['body'], $token);
    },
    'reject_unsupported_verb' => static fn (): bool => ($run('PUT', true, 'pay-dev.prisma.cat')['status'] ?? null) === 405,
    'reject_missing_token' => static fn (): bool => ($run('POST', true, 'pay-dev.prisma.cat')['status'] ?? null) === 403,
    'reject_wrong_token' => static fn (): bool => ($run('POST', true, 'pay-dev.prisma.cat', str_repeat('Q', 40))['status'] ?? null) === 403,
    'reject_array_token' => static fn (): bool => ($run('POST', true, 'pay-dev.prisma.cat', ['unexpected'])['status'] ?? null) === 403,
    'reject_stale_token' => static function () use ($run, $token, $tokenPath): bool {
        touch($tokenPath, time() - 3700);
        $result = $run('POST', true, 'pay-dev.prisma.cat', $token);
        touch($tokenPath);
        return $result['status'] === 403;
    },
    'reject_production_environment_before_connection' => static function () use ($run, $token, $writeConfig, $settings): bool {
        $changed = $settings;
        $changed['env'] = 'production';
        $changed['db']['dsn'] = 'mysql:host=localhost;dbname=factures';
        $writeConfig($changed);
        $result = $run('POST', true, 'pay-dev.prisma.cat', $token);
        $writeConfig($settings);
        return $result['status'] === 403 && str_contains($result['body'], 'DEV_SIF_DB_REQUIRED');
    },
    'reject_other_db_before_connection' => static function () use ($run, $token, $writeConfig, $settings): bool {
        $changed = $settings;
        $changed['db']['dsn'] = 'mysql:host=localhost;dbname=sif_pre';
        $writeConfig($changed);
        $result = $run('POST', true, 'pay-dev.prisma.cat', $token);
        $writeConfig($settings);
        return $result['status'] === 403;
    },
    'deny_missing_server_uuid_before_db_connection' => static function () use ($run, $token): bool {
        $result = $run('POST', true, 'pay-dev.prisma.cat', $token, true, '');
        return $result['status'] === 422
            && str_contains($result['body'], 'EXPECTED_SERVER_UUID_NOT_CONFIGURED');
    },
    'deny_wrong_server_uuid' => static function () use ($run, $token): bool {
        $result = $run('POST', true, 'pay-dev.prisma.cat', $token, true, 'ffffffff-bbbb-cccc-dddd-eeeeeeeeeeee');
        return $result['status'] === 422
            && str_contains($result['body'], 'MIGRATION_IDENTITY_OR_PREFLIGHT_FAILED');
    },
    'read_only_summary_and_no_secrets' => static function () use ($run, $token): bool {
        $result = $run('POST', true, 'pay-dev.prisma.cat', $token);
        $body = json_decode($result['body'], true);
        return $result['status'] === 200 && ($body['ok'] ?? false) === true
            && ($body['sql_writes_executed'] ?? null) === false
            && ($body['activation_authorized'] ?? null) === false
            && ($body['pending_migration_count'] ?? null) === 1
            && !str_contains($result['body'], $token)
            && !str_contains($result['body'], 'mysql:')
            && !str_contains($result['body'], '/private/');
    },
    'enforce_readonly_transaction_and_rollback' => static function () use ($run, $token): bool {
        $result = $run('POST', true, 'pay-dev.prisma.cat', $token);
        return ($result['status'] ?? null) === 200
            && ($result['db_probe']['readonly_started'] ?? false) === true
            && ($result['db_probe']['rolled_back'] ?? false) === true
            && ($result['db_probe']['unexpected_sql_write'] ?? true) === false;
    },
    'rollback_readonly_on_identity_failure' => static function () use ($run, $token): bool {
        $result = $run('POST', true, 'pay-dev.prisma.cat', $token, true,
            'ffffffff-bbbb-cccc-dddd-eeeeeeeeeeee');
        return ($result['status'] ?? null) === 422
            && ($result['db_probe']['readonly_started'] ?? false) === true
            && ($result['db_probe']['rolled_back'] ?? false) === true;
    },
    'deny_if_readonly_transaction_unavailable' => static function () use ($run, $token): bool {
        $result = $run('POST', true, 'pay-dev.prisma.cat', $token, true,
            'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', true);
        return ($result['status'] ?? null) === 500
            && str_contains($result['body'], 'READONLY_INSPECTION_FAILED')
            && ($result['db_probe']['readonly_started'] ?? true) === false;
    },
    'read_only_summary_blocks_missing_secrets' => static function () use ($run, $token): bool {
        $result = $run('POST', true, 'pay-dev.prisma.cat', $token, false);
        $body = json_decode($result['body'], true);
        return ($body['runtime_readiness'] ?? null) === 'BLOCKED'
            && in_array('private_runtime_secrets_loaded', $body['blocking_checks'] ?? [], true);
    },
];

$passed = 0;
$failed = 0;
try {
    foreach ($cases as $name => $case) {
        try {
            if (!$case()) {
                throw new RuntimeException('Assertion failed');
            }
            echo "[PASS] {$name}\n";
            $passed++;
        } catch (Throwable $exception) {
            echo "[FAIL] {$name}: {$exception->getMessage()}\n";
            $failed++;
        }
    }
} finally {
    foreach ([$public . '/uc010-dev-readiness.php', $root . '/src/autoload.php',
        $root . '/config/sif.php', $tokenPath] as $file) {
        @unlink($file);
    }
    foreach ([$public, $private, $root . '/private', $root . '/src', $root . '/config', $root] as $dir) {
        @rmdir($dir);
    }
}
echo "UC-010 PAY-DEV web readiness: {$passed} pass, {$failed} fail (synthetic, no DB/HTTP).\n";
exit($failed === 0 ? 0 : 1);
