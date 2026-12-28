<?php
declare(strict_types=1);
// No DEV mutation, SMTP, PDO connection or financial operation.
require_once __DIR__.'/../app/CourseCancellationNoticeHandoff.php';
require_once __DIR__.'/../app/Cur010ActivationNoticeSnapshot.php';
require_once __DIR__.'/../app/UsocMoodleCourseWithdrawal.php';
require_once __DIR__.'/../app/MailSMTPComvive.php';
require_once __DIR__.'/../app/MailConfig.php';
require_once __DIR__.'/../../sif/src/autoload.php';
use Prisma\Sif\Service\CourseCancellationNoticeOutbox as Outbox;
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(Closure $f,string $label):void {try{$f();}catch(DomainException|RuntimeException|InvalidArgumentException $e){check(true,$label);return;}check(false,$label);}

$tutor=['id'=>'T-1','name'=>'Tutor','surname'=>null,'corporate_email'=>'tutor@example.invalid','personal_email'=>null];
$src=['edition'=>['key'=>'2027:01:ABC','state'=>'P'],'rooms'=>[],'legacy_rooms'=>[],'tutors'=>[],'future_editions'=>[],
    'enrollments'=>[],'notice_tutors'=>CourseCancellationNoticeHandoff::tutorScope([$tutor])];
foreach ([1,2,3] as $i) $src['enrollments'][]=['id'=>$i,'state'=>'0','web_paid_cents'=>0,'web_due_cents'=>0,'invoice_hint'=>false,'payment_link_hint'=>false];
$m=CourseCancellationBatchPlan::freeze(str_repeat('a',32),'11111111-2222-3333-4444-555555555555','secretaria',$src);
$f=['manifest_digest'=>$m['digest'],'operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'owner_protocol_verified'=>true,
    'edition_fence'=>'VERIFIED','roster_verified'=>true,'edition_commit'=>'COMMITTED','notifications'=>'NOT_STARTED','future_editions_status'=>'SELECTED','next_dates'=>[],'children'=>[]];
$s=array_intersect_key($m,array_flip(['operation_id','edition_id','year','month','course_code','previous_state','target_state']))+[
    'course_title'=>'Curs prova','month_text'=>'de gener','start_date_text'=>'l’11 de gener','start_date_label'=>'11 de gener','next_dates'=>[],
    'mail'=>['secretary'=>'secretary@example.invalid','secretary_name'=>'Secretaria','signature_name'=>'Secretaria','signature_department'=>'Secretaria',
        'archive'=>'archive@example.invalid','support'=>'support@example.invalid','it'=>'it@example.invalid'],'students'=>[],'tutors'=>[$tutor]];
foreach($m['children'] as $c) {
    $id=$c['enrollment_id'];$email="student$id@example.invalid";
    $f['children'][$id]=$c+['pay'=>'VERIFIED','handoff'=>'VERIFIED','academic'=>'COMMITTED','reservation'=>'NO_CASE_VERIFIED',
        'notice_evidence'=>['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'child_key'=>$c['child_key'],'enrollment_id'=>$id,
            'economic_snapshot_confirmed'=>true,'individual_notice_excluded'=>true,'paid_cents'=>0,'payment_method_label'=>'',
            'academic'=>['legacy_status'=>'CANCELLED','moodle_status'=>'NOT_APPLICABLE','recipient_hash'=>hash('sha256',$email)]]];
    $s['students'][]=['id'=>(string)$id,'payment_enrollment_id'=>(string)$id,'name'=>'Alumne','surname'=>'','email'=>$email,'document'=>'TEST','phone'=>'','paid_cents'=>0,'payment_method_label'=>''];
}
$p=CourseCancellationNoticeHandoff::prepare($m,$f,$s);
check($p['held']===[]&&count($p['messages'])===10,'three students with optional contact data and tutor without personal mailbox');
$student=[];foreach($p['messages'] as $msg)if($msg['recipient_role']==='STUDENT')$student[]=$msg['idempotency_key'];
rsort($student,SORT_STRING);
foreach($p['messages'] as &$msg)if($msg['template_code']==='ANUL·LAT_TUTOR')$msg['student_ack_keys']=$student;
unset($msg);
$plan=CourseCancellationNoticeHandoff::outboxPlan($m,$p);
check(Outbox::plan($m,$plan)===$plan,'INTRA plan exactly matches PAY seal despite reverse dependencies');
$bad=$p;foreach($bad['messages'] as &$msg)if($msg['template_code']==='ANUL·LAT_TUTOR'){$msg['student_ack_keys'][]=$student[0];break;}unset($msg);
reject(fn()=>CourseCancellationNoticeHandoff::outboxPlan($m,$bad),'duplicate dependency rejected');
$bad=$plan;foreach($bad as &$i)if($i['kind']==='TUTOR'){$i['student_ack_keys']=[];break;}unset($i);
reject(fn()=>Outbox::plan($m,$bad),'missing student ACK rejected by PAY');
$profile=new class {function getAuthSMTP_Secretaria():array{return ['secretariat@prisma.cat','not-used','Secretaria PrisMa'];}};
$operator=new class {function getNom(){return null;}function getCognom(){return null;}function getDepart(){return null;}};
check(Cur010ActivationNoticeSnapshot::mailProfile($profile,$operator,true)['signature_name']==='Secretaria PrisMa','missing Developer profile uses real configured department sender');
reject(fn()=>Cur010ActivationNoticeSnapshot::mailProfile($profile,$operator),'ordinary activation signature policy unchanged');

putenv('SIF_ENV=development');putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa-test@prisma.cat');
$mock=new class {
    public string $Subject='[DEV QA CUR010] Test',$SMTPSecure='tls',$From='secretariat@prisma.cat',$Host='smtp-relay.gmail.com',$Username='',$Password='',$Helo='prisma.cat',$Sender='secretariat@prisma.cat';
    public int $Port=587,$sends=0;public bool $SMTPAuth=false;
    public array $to=[['qa-test@prisma.cat','QA']];
    function getToAddresses():array{return $this->to;}
    function getReplyToAddresses():array{return [['qa-test@prisma.cat','QA']];}
    function getCcAddresses():array{return [];}function getBccAddresses():array{return [];}function getAttachments():array{return [];}
    function send():bool{$this->sends++;throw new RuntimeException('No real SMTP in tests');}
};
check(MailConfig::validateCur010Qa($mock,'qa-test@prisma.cat')&&$mock->sends===0,'QA transport is fully validated without SMTP');
$mock->to=[['student@example.invalid','Natural']];
check(!MailConfig::validateCur010Qa($mock,'qa-test@prisma.cat')&&$mock->sends===0,'natural recipient rejected before claim');
$owner=file_get_contents(__DIR__.'/../app/Cur010IntranetBatchOwner.php');
check(strpos($owner,'::prepareQaTransport')<strpos($owner,"->call('notice_claim'"),'mail local preflight precedes claim');
check(substr_count($owner,'$send()')===1,'ACK recovery does not repeat SMTP');

final class Campus extends PDO {
    public bool $tx=false,$failCommit=false,$duplicateManual=false,$failQuery=false;
    public int $manual=1,$role=1,$deletes=0;
    private array $saved=[];
    function __construct(){}
    public function beginTransaction():bool{$this->saved=[$this->manual,$this->role];return $this->tx=true;}
    public function inTransaction():bool{return $this->tx;}
    public function commit():bool{if($this->failCommit)return false;$this->tx=false;return true;}
    public function rollBack():bool{[$this->manual,$this->role]=$this->saved;$this->tx=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new CampusStmt($this,$query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{$s=$this->prepare($query);return $s->execute()?$s:false;}
}
final class CampusStmt extends PDOStatement {
    private array $rows=[];private int $count=0;
    function __construct(private Campus $d,private string $s){}
    public function execute(?array $params=null):bool {
        $d=$this->d;$s=$this->s;
        if(str_contains($s,'WHERE 1=0'))return !$d->failQuery;
        if(str_contains($s,'information_schema.TABLES'))$this->rows=[['ENGINE'=>'InnoDB']];
        elseif(str_starts_with($s,'SELECT id FROM mdl_course'))$this->rows=[['id'=>10]];
        elseif(str_starts_with($s,'SELECT id FROM mdl_user WHERE'))$this->rows=[['id'=>20]];
        elseif(str_starts_with($s,'SELECT id FROM mdl_enrol'))$this->rows=$d->duplicateManual?[['id'=>30],['id'=>31]]:[['id'=>30]];
        elseif(str_starts_with($s,'DELETE FROM mdl_user_enrolments')){$this->count=$d->manual;$d->manual=0;$d->deletes++;}
        elseif(str_starts_with($s,'DELETE FROM mdl_role_assignments')){$this->count=$d->role;$d->role=0;$d->deletes++;}
        elseif(str_starts_with($s,'SELECT id FROM mdl_user_enrolments'))$this->rows=$d->manual?[['id'=>40]]:[];
        elseif(str_starts_with($s,'SELECT id FROM mdl_role_assignments'))$this->rows=$d->role?[['id'=>50]]:[];
        else throw new RuntimeException('Unexpected query');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->rows===[]?false:array_values($this->rows[0])[$column];}
    public function rowCount():int{return $this->count;}
}
$a=new Campus();$b=new Campus();$b->duplicateManual=true;
reject(fn()=>(new UsocMoodleCourseWithdrawal($a,$b))->withdraw('ABC','user'),'duplicate previous campus enrollment rejected before writing');
check($a->deletes===0,'no first-campus deletion on known second-campus ambiguity');
$b->duplicateManual=false;$a->manual=0;$b->manual=$b->role=0;
$withdraw=new UsocMoodleCourseWithdrawal($a,$b);
check($withdraw->withdraw('ABC','user')===['current'=>'WITHDRAWN','previous'=>'ABSENT'],'role-only withdrawal correctly confirmed');
check($withdraw->withdraw('ABC','user')===['current'=>'ABSENT','previous'=>'ABSENT'],'recovery after prior withdrawal is idempotent');
$a=new Campus();$b=new Campus();$a->failCommit=true;
reject(fn()=>(new UsocMoodleCourseWithdrawal($a,$b))->withdraw('ABC','user'),'failed commit never certified as Moodle withdrawal');
check($a->manual===1&&$a->role===1&&$b->deletes===0,'rollback and no second-campus mutation on failed commit');
