<?php
declare(strict_types=1);
require_once __DIR__.'/../app/UsocCancellationNotices.php';
require_once __DIR__.'/../app/UsocInput.php';
require_once __DIR__.'/../app/IntranetPublicBoundary.php';
require_once __DIR__.'/../app/SifInternalApiClient.php';
require_once __DIR__.'/../../sif/src/autoload.php';

function checkBaixa(bool $valid):void {
    if (!$valid) throw new RuntimeException('Unexpected result at line '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);
}
$input=['reason'=>'Calendari','skip'=>false,'notes'=>'Acord registrat','partial'=>'','choice'=>''];
foreach ([0,1,1999,4000,8000,12345] as $paid) {
    foreach ($paid?['REFUND_TOTAL','KEEP','REVIEW']:['NO_PAYMENT'] as $choice) {
        $r=IntranetCancellationCommand::normalize(['choice'=>$choice]+$input,$paid);
        checkBaixa([$r['refund'],$r['keep'],$r['hold']]===[$choice==='REFUND_TOTAL'?$paid:0,
            $choice==='KEEP'?$paid:0,$choice==='REVIEW'?$paid:0]);
    }
}
foreach (['0,01'=>1,'15.25'=>1525,'39,99'=>3999] as $amount=>$refund) {
    $r=IntranetCancellationCommand::normalize(['choice'=>'REFUND_PARTIAL','partial'=>$amount]+$input,4000);
    checkBaixa([$r['refund'],$r['keep'],$r['hold']]===[$refund,4000-$refund,0]);
}
foreach ([['0','Acord'],['40','Acord'],['40.01','Acord'],['1.005','Acord'],['10','']] as [$amount,$notes]) {
    try {
        IntranetCancellationCommand::normalize(['choice'=>'REFUND_PARTIAL','partial'=>$amount,'notes'=>$notes]+$input,4000);
        throw new LogicException('Invalid partial amount accepted');
    } catch (RuntimeException $error) { checkBaixa($error->getCode()===409); }
}
echo "PASS 24 decisions de baixa sense càrrecs implícits\n";
foreach ([true,false] as $skip) foreach ([null,'tutor@example.org'] as $tutor) {
    $targets=UsocCancellationNotices::targets('alumne@example.org',$tutor,$skip);
    checkBaixa(isset($targets['ALUMNE'])===!$skip && isset($targets['RESGUARD'],$targets['INSCRIPCIONS']));
    checkBaixa(isset($targets['TUTOR'],$targets['RESGUARD_TUTOR'])===($tutor!==null));
}
$receipt=sys_get_temp_dir().'/uc013-'.bin2hex(random_bytes(10));
try {
    foreach (['blocked','sent','duplicate'] as $expected)
        checkBaixa(PendingCourseDelivery::once($receipt,fn()=>$expected==='duplicate'?'review':$expected)===$expected);
    unlink($receipt);
    checkBaixa(PendingCourseDelivery::once($receipt,fn()=>'review')==='review');
    checkBaixa(PendingCourseDelivery::once($receipt,fn()=>'sent')==='review');
} finally { if(is_file($receipt))unlink($receipt); }
echo "PASS avisos, supressió, duplicats i resultat SMTP incert\n";
foreach (['SIF_ENV=preproduction','SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0',
    'SIF_ENROLLMENT_CANCELLATION_UI_ENABLED=1','INTRA_CANCELLATION_2008_DEV=1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PRE_ENABLED=1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PRE_ENABLED=1',
    'SIF_INTERNAL_API_KEY_ID=fixture','SIF_INTERNAL_API_SECRET=fixture','SIF_ENROLLMENT_CANCELLATION_API_URL',
    'SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH'] as $v) putenv($v);
checkBaixa(EnrollmentCancellationRuntime::transitionalEnabled());
checkBaixa(Prisma\Sif\Service\TransitionalBusinessRuntime::individualCancellation());
$client=SifInternalApiClient::forIndividualCancellation();
checkBaixa((new ReflectionProperty($client,'cancellationUrl'))->getValue($client)==='https://pay-pre.prisma.cat/api/enrollment-cancellations/manage.php');
putenv('SIF_ENROLLMENT_CANCELLATION_API_URL=https://pay-dev.prisma.cat/api/enrollment-cancellations/manage.php');
try { SifInternalApiClient::forIndividualCancellation();throw new LogicException('Mixed targets accepted'); }
catch(RuntimeException $error) { checkBaixa($error->getCode()===503); }
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PRE_ENABLED=0');
checkBaixa(!EnrollmentCancellationRuntime::transitionalEnabled());
checkBaixa(!Prisma\Sif\Service\TransitionalBusinessRuntime::individualCancellation());
echo "PASS PRE amb runtime qualificat, rebuig de DEV i configuració incompleta\n";
require_once __DIR__.'/../app/TransitionalDedicatedWebWriter.php';
$grants=['GRANT SELECT ON `web_pre`.* TO fixture',
    'GRANT UPDATE (data_baixa,`insc curs`,motiu_baixa,observacions,perenne,qui_baixa) ON `web_pre`.`inscripcions` TO fixture',
    'GRANT INSERT (enrollment_id,request_id,actor,source_hash,input_hash,decision_json,phase), UPDATE (source_hash,input_hash,decision_json,phase) ON `web_pre`.`intra_course_cancellation_2008` TO fixture'];
TransitionalDedicatedWebWriter::assertGrants($grants,'web_pre','CANCELLATION',true,true);
foreach ([$grants+ [3=>'GRANT DELETE ON `web_pre`.`inscripcions` TO fixture'],array_slice($grants,0,2)] as $bad) {
    try { TransitionalDedicatedWebWriter::assertGrants($bad,'web_pre','CANCELLATION',true,true); throw new LogicException('Invalid grants'); }
    catch (RuntimeException $error) { checkBaixa($error->getCode()===503); }
}
echo "PASS permisos mínims del registre PRE\n";
