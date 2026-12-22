<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetFinalDebtClaimMail.php';

function check(bool $condition,string $message): void
{
    if(!$condition) throw new RuntimeException($message);
}
$facts=['student'=>['NOM'=>'Anna <Test>','COGNOMS'=>'Prova'],
    'email'=>'student@example.test','course'=>'Curs & aula','end'=>'2026-11-30',
    'group'=>'A','tutor'=>['name'=>'Tutor','email'=>'tutor@example.test'],'fee'=>'18.00',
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
echo "FINAL X mail no-db: PASS\n";
