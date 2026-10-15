<?php

declare(strict_types=1);

/**
 * UC-003 CLI regression: execute the COMPLETE CLI source in a private fixture.
 * Never load runtime secrets, the real autoloader, PDO or a business processor.
 * ConnectionFactory::make is a sentinel that exits before creating a connection.
 * Optional argument: another version of the same CLI, to reproduce a regression.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('CLI and proc_open are required');
}

$sourcePath = $argv[1] ?? dirname(__DIR__) . '/scripts/process-redsys-callback-queue.php';
$source = file_get_contents($sourcePath);
if ($source === false || $source === '') {
    throw new RuntimeException('Cannot read the Redsys worker CLI');
}
$blob = sha1('blob ' . strlen($source) . "\0" . $source);
$tmp = sys_get_temp_dir() . '/uc003-cli-' . bin2hex(random_bytes(12));
if (!mkdir($tmp, 0700)) {
    throw new RuntimeException('Cannot create private fixture');
}

$passed = 0;
$failed = 0;
try {
    foreach (['scripts', 'src', 'config'] as $directory) {
        if (!mkdir($tmp . '/' . $directory, 0700)) {
            throw new RuntimeException('Cannot create fixture directory');
        }
    }
    $files = [
        'scripts/process-redsys-callback-queue.php' => $source,
        'src/autoload.php' => <<<'STUB'
<?php
namespace Prisma\Sif\Database;
final class ConnectionFactory
{
    public static function make(array $config): never
    {
        file_put_contents(getenv('UC003_PROBE'), "database-boundary\n", FILE_APPEND);
        echo json_encode([
            'limit' => $GLOBALS['limit'] ?? null,
            'worker_id' => $GLOBALS['workerId'] ?? null,
            'ds_order' => $GLOBALS['dsOrder'] ?? null,
            'targeted' => $GLOBALS['targetedRequested'] ?? null,
        ], JSON_THROW_ON_ERROR), PHP_EOL;
        exit(93);
    }
}
STUB,
        'config/sif.php' => <<<'STUB'
<?php
file_put_contents(getenv('UC003_PROBE'), "config\n", FILE_APPEND);
return ['env' => getenv('UC003_CONFIG_ENV')];
STUB,
    ];
    foreach ($files as $path => $contents) {
        if (file_put_contents($tmp . '/' . $path, $contents) !== strlen($contents)) {
            throw new RuntimeException('Cannot write complete fixture');
        }
    }

    $worker = '--worker-id=uc003-test';
    $invalid = [
        'missing worker' => [],
        'empty worker' => ['--worker-id='],
        'blank worker' => ['--worker-id=   '],
        'mistyped target must not become general' => [$worker, '--ds-oder=1234TEST'],
        'unsupported dry-run must not run' => [$worker, '--dry-run'],
        'unknown option with target' => [$worker, '--ds-order=1234TEST', '--other=1'],
        'positional argument' => [$worker, '1234TEST'],
        'separate target argument' => [$worker, '--ds-order', '1234TEST'],
        'empty target' => [$worker, '--ds-order='],
        'blank target' => [$worker, '--ds-order=   '],
        'target over existing limit' => [$worker, '--ds-order=' . str_repeat('A', 41)],
        'target shorter than Redsys minimum' => [$worker, '--ds-order=abc'],
        'target punctuation rejected' => [$worker, '--ds-order=12-34'],
        'target whitespace inside rejected' => [$worker, '--ds-order=12 34'],
        'duplicate target different' => [$worker, '--ds-order=1234AAAA', '--ds-order=1234BBBB'],
        'duplicate target identical' => [$worker, '--ds-order=1234AAAA', '--ds-order=1234AAAA'],
        'duplicate worker' => [$worker, '--worker-id=other-worker'],
        'duplicate limit' => [$worker, '--limit=1', '--limit=2'],
        'limit zero' => [$worker, '--limit=0'],
        'limit above bound' => [$worker, '--limit=101'],
        'limit negative' => [$worker, '--limit=-1'],
        'limit empty' => [$worker, '--limit='],
        'limit suffix' => [$worker, '--limit=1oops'],
        'limit decimal' => [$worker, '--limit=1.5'],
        'limit exponent' => [$worker, '--limit=1e1'],
        'limit leading zero' => [$worker, '--limit=01'],
        'limit signed' => [$worker, '--limit=+1'],
        'limit whitespace' => [$worker, '--limit= 1 '],
    ];
    $cases = [];
    foreach ($invalid as $name => $args) {
        $cases[] = [$name, $args, 'test', null];
    }
    $cases[] = ['general defaults', [$worker], 'test', [25, 'uc003-test', '', false]];
    $cases[] = ['general minimum', [$worker, '--limit=1'], 'test', [1, 'uc003-test', '', false]];
    $cases[] = ['general maximum', [$worker, '--limit=100'], 'test', [100, 'uc003-test', '', false]];
    $cases[] = ['targeted exact', [$worker, '--limit=1', '--ds-order=1234AbCd'], 'test', [1, 'uc003-test', '1234AbCd', true]];
    $cases[] = ['targeted minimum 4 chars', [$worker, '--ds-order=A1b2'], 'test', [25, 'uc003-test', 'A1b2', true]];
    $cases[] = ['targeted existing 40 byte bound', [$worker, '--ds-order=' . str_repeat('A', 40)], 'test', [25, 'uc003-test', str_repeat('A', 40), true]];
    $cases[] = ['existing whitespace normalization', ['--worker-id= worker-1 ', '--ds-order= 1234AbCd '], 'test', [25, 'worker-1', '1234AbCd', true]];
    $cases[] = ['production remains blocked', [$worker], 'production', 'production-blocked'];

    echo "UC-003 CLI boundary | PHP ", PHP_VERSION, " | source_git_blob=", $blob, PHP_EOL;
    foreach ($cases as $index => [$name, $args, $env, $expected]) {
        $probe = $tmp . '/probe-' . $index;
        // A fresh, minimal child environment: never inherit flags or secrets.
        $process = proc_open(
            array_merge([PHP_BINARY, '-n', '-d', 'display_errors=stderr', $tmp . '/scripts/process-redsys-callback-queue.php'], $args),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $tmp,
            ['UC003_PROBE' => $probe, 'UC003_CONFIG_ENV' => $env, 'SIF_REDSYS_WORKER_ALLOW_PRODUCTION' => '0']
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot launch isolated CLI');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $events = is_file($probe) ? file_get_contents($probe) : '';
        $payload = json_decode($stdout, true);
        if ($expected === null) {
            $ok = $exit === 1 && $events === '' && $stdout === '' && str_contains($stderr, 'Usage:');
        } elseif ($expected === 'production-blocked') {
            $ok = $exit === 1 && $events === "config\n" && $stdout === ''
                && str_contains($stderr, 'Refusing Redsys callback queue processing');
        } else {
            $ok = $exit === 93 && $events === "config\ndatabase-boundary\n" && $stderr === ''
                && $payload === array_combine(['limit', 'worker_id', 'ds_order', 'targeted'], $expected);
        }
        if ($ok) {
            $passed++;
            echo 'PASS ', $name, PHP_EOL;
        } else {
            $failed++;
            echo 'FAIL ', $name, ' | exit=', $exit,
                ' config=', str_contains($events, "config\n") ? 'yes' : 'no',
                ' database_boundary=', str_contains($events, "database-boundary\n") ? 'yes' : 'no',
                ' parsed=', json_encode($payload), PHP_EOL;
        }
    }
    echo "UC-003 CLI boundary: {$passed} passed, {$failed} failed; no real DB/worker invoked.", PHP_EOL;
} finally {
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($entries as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($tmp);
}
exit($failed === 0 ? 0 : 1);
