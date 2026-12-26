<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetFinalDebtClaimMail.php';

function check(bool $condition,string $message): void
{
    if(!$condition) throw new RuntimeException($message);
}
$facts=['student'=>['NOM'=>'Anna <Test>','COGNOMS'=>'Prova'],
    'email'=>'student@example.test','course'=>'Curs & aula','end'=>'2026-11-30',
    'paid'=>'0.00','group'=>'A','tutor'=>['name'=>'Tutor','email'=>'tutor@example.test'],'fee'=>'18.00',
    'archive'=>'resguard.gestio@formacio.prisma.cat','occurred_at'=>'2026-12-10 11:15:00'];
$primary=IntranetFinalDebtClaimMail::renderCancellation('PRIMARY',$facts);
$archive=IntranetFinalDebtClaimMail::renderCancellation('RESGUARD',$facts);
$tutor=IntranetFinalDebtClaimMail::renderCancellation('TUTOR',$facts);
$tutorArchive=IntranetFinalDebtClaimMail::renderCancellation('RESGUARD_TUTOR',$facts);
check($primary['to']===$facts['email']&&$primary['subject']==='Baixa del curs Curs & aula','Primary envelope');
check(str_contains($primary['html'],'Anna &lt;Test&gt;')&&str_contains($primary['html'],'18.00 euros'),'Escaped template/tariff');
check($archive['to']===$facts['archive']&&$archive['html']===$primary['html']&&str_ends_with($archive['subject'],'10/12/2026 11:15'),'Independent archive');
check($tutor['to']===$facts['tutor']['email']&&$tutorArchive['to']===$facts['archive']&&$tutorArchive['html']===$tutor['html'],'Tutor envelope');
foreach([$primary,$archive,$tutor,$tutorArchive] as $message){
    check($message['archive_payment_copy']===false&&$message['attachments']===[],'No payment archive or fiscal attachment');
}
foreach([['fee'=>null],['email'=>"student@example.test\r\n"],['student'=>['NOM'=>'','COGNOMS'=>'Prova']]] as $bad){
    try { IntranetFinalDebtClaimMail::renderCancellation('PRIMARY',array_replace($facts,$bad)); }
    catch(DomainException) { continue; }
    throw new RuntimeException('Invalid source accepted');
}
$partial=array_replace($facts,['paid'=>'30.50','fee'=>null]);
$partialPrimary=IntranetFinalDebtClaimMail::renderCancellation('PRIMARY',$partial);
$partialArchive=IntranetFinalDebtClaimMail::renderCancellation('RESGUARD',$partial);
check($partialPrimary['subject']==='Baixa del curs Curs & aula i reserva de l’import','Original partial subject');
check(str_contains($partialPrimary['html'],'30.50 euros')&&$partialArchive['html']===$partialPrimary['html'],'Exact original reserved amount');
foreach([null,'-1.00','1e2'] as $invalid){
    try { IntranetFinalDebtClaimMail::renderCancellation('PRIMARY',array_replace($facts,['paid'=>$invalid])); }
    catch(DomainException) { continue; }
    throw new RuntimeException('Invalid original amount accepted');
}
echo "FINAL X mail no-db: PASS\n";
$approved=$facts+['target'=>'M','payer_type'=>'GROUP','idpag'=>27,'responsible'=>['name'=>'Responsable','email'=>'payer@example.test'],
    'url'=>'https://pay-dev.prisma.cat/pagaments/gp4.GRUP.17.EXAMPLE'];
$group=IntranetFinalDebtClaimMail::renderApproved('PRIMARY',$approved);
$groupArchive=IntranetFinalDebtClaimMail::renderApproved('RESGUARD',$approved);
$approvedTutor=IntranetFinalDebtClaimMail::renderApproved('TUTOR',array_replace($approved,['payer_type'=>'INDIVIDUAL']));
check($group['to']==='payer@example.test'&&str_contains($group['html'],$approved['url']),'Authorized existing group invitation');
check($groupArchive['to']===$facts['archive']&&$groupArchive['html']===$group['html'],'Group independent archive');
check($approvedTutor['to']===$facts['tutor']['email']&&str_contains($approvedTutor['subject'],'Suspensió'),'Approved tutor original template');
foreach(['https://www.prisma.cat/pagament/test','https://pay-dev.prisma.cat/pagaments/','javascript:alert(1)'] as $url){
    try { IntranetFinalDebtClaimMail::renderApproved('PRIMARY',array_replace($approved,['url'=>$url])); }
    catch(DomainException) { continue; }
    throw new RuntimeException('Invalid group URL accepted');
}
echo "FINAL approved mail no-db: PASS\n";
$individual=array_replace($approved,['payer_type'=>'INDIVIDUAL','url'=>'https://pay-dev.prisma.cat/pagament/#ci2.27.'.str_repeat('a',64)]);
$entity=array_replace($approved,['payer_type'=>'ENTITY','url'=>'https://pay-dev.prisma.cat/pagament/#cp2.27.'.str_repeat('b',64)]);
$primary=IntranetFinalDebtClaimMail::renderApproved('PRIMARY',$individual);
$copy=IntranetFinalDebtClaimMail::renderApproved('RESGUARD',$individual);
check($primary['to']===$facts['email']&&$primary['subject']==='Pagament pendent per a la tramitació del certificat del curs Curs & aula','Original approved individual envelope');
check(str_contains($primary['html'],$individual['url'])&&$copy['html']===$primary['html']&&$copy['to']===$facts['archive'],'Same native CURS link and independent resguard');
$primary=IntranetFinalDebtClaimMail::renderApproved('PRIMARY',$entity);
check($primary['to']==='payer@example.test'&&str_contains($primary['html'],$entity['url']),'Original approved entity recipient and link');
foreach(['https://pay-dev.prisma.cat/pagament/#ci2.28.'.str_repeat('a',64),'https://pay-dev.prisma.cat/deute-baixa?token=x','https://pay-pre.prisma.cat/pagament/#ci2.27.'.str_repeat('a',64)] as $url){
    try { IntranetFinalDebtClaimMail::renderApproved('PRIMARY',array_replace($individual,['url'=>$url])); }
    catch(DomainException) { continue; }
    throw new RuntimeException('Wrong course invitation accepted');
}
echo "FINAL approved CURS mail no-db: PASS\n";

$pack=array_replace($individual,['payer_type'=>'PACK','payment_scope'=>'PACK','url'=>'https://pay-dev.prisma.cat/pagaments/gp4.PACK.17.exampleCipher']);
$primary=IntranetFinalDebtClaimMail::renderApproved('PRIMARY',$pack);
$copy=IntranetFinalDebtClaimMail::renderApproved('RESGUARD',$pack);
check($primary['to']===$facts['email']&&str_contains($primary['html'],$pack['url']),'PACK uses original student template and authorized grouped checkout');
check($copy['html']===$primary['html']&&$copy['to']===$facts['archive'],'PACK original independent archive');
foreach([$individual['url'],'https://pay-dev.prisma.cat/pagaments/gp4.GRUP.17.exampleCipher','https://pay-dev.prisma.cat/pagaments/gp3.PACK.exampleCipher'] as $url){
    try { IntranetFinalDebtClaimMail::renderApproved('PRIMARY',array_replace($pack,['url'=>$url])); }
    catch(DomainException) { continue; }
    throw new RuntimeException('Wrong PACK invitation accepted');
}
echo "FINAL approved PACK mail no-db: PASS\n";

foreach(['GRUP','PACK'] as $scope){
    $sharedEntity=array_replace($entity,['payment_scope'=>$scope,'tutor'=>null,
        'responsible'=>['name'=>'Nom Cognoms','greeting'=>'Nom','email'=>'payer@example.test'],
        'url'=>'https://pay-dev.prisma.cat/pagaments/gp4.'.$scope.'.17.exampleCipher']);
    $primary=IntranetFinalDebtClaimMail::renderApproved('PRIMARY',$sharedEntity);
    $copy=IntranetFinalDebtClaimMail::renderApproved('RESGUARD',$sharedEntity);
    check($primary['to']==='payer@example.test'&&$primary['subject']==='Pagament pendent del curs Curs & aula'
        &&str_contains($primary['html'],$sharedEntity['url']),'Shared entity uses original responsible template and native link');
    check($copy['html']===$primary['html']&&$copy['to']===$facts['archive'],'Shared entity original independent archive');
    $other=$scope==='GRUP'?'PACK':'GRUP';
    foreach([$individual['url'],'https://pay-dev.prisma.cat/pagaments/gp4.'.$other.'.17.exampleCipher'] as $url){
        try { IntranetFinalDebtClaimMail::renderApproved('PRIMARY',array_replace($sharedEntity,['url'=>$url])); }
        catch(DomainException) { continue; }
        throw new RuntimeException('Wrong shared entity invitation accepted');
    }
    try { IntranetFinalDebtClaimMail::renderApproved('TUTOR',array_replace($sharedEntity,['tutor'=>$facts['tutor']])); }
    catch(DomainException) { continue; }
    throw new RuntimeException('Unexpected tutor for shared entity');
}
echo "FINAL approved shared entity mail no-db: PASS\n";
