<?php
declare(strict_types=1);
// Unit contracts only. No DEV MySQL, HTTP, academic or monetary operation.
require_once __DIR__.'/../app/Cur010IntranetBatchOwner.php';

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$row=['ID'=>123,'PAGAMENT'=>'0.00','FACTURA_RELACIONADA'=>'0','FRACCIONAT'=>0,'FRACCIO'=>0,'paid_at'=>null,'A_PAGAR'=>'100.00'];
$snapshot=['enrollment_id'=>123,'invoice_count'=>0,'related_invoice_count'=>0,'fiscal_status'=>'NO_ISSUED_INVOICE',
    'fund_source'=>'SIF_PAYMENT_ALLOCATION_FALLBACK','fund_attribution_review_required'=>false,
    'invoice_before_payment_detected'=>false,'available_funds'=>'0.00','net_paid_allocated'=>'0.00','invoices'=>[]];
$intent=['choice'=>'NO_PAYMENT','paid'=>0,'refund'=>0,'keep'=>0,'hold'=>0];
foreach ([null,'','0',0] as $v) {
    $r=array_replace($row,['FACTURA_RELACIONADA'=>$v]);
    check(IntranetCancellationCommand::automatic($r,$snapshot,$intent),'legacy empty facture sentinel '.var_export($v,true));
    check(!in_array('INCOMPLETE',IntranetCancellationCommand::review($r,$snapshot,$intent)['issues'],true),'no false incomplete invoice');
}
check(!IntranetCancellationCommand::automatic(array_replace($row,['FACTURA_RELACIONADA'=>'64118']),$snapshot,$intent),'real legacy invoice still requires proof');
check(!IntranetCancellationCommand::automatic($row,array_replace($snapshot,['invoice_count'=>1]),$intent),'actual invoice never skipped');
check(!IntranetCancellationCommand::automatic($row,array_replace($snapshot,['net_paid_allocated'=>'1.00']),$intent),'receipt never skipped');
check(IntranetCourseStateManager::canonicalEditionRow(['any'=>'2027','mes'=>'01','curs'=>'logo'],[['ANY'=>2027,'MES'=>1,'CURS'=>'LOGO']])
    ===['any'=>'2027','mes'=>'01','curs'=>'LOGO'],'numeric month normalized before lock, exact stored code');
check(Cur010IntranetBatchOwner::noticeMethodLabel(['review'=>[],'matched'=>['TPV','Manual','Compensació','Transferència']])
    ==='targeta de dèbit o crèdit i pagament manual i compensació i transferència bancària','all four verified notice methods');
foreach ([['review'=>['Manual'],'matched'=>['TPV']],['review'=>[],'matched'=>[]],['review'=>[],'matched'=>['unknown']]] as $v)
    check(Cur010IntranetBatchOwner::noticeMethodLabel($v)===null,'unverified method never inferred');
$effects=file_get_contents(__DIR__.'/../app/CourseCancellationAcademicEffects.php');
$owner=file_get_contents(__DIR__.'/../app/Cur010IntranetBatchOwner.php');
check(strpos($effects,'if ($validateOnly) return')<strpos($effects,"self::write(\$web"),'preflight has no academic writes');
check(strpos($owner,'->stageFromManifest(')===false&&strpos($owner,'::stageFromManifest(')<strpos($owner,"->call('edition_prepare')"),'check before durable PAY PREPARE');
check(str_contains($owner,"->call('ordinary_payment_methods'")&&!str_contains($owner,'->searchEnrollmentPaymentMethods('),'notice uses scoped reader');
check(Cur010CommandDiagnostics::classify(new DomainException('CUR010_UC006_ECONOMIC_REVIEW',409))==='CUR010_UC006_ECONOMIC_REVIEW','business review distinguishable in logs');
$cmd=file_get_contents(__DIR__.'/../app/IntranetCancellationCommand.php');
check(str_contains($cmd,"\$response['phase']='READY'")&&str_contains($cmd,"self::phase(\$db,\$request,'READY')"),'old zero review can recover as READY under current checks');
$before=['ID'=>124976,'PAGAMENT'=>'172.00','A_PAGAR'=>'172.00','FACTURA_RELACIONADA'=>null,'state'=>'0'];
$after=array_replace($before,['FACTURA_RELACIONADA'=>'64118']);
$oldHash=hash('sha256',json_encode($before,JSON_THROW_ON_ERROR));
check(IntranetCancellationCommand::reconciledSource($after,17200,$oldHash),'first historical invoice reference retains original source');
check(!IntranetCancellationCommand::reconciledSource(array_replace($after,['PAGAMENT'=>'160.00']),17200,$oldHash),'changed batch money not a first-reference reconciliation');
check(!IntranetCancellationCommand::reconciledSource(array_replace($after,['state'=>'X']),17200,$oldHash),'changed academic state cannot be rebound');
check(Cur010CommandDiagnostics::classify(new DomainException('CUR010_HISTORICAL_RECEIPT_REVIEW',409))==='CUR010_HISTORICAL_RECEIPT_REVIEW','historical receipt diagnostic distinct from transport');
check(Cur010CommandDiagnostics::classify(new DomainException('CUR010_HISTORICAL_INVOICE_MISSING',409))==='CUR010_HISTORICAL_INVOICE_MISSING','missing fiscal invoice diagnostic distinct from transport');
$mail=['student_hash'=>str_repeat('a',64),'author'=>'Operator','department'=>'Secretary','course'=>['TITOL'=>'Test','DATAI'=>'2027-01-11'],'more'=>true];
$live=array_replace($mail,['more'=>false]);
check(IntranetCancellationCommand::sameMailContext($live,$mail,true),'batch sibling cancellation does not invalidate suppressed individual mail');
check(!IntranetCancellationCommand::sameMailContext($live,$mail,false),'individual mail still verifies more flag');
check(!IntranetCancellationCommand::sameMailContext(array_replace($live,['student_hash'=>'changed']),$mail,true),'batch still verifies recipient identity');
check(!IntranetCancellationCommand::sameMailContext(array_replace($live,['more'=>'0']),$mail,true),'mail snapshot types verified');
$transport=file_get_contents(__DIR__.'/../app/SifInternalApiClient.php');
check(str_contains($transport,"'ordinary_fac044_scope','ordinary_fac044'"),'root FAC044 actions allowed by scoped INTRA transport');
$bridge=file_get_contents(__DIR__.'/../app/CourseStatusExecutionBridge.php');
check(str_contains($bridge,'$owner->reconcileOrdinaryChild(...)'),'runtime bridge uses rooted FAC044 owner');
check(Cur010CommandDiagnostics::source(new Cur010RootPayFailure('CUR010_FAC044_EVIDENCE_REVIEW','ordinary_fac044',409,'CourseCancellationOrdinaryFac044.php:74'))==='CourseCancellationOrdinaryFac044.php:74','developer can locate the real PAY owner failure');
