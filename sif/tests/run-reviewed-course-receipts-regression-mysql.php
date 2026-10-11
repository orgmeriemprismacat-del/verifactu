<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';
$tests=[
    'Integration/RedsysCourseSettlementHandlerTest.php',
    'Integration/IssueInvoiceTest.php',
    'Integration/RegisterPaymentTest.php',
    'Integration/CommercialCourseInstallmentInvoiceCoverageTest.php',
    'Integration/CourseEnrollmentFundAllocationServiceTest.php',
    'Integration/LegacyCourseInvoicePayloadBuilderTest.php',
    'Integration/LegacyUsocInvoicePayloadBuilderTest.php',
    'Integration/RedsysInvoicePayloadBuilderTest.php',
    'Integration/RedsysCourseInvoiceServiceTest.php',
    'Integration/RedsysCoursePaymentIntentServiceTest.php',
    'Integration/RedsysCoursePaymentIntentPrismaStudentTest.php',
    'Integration/PrismaStudentCourseCheckoutServiceTest.php',
    'Integration/PrismaStudentCommercialSnapshotImmutabilityTest.php',
    'Integration/LegacyPackInvoicePayloadBuilderTest.php',
    'Integration/LegacyGroupInvoicePayloadBuilderTest.php',
    'Integration/RedsysPackInvoiceServiceTest.php',
    'Integration/RedsysGroupInvoiceServiceTest.php',
    'Integration/RedsysUsocInvoiceServiceTest.php',
    'Integration/ManualCourseInvoiceServiceTest.php',
    'Integration/ManualPackInvoiceServiceTest.php',
    'Integration/ManualGroupInvoiceServiceTest.php',
    'Integration/ManualInstallmentPaymentServiceTest.php',
    'Unit/ManualInstallmentPaymentPayloadBuilderTest.php',
    'Unit/ManualPaymentTransactionalBoundaryTest.php',
    'Unit/PaymentRegistrationReceiptGuardTest.php',
    'Unit/PaymentAuditFieldLimitsTest.php',
    'Unit/TransactionRunnerTest.php',
];
$passed=0;$failed=0;
foreach($tests as $file) {
    require_once __DIR__.'/'.$file;
    $name=pathinfo($file,PATHINFO_FILENAME);
    $namespace=str_starts_with($file,'Unit/')?'Unit':'Integration';
    $class='Prisma\\Sif\\Tests\\'.$namespace.'\\'.$name;
    $test=new $class();
    foreach(get_class_methods($test) as $method) {
        if(!str_starts_with($method,'test'))continue;
        try{$test->$method();++$passed;echo "PASS $name::$method\n";}
        catch(Throwable $e){++$failed;echo "FAIL $name::$method: ".$e->getMessage()."\n".$e->getTraceAsString()."\n";}
    }
}
echo "Reviewed course receipt regressions: $passed PASS / $failed FAIL\n";
exit($failed===0&&$passed>0?0:1);
