<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
$guard=\Prisma\Sif\Tests\Support\TestDatabase::connect();
$lock=$guard->prepare('SELECT GET_LOCK(?,0)');
$lock->execute(['sif_tests:'.$guard->query('SELECT DATABASE()')->fetchColumn()]);
if ((int)$lock->fetchColumn()!==1) throw new RuntimeException('Test database busy');
$test=new \Prisma\Sif\Tests\Integration\IncidentAtomicCommandTest(); $pass=0; $fail=0;
foreach(get_class_methods($test) as $method) {
    if(!str_starts_with($method,'test')) continue;
    try {$test->$method(); $pass++; echo "PASS $method\n";}
    catch(Throwable $e) {$fail++; echo "FAIL $method: {$e->getMessage()}\n";}
}
echo "$pass passed, $fail failed\n"; exit($fail?1:0);
