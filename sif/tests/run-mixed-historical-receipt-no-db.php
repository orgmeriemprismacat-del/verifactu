<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require __DIR__.'/Unit/MixedHistoricalReceiptAssignmentTest.php';
$t=new \Prisma\Sif\Tests\Unit\MixedHistoricalReceiptAssignmentTest();
$failures=0;
foreach(get_class_methods($t) as $test)if(str_starts_with($test,'test')){
    try{$t->$test();echo "PASS $test\n";}
    catch(Throwable $e){++$failures;fwrite(STDERR,"FAIL $test: ".$e->getMessage()."\n");}
}
exit($failures===0?0:1);
