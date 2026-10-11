<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
foreach (['Assert','Fixtures','TestDatabase'] as $name) { require __DIR__.'/Support/'.$name.'.php'; }
require __DIR__.'/Integration/ReviewedCourseReceiptSettlementTest.php';
$test=new Prisma\Sif\Tests\Integration\ReviewedCourseReceiptSettlementTest();
if(($argv[1]??'')==='--settle') {
    try {echo json_encode($test->settleConcurrent($argv[2]));exit(0);}
    catch(Throwable $e){echo json_encode(['error'=>$e->getMessage()]);exit(1);}
}
$pass=0; $fail=0;
foreach(get_class_methods($test) as $method) {
    if(!str_starts_with($method,'test'))continue;
    try {$test->$method();++$pass;echo "PASS $method\n";}
    catch(Throwable $e){++$fail;echo "FAIL $method: ".$e->getMessage()."\n".$e->getTraceAsString()."\n";}
}
echo "Reviewed course receipts MySQL: $pass PASS / $fail FAIL\n";
exit($fail===0?0:1);
