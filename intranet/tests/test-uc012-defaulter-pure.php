<?php
declare(strict_types=1);
require __DIR__.'/../app/Uc012DefaulterReadModel.php';
require __DIR__.'/../../sif/src/autoload.php';
use Prisma\Sif\Service\DebtClaimDefaulterSource as Source;
use Prisma\Sif\Service\DebtClaimPolicy;
function check(bool $ok,string $label): void { if (!$ok) throw new RuntimeException($label); }
$cats=[
    ['entity'=>'E123','certificate'=>'abc','expected'=>'DEFAULTER_ENTITY'],
    ['entity'=>null,'certificate'=>null,'expected'=>'DEFAULTER_STUDENT_NO_CERT'],
    ['entity'=>'','certificate'=>'','expected'=>'DEFAULTER_STUDENT_NO_CERT'],
    ['entity'=>null,'certificate'=>'2025-01','expected'=>'DEFAULTER_STUDENT_CERT'],
];
foreach($cats as $c) {
    check(Uc012DefaulterReadModel::category($c)===$c['expected'],'WEB category');
    check(Source::reason(['ENTITAT'=>$c['entity'],'CERTIFICAT'=>$c['certificate']])===$c['expected'],'SIF category');
}
check(Source::money(['INSC CURS'=>'M','A_PAGAR'=>'100.30','PAGAMENT'=>'20.10'])===['100.30','20.10','80.20'],'partial payment');
foreach ([
    ['INSC CURS'=>'1','A_PAGAR'=>'100.00','PAGAMENT'=>'0.00'],
    ['INSC CURS'=>'M','A_PAGAR'=>'100.00','PAGAMENT'=>'100.00'],
    ['INSC CURS'=>'M','A_PAGAR'=>'100.00','PAGAMENT'=>null],
    ['INSC CURS'=>'M','A_PAGAR'=>'100.00','PAGAMENT'=>'-1.00'],
] as $row) {
    $blocked=false; try { Source::money($row); } catch(Throwable) { $blocked=true; }
    check($blocked,'invalid debt');
}
check(Uc012DefaulterReadModel::nextNotice('2026-01-01 10:00:00')==='2026-01-31 10:00:00','30 day legacy window');
check(Uc012DefaulterReadModel::nextNotice('')===null,'missing date');
check(Uc012DefaulterReadModel::nextNotice('2026-02-31')===null,'invalid calendar date');
check(Uc012DefaulterReadModel::nextNotice('2026-01-01 25:00:00')===null,'invalid time');
$displayNow=new DateTimeImmutable('2026-01-31 09:59:59',new DateTimeZone('Europe/Madrid'));
check(Uc012DefaulterReadModel::claimWindow('2026-01-01 10:00:00',$displayNow)===['state'=>'WAIT','days'=>1],'one second remaining rounds up');
check(Uc012DefaulterReadModel::claimWindow('2026-01-01 10:00:00',$displayNow->modify('+1 second'))===['state'=>'DUE'],'exact threshold');
check(Uc012DefaulterReadModel::claimWindow(null,$displayNow)===['state'=>'NO_DATE'],'missing date distinct');
check(Uc012DefaulterReadModel::claimWindow('2026-02-01',$displayNow)===['state'=>'REVIEW'],'future date');
check(Uc012DefaulterReadModel::claimWindow('2026-02-31',$displayNow)===['state'=>'REVIEW'],'invalid date');
$tz=new DateTimeZone('Europe/Madrid');
$policy=new DebtClaimPolicy();
$last=new DateTimeImmutable('2026-01-01 10:00:00',$tz);
$context=['enrollment_state'=>'M','pending_amount'=>'80.20','payer_type'=>'INDIVIDUAL','reason_code'=>'DEFAULTER_STUDENT_NO_CERT','certificate_present'=>false];
check($policy->evaluate('DEFAULTER',$last,false,new DateTimeImmutable('2026-01-31 09:59:59',$tz),$context)['allowed']===false,'too early');
check($policy->evaluate('DEFAULTER',$last,false,new DateTimeImmutable('2026-01-31 10:00:00',$tz),$context)['allowed']===true,'due');
check($policy->evaluate('DEFAULTER',$last,true,new DateTimeImmutable('2026-01-31 10:00:00',$tz),$context)['allowed']===false,'extension');
$shared=\Prisma\Sif\Service\DebtClaimDefaulterSharedScope::class;
check($shared::identity(7,88,'I','')===['INDIVIDUAL',hash('sha256','INSC|7')],'sole identity unchanged');
check($shared::identity(7,88,'G','')===['GROUP',hash('sha256','GRUP|88')],'group payer identity');
check($shared::identity(9,88,'P','')===['PACK',hash('sha256','PACK|88')],'pack payer identity');
check($shared::identity(9,88,'G','e123')===['ENTITY',hash('sha256','ENTITY|E123')],'entity precedence');
$repo=\Prisma\Sif\Repository\DebtClaimCaseRepository::class;
$uuid='11111111-1111-4111-8111-111111111111';
check($repo::paymentLinkKey($uuid)==='UC012|PAYMENT|'.$uuid,'sole replay key unchanged');
check($repo::paymentLinkKey($uuid,7)!==$repo::paymentLinkKey($uuid,9),'shared allocations scoped');
check($repo::paymentLinkKey($uuid,7)!==$repo::paymentLinkKey($uuid),'shared receipt cannot replay sole case');
check($policy->evaluate('DEFAULTER',$last,false,new DateTimeImmutable('2026-01-31 10:00:00',$tz),
    array_replace($context,['payer_type'=>'GROUP']))['allowed']===true,'shared group still eligible by category');
require_once __DIR__.'/../app/IntranetDebtClaimReminderMail.php';
$renderer=new IntranetDebtClaimReminderMail();
$facts=['name'=>'Pagador','email'=>'qa@example.invalid','student_name'=>'Alumne <prova>','student_surname'=>'Cognom',
    'student_email'=>'alumne@example.invalid','course'=>'Curs & aula','course_date'=>'2026-01-01','pending_decimal'=>'80.20',
    'reason_code'=>'DEFAULTER_STUDENT_NO_CERT','third_payer'=>false];
$preview=$renderer->preview('DEFAULTER',$facts);
check($preview['preview'] && str_contains($preview['subject'],'certificat'),'original no cert subject');
check(str_contains($preview['html'],'80,20 €') && str_contains($preview['html'],'&lt;prova&gt;'),'escaped amount and student');
check(!str_contains($preview['html'],'[URL_PAGAMENT]') && !str_contains($preview['html'],'/pagament/#'),'preview has no token');
$cert=$renderer->preview('DEFAULTER',array_replace($facts,['reason_code'=>'DEFAULTER_STUDENT_CERT']));
check(!str_contains($cert['subject'],'certificat'),'existing certificate does not become a debt consequence');
$entity=$renderer->preview('DEFAULTER',array_replace($facts,['reason_code'=>'DEFAULTER_ENTITY','third_payer'=>true]));
check(str_contains($entity['html'],'Pagador') && str_contains($entity['html'],'Alumne'),'responsible recipient');
$contact=['uuid'=>'','email_hash'=>hash('sha256','entity@example.invalid'),'scope_hash'=>str_repeat('a',64),'name'=>'Old name'];
$mandate=['CIF'=>'E123','ID_RESP'=>5,'NOM'=>'Responsable','COGNOMS'=>'Entitat','CORREU'=>'entity@example.invalid',
    'DATAI'=>'2026-01-01 00:00:00','DATAF'=>null];
[$verified,$mandateHash]=$shared::validateEntityMandate('E123','GRUP',$contact,$mandate);
check($verified['name']==='Responsable Entitat' && strlen($mandateHash)===64,'current original entity group mandate');
check($shared::validateEntityMandate('E123','GRUP',$contact,array_replace($mandate,['ID_RESP'=>6]))[1]!==$mandateHash,'changed mandate fingerprint');
foreach ([['E123','GRUP',$contact,array_replace($mandate,['CORREU'=>'other@example.invalid'])],
    ['E999','GRUP',$contact,$mandate],['E123','PACK',$contact,$mandate]] as $args) {
    $blocked=false; try { $shared::validateEntityMandate(...$args); } catch(DomainException) { $blocked=true; }
    check($blocked,'wrong entity, recipient or missing PACK authorization');
}
check($shared::validateEntityMandate('E123','PACK',array_replace($contact,['uuid'=>$uuid]),$mandate)[0]['name']==='Responsable Entitat','authorized entity PACK');
$worker=\Prisma\Sif\Service\DebtClaimReminderDeliveryWorker::class;
$hash=new ReflectionMethod($worker,'messageHash');
$archiveKey=new ReflectionMethod($worker,'copyKey');
check($archiveKey->invoke(null,$uuid)!=='NOTIFY|UC012|'.$uuid,'independent archive identity');
$sent=['to'=>'payer@example.invalid','subject'=>'Curs','text'=>'Text','html'=>'<p>Text</p>'];
check($hash->invoke(null,$sent)!==$hash->invoke(null,array_replace($sent,['html'=>'different'])),'changed archive body detected');
$qaGuard=new ReflectionMethod($worker,'assertQaDestination');
$env=getenv('SIF_ENV');$smtp=getenv('SIF_NOTIFICATION_SMTP_ENABLED');$qa=getenv('SIF_DEV_SMTP_TEST_RECIPIENT');
try {
    putenv('SIF_ENV=development');putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
    foreach (['resguard.gestio@formacio.prisma.cat','resguard.gestio@prisma.cat','payer@example.invalid'] as $address) {
        putenv('SIF_DEV_SMTP_TEST_RECIPIENT='.$address);
        $blocked=false;try { $qaGuard->invoke(null,$sent['to']); } catch(DomainException) { $blocked=true; }
        check($blocked,'real archive/customer is never QA');
    }
    putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.invalid');
    $qaGuard->invoke(null,$sent['to']);
} finally {
    foreach (['SIF_ENV'=>$env,'SIF_NOTIFICATION_SMTP_ENABLED'=>$smtp,'SIF_DEV_SMTP_TEST_RECIPIENT'=>$qa] as $k=>$v)
        putenv($v===false?$k:$k.'='.$v);
}
echo "UC012 FAC028 pure tests PASS\n";
