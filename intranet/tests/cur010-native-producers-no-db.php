<?php
declare(strict_types=1);
require __DIR__.'/../../sif/src/autoload.php';
require __DIR__.'/../app/CourseCancellationNativeProducer.php';
function ok(bool $v,string $message):void {if(!$v)throw new RuntimeException($message);echo "PASS $message\n";}
$children=[];$ports=[];
foreach (CourseCancellationSpecialistBridge::OWNERS as $owner) {
    $ports[]=new CourseCancellationNativeProducer($owner,'secretaria',['FAC044_WRITE']);
    $children[]=['commercial_owner'=>$owner];
}
ok(CourseCancellationSpecialistBridge::missingOwners(['children'=>$children],new CourseCancellationSpecialistBridge($ports))===[],
    'four concrete reservation producers registered');
ok(CourseCancellationSpecialistBridge::missingOwners(['children'=>$children],null)===['GRUP','PACK','REGAL','USOC'],'no fallback');
try {new CourseCancellationNativeProducer('ORDINARY','secretaria',[]);throw new RuntimeException('unexpected ordinary owner');}
catch (DomainException) {ok(true,'ordinary not admitted to specialist producer');}
$a=['binding'=>['owner'=>'PACK'],'partitions'=>['UNPAID'=>['lots'=>[]]],'policy'=>'PENDING_DECISION'];
$b=$a;$b['binding']['owner']='GRUP';
ok(CourseCancellationNativeProducer::digest($a)!==CourseCancellationNativeProducer::digest($b),'approval hash binds commercial owner');
$b=$a;$b['policy']='REFUND';ok(CourseCancellationNativeProducer::digest($a)!==CourseCancellationNativeProducer::digest($b),'approval hash binds economic policy');
$producer=file_get_contents(__DIR__.'/../../sif/src/Service/Cur010NativeEconomics.php');
$academic=file_get_contents(__DIR__.'/../app/Cur010NativeAcademicWriter.php');
$factory=file_get_contents(__DIR__.'/../app/Cur010IntranetBatchOwner.php');
$sql=file_get_contents(__DIR__.'/../../web/database/schema-candidates/2026_12_25_cur010_specialist_academic_dev.sql');
ok(str_contains($factory,"'specialist_ready'")&&str_contains($factory,"'specialist_academic_approval'")&&str_contains($factory,"'specialist_fac044'"),'local coordinator connects real specialist economic/academic phases');
ok(str_contains($producer,'Receiver::nativePlan')&&str_contains($producer,'INSERT INTO cur010_specialist_approval'),'approval reads actual native plan and persists journal');
ok(str_contains($academic,'EnrollmentCancellationRuntime::withdrawal')&&str_contains($producer,'AcademicEconomicStateEventRepository'),'actual two-campus withdrawal and canonical academic event');
ok(str_contains($sql,"IS_USED_LOCK(CONCAT('intra-cancel-2008:',OLD.ID))=CONNECTION_ID()")
    &&str_contains($sql,'BINARY operation_id=BINARY barrier')&&str_contains($sql,'OLD.PAGAMENT <=> NEW.PAGAMENT'),'trigger binds root, WEB lease and unchanged money');
ok(!str_contains($academic,'SET PAGAMENT')&&!str_contains($academic,'SET A_PAGAR')&&!str_contains($producer,'SET PAGAMENT')&&!str_contains($producer,'SET A_PAGAR')&&!str_contains($producer,'putenv('),'producer does not mutate money or flags');

$frozen=['members'=>[1=>['price_cents'=>5000,'payment_cents'=>5000]],'owner'=>'PACK'];
$current=$frozen;$current['members'][1]['payment_cents']=3000;
ok(!CourseCancellationNativeProducer::sameCommercialScope($frozen,$current,false),'unacknowledged approval rejects changed money');
ok(CourseCancellationNativeProducer::sameCommercialScope($frozen,$current,true),'exact ACK tolerates later money decision on same family');
$current['members'][1]['price_cents']=3000;
ok(!CourseCancellationNativeProducer::sameCommercialScope($frozen,$current,true),'ACK never tolerates repricing');
ok(CourseCancellationCommercialOwner::specialist(['TIPUS_INSC'=>'I','OBSERVACIONS'=>'CURS REGAL','gifts'=>0])==='UNVERIFIED_COMMERCIAL_OWNER','unlinked gift marker never ordinary');
