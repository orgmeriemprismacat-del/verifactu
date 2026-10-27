<?php

declare(strict_types=1);

// Builds a disposable source-only PAY package from the actual manifest.
// No application config, connections, migrations, SMTP or external effects.
if (PHP_SAPI !== 'cli') exit(2);
$root = dirname(__DIR__);
$manifest = json_decode(file_get_contents($root . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
$paths = $manifest['sifFiles'] ?? [];
$required = [];
foreach (['src/Service/*Usoc*.php','src/Repository/*Usoc*.php','src/Database/*Usoc*.php'] as $pattern) {
    foreach (glob($root . '/' . $pattern) as $file) $required[] = substr($file, strlen($root) + 1);
}
sort($required);
$package = sys_get_temp_dir() . '/uc013-pay-package-' . bin2hex(random_bytes(8));
mkdir($package, 0700);
$passed = 0;
$check = static function (bool $condition, string $message) use (&$passed): void {
    if (!$condition) throw new RuntimeException($message);
    ++$passed;
};
$run = static function () use ($package): array {
    $process = proc_open([PHP_BINARY, $package . '/probe.php'], [1=>['pipe','w'],2=>['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start packaged runtime probe');
    $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($process),$stdout,$stderr];
};
try {
    $check(count($paths) === count(array_unique($paths)), 'Duplicate PAY manifest path');
    foreach ($required as $relative) {
        $check(count(array_filter($paths, static fn ($path) => $path === $relative)) === 1, 'USOC runtime absent from manifest: ' . $relative);
    }
    foreach ($paths as $relative) {
        if (!str_starts_with($relative, 'src/') || !str_ends_with($relative, '.php')) continue;
        $source = realpath($root . '/' . $relative);
        $check($source !== false && str_starts_with($source, $root . '/src/'), 'Source outside canonical PAY runtime');
        $destination = $package . '/' . $relative;
        if (!is_dir(dirname($destination))) mkdir(dirname($destination), 0700, true);
        $check(copy($source, $destination), 'Could not copy declared runtime');
    }
    $classes = array_map(static fn ($path) => 'Prisma\\Sif\\' . str_replace('/', '\\', substr($path, 4, -4)), $required);
    $probe = '<?php require __DIR__ . "/src/autoload.php"; $classes=' . var_export($classes, true) . ';' . <<<'PHP'
foreach ($classes as $class) {
    if (!class_exists($class)) throw new RuntimeException('Packaged USOC class unavailable: ' . $class);
    if (!str_starts_with((new ReflectionClass($class))->getFileName(), __DIR__ . '/src/')) throw new RuntimeException('Dependency escaped package');
}
$db = new class extends PDO {
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false { throw new LogicException('Package probe must never query'); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false { throw new LogicException('Package probe must never query'); }
};
$config=['env'=>'test','usoc'=>['aeat_exemption_reason'=>'E1'],'rectification'=>['enabled'=>true,'write_roles'=>['ADMIN']],
    'fiscal_correction'=>['policy_version'=>'synthetic-package-test']];
foreach ([false,true] as $fiscal) {
    $service=Prisma\Sif\Service\UsocCourseChangeServiceFactory::create($db,$config,$fiscal);
    if (!$service instanceof Prisma\Sif\Service\UsocCourseChangeExecutionService) throw new RuntimeException('Factory failed');
}
echo 'PACKAGED_USOC_RUNTIME_READY';
PHP;
    file_put_contents($package . '/probe.php', $probe);
    [$exit,$stdout,$stderr] = $run();
    $check($exit === 0 && $stdout === 'PACKAGED_USOC_RUNTIME_READY' && $stderr === '', 'Packaged runtime failed: ' . $stderr);
    // Prove that loading is independent of the checkout/autoloader: an omitted
    // declared class must fail, including each of the nine repaired omissions.
    foreach ([
        'src/Repository/UsocCourseChangePricingReader.php',
        'src/Service/UsocCourseChangeCapabilities.php',
        'src/Service/UsocCourseChangeCommandService.php',
        'src/Service/UsocCourseChangeExecutionScopeGuard.php',
        'src/Service/UsocCourseChangeFiscalApprovalService.php',
        'src/Service/UsocCourseChangeFiscalService.php',
        'src/Service/UsocCourseChangeFundTransferService.php',
        'src/Service/UsocCourseChangeServiceFactory.php',
        'src/Service/UsocStudentLegacyPaymentSyncService.php',
    ] as $relative) {
        rename($package . '/' . $relative, $package . '/' . $relative . '.held');
        try { [$exit] = $run(); $check($exit !== 0, 'Incomplete package escaped verification: ' . $relative); }
        finally { rename($package . '/' . $relative . '.held', $package . '/' . $relative); }
    }
    echo 'UC013 declared PAY package: ', count($classes), ' USOC classes, two factory modes and nine missing-file controls PASS; ', $passed, ' total assertions; source-only, no deployment authorization', PHP_EOL;
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($package, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    rmdir($package);
}
