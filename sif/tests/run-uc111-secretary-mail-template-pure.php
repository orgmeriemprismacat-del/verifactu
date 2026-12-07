<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\NovicePromotionSecretaryNotificationPlan;
use Prisma\Sif\Service\NoviceSecretaryNotificationTemplate;
use Prisma\Sif\Service\NoviceSecretaryNotificationRecipient;

$passed=0;
$check=static function(bool $ok,string $why) use (&$passed):void {
    if (!$ok) throw new RuntimeException($why);++$passed;
};
$base=['id_insc'=>77,'idpag'=>707,'student_email'=>'student@example.test','student_name'=>'Joana <Test>',
    'student_surname'=>'Prova','student_document'=>'TEST0001','student_phone'=>'000000000',
    'student_address'=>'Carrer Sintètic 1','student_postcode'=>'00000','student_town'=>'Proves',
    'profile'=>'Docent','qualification'=>'Magisteri','course_month'=>'NOV','course_year'=>2026,
    'course_title'=>'Curs de prova','course_start'=>'2027-01-11','course_end'=>'2027-02-01',
    'course_hours'=>'30','course_school_year'=>'2026-2027','course_recognized'=>true,
    'amount_cents'=>8000,'paid_cents'=>0,'installments'=>false,'mailing_consent'=>true];
$event=['environment'=>'development','secretary_sender_email'=>'secretaria@example.test',
    'secretary_recipient_email'=>NoviceSecretaryNotificationRecipient::fromConfig([]),
    'payment_url'=>'https://pay-dev.prisma.cat/pagament/#v2.synthetic-authorized-access-for-77'];
foreach (['JASOM','ALTRE'] as $course) {
    foreach (range(0,8) as $type) {
        foreach (['VALIDATED'=>1,'REJECTED'=>2] as $decision=>$state) {
            $plan=(new NovicePromotionSecretaryNotificationPlan())->build(
                '11111111-1111-4111-8111-111111111111',77,$decision,$base['student_email'],
                $event['secretary_recipient_email'],$course);
            $check(count($plan)===2 && $plan[0]['idempotency_key']!==$plan[1]['idempotency_key'],'two independent recipients');
            foreach ($type>=4?[0,1]:[1] as $discountState) {
                foreach ($plan as $notice) {
                    $context=$base+['course_code'=>$course,'discount_type'=>$type,
                        'discount_status'=>$discountState,'novice_status'=>$state];
                    $message=NoviceSecretaryNotificationTemplate::render(
                        $notice['template_code'],$notice['recipient_type'],$context,$event+['original_discount_type'=>$type]);
                    $waiting=$type>=4 && $discountState===0;
                    $recipient=$notice['recipient_type']==='ALUMNE'?$base['student_email']:$event['secretary_recipient_email'];
                    $check($message['to']===$recipient && hash('sha256',$message['to'])===$notice['recipient_hash'],'actual message destination equals intent');
                    $check($message['subject']==='Inscripció al curs Curs de prova','original subject');
                    $check(str_contains($message['html'],'Carrer Sintètic 1') && str_contains($message['html'],'30 hores'),'enrollment details');
                    $check(str_contains($message['html'],'/pagament/#')===!$waiting,'URL only after other review resolved');
                    $check(str_contains($message['html'],'80 euros')===!$waiting,'amount only after other review resolved');
                    $check(!str_contains($message['html'],'<Test>'),'student fields escaped');
                    $check($course==='JASOM'||!str_contains($message['html'],'saldo promocional'),'no promotional credit outside JASOM');
                    if ($waiting && $type===4) $check(str_contains($message['html'],'Quan des de la USOC'),'USOC wait explained');
                    $check($message['reply_to']===($notice['recipient_type']==='ALUMNE'
                        ?$event['secretary_sender_email']:$base['student_email']),'role-specific Reply-To');
                }
            }
        }
    }
}
foreach ([
    ['NOVICE_DECISION_UNKNOWN_ALUMNE','ALUMNE'],
    ['NOVICE_DECISION_VALIDATED_SECRETARIA','ALUMNE'],
    ['PAYMENT_CONFIRMED','ALUMNE'],
] as [$code,$role]) {
    try {NoviceSecretaryNotificationTemplate::render($code,$role,[],$event);}
    catch (InvalidArgumentException) {$check(true,'wrong template refused');continue;}
    throw new RuntimeException('Wrong template was accepted');
}
$staleRefused=false;
try {NoviceSecretaryNotificationTemplate::render('NOVICE_DECISION_VALIDATED_ALUMNE','ALUMNE',
    $base+['course_code'=>'JASOM','discount_type'=>0,'discount_status'=>1,'novice_status'=>2],$event);}
catch (InvalidArgumentException) {$staleRefused=true;}
$check($staleRefused,'stale approval refused');
echo "UC111 original enrollment templates: {$passed} PASS / 0 FAIL; real plan/composer, no DB/SMTP.\n";
