<?php

declare(strict_types=1);

/** UC-052: isolated CLI contract tests. No real config, PDO connection or SQL mutation. */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI with proc_open required');
}

$sourcePath = dirname(__DIR__) . '/scripts/inspect-redsys-callback-queue.php';
$source = file_get_contents($sourcePath);
if (!is_string($source) || $source === '') {
    throw new RuntimeException('Cannot read UC-052 inspection CLI');
}
$blob = sha1('blob ' . strlen($source) . "\0" . $source);
$tmp = sys_get_temp_dir() . '/uc052-inspect-' . bin2hex(random_bytes(12));
if (!mkdir($tmp, 0700)) {
    throw new RuntimeException('Could not create inspection fixture');
}

$passed = 0;
$failed = 0;
$cases = [
    ['no arguments', [], 'reject'],
    ['positional', ['AA11'], 'reject'],
    ['unknown option', ['--unknown=AA11'], 'reject'],
    ['duplicate option', ['--ds-order=AA11', '--ds-order=BB22'], 'reject'],
    ['extra positional', ['--ds-order=AA11', 'extra'], 'reject'],
    ['empty order', ['--ds-order='], 'reject'],
    ['short order', ['--ds-order=ABC'], 'reject'],
    ['long order', ['--ds-order=' . str_repeat('A', 41)], 'reject'],
    ['order with spaces', ['--ds-order=AA 11'], 'reject'],
    ['order with dash', ['--ds-order=AA-11'], 'reject'],
    ['order with underscore', ['--ds-order=AA_11'], 'reject'],
    ['SQL injection', ["--ds-order=AA11' OR 1=1"], 'reject'],
    ['newline', ["--ds-order=AA11\n"], 'reject'],
    ['unicode', ['--ds-order=ÀA11'], 'reject'],
    ['blank option', ['--ds-order'], 'reject'],
    ['minimum valid', ['--ds-order=AA11'], 'found'],
    ['maximum valid', ['--ds-order=' . str_repeat('A', 40)], 'missing'],
    ['missing valid', ['--ds-order=NONE'], 'missing'],
    ['case-sensitive order', ['--ds-order=aa11'], 'missing'],
    ['db exception redacted', ['--ds-order=ERRR'], 'error'],
];

try {
    foreach (['scripts', 'src', 'config'] as $dir) {
        if (!mkdir($tmp . '/' . $dir, 0700)) {
            throw new RuntimeException('Cannot create fixture subdirectory');
        }
    }
    $files = [
        'scripts/inspect-redsys-callback-queue.php' => $source,
        'src/autoload.php' => <<<'PHP_SRC'
<?php
namespace Prisma\Sif\Database;
final class ConnectionFactory
{
    public static function make(array $config): FakeDb
    {
        file_put_contents(getenv('UC052_INSPECT_PROBE'), "connection-attempt\n", FILE_APPEND);
        return new FakeDb();
    }
}
final class FakeDb
{
    public function prepare(string $sql): FakeStatement
    {
        if (!preg_match('/^\s*SELECT\s/i', $sql)
            || preg_match('/\b(?:INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|REPLACE)\b/i', $sql)
            || substr_count($sql, '?') !== 3
            || !str_contains($sql, 'AS STALE_PROCESSING_CANDIDATE')
            || !str_contains($sql, 'q.LOCKED_AT < ?')
            || !str_contains($sql, 'BINARY n.DS_ORDER = BINARY ?')
            || !str_contains($sql, 'LIMIT 51')
            || !str_contains($sql, 'AS HAS_OWNER')
            || !str_contains($sql, 'AS HAS_ERROR')
        ) {
            throw new \RuntimeException('Unsafe or non-parameterized SQL');
        }
        file_put_contents(getenv('UC052_INSPECT_PROBE'), "read-only-prepare\n", FILE_APPEND);
        return new FakeStatement();
    }
}
final class FakeStatement
{
    private string $order = '';
    public function execute(array $args): bool
    {
        $threshold = isset($args[0]) ? strtotime((string) $args[0]) : false;
        if (count($args) !== 3 || $args[1] !== $args[2]
            || $threshold === false || abs(time() - $threshold - 900) > 60
        ) {
            throw new \RuntimeException('Stale threshold or DS_ORDER binding mismatch');
        }
        $this->order = $args[1];
        file_put_contents(getenv('UC052_INSPECT_PROBE'), "bound=" . $this->order . "\n", FILE_APPEND);
        return true;
    }
    public function fetchAll(int $mode): array
    {
        if ($mode !== \PDO::FETCH_ASSOC) {
            throw new \RuntimeException('Wrong fetch mode');
        }
        if ($this->order === 'ERRR') {
            throw new \RuntimeException('Sensitive-DB-password-DO-NOT-DISCLOSE');
        }
        if ($this->order !== 'AA11') {
            return [];
        }
        return [
            [
                'UUID_JOB' => 'job-1', 'UUID_INTENT' => 'intent-1',
                'SOURCE_TYPE' => 'CURS', 'STATUS' => 'PROCESSED',
                'ATTEMPTS' => '1', 'AVAILABLE_AT' => '2026-10-15 09:00:00',
                'LOCKED_AT' => null, 'HAS_OWNER' => '0',
                'STALE_PROCESSING_CANDIDATE' => '0', 'HAS_ERROR' => '1', 'LAST_ERROR' => 'PASSWORD-MUST-NOT-LEAK',
                'UUID_FACTURA' => 'fact-1', 'UUID_PAYMENT' => 'pay-1',
                'PROCESSED_AT' => '2026-10-15 09:00:03',
                'CREATED_AT' => '2026-10-15 09:00:00',
            ],
            [
                'UUID_JOB' => 'job-2', 'UUID_INTENT' => 'intent-2',
                'SOURCE_TYPE' => 'CURS', 'STATUS' => 'INCIDENT',
                'ATTEMPTS' => '5', 'AVAILABLE_AT' => '2026-10-15 08:00:00',
                'LOCKED_AT' => null, 'HAS_OWNER' => '1',
                'STALE_PROCESSING_CANDIDATE' => '0', 'HAS_ERROR' => '1', 'LOCKED_BY' => 'private-worker-name',
                'LAST_ERROR' => 'SECRET-ERROR',
                'UUID_FACTURA' => null, 'UUID_PAYMENT' => null,
                'PROCESSED_AT' => null,
                'CREATED_AT' => '2026-10-15 08:00:00',
            ],
            [
                'UUID_JOB' => 'job-3', 'UUID_INTENT' => 'intent-3',
                'SOURCE_TYPE' => 'CURS', 'STATUS' => 'PROCESSING',
                'ATTEMPTS' => '2', 'AVAILABLE_AT' => '2026-10-15 08:00:00',
                'LOCKED_AT' => '2026-10-15 08:00:00', 'HAS_OWNER' => '1',
                'STALE_PROCESSING_CANDIDATE' => '1', 'HAS_ERROR' => '0',
                'UUID_FACTURA' => null, 'UUID_PAYMENT' => null,
                'PROCESSED_AT' => null, 'CREATED_AT' => '2026-10-15 08:00:00',
            ],
            [
                'UUID_JOB' => 'job-4', 'UUID_INTENT' => 'intent-4',
                'SOURCE_TYPE' => 'CURS', 'STATUS' => 'PROCESSING',
                'ATTEMPTS' => '1', 'AVAILABLE_AT' => '2026-10-15 08:00:00',
                'LOCKED_AT' => '2026-10-15 08:00:00', 'HAS_OWNER' => '1',
                'STALE_PROCESSING_CANDIDATE' => '0', 'HAS_ERROR' => '0',
                'UUID_FACTURA' => null, 'UUID_PAYMENT' => null,
                'PROCESSED_AT' => null, 'CREATED_AT' => '2026-10-15 08:00:00',
            ],
        ];
    }
}
namespace Prisma\Sif\Service;
// UC-003 separately tests the REAL database-clock class; this legacy CLI
// fixture substitutes only its clock adapter (FakeDb is not a real PDO).
final class RedsysCallbackQueueClock
{
    public static function now(\Prisma\Sif\Database\FakeDb $db): \DateTimeImmutable
    {
        return new \DateTimeImmutable();
    }
}
// This isolated UC052 fixture tests adapter ordering and report redaction.
// The real UC086 ledger/output barrier is exercised with MySQL in
// PaymentClosureAuditTest; this stub does not claim durable persistence.
final class PaymentCliReportAudit
{
    public static function start(\Prisma\Sif\Database\FakeDb $db, array $config, string $scope, string $action): void
    {
        if ($scope !== 'inspect-redsys-callback-queue' || $action !== 'EXPORT') {
            throw new \RuntimeException('Unexpected audit adapter');
        }
        file_put_contents(getenv('UC052_INSPECT_PROBE'), "audit-request\n", FILE_APPEND);
        register_shutdown_function(static function (): void {
            file_put_contents(getenv('UC052_INSPECT_PROBE'), "audit-terminal\n", FILE_APPEND);
        });
    }
}
PHP_SRC,
        'config/sif.php' => <<<'PHP_SRC'
<?php
file_put_contents(getenv('UC052_INSPECT_PROBE'), "config-loaded\n", FILE_APPEND);
return ['env' => 'test'];
PHP_SRC,
    ];
    foreach ($files as $path => $contents) {
        if (file_put_contents($tmp . '/' . $path, $contents) !== strlen($contents)) {
            throw new RuntimeException('Cannot write fixture file');
        }
    }
    echo 'UC-052 inspect CLI | PHP ', PHP_VERSION, ' | source_git_blob=', $blob, PHP_EOL;
    foreach ($cases as $i => [$label, $arguments, $expected]) {
        $probe = $tmp . '/probe-' . $i;
        $process = proc_open(
            array_merge([PHP_BINARY, $tmp . '/scripts/inspect-redsys-callback-queue.php'], $arguments),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $tmp,
            ['UC052_INSPECT_PROBE' => $probe]
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Could not run isolated CLI');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $events = is_file($probe) ? file_get_contents($probe) : '';
        $data = json_decode($stdout, true);
        $order = $arguments === [] ? '' : substr((string) $arguments[0], strlen('--ds-order='));
        $expectedEvents = "config-loaded\nconnection-attempt\naudit-request\nread-only-prepare\nbound={$order}\naudit-terminal\n";
        $ok = match ($expected) {
            'reject' => $exit === 1 && $events === '' && $stdout === ''
                && str_contains($stderr, 'Usage:'),
            'found' => $exit === 0 && $stderr === '' && $events === $expectedEvents
                && is_array($data) && $data['ok'] === true && $data['found'] === true
                && $data['count'] === 4 && $data['settlement_verified'] === false
                && $data['stale_after_minutes'] === 15
                && $data['jobs'][0]['stale_processing_candidate'] === false
                && $data['jobs'][1]['stale_processing_candidate'] === false
                && $data['jobs'][2]['stale_processing_candidate'] === true
                && $data['jobs'][2]['requires_review'] === true
                && $data['jobs'][3]['stale_processing_candidate'] === false
                && $data['jobs'][3]['requires_review'] === false
                && $data['jobs'][0]['requires_review'] === false
                && $data['jobs'][1]['requires_review'] === true
                && $data['jobs'][0]['uuid_factura'] === 'fact-1'
                && !str_contains($stdout, 'PASSWORD-MUST-NOT-LEAK')
                && !str_contains($stdout, 'SECRET-ERROR')
                && !str_contains($stdout, 'private-worker-name'),
            'missing' => $exit === 0 && $stderr === '' && $events === $expectedEvents
                && is_array($data) && $data['ok'] === true && $data['found'] === false
                && $data['jobs'] === [] && $data['count'] === 0,
            'error' => $exit === 1 && $stderr === '' && $events === $expectedEvents
                && is_array($data) && $data['ok'] === false
                && $data['error'] === 'REDSYS_CALLBACK_QUEUE_INSPECTION_FAILED'
                && !str_contains($stdout, 'Sensitive-DB-password'),
        };
        if ($ok) {
            $passed++;
            echo 'PASS ', $label, PHP_EOL;
        } else {
            $failed++;
            echo 'FAIL ', $label, ' | exit=', $exit,
                ' | events=', json_encode($events),
                ' | stdout=', json_encode($data),
                ' | stderr=', json_encode($stderr), PHP_EOL;
        }
    }
    echo "UC-052 inspection CLI: {$passed} passed; {$failed} failed. No real DB or credentials.\n";
} finally {
    foreach (array_keys($files ?? []) as $path) {
        if (is_file($tmp . '/' . $path)) {
            unlink($tmp . '/' . $path);
        }
    }
    foreach (range(0, count($cases) - 1) as $i) {
        if (is_file($tmp . '/probe-' . $i)) {
            unlink($tmp . '/probe-' . $i);
        }
    }
    foreach (['scripts', 'src', 'config'] as $dir) {
        if (is_dir($tmp . '/' . $dir)) {
            rmdir($tmp . '/' . $dir);
        }
    }
    rmdir($tmp);
}
exit($failed === 0 ? 0 : 1);
