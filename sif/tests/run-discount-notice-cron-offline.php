<?php

declare(strict_types=1);

/** Hermetic cron bootstrap tests: synthetic PDO, no network or real mailbox. */
if (PHP_SAPI !== 'cli') exit(2);
$source = dirname(__DIR__);
$sandbox = sys_get_temp_dir() . '/discount-cron-test-' . bin2hex(random_bytes(8));
$files = [
    'config/sif.php', 'config/load-runtime-secrets.php', 'config/SifDatabaseCredentialBoundary.php',
    'src/autoload.php',
    'src/Exception/SifException.php', 'src/Service/CourseLegacyNoticePolicy.php',
    'src/Service/PostPaymentCronResultRecorder.php',
    'scripts/process-usoc-secretary-notifications.php',
    'scripts/process-discount-evidence-notices.php',
    'scripts/comvive-usoc-secretary-notifications.php',
    'scripts/comvive-discount-evidence-notices.php',
];
$pass = 0;
$assert = static function (bool $okay, string $name) use (&$pass): void {
    if (!$okay) throw new RuntimeException('FAIL ' . $name);
    ++$pass;
};
$remove = static function (string $directory) use (&$remove): void {
    if (!is_dir($directory)) return;
    foreach (scandir($directory) ?: [] as $name) {
        if ($name === '.' || $name === '..') continue;
        $path = $directory . '/' . $name;
        if (is_dir($path) && !is_link($path)) $remove($path);
        else unlink($path);
    }
    rmdir($directory);
};
try {
    foreach ($files as $file) {
        $target = $sandbox . '/' . $file;
        if (!is_dir(dirname($target))) mkdir(dirname($target), 0700, true);
        if (!copy($source . '/' . $file, $target)) throw new RuntimeException('Fixture setup failed');
    }
    mkdir($sandbox . '/private/config', 0700, true);
    mkdir($sandbox . '/src/Database', 0700, true);
    file_put_contents($sandbox . '/src/Database/ConnectionFactory.php', <<<'PHP'
<?php
namespace Prisma\Sif\Database;
final class ConnectionFactory {
    public static function make(array $config): \PDO { return new OfflineDatabase('sif_dev'); }
    public static function makeLegacy(array $config): \PDO { return new OfflineDatabase('web_dev'); }
}
final class OfflineDatabase extends \PDO {
    public function __construct(private string $name) {
        file_put_contents(dirname(__DIR__, 2) . '/db-accessed.txt', 'synthetic only');
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false {
        if ($query === 'SELECT DATABASE()') return new OfflineStatement($this->name);
        if ((str_starts_with($query, 'SELECT UUID_NOTIFICATION FROM notification_outbox ')
            && str_contains($query, "STATUS = 'PENDING'")) || str_starts_with($query,
                "SELECT UUID_NOTIFICATION FROM notification_outbox WHERE STATUS='PENDING' ")) {
            return new OfflineStatement(false);
        }
        throw new \RuntimeException('Fixture rejects every nonqueue query and write');
    }
}
final class OfflineStatement extends \PDOStatement {
    public function __construct(private string|false $result) {}
    public function fetchColumn(int $column = 0): mixed { return $this->result; }
}
PHP);
    $runtime = $sandbox . '/private/config/runtime-secrets.ini';
    $defaults = [
        'SIF_ENV' => 'development',
        'SIF_DB_DSN' => 'mysql:host=fixture.invalid;dbname=sif_dev',
        'SIF_DB_USER' => 'synthetic',
        'SIF_DB_PASSWORD' => 'synthetic-password-never-used',
        'SIF_UC019_SECRETARIA_DEV_ENABLED' => '1',
        'SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED' => '1',
        'SIF_UC116_SMTP_DEV_ENABLED' => '1',
        'SIF_DEV_SMTP_TEST_RECIPIENT' => 'qa@example.test',
    ];
    $run = static function (string $script, array $overrides = [], array $args = [])
        use ($sandbox, $runtime, $defaults): array {
        $values = array_replace($defaults, $overrides);
        $ini = '';
        foreach ($values as $key => $value) $ini .= $key . '="' . $value . '"' . PHP_EOL;
        file_put_contents($runtime, $ini);
        @unlink($sandbox . '/db-accessed.txt');
        foreach (glob($sandbox . '/private/logs/*') ?: [] as $report) unlink($report);
        $pipes = [];
        // Isolated environment proves values come only from private INI.
        $process = proc_open(
            array_merge([PHP_BINARY, $sandbox . '/scripts/' . $script], $args),
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $sandbox,
            ['SIF_RUNTIME_SECRETS_FILE' => $runtime,
                'LD_LIBRARY_PATH' => (string) getenv('LD_LIBRARY_PATH'),
                'PHPRC' => (string) getenv('PHPRC'),
                'PHP_INI_SCAN_DIR' => (string) getenv('PHP_INI_SCAN_DIR')]
        );
        if (!is_resource($process)) throw new RuntimeException('Fixture subprocess unavailable');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($process);
        $reports = [];
        foreach (glob($sandbox . '/private/logs/*') ?: [] as $report) {
            $reports[basename($report)] = json_decode((string) file_get_contents($report), true);
        }
        return ['exit' => $exit, 'out' => json_decode((string) $stdout, true),
            'err' => $stderr, 'raw' => $stdout, 'reports' => $reports,
            'db' => is_file($sandbox . '/db-accessed.txt')];
    };
    foreach (['process-usoc-secretary-notifications.php', 'process-discount-evidence-notices.php'] as $script) {
        $result = $run($script);
        $assert($result['exit'] === 0 && ($result['out']['status'] ?? '') === 'IDLE'
            && $result['db'] === true, 'direct worker reads private runtime before DEV gate: ' . $script);
        $result = $run($script, ['SIF_ENV' => 'production']);
        $assert($result['exit'] !== 0 && $result['db'] === false, 'direct worker denies non-DEV before PDO');
    }
    $wrappers = [
        ['comvive-usoc-secretary-notifications.php', 'SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED',
            'USOC_SECRETARY_SMTP_QA', 'usoc-secretary-mail-last.json'],
        ['comvive-discount-evidence-notices.php', 'SIF_UC116_SMTP_DEV_ENABLED',
            'DISCOUNT_EVIDENCE_SMTP_QA', 'discount-evidence-mail-last.json'],
    ];
    foreach ($wrappers as [$script, $flag, $role, $reportName]) {
        $result = $run($script);
        $report = $result['reports'][$reportName] ?? [];
        $assert($result['exit'] === 0 && $result['db'] === true
            && $result['out'] === ['status' => 'SUCCEEDED', 'role' => $role]
            && ($report['worker_result']['status'] ?? '') === 'IDLE',
            'no-argument cron invokes canonical due-only worker with safe heartbeat');
        $assert(!str_contains(json_encode($report), 'qa@example.test')
            && !str_contains(json_encode($report), $runtime),
            'private cron report omits runtime path and recipient');
        $result = $run($script, [$flag => '0']);
        $assert($result['exit'] === 0 && $result['db'] === false
            && ($result['reports'][$reportName]['error_code'] ?? '') === 'DISCOUNT_NOTICE_SMTP_DISABLED',
            'disabled delivery never opens PDO');
        $result = $run($script, ['SIF_DEV_SMTP_TEST_RECIPIENT' => '']);
        $assert($result['exit'] !== 0 && $result['db'] === false,
            'missing QA inbox never claims or connects');
        $result = $run($script, ['WEB_DEV_SMTP_MODE' => 'mock']);
        $assert($result['exit'] !== 0 && $result['db'] === false,
            'WEB mock cannot become remote SMTP through cron');
        $result = $run($script, ['WEB_DEV_SMTP_MODE' => 'redirect',
            'WEB_DEV_SMTP_TEST_RECIPIENT' => 'other@example.test']);
        $assert($result['exit'] !== 0 && $result['db'] === false,
            'shared WEB/SIF QA recipients must agree');
        $result = $run($script, ['SIF_ENV' => 'production']);
        $assert($result['exit'] !== 0 && $result['db'] === false,
            'no-argument wrapper remains DEV-only');
        $result = $run($script, [], ['--send']);
        $assert($result['exit'] === 64 && $result['db'] === false && $result['reports'] === [],
            'hosting entrypoint rejects extra arguments');
    }
    echo "Discount cron: {$pass} checks PASS, no real DB or SMTP\n";
} finally {
    $remove($sandbox);
}
