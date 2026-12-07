<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Prisma\Sif\Tests\Integration\SharedRecipientScopeTest;
use Prisma\Sif\Tests\Support\TestDatabase;

try {
    $db=TestDatabase::connect();
    $lock=$db->prepare('SELECT GET_LOCK(?,0)');
    $lock->execute(['sif_tests:'.$db->query('SELECT DATABASE()')->fetchColumn()]);
    if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Another suite owns the test database');
    $pass=$fail=0;$tests=new SharedRecipientScopeTest();
    foreach(get_class_methods($tests)as$method)if(str_starts_with($method,'test')){
        try{$tests->$method();echo "[PASS] {$method}\n";++$pass;}
        catch(Throwable$error){echo "[FAIL] {$method}: {$error->getMessage()}\n";++$fail;}
    }
    echo "\n{$pass} passed, {$fail} failed\n";
    exit($fail===0&&$pass>0?0:1);
}catch(Throwable$error){fwrite(STDERR,'[INFRASTRUCTURE FAIL] '.$error->getMessage()."\n");exit(1);}
