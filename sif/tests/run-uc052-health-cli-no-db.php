<?php

declare(strict_types=1);

/**
 * UC-052: exercise the COMPLETE queue-health CLI with a private fake runtime.
 * No real SIF config, PDO, MySQL, Redsys or side effects are used.
 * Optional argv[1]: alternative script file to reproduce a regression.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI with proc_open is required');
}

$sourcePath = $argv[1] ?? dirname(__DIR__) . '/scripts/verify-redsys-callback-queue-health.php';
$source = file_get_contents($sourcePath);
if (!is_string($source) || $source === '') {
    throw new RuntimeException('Cannot read UC-052 queue-health script');
}
$blob = sha1('blob ' . strlen($source) . "\0" . $source);
$tmp = sys_get_temp_dir() . '/uc052-health-' . bin2hex(random_bytes(12));
if (!mkdir($tmp, 0700)) {
    throw new RuntimeException('Cannot create isolated UC-052 fixture');
}

$passed = 0;
$failed = 0;
try {
    foreach (['scripts', 'src', 'config'] as $dir) {
        if (!mkdir($tmp . '/' . $dir, 0700)) {
            throw new RuntimeException('Cannot create fixture subdirectory');
        }
    }
    $files = [
        'scripts/verify-redsys-callback-queue-health.php' => $source,
        'src/autoload.php' => <<<'PHP'
<?php
namespace Prisma\Sif\Database;
final class ConnectionFactory
{
    public static function make(array $config): never
    {
        file_put_contents(getenv('UC052_PROBE'), "connection-attempt\n", FILE_APPEND);
        echo json_encode([
            'stale_after_minutes' => $GLOBALS['staleAfterMinutes'] ?? null,
        ], JSON_THROW_ON_ERROR), PHP_EOL;
        exit(93);
    }
}
PHP,
        'config/sif.php' => <<<'PHP'
<?php
file_put_contents(getenv('UC052_PROBE'), "config-loaded\n", FILE_APPEND);
return ['env' => 'test'];
PHP,
    ];
    foreach ($files as $path => $content) {
        if (file_put_contents($tmp . '/' . $path, $content) !== strlen($content)) {
            throw new RuntimeException('Cannot write isolated fixture source');
        }
    }

    $cases = [
        ['default threshold', [], 15],
        ['minimum threshold', ['--stale-after-minutes=1'], 1],
        ['normal threshold', ['--stale-after-minutes=60'], 60],
        ['maximum threshold', ['--stale-after-minutes=1440'], 1440],
        ['unknown option', ['--other=15'], null],
        ['positional argument', ['15'], null],
        ['option without equals', ['--stale-after-minutes'], null],
        ['empty threshold', ['--stale-after-minutes='], null],
        ['zero', ['--stale-after-minutes=0'], null],
        ['negative', ['--stale-after-minutes=-1'], null],
        ['above maximum', ['--stale-after-minutes=1441'], null],
        ['huge integer', ['--stale-after-minutes=999999999999999999999'], null],
        ['leading zero', ['--stale-after-minutes=015'], null],
        ['decimal cast', ['--stale-after-minutes=1.5'], null],
        ['suffix cast', ['--stale-after-minutes=15garbage'], null],
        ['signed cast', ['--stale-after-minutes=+15'], null],
        ['blank value', ['--stale-after-minutes= 15 '], null],
        ['duplicate options', ['--stale-after-minutes=15', '--stale-after-minutes=60'], null],
        ['valid plus unknown', ['--stale-after-minutes=15', '--unknown=1'], null],
        ['unknown plus valid', ['--unknown=1', '--stale-after-minutes=15'], null],
    ];
    echo 'UC-052 health CLI | PHP ', PHP_VERSION, ' | source_git_blob=', $blob, PHP_EOL;

    foreach ($cases as $i => [$name, $arguments, $minutes]) {
        $probe = $tmp . '/probe-' . $i;
        $process = proc_open(
            array_merge(
                [PHP_BINARY, '-n', $tmp . '/scripts/verify-redsys-callback-queue-health.php'],
                $arguments
            ),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $tmp,
            ['UC052_PROBE' => $probe]
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot launch UC-052 fixture process');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        $events = is_file($probe) ? file_get_contents($probe) : '';
        $json = json_decode($stdout, true);

        if ($minutes === null) {
            $ok = $exitCode === 1 && $events === '' && $stdout === ''
                && str_contains($stderr, 'Usage:');
        } else {
            $ok = $exitCode === 93 && $stderr === ''
                && $events === "config-loaded\nconnection-attempt\n"
                && is_array($json)
                && ($json['stale_after_minutes'] ?? null) === $minutes;
        }

        if ($ok) {
            $passed++;
            echo 'PASS ', $name, PHP_EOL;
        } else {
            $failed++;
            echo 'FAIL ', $name, ' | exit=', $exitCode,
                ' | events=', json_encode($events),
                ' | output=', json_encode($json), PHP_EOL;
        }
    }
    echo "UC-052 health CLI: {$passed} passed; {$failed} failed. No real DB or secrets.\n";
} finally {
    foreach (array_keys($files ?? []) as $path) {
        if (is_file($tmp . '/' . $path)) {
            unlink($tmp . '/' . $path);
        }
    }
    foreach (range(0, 19) as $i) {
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
