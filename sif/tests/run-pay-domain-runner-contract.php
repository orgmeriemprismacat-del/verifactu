<?php

declare(strict_types=1);

// Runner-control regression only: synthetic classes, no application bootstrap or real DB.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
$runner = __DIR__ . '/run-pay-domain-tests.php';
$source = file_get_contents($runner);
if (!is_string($source)) {
    fwrite(STDERR, "Runner source unavailable\n");
    exit(2);
}
$root = sys_get_temp_dir() . '/prisma-pay-runner-' . bin2hex(random_bytes(8));
$tests = $root . '/sif/tests';
mkdir($tests, 0700, true);
file_put_contents($tests . '/run-pay-domain-tests.php', $source);
$checks = [];
$check = static function (string $name, bool $ok) use (&$checks): void {
    $checks[$name] = $ok;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . "\n";
};
$run = static function (array $args) use ($root, $tests): array {
    $process = proc_open(array_merge([PHP_BINARY, $tests . '/run-pay-domain-tests.php'], $args),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start runner subprocess');
    }
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    return [$exit, json_decode($out, true), $out, $err];
};
$marker = $root . '/bootstrap-called';
$bootstrap = '<?php namespace Prisma\\Sif\\Tests\\Support; '
    . 'file_put_contents(' . var_export($marker, true) . ', "bootstrap"); '
    . 'final class TestDatabase { public static function connect() { '
    . 'file_put_contents(' . var_export($root . '/mysql-called', true) . ', "synthetic"); '
    . 'throw new \\RuntimeException("synthetic DB refusal"); }}';
$writeTest = static function (string $relative, string $body = 'public function testPass(): void {}') use ($tests): void {
    $file = $tests . '/' . $relative;
    if (!is_dir(dirname($file))) {
        mkdir(dirname($file), 0700, true);
    }
    $namespace = 'Prisma\\Sif\\Tests\\' . str_replace('/', '\\', dirname($relative));
    file_put_contents($file, '<?php namespace ' . $namespace . '; final class '
        . basename($relative, '.php') . ' { ' . $body . ' }');
};
$selected = ['--only=RedsysSignatureValidatorTest', '--json'];
$target = 'Unit/RedsysSignatureValidatorTest.php';
try {
    // Both inventories must be available without even a bootstrap file.
    [$exit, $offline] = $run(['--list', '--json']);
    $check('offline inventory: 16 existing files, no bootstrap', $exit === 0
        && ($offline['status'] ?? '') === 'INVENTORY_ONLY'
        && count($offline['selected_files'] ?? []) === 16 && !is_file($marker));
    [$exit, $mysql] = $run(['--mysql', '--list', '--json']);
    $check('MySQL inventory: 23 existing files, no bootstrap', $exit === 0
        && ($mysql['status'] ?? '') === 'INVENTORY_ONLY'
        && count($mysql['selected_files'] ?? []) === 23 && !is_file($marker));
    [$exit, , $out] = $run(['--help']);
    $check('help has no execution', $exit === 0 && str_contains($out, 'DESTRUCTIVE') && !is_file($marker));
    foreach ([['--typo'], ['--mysql', '--help'], ['--json', '--json'], ['--only='],
        ['--only=UnknownTest'], ['--only=../RedsysSignatureValidatorTest'],
        ['--only=RedsysCallbackTest']] as $args) {
        [$exit] = $run($args);
        $check('invalid selection rejected before bootstrap: ' . implode(' ', $args), $exit === 2 && !is_file($marker));
    }
    [$exit, $report] = $run($selected);
    $check('missing source is NOT_RUN, never PASS', $exit === 2
        && ($report['status'] ?? '') === 'NOT_RUN_MISSING_SOURCE' && !is_file($marker));
    file_put_contents($tests . '/bootstrap.php', $bootstrap);
    foreach ($mysql['selected_files'] as $file) {
        $writeTest($file);
    }
    [$exit, $report] = $run(['--json']);
    $check('default profile preserves all 16 offline test classes', $exit === 0
        && ($report['passed'] ?? 0) === 16 && ($report['files_completed'] ?? 0) === 16
        && ($report['selection'] ?? '') === 'full_profile' && !is_file($root . '/mysql-called'));
    [$exit, $report] = $run($selected);
    $check('subset is explicitly labelled and executes only one class', $exit === 0
        && ($report['passed'] ?? 0) === 1 && ($report['selection'] ?? '') === 'subset'
        && ($report['status'] ?? '') === 'PASSED_OFFLINE');
    $check('offline PASS never promotes infrastructure or activation', ($report['readyToActivate'] ?? true) === false
        && ($report['production_authorized'] ?? true) === false
        && ($report['code_completeness'] ?? '') === 'NOT_ASSESSED'
        && array_unique(array_values($report['environment_validation'] ?? [])) === ['NOT_EXECUTED']);
    $check('executed test and observed source hashes are reported', count($report['results'] ?? []) === 1
        && isset($report['entrypoint_hashes_before_sha256'][$target])
        && isset($report['loaded_php_hashes_at_finish_sha256']['sif/tests/' . $target]));
    $writeTest($target, '');
    [$exit, $report] = $run($selected);
    $check('zero discovered methods fails closed', $exit === 2 && ($report['status'] ?? '') === 'INCOMPLETE'
        && ($report['passed'] ?? -1) === 0);
    $writeTest($target, 'public function testPass(): void {} public function testFail(): void { throw new \\RuntimeException("input-canary"); }');
    [$exit, $report, $out] = $run($selected);
    $check('failed assertion retains nonzero exit and counts', $exit === 1
        && ($report['passed'] ?? 0) === 1 && ($report['failed'] ?? 0) === 1
        && ($report['status'] ?? '') === 'FAILED');
    $check('exception data not copied to JSON', !str_contains($out, 'input-canary'));
    $writeTest($target, 'public function testOutput(): void { echo "output-canary"; }');
    [$exit, $report, $out] = $run($selected);
    $check('test stdout cannot corrupt or leak into JSON', $exit === 0
        && ($report['captured_output_bytes'] ?? 0) === 13 && !str_contains($out, 'output-canary'));
    $writeTest($target, 'public function testAbort(): void { exit(0); }');
    [$exit, $report] = $run($selected);
    $check('early exit zero is INCOMPLETE_ABORT, not success', $exit === 2
        && ($report['status'] ?? '') === 'INCOMPLETE_ABORT');
    $writeTest($target, 'public function testMutate(): void { file_put_contents(__FILE__, " ", FILE_APPEND); }');
    [$exit, $report] = $run($selected);
    $check('entrypoint mutation invalidates passing assertions', $exit === 2
        && ($report['status'] ?? '') === 'INVALIDATED_SOURCE_CHANGE'
        && in_array($target, $report['changed_entrypoints'] ?? [], true));
    file_put_contents($tests . '/' . $target, '<?php invalid php syntax');
    [$exit, $report] = $run($selected);
    $check('parse error produces structured blocked report', $exit === 2
        && ($report['status'] ?? '') === 'BLOCKED_SETUP_OR_LOADING');
    $writeTest($target, 'public function __construct() { throw new \\RuntimeException("constructor-canary"); } public function testPass(): void {}');
    [$exit, $report, $out] = $run($selected);
    $check('constructor failure cannot become empty success', $exit === 2
        && ($report['status'] ?? '') === 'BLOCKED_SETUP_OR_LOADING' && !str_contains($out, 'constructor-canary'));
    $writeTest($target);
    [$exit, $report] = $run(array_merge(['--mysql'], $selected));
    $check('MySQL requires explicit flag and blocked setup is not a failed business test', $exit === 2
        && is_file($root . '/mysql-called') && ($report['passed'] ?? -1) === 0
        && ($report['status'] ?? '') === 'BLOCKED_SETUP_OR_LOADING');
    unlink($marker);
    unlink($tests . '/' . $target);
    [$exit, $report] = $run(array_merge(['--mysql'], $selected));
    $check('missing MySQL test file blocks before setup', $exit === 2
        && ($report['status'] ?? '') === 'NOT_RUN_MISSING_SOURCE' && !is_file($marker));
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}
$failed = count(array_filter($checks, static fn (bool $ok): bool => !$ok));
echo count($checks) . " runner-control checks, $failed failed; no real MySQL/SMTP/Redsys used.\n";
exit($failed === 0 ? 0 : 1);
