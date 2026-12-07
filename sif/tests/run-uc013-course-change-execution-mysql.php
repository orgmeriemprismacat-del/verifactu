<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Integration/IssueInvoiceTest.php';
require __DIR__ . '/Integration/RegisterPaymentTest.php';
require __DIR__ . '/Integration/UsocCourseChangeExecutionServiceTest.php';
$test=new Prisma\Sif\Tests\Integration\UsocCourseChangeExecutionServiceTest();$passed=0;$failed=0;
foreach((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method){
 if(!str_starts_with($method->name,'test'))continue;
 try{$method->invoke($test);echo "PASS ",$method->name,"\n";++$passed;}
 catch(Throwable $e){echo "FAIL ",$method->name,': ',$e->getMessage(),"\n",$e->getTraceAsString(),"\n";++$failed;}
}
echo "$passed passed, $failed failed\n";exit($failed?1:0);
