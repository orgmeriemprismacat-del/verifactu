<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseTerms as Terms;

require_once __DIR__.'/../src/Service/TransitionalCourseTerms.php';

$row=['A_PAGAR'=>'90.00','PAGAMENT'=>'30','FRACCIONAT'=>'0','INSCRIT'=>1,'TIPUS_INSC'=>'I'];
$cmd=['old_price'=>9000,'old_paid'=>3000,'old_partial'=>false,'price'=>'80,00',
    'partial'=>true,'reason'=>'Acord','above_accepted'=>false,'send'=>true,'reminder'=>true];
if (Terms::plan($row,$cmd,3000,9000)!==['price'=>8000,'partial'=>true,'pending'=>5000,'changed'=>true]) {
    throw new RuntimeException('Partial change');
}
foreach ([
    [$row,['old_price'=>8500]+$cmd,3000],
    [$row,['old_partial'=>true]+$cmd,3000],
    [$row,['reason'=>' ']+$cmd,3000],
    [$row,['price'=>'90.01']+$cmd,3000],
    [$row,['send'=>false]+$cmd,3000],
    [$row,['partial'=>false]+$cmd,3000],
    [$row,['price'=>'5e2']+$cmd,3000],
    [$row,$cmd,4000],
    [['TIPUS_INSC'=>'G']+$row,$cmd,3000],
    [['PAGAMENT'=>'90']+$row,['old_paid'=>9000]+$cmd,9000],
] as [$source,$input,$paid]) {
    try {
        Terms::plan($source,$input,$paid,9000);
        throw new RuntimeException('Unsafe terms accepted');
    } catch (DomainException|InvalidArgumentException) {}
}
echo "Terms policy OK\n";

require_once __DIR__.'/../src/Service/CourseTermsReminder.php';
use Prisma\Sif\Service\CourseTermsReminder as Reminder;
$job=['enrollment_id'=>42,'mail_state'=>'PENDING','command_json'=>json_encode($cmd),
    'mail_digest'=>Reminder::digest(42,'test@example.org','Acord',5000,true)];
$msg=Reminder::message($job,'Curs','test@example.org','Acord',5000,true);
if (!str_contains($msg['text'],'50,00 €')) throw new RuntimeException('Reminder amount');
foreach ([['other@example.org',5000],['test@example.org',4999]] as [$address,$pending]) {
    try {
        Reminder::message($job,'Curs',$address,'Acord',$pending,true);
        throw new RuntimeException('Stale mail');
    } catch (DomainException) {}
}

require_once __DIR__.'/../src/Service/CourseTermsTicket.php';
$tickets=new Prisma\Sif\Service\CourseTermsTicket(str_repeat('x',32));
$now=1800000000;
$scope=['actor',42,$cmd];
$token=$tickets->issue(str_repeat('b',32),55,$scope,$now);
$tickets->verify($token,$scope,$now+299);
foreach ([[$token,$scope,$now+300],[$token,['other',42,$cmd],$now],
    [$token,['actor',42,['price'=>'99']+$cmd],$now],[str_replace('.55.','.54.',$token),$scope,$now],
    ['',$scope,$now]] as $args) {
    try {
        $tickets->verify(...$args);
        throw new RuntimeException('Invalid preview accepted');
    } catch (DomainException) {}
}
echo "Preview ticket OK\n";

$preview=Reminder::message($job,'Curs','test@example.org','Acord',5000,true);
$changedTitle=Reminder::message($job,'Altre curs','test@example.org','Acord',5000,true);
if (hash('sha256',$preview['text'])===hash('sha256',$changedTitle['text'])) {
    throw new RuntimeException('Course must be bound to the approved message');
}
foreach (['SENT','REVIEW','NONE'] as $state) {
    try {
        Reminder::message(['mail_state'=>$state]+$job,'Curs','test@example.org','Acord',5000,true);
        throw new RuntimeException('Non-pending mail reconstructed');
    } catch (DomainException) {}
}
