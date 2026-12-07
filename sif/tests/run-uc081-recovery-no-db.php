<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(405); exit(1); }
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/Support/Assert.php';
require __DIR__.'/Support/Uc081MemoryPdo.php';
require __DIR__.'/Integration/IncidentLifecycleRecoveryTest.php';
$test=new \Prisma\Sif\Tests\Integration\IncidentLifecycleRecoveryTest(static fn()=>new \Prisma\Sif\Tests\Support\Uc081MemoryPdo());
$passed=0; $failed=0;
foreach (get_class_methods($test) as $method) {
    if (!str_starts_with($method,'test')) continue;
    try { $test->$method(); ++$passed; echo "PASS $method\n"; }
    catch (Throwable $e) { ++$failed; fwrite(STDERR,"FAIL $method: {$e->getMessage()}\n"); }
}
echo json_encode(['scope'=>'UC081 real service/repositories with in-memory PDO model','passed'=>$passed,'failed'=>$failed,'mysql_verified'=>false,'environment_verified'=>false,'production_authorized'=>false],JSON_PRETTY_PRINT),PHP_EOL;
exit($failed===0 && $passed>0 ? 0 : 1);
