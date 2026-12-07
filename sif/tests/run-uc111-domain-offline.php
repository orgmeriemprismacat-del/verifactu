<?php
declare(strict_types=1);
/** All existing UC111 unit classes, no integration fixture/schema bootstrap. */
require __DIR__.'/bootstrap.php';
$files=array_merge(glob(__DIR__.'/Unit/NovicePromotion*Test.php')?:[],
    glob(__DIR__.'/Unit/NoviceSecretary*Test.php')?:[],[__DIR__.'/Unit/JasomNovicePaymentGateTest.php']);
foreach(array_unique($files) as $file)require_once $file;
$passed=0;$failed=0;
foreach(get_declared_classes() as $class) {
    if(!str_starts_with($class,'Prisma\\Sif\\Tests\\Unit\\')||!str_ends_with($class,'Test'))continue;
    $reflection=new ReflectionClass($class);
    if($reflection->isAbstract())continue;
    $instance=$reflection->newInstance();
    foreach($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if(!str_starts_with($method->name,'test'))continue;
        try{$method->invoke($instance);++$passed;echo '[PASS] ',$class,'::',$method->name,PHP_EOL;}
        catch(Throwable $error){++$failed;echo '[FAIL] ',$class,'::',$method->name,': ',$error->getMessage(),PHP_EOL;}
    }
}
echo "UC111 existing domain/unit methods: {$passed} PASS / {$failed} FAIL; no MySQL/DDL/HTTP/SMTP.\n";
exit($failed>0||$passed===0?1:0);
