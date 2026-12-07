<?php
require __DIR__ . '/bootstrap.php';
use Prisma\Sif\Tests\Support\TestDatabase;
$db=TestDatabase::connect();$lockName='sif_tests:'.$db->query('SELECT DATABASE()')->fetchColumn();
$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lockName]);if((int)$q->fetchColumn()!==1)exit(2);
$cases=[
Prisma\Sif\Tests\Integration\CourseChangeCommandServiceTest::class=>['testEconomicCompleteRejectsLedgerDriftAfterConfirmation','testEconomicCompleteReallocatesFundsBeforeAcademic','testLedgerBackedExcessCreatesCreditWithoutSifInvoice','testPreviewUsesFiscalBillingPartyForAvailableCredit','testCreditCompensationBindsReplacementInvoiceToTarget'],
Prisma\Sif\Tests\Integration\EnrollmentCancellationFinalizeServiceTest::class=>null,
Prisma\Sif\Tests\Integration\UsocCancellationExecutionServiceTest::class=>null,
];$pass=0;$fail=0;
foreach($cases as $class=>$methods){$instance=new $class();foreach((new ReflectionClass($instance))->getMethods(ReflectionMethod::IS_PUBLIC)as$method){$name=$method->getName();if(!str_starts_with($name,'test')||($methods!==null&&!in_array($name,$methods,true)))continue;try{$method->invoke($instance);$pass++;echo"PASS $class::$name\n";}catch(Throwable$e){$fail++;echo"FAIL $class::$name: {$e->getMessage()}\n";}}}
$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lockName]);echo"UC029 upstream: $pass PASS / $fail FAIL\n";exit($fail===0?0:1);
