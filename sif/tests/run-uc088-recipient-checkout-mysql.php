<?php
/** Full-schema local MySQL8 checkout/settlement gate. No bank/SMTP/AEAT calls. */
require __DIR__.'/bootstrap.php';
$test=new \Prisma\Sif\Tests\Integration\PackRecipientCheckoutTest();
$passed=0;$failed=0;
foreach(get_class_methods($test) as $method){
    if(!str_starts_with($method,'test'))continue;
    try{$test->$method();$passed++;echo "PASS $method\n";}
    catch(Throwable $e){$failed++;fwrite(STDERR,"FAIL $method: ".get_class($e).': '.$e->getMessage()."\n".$e->getTraceAsString()."\n");}
}
echo "UC088 recipient checkout MySQL: $passed passed, $failed failed\n";
exit($failed||!$passed?1:0);
