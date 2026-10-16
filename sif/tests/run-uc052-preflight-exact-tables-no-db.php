<?php

declare(strict_types=1);

/** UC-052: the actual preflight under synthetic schema/connection, without MySQL. */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI and proc_open required');
}
$source = file_get_contents($argv[1] ?? dirname(__DIR__) . '/scripts/preflight-redsys-callback-queue.php');
if (!is_string($source) || $source === '') {
    throw new RuntimeException('Missing Redsys queue preflight source');
}
$blob = sha1('blob ' . strlen($source) . "\0" . $source);
$dir = sys_get_temp_dir() . '/uc052-exact-' . bin2hex(random_bytes(12));
$files = [
    'scripts/preflight-redsys-callback-queue.php' => $source,
    'scripts/process-redsys-callback-queue.php' => '<?php // synthetic presence only',
    'config/sif.php' => <<<'CFG'
<?php
return ['env' => getenv('UC052_ENV') ?: 'test',
 'redsys' => ['merchant_key' => 'synthetic'], 'legacy_db' => ['dsn' => 'synthetic']];
CFG,
    'src/autoload.php' => <<<'STUB'
<?php
namespace Prisma\Sif\Database;
final class ConnectionFactory {
    public static function make(array $config): FakeDb { return new FakeDb(); }
    public static function makeLegacy(array $config): FakeDb { return new FakeDb(); }
}
final class FakeDb {
    public function prepare(string $sql): FakeStatement {
        $safe = preg_match('/^\s*SELECT\s+1\s+FROM\s+information_schema\.TABLES\b/i', $sql) === 1
            && str_contains($sql, 'TABLE_SCHEMA = DATABASE()')
            && str_contains($sql, 'BINARY TABLE_NAME = BINARY ?')
            && str_contains($sql, "TABLE_TYPE = 'BASE TABLE'")
            && str_contains($sql, 'LIMIT 1') && substr_count($sql, '?') === 1;
        if (!$safe || getenv('UC052_DB_THROW') === '1') {
            throw new \RuntimeException('UC052_FAKE_SECRET_NOT_FOR_OUTPUT');
        }
        file_put_contents(getenv('UC052_PROBE'), "prepare-exact\n", FILE_APPEND);
        return new FakeStatement();
    }
    public function query(string $sql): FakeStatement {
        if (str_starts_with($sql, 'SHOW TABLES LIKE ')) {
            file_put_contents(getenv('UC052_PROBE'), "legacy-like-wildcard\n", FILE_APPEND);
            return new FakeStatement('1'); // A different table matches an underscore wildcard.
        }
        if (!str_contains($sql, 'SHOW COLUMNS FROM redsys_notifications')) {
            throw new \RuntimeException('UC052_FAKE_SECRET_NOT_FOR_OUTPUT');
        }
        return new FakeStatement('1', true);
    }
    public function quote(string $value): string { return "'" . $value . "'"; }
}
final class FakeStatement {
    private string|false $value;
    public function __construct(string|false $value = false, private bool $columns = false) {
        $this->value = $value;
    }
    public function execute(array $parameters = []): bool {
        if (count($parameters) !== 1 || !is_string($parameters[0])) {
            throw new \RuntimeException('UC052_FAKE_SECRET_NOT_FOR_OUTPUT');
        }
        $name = $parameters[0];
        file_put_contents(getenv('UC052_PROBE'), "table:{$name}\n", FILE_APPEND);
        $this->value = $name === getenv('UC052_MISSING') ? false : '1';
        return true;
    }
    public function fetchColumn(): string|false { return $this->value; }
    public function closeCursor(): bool { return true; }
    public function fetchAll(): array { return $this->columns ? array_fill(0, 4, []) : []; }
}
STUB,
];
$tables = ['redsys_payment_intent', 'redsys_notifications', 'redsys_callback_queue',
    'redsys_signed_callback_evidence', 'notification_outbox'];
$cases = [
    ['complete schema', '', 'test', false],
    ...array_map(static fn (string $name): array => ['missing exact ' . $name, $name, 'test', false], $tables),
    ['sanitized DB exception', '', 'test', true],
    ['production worker remains blocked', '', 'production', false],
];
$passed = 0;
$failed = 0;
if (!mkdir($dir, 0700)) { throw new RuntimeException('Cannot create test fixture'); }
try {
    foreach (['scripts', 'src', 'config'] as $subdir) {
        if (!mkdir($dir . '/' . $subdir, 0700)) { throw new RuntimeException('Fixture directory'); }
    }
    foreach ($files as $path => $contents) {
        if (file_put_contents($dir . '/' . $path, $contents) !== strlen($contents)) {
            throw new RuntimeException('Cannot write test fixture');
        }
    }
    echo "UC-052 exact-table preflight; PHP ", PHP_VERSION, "; blob ", $blob, PHP_EOL;
    foreach ($cases as [$label, $missing, $environment, $throw]) {
        $probe = $dir . '/probe';
        if (is_file($probe)) { unlink($probe); }
        $proc = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0',
            $dir . '/scripts/preflight-redsys-callback-queue.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir, [
                'UC052_PROBE' => $probe, 'UC052_MISSING' => $missing,
                'UC052_ENV' => $environment, 'UC052_DB_THROW' => $throw ? '1' : '0',
                'SIF_REDSYS_WORKER_ALLOW_PRODUCTION' => '0',
            ]);
        if (!is_resource($proc)) { throw new RuntimeException('Cannot execute fake preflight'); }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($proc);
        $events = is_file($probe) ? file_get_contents($probe) : '';
        $tableCalls = array_values(array_map(
            static fn (string $line): string => substr($line, 6),
            array_filter(explode("\n", (string) $events),
                static fn (string $line): bool => str_starts_with($line, 'table:'))
        ));
        $data = json_decode($output, true);
        $checks = is_array($data) ? ($data['checks'] ?? null) : null;
        $ok = is_array($checks) && ($data['read_only'] ?? null) === true
            && ($data['environment'] ?? null) === $environment
            && ($data['ok'] ?? null) === !in_array(false, $checks, true)
            && $exit === (($data['ok'] ?? false) ? 0 : 1)
            && $error === '' && !str_contains($output, 'UC052_FAKE_SECRET_NOT_FOR_OUTPUT')
            && !str_contains((string) $events, 'legacy-like-wildcard')
            && $tableCalls === ($throw ? [] : $tables)
            && ($throw || substr_count((string) $events, 'prepare-exact') === 1)
            && ($checks['redsys_callback_queue'] ?? null) === (!$throw && $missing !== 'redsys_callback_queue')
            && ($throw || ($checks['normalized_notification_columns'] ?? null) === true)
            && ($missing === '' || $throw || ($checks[$missing] ?? null) === false)
            && ($environment !== 'production' || ($checks['environment_safe_for_worker'] ?? null) === false)
            && (!$throw || ($data['errors']['database'] ?? null) === 'SIF_DATABASE_CONNECTIVITY_FAILED');
        $ok ? $passed++ : $failed++;
        echo json_encode(['case' => $label, 'result' => $ok ? 'PASS' : 'FAIL',
            'exact_table_probes' => count($tableCalls), 'live_database' => false]), PHP_EOL;
    }
} finally {
    if (is_file($dir . '/probe')) { unlink($dir . '/probe'); }
    foreach (array_keys($files) as $path) { if (is_file($dir . '/' . $path)) unlink($dir . '/' . $path); }
    foreach (['scripts', 'src', 'config'] as $subdir) { if (is_dir($dir . '/' . $subdir)) rmdir($dir . '/' . $subdir); }
    rmdir($dir);
}
echo "UC-052 exact-table preflight: {$passed} PASS, {$failed} FAIL (synthetic).\n";
exit($failed === 0 ? 0 : 1);
