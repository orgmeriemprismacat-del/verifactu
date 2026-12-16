<?php
declare(strict_types=1);

/**
 * Cross-PR QA only. Run in an isolated CLI process; the existing PAY test
 * supplies synthetic DBs and process-local gates. Never invoke sendPrepared.
 */
if (PHP_SAPI !== 'cli') { throw new RuntimeException('CLI only'); }
require __DIR__.'/../../sif/tests/Unit/AcademicPaymentInvitationTest.php';
require_once __DIR__.'/../app/Cur010ActivationNoticeSnapshot.php';
require_once __DIR__.'/../app/CourseStatusCommunicationPlanner.php';
require_once __DIR__.'/../app/MailSMTPComvive.php';
require_once __DIR__.'/../app/IntranetPhpMailerLoader.php';

final class Cur010CompositionMailer extends \PHPMailer\PHPMailer\PHPMailer {
    public function send(): bool { throw new LogicException('SMTP forbidden in composition test'); }
}
final class Cur010CompositionEnvelope extends MailSMTPComvive {
    public static ?Cur010CompositionMailer $last = null;
    protected function createMailer(): object { return self::$last = new Cur010CompositionMailer(); }
}
$checks=0;
function curCheck(bool $ok, string $what): void {
    global $checks;
    if (!$ok) throw new RuntimeException($what);
    ++$checks;
}
$auth=['secretaria@formacio.prisma.cat','synthetic-only','Secretaria PrisMa'];
$intranet=new class($auth) {
    public function __construct(private array $auth) {}
    public function getDataObertura($date) { return '2026-12-20'; }
    public function getAuthSMTP_Secretaria() { return $this->auth; }
};
$operator=new class {
    private function value(string $v): object { return new class($v) {
        public function __construct(private string $v) {}
        public function get() { return $this->v; }
    }; }
    public function getNom(){return $this->value('Operadora');}
    public function getCognom(){return $this->value('Prova');}
    public function getDepart(){return $this->value('Secretaria');}
};
$planner=new CourseStatusCommunicationPlanner();
$edition=['ANY'=>2026,'MES'=>'12','CURS'=>'ABC','ESTAT'=>'1','ID_AULA'=>7,'NOM_CURS'=>'Curs de prova','DATAI'=>'2026-12-20'];
$now=new DateTimeImmutable('2026-12-19T13:00:00+01:00');
$baseRow=$row+['TELEFON'=>'000000000','ENTITAT'=>''];
$prepare=function(array $plan) use($auth): array {
    $bodies=[];
    foreach ($plan['messages'] as $message) {
        $transport=Cur010CompositionEnvelope::prepareEnvelope($message,$auth);
        curCheck($transport->isPrepared() && !$transport->wasSent(),'Preparation must not send');
        $mailer=Cur010CompositionEnvelope::$last;
        curCheck($mailer->getToAddresses()[0][0]===$message['recipient'],'To preserved');
        curCheck(array_values($mailer->getReplyToAddresses())[0][0]===$message['reply_to'],'Reply-To preserved');
        curCheck($mailer->Subject===$message['subject'],'Subject preserved');
        curCheck(str_contains($mailer->Body,'Operadora Prova<br>Secretaria'),'Original signature');
        curCheck($mailer->preSend() && !$transport->wasSent(),'Real PHPMailer MIME preparation only');
        $bodies[$message['recipient_role']]=$mailer->Body;
    }
    return $bodies;
};
foreach (['I','P','G'] as $family) {
    $member=array_replace($baseRow,['TIPUS_INSC'=>$family]);
    $rows=[$member];
    if ($family==='P') $rows[]=array_replace($member,['ID'=>10,'CURS'=>'OTHER']);
    $payWeb=new AcademicInvitationDb('web_dev',$rows);
    $pay=new \Prisma\Sif\Service\HistoricalPaymentAccess($payWeb,$sif,[]);
    $intent=Cur010ActivationPendingEffects::noticePlan('fixture-event','1',[],[$member])[0]
        +['year'=>2026,'month'=>'12','course'=>'ABC','previous_state'=>'P','target_state'=>'1','classroom_id'=>7];
    $read=['intent'=>$intent,'edition'=>$edition,'recipient'=>$member];
    $payment=['operation_id'=>'fixture-event','edition_id'=>'2026ABC12','enrollment_id'=>'9','idpag'=>'99',
        'paid_cents'=>4000,'total_cents'=>10000,'outstanding_cents'=>6000,'payment_method_label'=>'targeta de dèbit o crèdit'];
    $calls=0;
    $plan=Cur010ActivationNoticeSnapshot::prepareFromIntranet($planner,$read,$intranet,$operator,$payment,'development',
        function(array $scope,string $env) use($pay,&$calls): string {
            ++$calls;
            return $pay->issueEnrollmentInvitation($scope,$env);
        },$now);
    curCheck($calls===1,'One real PAY invitation for both copies');
    curCheck(count($plan['messages'])===2,'Only student and archive');
    curCheck($plan['messages'][0]['html']===$plan['messages'][1]['html'],'Same original body and URL');
    curCheck(str_contains($plan['messages'][0]['html'],$family==='I'?'/pagament/#':'/pagaments/#'),'Correct PAY route');
    curCheck($plan['delivery_enabled']===false,'No delivery authorization');
    $bodies=$prepare($plan);
    curCheck($bodies['ARCHIVE']===$bodies['STUDENT'],'Same prepared body and signature');
}
// Paid in full must not invoke PAY even in the composed path.
$read['recipient']=array_replace($baseRow,['TIPUS_INSC'=>'I']);
$paid=array_replace($payment,['paid_cents'=>10000,'outstanding_cents'=>0,'payment_method_label'=>'transferència bancària']);
$full=Cur010ActivationNoticeSnapshot::prepareFromIntranet($planner,$read,$intranet,$operator,$paid,'development',
    fn()=>throw new LogicException('Paid student must not call PAY'),$now);
curCheck(!str_contains($full['messages'][1]['html'],'/pagament/#'),'No payment link');
$prepare($full);

$tutor=['DNI'=>'T1','NOM'=>'Tutor','COGNOMS'=>'Prova','MAIL_PRISMA'=>'tutor@example.invalid','MAIL_PERSONAL'=>'personal@example.invalid'];
foreach (['P','1'] as $target) {
    $i=Cur010ActivationPendingEffects::noticePlan('tutor-event',$target,[$tutor],[])[0]
        +['year'=>2026,'month'=>'12','course'=>'ABC','previous_state'=>$target==='P'?'1':'P','target_state'=>$target,'classroom_id'=>7];
    $r=['intent'=>$i,'edition'=>array_replace($edition,['ESTAT'=>$target]),'recipient'=>$tutor];
    $plan=Cur010ActivationNoticeSnapshot::prepareFromIntranet($planner,$r,$intranet,$operator,null,'development',
        fn()=>throw new LogicException('Tutor must not call PAY'),$now);
    curCheck(count($plan['messages'])===($target==='P'?2:5),'Original tutor copies');
    if($target==='P') curCheck(!in_array('PENDING_STUDENTS_NOTIFIED',$plan['messages'][0]['requires'],true),'Independent pending workflow');
    $prepare($plan);
}
// ANUL·LAT uses the original template, same existing sender and no PAY.
$snapshot=Cur010ActivationNoticeSnapshot::build($read,Cur010ActivationNoticeSnapshot::dates($read,$intranet,$now),
    Cur010ActivationNoticeSnapshot::mailProfile($intranet,$operator),$payment);
$snapshot['previous_state']='ACTIU';$snapshot['target_state']='ANUL·LAT';$snapshot['next_dates']=[];
$snapshot['tutors']=[['id'=>'T1','name'=>'Tutor','surname'=>'Prova','corporate_email'=>'tutor@example.invalid','personal_email'=>'personal@example.invalid']];
$event=array_intersect_key($snapshot,array_flip(['operation_id','edition_id','year','month','course_code','previous_state','target_state']));
$event['edition_committed']=true;$event['children']=[[
    'enrollment_id'=>9,'original_state'=>'0','child_key'=>'CUR010-'.hash('sha256',$event['operation_id'].':9'),
    'academic_committed'=>true,'economic_snapshot_confirmed'=>true,'individual_notice_excluded'=>true,
    'academic'=>['legacy_status'=>'CANCELLED','moodle_status'=>'NOT_APPLICABLE','recipient_hash'=>hash('sha256',strtolower($baseRow['CORREU']))]
]];
$cancel=$planner->previewCommittedCancellation($event,$snapshot);
curCheck(count($cancel['messages'])===7 && $cancel['held']===[],'Original cancellation envelopes');
$student=array_values(array_filter($cancel['messages'],fn($m)=>$m['recipient_role']==='STUDENT'))[0];
curCheck(str_contains($student['html'],'25%'),'Original cancellation offer');
$prepare($cancel);
echo "CUR010 composition: PASS $checks checks; fake PDO, real PAY service and PHPMailer MIME, NO SMTP\n";
