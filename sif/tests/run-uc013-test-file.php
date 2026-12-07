<?php
/** Internal worker: one test file, actual test methods, no discovery class collisions. */
require __DIR__ . '/bootstrap.php';
if (PHP_SAPI !== 'cli') exit(1);
$file = realpath($argv[1] ?? '');
$allowed = array_merge(glob(__DIR__.'/Database/*Test.php') ?: [],glob(__DIR__.'/Integration/*Test.php') ?: [],glob(__DIR__.'/Unit/*Test.php') ?: []);
if ($file === false || !in_array($file,array_map('realpath',$allowed),true)) {
    fwrite(STDERR,"Invalid test worker file\n"); exit(1);
}
$before = get_declared_classes();
require_once $file;
$passed=0;$failed=0;
foreach (array_diff(get_declared_classes(),$before) as $class) {
    if (!str_starts_with($class,'Prisma\\Sif\\Tests\\') || !str_ends_with($class,'Test')) continue;
    $reflection=new ReflectionClass($class);
    if ($reflection->isAbstract()) continue;
    $test=$reflection->newInstance();
    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->name,'test')) continue;
        try { $method->invoke($test); echo "[PASS] {$class}::{$method->name}\n"; ++$passed; }
        catch (Throwable $error) { echo "[FAIL] {$class}::{$method->name}: {$error->getMessage()}\n"; ++$failed; }
    }
}
echo 'SIF_TEST_FILE_RESULT=',json_encode(['passed'=>$passed,'failed'=>$failed]),"\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
