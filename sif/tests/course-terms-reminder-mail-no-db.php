<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Service/CourseTermsReminder.php';
use Prisma\Sif\Service\CourseTermsReminder as Reminder;
function verifyReminder(bool $condition): void {
    if (!$condition) throw new RuntimeException('Unexpected reminder communication');
}
$email='student@example.org'; $agreement='50 € al gener'; $title='Art & educació';
foreach ([true,false] as $remind) {
    $job=['command_json'=>json_encode(['send'=>true,'reminder'=>$remind]),'mail_state'=>'PENDING',
        'enrollment_id'=>7,'mail_digest'=>Reminder::digest(7,$email,$agreement,1234,$remind)];
    $message=Reminder::message($job,$title,$email,$agreement,1234,true);
    verifyReminder($message['subject']==='Pagament fraccionat del curs '.$title && $message['to']===$email);
    verifyReminder(str_contains($message['text'],$agreement) && str_contains($message['text'],$email));
    verifyReminder(str_contains($message['text'],'12,34 €')===$remind);
    $legacy=Reminder::message($job,$title,$email,$agreement,1234,true,true);
    verifyReminder($legacy['key']===$message['key'] && $legacy['text']!==$message['text']);
    foreach ([[$title,'other@example.org',1234,true],[$title,$email,1235,true],
        ["Bad\r\nSubject",$email,1234,true],[$title,$email,1234,false]] as [$t,$to,$amount,$active]) {
        try { Reminder::message($job,$t,$to,$agreement,$amount,$active); throw new LogicException('Unsafe reminder'); }
        catch (DomainException $ok) {}
    }
}
echo "PASS course terms reminder preview and delivery facts\n";
