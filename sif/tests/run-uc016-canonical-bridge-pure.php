<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/Support/Assert.php';
require __DIR__.'/Unit/GroupParticipantRemovalCanonicalBridgeTest.php';
$instance=new Prisma\Sif\Tests\Unit\GroupParticipantRemovalCanonicalBridgeTest();
$passes=0;
foreach((new ReflectionClass($instance))->getMethods(ReflectionMethod::IS_PUBLIC) as $method){
    if(!str_starts_with($method->getName(),'test'))continue;
    $method->invoke($instance);echo "PASS: {$method->getName()}\n";++$passes;
}
echo "UC016 canonical bridge: {$passes} methods PASS / 0 FAIL; no DB\n";
