<?php

declare(strict_types=1);

/** Real CLI source; synthetic dependencies only. Never loads configuration or opens PDO. */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI with proc_open required');
}
$source = file_get_contents(dirname(__DIR__) . '/scripts/process-redsys-callback-queue.php');
if (!is_string($source) || $source === '') {
    throw new RuntimeException('Cannot read queue worker CLI');
}
$tmp = sys_get_temp_dir() . '/uc052-worker-cli-' . bin2hex(random_bytes(12));
if (!mkdir($tmp, 0700)) {
    throw new RuntimeException('Cannot create private fixture');
}
$valid = ['--worker-id=fixture-worker', '--limit=1', '--ds-order=1234'];
$cases = [
    ['missing worker', [], 'invalid'],
    ['unknown option', [...$valid, '--unexpected=1'], 'invalid'],
    ['duplicate worker', [...$valid, '--worker-id=second'], 'invalid'],
    ['partial limit cast', ['--worker-id=fixture-worker', '--limit=1junk'], 'invalid'],
    ['invalid targeted order', ['--worker-id=fixture-worker', '--ds-order=BAD-ORDER'], 'invalid'],
    ['bootstrap exception', $valid, 'bootstrap'],
    ['configuration exception', $valid, 'config'],
    ['SIF connection exception', $valid, 'connection'],
    ['WEB connection exception', $valid, 'legacy'],
    ['dependency construction exception', $valid, 'construction'],
    ['production denied before connection', $valid, 'production_denied'],
    ['production opt-in still sanitizes connection failure', $valid, 'production_allowed'],
];
$files = [
    'scripts/process-redsys-callback-queue.php' => $source,
    'src/autoload.php' => <<<'PHP_FIXTURE'
<?php
namespace Prisma\Sif\Database;
function event(string $event): void {
    file_put_contents(getenv('UC052_PROBE'), $event . "\n", FILE_APPEND);
}
function failure(): never {
    event('injected-exception');
    throw new \RuntimeException('UC052_SYNTHETIC_PRIVATE_MARKER');
}
event('autoload');
if (getenv('UC052_STAGE') === 'bootstrap') failure();
final class ConnectionFactory {
    public static function make(array $config): object {
        event('make');
        if (in_array(getenv('UC052_STAGE'), ['connection', 'production_allowed'], true)) failure();
        return new \stdClass();
    }
    public static function makeLegacy(array $config): object {
        event('makeLegacy');
        if (getenv('UC052_STAGE') === 'legacy') failure();
        return new \stdClass();
    }
}
spl_autoload_register(static function (string $class): void {
    if (getenv('UC052_STAGE') === 'construction') {
        event('construct');
        failure();
    }
    throw new \LogicException('Unexpected synthetic dependency');
});
PHP_FIXTURE,
    'config/sif.php' => <<<'PHP_FIXTURE'
<?php
\Prisma\Sif\Database\event('config');
if (getenv('UC052_STAGE') === 'config') \Prisma\Sif\Database\failure();
return ['env' => str_starts_with(getenv('UC052_STAGE'), 'production_') ? 'production' : 'test'];
PHP_FIXTURE,
];
$failed = 0;
try {
    foreach (['scripts', 'src', 'config'] as $dir) {
        if (!mkdir($tmp . '/' . $dir, 0700)) throw new RuntimeException('Cannot create fixture directory');
    }
    foreach ($files as $path => $content) {
        if (file_put_contents($tmp . '/' . $path, $content) !== strlen($content)) {
            throw new RuntimeException('Cannot write fixture source');
        }
    }
    foreach ($cases as [$name, $args, $stage]) {
        $probe = $tmp . '/probe';
        if (is_file($probe)) unlink($probe);
        $environment = ['UC052_PROBE' => $probe, 'UC052_STAGE' => $stage];
        if ($stage === 'production_allowed') $environment['SIF_REDSYS_WORKER_ALLOW_PRODUCTION'] = '1';
        $process = proc_open(
            [PHP_BINARY, '-n', '-d', 'display_errors=stderr', '-d', 'log_errors=0',
                $tmp . '/scripts/process-redsys-callback-queue.php', ...$args],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes, $tmp, $environment
        );
        if (!is_resource($process)) throw new RuntimeException('Cannot launch fixture process');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $events = is_file($probe) ? file_get_contents($probe) : '';
        $json = json_decode($stdout, true);
        $leaked = str_contains($stdout . $stderr, 'UC052_SYNTHETIC_PRIVATE_MARKER');
        $injected = str_contains($events, "injected-exception\n");
        $expectedStage = match ($stage) {
            'bootstrap' => 'BOOTSTRAP',
            'config' => 'SIF_CONFIGURATION',
            'connection', 'production_allowed' => 'SIF_DATABASE',
            'legacy' => 'WEB_DATABASE',
            'construction' => 'WORKER_SETUP',
            default => null,
        };
        $ok = match ($stage) {
            'invalid' => $exit === 1 && $stdout === '' && $events === '' && str_contains($stderr, 'Usage:'),
            'production_denied' => $exit === 1 && $stdout === ''
                && $events === "autoload\nconfig\n" && str_contains($stderr, 'Refusing Redsys'),
            default => $exit === 1 && $stderr === '' && $injected && !$leaked
                && is_array($json) && ($json['ok'] ?? null) === false
                && ($json['error'] ?? null) === 'REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED'
                && ($json['stage'] ?? null) === $expectedStage,
        };
        if (!$ok) $failed++;
        // Never echo even synthetic exception messages or captured streams.
        echo ($ok ? 'PASS ' : 'FAIL '), $name,
            ' | exit=', $exit, ' | injected=', (int) $injected,
            ' | marker_exposed=', (int) $leaked, PHP_EOL;
    }
    echo (count($cases) - $failed), ' passed, ', $failed,
        ' failed | source_git_blob=', sha1('blob ' . strlen($source) . "\0" . $source),
        ' | PHP=', PHP_VERSION, ' | no real configuration or database', PHP_EOL;
} finally {
    if (is_file($tmp . '/probe')) unlink($tmp . '/probe');
    foreach (array_keys($files) as $path) {
        if (is_file($tmp . '/' . $path)) unlink($tmp . '/' . $path);
    }
    foreach (['scripts', 'src', 'config'] as $dir) {
        if (is_dir($tmp . '/' . $dir)) rmdir($tmp . '/' . $dir);
    }
    rmdir($tmp);
}
exit($failed === 0 ? 0 : 1);
