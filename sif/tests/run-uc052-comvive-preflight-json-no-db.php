<?php

declare(strict_types=1);

/**
 * UC-052 private preflight JSON retention: real recorder, synthetic inputs.
 * No real database, Redsys, SMTP, fiscal writes, runtime secrets or hosting.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\RedsysPreflightResultRecorder;

$root = sys_get_temp_dir() . '/uc052-preflight-json-' . bin2hex(random_bytes(8));
$passed = 0;
$failed = 0;
$assert = static function (bool $ok, string $name) use (&$passed, &$failed): void {
    echo ($ok ? 'PASS ' : 'FAIL '), $name, PHP_EOL;
    if ($ok) ++$passed; else ++$failed;
};
if (!mkdir($root, 0700)) throw new RuntimeException('Fixture creation failed');

$good = json_encode([
    'ok' => true, 'read_only' => true, 'environment' => 'development',
    'checks' => ['database_connectivity' => true, 'legacy_database_connectivity' => true],
], JSON_THROW_ON_ERROR);
$bad = json_encode([
    'ok' => false, 'read_only' => true, 'environment' => 'development',
    'checks' => ['database_connectivity' => false],
    'failed' => ['database_connectivity'],
    'errors' => ['database' => 'SIF_DATABASE_CONNECTIVITY_FAILED'],
], JSON_THROW_ON_ERROR);
$path = $root . '/private/logs/redsys-preflight-last.json';

try {
    $assert(!RedsysPreflightResultRecorder::save($root, $good)
        && !is_dir($root . '/private'), 'never creates a missing private root');

    if (!mkdir($root . '/private', 0700)) throw new RuntimeException('Private fixture failed');

    $assert(RedsysPreflightResultRecorder::save($root, $good)
        && is_file($path), 'first preflight creates private log directory and JSON');

    $data = json_decode((string) file_get_contents($path), true);
    $assert(is_array($data) && ($data['ok'] ?? null) === true
        && ($data['read_only'] ?? null) === true
        && ($data['checks']['database_connectivity'] ?? null) === true
        && ($data['environment'] ?? null) === 'development'
        && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',
            (string) ($data['checked_at_utc'] ?? '')) === 1,
        'safe read-only success snapshot has UTC timestamp');

    $assert((fileperms($path) & 0777) === 0600,
        'report permissions private (0600)');

    $assert(RedsysPreflightResultRecorder::save($root, $bad), 'failed preflight overwrites prior success');
    $data = json_decode((string) file_get_contents($path), true);
    $assert(($data['ok'] ?? null) === false
        && ($data['failed'] ?? null) === ['database_connectivity']
        && ($data['errors']['database'] ?? null) === 'SIF_DATABASE_CONNECTIVITY_FAILED'
        && ($data['checks']['database_connectivity'] ?? null) === false,
        'failure details persist without secrets');

    $leak = 'PRIVATE_DB_PASSWORD_DONT_SAVE';
    $assert(RedsysPreflightResultRecorder::save($root, $leak),
        'invalid output produces fail-closed report');
    $contents = (string) file_get_contents($path);
    $data = json_decode($contents, true);
    $assert(($data['ok'] ?? null) === false
        && ($data['error'] ?? null) === 'REDSYS_PREFLIGHT_OUTPUT_INVALID'
        && !str_contains($contents, $leak),
        'raw output and secret marker are never persisted');

    $assert(RedsysPreflightResultRecorder::save($root, str_repeat('X', 65537)),
        'oversize output creates bounded fail-closed report');
    $contents = (string) file_get_contents($path);
    $assert(strlen($contents) < 2000
        && !str_contains($contents, str_repeat('X', 32)),
        'oversized preflight cannot fill private logs');

    $dir = $root . '/private/logs';
    foreach (glob($dir . '/.redsys-preflight-*.tmp') ?: [] as $tmp) {
        throw new RuntimeException('Temporary report was not cleaned: ' . basename($tmp));
    }
    $assert(true, 'atomic writes leave no temporary file');

    if (function_exists('symlink')) {
        unlink($path);
        rmdir($dir);
        mkdir($root . '/other', 0700);
        $linked = @symlink($root . '/other', $dir);
        if ($linked) {
            $assert(!RedsysPreflightResultRecorder::save($root, $good)
                && !is_file($root . '/other/redsys-preflight-last.json'),
                'refuses symlink redirection outside private logs');
            unlink($dir);
        }
    }

    // Include the actual Comvive launcher in a separate PHP CLI process.
    // The fixture preflight deliberately calls exit(1): the recorder MUST
    // still store the JSON from the shutdown handler.
    if (!is_dir($dir)) mkdir($dir, 0700);
    mkdir($root . '/scripts', 0700);
    mkdir($root . '/src', 0700);
    mkdir($root . '/src/Service', 0700);
    mkdir($root . '/config', 0700);
    file_put_contents($root . '/scripts/comvive-redsys-queue-cron.php',
        file_get_contents(dirname(__DIR__) . '/scripts/comvive-redsys-queue-cron.php'));
    file_put_contents($root . '/src/Service/RedsysPreflightResultRecorder.php',
        file_get_contents(dirname(__DIR__) . '/src/Service/RedsysPreflightResultRecorder.php'));
    file_put_contents($root . '/config/sif.php',
        "<?php\nreturn ['env' => 'development'];\n");
    file_put_contents($root . '/scripts/preflight-redsys-callback-queue.php',
        "<?php\necho " . var_export($bad, true) . ", PHP_EOL;\nexit(1);\n");
    if (!function_exists('proc_open')) {
        throw new RuntimeException('PHP proc_open needed for subprocess boundary');
    }
    $proc = proc_open([PHP_BINARY, '-n', $root . '/scripts/comvive-redsys-queue-cron.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes, $root,
        ['SIF_REDSYS_CRON_DEV_MODE' => 'PREFLIGHT', 'SIF_REDSYS_CRON_DEV_ENABLED' => '0']);
    if (!is_resource($proc)) throw new RuntimeException('Could not run CLI fixture');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);
    $stored = json_decode((string) file_get_contents($path), true);
    $assert($exit === 1 && trim($stdout) === $bad && $stderr === '',
        'preflight keeps original failed CLI exit and stdout');
    $assert(is_array($stored) && ($stored['ok'] ?? null) === false
        && ($stored['errors']['database'] ?? null) === 'SIF_DATABASE_CONNECTIVITY_FAILED',
        'shutdown hook records result even when preflight calls exit(1)');
} finally {
    $children = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($children as $child) {
        if ($child->isDir() && !$child->isLink()) rmdir($child->getPathname());
        else unlink($child->getPathname());
    }
    rmdir($root);
}
echo "UC-052 Comvive private JSON: {$passed} passed, {$failed} failed (no DB).\n";
exit($failed === 0 ? 0 : 1);
