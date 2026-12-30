<?php
declare(strict_types=1);
require __DIR__.'/../app/CourseCancellationNoticeHandoff.php';
require __DIR__.'/../../sif/src/autoload.php';
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Root;
use Prisma\Sif\Service\CourseCancellationNoticeOutbox as Outbox;
$checks=0;
function ck(bool $b):void {global $checks;if(!$b)throw new RuntimeException('check '.($checks+1).' failed');$checks++;}
function rejected(Closure $f):void {try{$f();}catch(DomainException $e){ck(true);return;}ck(false);}
putenv('SIF_ENV=development');
require __DIR__.'/../app/CourseCancellationNextEditions.php';
$labels=CourseCancellationNextEditions::labels([['DATAI'=>'2026-12-01','DATAF'=>'2027-01-15'],['DATAI'=>'2027-01-02','DATAF'=>'2027-01-31']]);
ck(count($labels)===2 && str_contains($labels[0],'2026') && str_contains($labels[0],'2027'));
rejected(fn()=>CourseCancellationNextEditions::labels([['DATAI'=>'2026-02-30','DATAF'=>'2026-03-01']]));
ck(CourseCancellationNextEditions::labels([['DATAI'=>'2026-12-01 00:00:00','DATAF'=>'2027-01-15 00:00:00'],['DATAI'=>'2027-01-02','DATAF'=>'2027-01-31 00:00:00']])===$labels);
ck(CourseCancellationNextEditions::calendarDay('2027-01-11 00:00:00','CUR010_NOTICE_DATE_REVIEW')==='2027-01-11');
foreach (['2027-01-11 12:00:00','2027-02-29 00:00:00',null,'0000-00-00'] as $date)
    rejected(fn()=>CourseCancellationNextEditions::calendarDay($date));

$t=['id'=>'TUTOR-1','name'=>'Tutor','surname'=>'Prova','corporate_email'=>'tutor@example.invalid','personal_email'=>'personal@example.invalid'];
$scope=CourseCancellationNoticeHandoff::tutorScope([$t]);
ck(count($scope)===1 && !str_contains(json_encode($scope),'@'));
ck(CourseCancellationNoticeHandoff::tutorScope([['name'=>'PENDENT']+$t])===[]);
rejected(fn()=>CourseCancellationNoticeHandoff::tutorScope([$t,$t]));
$src=['edition'=>['key'=>'2026:12:ABC','state'=>'P'],'rooms'=>[],'legacy_rooms'=>[],'tutors'=>[],'future_editions'=>[],'enrollments'=>[],'notice_tutors'=>$scope];
$m=CourseCancellationBatchPlan::freeze(str_repeat('a',32),'11111111-2222-3333-4444-555555555555','secretaria',$src);
$changed=$src;$changed['notice_tutors']=[];
ck(CourseCancellationPreview::build($src)['fingerprint']!==CourseCancellationPreview::build($changed)['fingerprint']);
ck($m['notice_tutors']===$scope && Root::childRequests($m)===[]);
$f=['manifest_digest'=>$m['digest'],'operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'owner_protocol_verified'=>true,
    'edition_fence'=>'VERIFIED','roster_verified'=>true,'edition_commit'=>'COMMITTED','notifications'=>'NOT_STARTED',
    'future_editions_status'=>'SELECTED','next_dates'=>[],'children'=>[]];
$snapshot=array_intersect_key($m,array_flip(['operation_id','edition_id','year','month','course_code','previous_state','target_state']))+[
    'course_title'=>'Curs prova','month_text'=>'de desembre','start_date_text'=>'el 3 de desembre','start_date_label'=>'3 de desembre','next_dates'=>[],
    'mail'=>['secretary'=>'secretary@example.invalid','secretary_name'=>'Secretaria','signature_name'=>'Operadora','signature_department'=>'Secretaria',
        'archive'=>'archive@example.invalid','support'=>'support@example.invalid','it'=>'it@example.invalid'],'students'=>[],'tutors'=>[$t]];
$p=CourseCancellationNoticeHandoff::prepare($m,$f,$snapshot);
$plan=CourseCancellationNoticeHandoff::outboxPlan($m,$p);
ck(count($plan)===5 && Outbox::plan($m,$plan)===$plan);
ck(!str_contains(json_encode($plan),'@')&&!str_contains(json_encode($plan),'html'));
$bad=$snapshot;$bad['tutors'][0]['personal_email']='other@example.invalid';
rejected(fn()=>CourseCancellationNoticeHandoff::prepare($m,$f,$bad));
rejected(fn()=>Outbox::plan($m,array_slice($plan,0,2)));
$bad=$plan;$bad[0]['student_ack_keys']=[str_repeat('f',64)];
rejected(fn()=>Outbox::plan($m,$bad));
ck(Outbox::guarded(['IDEMPOTENCY_KEY'=>'NOTIFY|CUR010|x']));
ck(!Outbox::guarded(['TEMPLATE_CODE'=>'COURSE_PAYMENT_CONFIRMED','TEMPLATE_VERSION'=>'v1']));
$ack=['status'=>'SENT','sent_at'=>'2026-12-22','recent_attempts'=>[['status'=>'SENT','channel'=>'SMTP','finished_at'=>'2026-12-22','provider_reference_present'=>true]]];
ck(Outbox::accepted($ack));$qa=$ack;$qa['recent_attempts'][0]['channel']='QA';ck(!Outbox::accepted($qa));
$unknown=$ack;$unknown['recent_attempts'][0]['status']='SENDING';ck(!Outbox::accepted($unknown));
ck(!Outbox::accepted(['status'=>'PENDING']));
class NoticeDb extends PDO {
    public bool $tx=false,$ownsLocks=true;public ?string $ackFailure=null;public array $events=[],$out=[],$attempt=[],$cases=[];private array $backup=[];
    public function __construct(array $m) {$this->events[]=['UUID_EDITION_EVENT'=>$m['event_uuid'],'PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>$m['course_code'],
        'PRODUCT_EDITION'=>$m['edition_id'],'ACTION'=>'CUR010_CANCEL_PREPARE','RESULT'=>'PREPARED','STATUS_BEFORE'=>$m['previous_state'],
        'STATUS_AFTER'=>$m['previous_state'],'ACTOR_ID'=>$m['actor'],'CORRELATION_ID'=>$m['operation_id'],'SNAPSHOT_BEFORE_HASH'=>str_repeat('c',64),
        'SNAPSHOT_AFTER_HASH'=>$m['digest'],'AFFECTED_OPERATION_COUNT'=>0,'METADATA_JSON'=>Root::metadata($m)];}
    public function getAttribute(int $a):mixed{return PDO::ERRMODE_EXCEPTION;}
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->backup=[$this->events,$this->out,$this->attempt];$this->tx=true;return true;}
    public function commit():bool{
        if ($this->ackFailure!==null && (end($this->events)['ACTION']??null)==='CUR010_EDITION_COMMIT_ACK') {
            $mode=$this->ackFailure;$this->ackFailure=null;
            if ($mode==='rollback') {$this->rollBack();return false;}
            if ($mode==='lost_lock') {$this->rollBack();$this->ownsLocks=false;return false;}
            if ($mode==='lost_response') {$this->tx=false;return false;}
            throw new RuntimeException('unexpected simulated ACK failure');
        }
        $this->tx=false;return true;
    }
    public function rollBack():bool{[$this->events,$this->out,$this->attempt]=$this->backup;$this->tx=false;return true;}
    public function prepare(string $q,array $options=[]):PDOStatement|false{return new NoticeStmt($this,$q);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {$s=$this->prepare($query);$s->execute();return $s;}
}
class NoticeStmt extends PDOStatement {
    private array $rows=[];private int $count=0;
    public function __construct(private NoticeDb $d,private string $s){}
    public function execute(?array $p=null):bool{
        $p??=[];$d=$this->d;$s=$this->s;
        if ($s==='SELECT DATABASE()')$this->rows=[['db'=>'sif_dev']];
        elseif($s==='SELECT IS_USED_LOCK(?) = CONNECTION_ID()')$this->rows=[['owned'=>$d->ownsLocks?1:0]];
        elseif(str_starts_with($s,'INSERT INTO notification_outbox')){
            if(!$d->tx)throw new RuntimeException('missing tx');
            $r=array_combine(['UUID_NOTIFICATION','IDEMPOTENCY_KEY','TEMPLATE_CODE','TEMPLATE_VERSION','RECIPIENT_TYPE','RECIPIENT_HASH','PAYLOAD_JSON','UUID_FACTURA','UUID_PAYMENT','CORRELATION_ID'],$p);
            $d->out[$r['IDEMPOTENCY_KEY']]=$r+['STATUS'=>'PENDING','CREATED_AT'=>'2026-12-22','SENT_AT'=>null];$this->count=1;
        }elseif(str_starts_with($s,'INSERT INTO edition_lifecycle_event')){
            if(!$d->tx)throw new RuntimeException('missing tx');
            $d->events[]=array_combine(['UUID_EDITION_EVENT','PRODUCT_TYPE','PRODUCT_CODE','PRODUCT_EDITION','ACTION','RESULT','STATUS_BEFORE','STATUS_AFTER',
                'REASON_CODE','AFFECTED_OPERATION_COUNT','ACTOR_ID','CORRELATION_ID','SNAPSHOT_BEFORE_HASH','SNAPSHOT_AFTER_HASH','METADATA_JSON'],$p);$this->count=1;
        }elseif(str_contains($s,'FROM edition_lifecycle_event WHERE UUID_EDITION_EVENT=?')){
            $this->rows=array_values(array_filter($d->events,fn($r)=>$r['UUID_EDITION_EVENT']===$p[0]&&$r['ACTION']===$p[1]));
        }elseif(str_contains($s,'FROM edition_lifecycle_event WHERE ACTION=? AND CORRELATION_ID=?')){
            $this->rows=array_values(array_filter($d->events,fn($r)=>$r['ACTION']===$p[0]&&$r['CORRELATION_ID']===$p[1]));
        }elseif(str_contains($s,'FROM notification_outbox')&&str_contains($s,'WHERE CORRELATION_ID = ?')){
            $keys=array_keys(array_filter($d->out,fn($r)=>$r['CORRELATION_ID']===$p[0]));sort($keys);$this->rows=array_map(fn($k)=>['IDEMPOTENCY_KEY'=>$k],$keys);
        }elseif(str_contains($s,'FROM notification_outbox')&&str_contains($s,'WHERE IDEMPOTENCY_KEY = ?')){
            $this->rows=isset($d->out[$p[0]])?[$d->out[$p[0]]]:[];
        }elseif(str_contains($s,'FROM notification_outbox')&&str_contains($s,'WHERE UUID_NOTIFICATION = ?')){
            $this->rows=array_values(array_filter($d->out,fn($r)=>$r['UUID_NOTIFICATION']===$p[0]));
        }elseif(str_contains($s,'FROM enrollment_cancellation_case WHERE REQUEST_ID=?')){$this->rows=isset($d->cases[$p[0]])?[$d->cases[$p[0]]]:[]; }elseif(str_contains($s,'FROM novice_secretary_decision_journal')){$this->rows=[];}
        elseif(str_contains($s,'COALESCE(MAX(ATTEMPT_NO)')){$this->rows=[['n'=>count($d->attempt[$p[0]]??[])+1]];}
        elseif(str_starts_with($s,'INSERT INTO notification_delivery_attempt')){
            $d->attempt[$p[1]][]=['UUID_DELIVERY_ATTEMPT'=>$p[0],'ATTEMPT_NO'=>$p[2],'CHANNEL'=>$p[3],'STATUS'=>$p[4],'STARTED_AT'=>'2026-12-22 10:00:00','FINISHED_AT'=>null,'ERROR_CODE'=>null,'PROVIDER_REF_PRESENT'=>0];$this->count=1;
        }elseif(str_starts_with($s,'UPDATE notification_outbox')){
            foreach($d->out as &$row) if($row['UUID_NOTIFICATION']===$p[0]){
                if(str_contains($s,"SET STATUS = 'SENDING'"))$row['STATUS']='SENDING';
                elseif(str_contains($s,"SET STATUS = 'SENT'")){$row['STATUS']='SENT';$row['SENT_AT']='2026-12-22 10:01:00';}
                else $row['STATUS']='FAILED';
                $this->count=1;
            }unset($row);
        }elseif(str_starts_with($s,'UPDATE notification_delivery_attempt')){
            foreach($d->attempt[$p[4]] as &$a)if($a['UUID_DELIVERY_ATTEMPT']===$p[3]){
                $a['STATUS']=$p[0];$a['PROVIDER_REF_PRESENT']=$p[1]!==null?1:0;$a['ERROR_CODE']=$p[2];$a['FINISHED_AT']='2026-12-22 10:01:00';$this->count=1;
            }unset($a);
        }elseif(str_contains($s,'FROM notification_delivery_attempt')&&str_contains($s,'WHERE UUID_DELIVERY_ATTEMPT = ?')){
            $this->rows=array_values(array_filter($d->attempt[$p[1]]??[],fn($a)=>$a['UUID_DELIVERY_ATTEMPT']===$p[0]));
        }elseif(str_contains($s,'FROM notification_delivery_attempt')){$this->rows=$d->attempt[$p[0]]??[];}
        else throw new RuntimeException('Unexpected SQL '.$s);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $mode===PDO::FETCH_COLUMN?array_map(fn($r)=>array_values($r)[0],$this->rows):$this->rows;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
    public function fetchColumn(int $column=0):mixed{return array_values($this->rows[0]??[])[$column]??false;}
    public function rowCount():int{return $this->count;}
    public function errorCode():?string{return '00000';}
}
$db=new NoticeDb($m);$o=new Outbox();$yes=static fn()=>true;
ck($o->facts($db,$m,$yes)['notifications']==='NOT_STARTED');
rejected(fn()=>$o->stage($db,$m,$plan,static fn()=>false));
ck(count($db->events)===1 && $db->out===[]);
$seal=$o->stage($db,$m,$plan,$yes);
ck(count($db->events)===2 && count($db->out)===5 && count($seal['uuids'])===5 && !$db->tx);
ck($o->stage($db,$m,[],$yes)===$seal && count($db->events)===2 && count($db->out)===5);
$bad=$plan;$bad[0]['envelope_hash']=str_repeat('e',64);
rejected(fn()=>$o->stage($db,$m,$bad,$yes));
ck($o->facts($db,$m,$yes)['notifications']==='STAGED');
// Native dispatch path is still guarded; the private claim/complete use
// exactly the existing attempt transaction, not a local status writer.
$i=$plan[0];$uuid=$seal['uuids'][$i['key']];
$delivery=new Prisma\Sif\Service\NotificationOutboxDeliveryService(new Prisma\Sif\Domain\UuidGenerator());
try {$delivery->claim($db,$uuid);ck(false);}catch(Prisma\Sif\Exception\SifException){ck(true);}
$claim=$o->claimNatural($db,$m,$i['key'],$i['recipient_hash'],$i['envelope_hash'],$yes);
ck($claim['should_send']===true && $claim['status']==='SENDING');
ck($o->claimNatural($db,$m,$i['key'],$i['recipient_hash'],$i['envelope_hash'],$yes)['should_send']===false);
try {$delivery->complete($db,$uuid,$claim['uuid_delivery_attempt'],true,'provider-fixture');ck(false);}catch(Prisma\Sif\Exception\SifException){ck(true);}
rejected(fn()=>$o->completeNatural($db,$m,$i['key'],$i['recipient_hash'],$i['envelope_hash'],$claim['uuid_delivery_attempt'],true,null,null,$yes));
ck($o->completeNatural($db,$m,$i['key'],$i['recipient_hash'],$i['envelope_hash'],$claim['uuid_delivery_attempt'],true,'provider-fixture',null,$yes)['status']==='SENT');

$i=$plan[0];ck($o->deliveryScope($db,$m,$i['key'],$i['recipient_hash'],$i['envelope_hash'],$yes)['uuid']===$seal['uuids'][$i['key']]);
rejected(fn()=>$o->deliveryScope($db,$m,$i['key'],$i['recipient_hash'],str_repeat('f',64),$yes));
$first=array_key_first($db->out);$saved=$db->out[$first];$db->out[$first]['RECIPIENT_HASH']=str_repeat('f',64);
rejected(fn()=>$o->facts($db,$m,$yes));$db->out[$first]=$saved;
foreach ($db->out as &$row) {
    $row['STATUS']='SENT';$row['SENT_AT']='2026-12-22';
    $db->attempt[$row['UUID_NOTIFICATION']]=[['UUID_DELIVERY_ATTEMPT'=>'attempt','ATTEMPT_NO'=>1,'CHANNEL'=>'SMTP','STATUS'=>'SENT',
        'ERROR_CODE'=>null,'STARTED_AT'=>'2026-12-22','FINISHED_AT'=>'2026-12-22','PROVIDER_REF_PRESENT'=>1]];
}unset($row);
ck($o->facts($db,$m,$yes)['notification_ack_ref']===$seal['uuid']);
$db->attempt[$saved['UUID_NOTIFICATION']][0]['CHANNEL']='QA';
ck($o->facts($db,$m,$yes)['notification_ack_ref']===null);
// Full student + tutor roster; original child ACK and committed UC006
// case must match student recipient, not a payment or browser snapshot.
$src['enrollments']=[['id'=>1,'state'=>'0','web_paid_cents'=>0,'web_due_cents'=>0,'invoice_hint'=>false,'payment_link_hint'=>false]];
$m2=CourseCancellationBatchPlan::freeze(str_repeat('b',32),'22222222-2222-3333-4444-555555555555','secretaria',$src);
$c=$m2['children'][0];$rhash=hash('sha256','student@example.invalid');
$f2=$f;$f2['manifest_digest']=$m2['digest'];$f2['operation_id']=$m2['operation_id'];$f2['event_uuid']=$m2['event_uuid'];
$f2['children']=[1=>$c+['pay'=>'VERIFIED','handoff'=>'VERIFIED','academic'=>'COMMITTED','reservation'=>'NO_CASE_VERIFIED',
    'notice_evidence'=>['operation_id'=>$m2['operation_id'],'event_uuid'=>$m2['event_uuid'],'child_key'=>$c['child_key'],'enrollment_id'=>1,
    'economic_snapshot_confirmed'=>true,'individual_notice_excluded'=>true,'paid_cents'=>0,'payment_method_label'=>'',
    'academic'=>['legacy_status'=>'CANCELLED','moodle_status'=>'REVOKED','recipient_hash'=>$rhash]]]];
$s2=$snapshot;$s2['operation_id']=$m2['operation_id'];$s2['students']=[['id'=>'1','payment_enrollment_id'=>'1','name'=>'Alumne',
    'surname'=>'Prova','document'=>'TEST','email'=>'student@example.invalid','phone'=>'000','paid_cents'=>0,'payment_method_label'=>'']];
$plan2=CourseCancellationNoticeHandoff::outboxPlan($m2,CourseCancellationNoticeHandoff::prepare($m2,$f2,$s2));
ck(count($plan2)===7 && Outbox::plan($m2,$plan2)===$plan2);
$db2=new NoticeDb($m2);$repo=new Root();
rejected(fn()=>$o->stage($db2,$m2,$plan2,$yes));ck(count($db2->events)===1 && $db2->out===[]);
$db2->beginTransaction();$child=$repo->child($db2,$m2['event_uuid'],$m2['edition_id'],1,$m2['actor']);
$req=$child['baixa_request'];$academic='academic-event-fixture';
$repo->recordChildAck($db2,$child,['case'=>['ENROLLMENT_ID'=>1],'baixa_request'=>$req,
    'uuid_academic_event'=>$academic,'baixa_decision_hash'=>str_repeat('c',64)],null,0);$db2->commit();
$db2->cases[$req]=['ENROLLMENT_ID'=>1,'ACTOR_ID'=>$m2['actor'],'STATE'=>'COMPLETED','RESULT_JSON'=>json_encode([
    'academic'=>['uuid_academic_event'=>$academic,'recipient_hash'=>str_repeat('f',64)],'communication'=>['status'=>'SUPPRESSED']])];
rejected(fn()=>$o->stage($db2,$m2,$plan2,$yes));ck($db2->out===[]);
$db2->cases[$req]['RESULT_JSON']=json_encode(['academic'=>['uuid_academic_event'=>$academic,'recipient_hash'=>$rhash],
    'communication'=>['status'=>'SUPPRESSED']]);
$seal2=$o->stage($db2,$m2,$plan2,$yes);ck(count($db2->out)===7);
$qaDb=new NoticeDb($m2);$qaDb->events=$db2->events;$qaDb->out=$db2->out;$qaDb->cases=$db2->cases;
$qa=$o->nextPending($qaDb,$m2,$yes,true)['intent'];
$claimQa=$o->claimQa($qaDb,$m2,$qa['key'],$qa['recipient_hash'],$qa['envelope_hash'],$yes);
ck($claimQa['should_send']===true);
ck($o->completeQa($qaDb,$m2,$qa['key'],$qa['recipient_hash'],$qa['envelope_hash'],$claimQa['uuid_delivery_attempt'],$yes)['status']==='SENT');
$qaFacts=$o->facts($qaDb,$m2,$yes);
ck($qaFacts['messages'][$qa['key']]==='QA' && $qaFacts['notification_ack_ref']===null);
ck($o->claimQa($qaDb,$m2,$qa['key'],$qa['recipient_hash'],$qa['envelope_hash'],$yes)['should_send']===false);
$next=$o->nextPending($db2,$m2,$yes);
ck($next['intent']['kind']==='STUDENT' && $next['seal']===$seal2 && $next['facts']['messages'][$next['intent']['key']]==='PENDING');
foreach ($db2->out as &$row) {
    $payload=json_decode($row['PAYLOAD_JSON'],true);
    if (($payload['intent']['kind']??null)==='STUDENT') $row['STATUS']='SENDING';
}unset($row);
ck($o->nextPending($db2,$m2,$yes)===null);
foreach ($db2->out as &$row) if ($row['STATUS']==='SENDING')$row['STATUS']='PENDING';unset($row);

foreach ($plan2 as $i) if ($i['kind']==='TUTOR') {
    rejected(fn()=>$o->deliveryScope($db2,$m2,$i['key'],$i['recipient_hash'],$i['envelope_hash'],$yes));
    $id=$seal2['uuids'][$i['key']];
    foreach ($db2->out as &$row) if ($row['UUID_NOTIFICATION']===$id) {$row['STATUS']='SENT';$row['SENT_AT']='2026-12-22';}unset($row);
    $db2->attempt[$id]=[['UUID_DELIVERY_ATTEMPT'=>'attempt','ATTEMPT_NO'=>1,'CHANNEL'=>'SMTP','STATUS'=>'SENT',
        'ERROR_CODE'=>null,'STARTED_AT'=>'2026-12-22','FINISHED_AT'=>'2026-12-22','PROVIDER_REF_PRESENT'=>1]];
    break;
}
rejected(fn()=>$o->facts($db2,$m2,$yes));
echo "PASS CUR010 frozen tutors + shared outbox ($checks checks; fake PDO, no SMTP)\n";

class EditionWebStatement extends PDOStatement {
    public function __construct(){}
    public function fetchColumn(int $column=0):mixed{return 'web_dev';}
}
class EditionWeb extends PDO {
    public bool $tx=false,$commitOK=true,$written=false;
    public function __construct(){}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{return new EditionWebStatement();}
    public function getAttribute(int $a):mixed{return PDO::ERRMODE_EXCEPTION;}
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->tx=true;return true;}
    public function commit():bool{$this->tx=false;return $this->commitOK;}
    public function rollBack():bool{$this->tx=false;$this->written=false;return true;}
}
$ed=new Prisma\Sif\Service\CourseCancellationEditionCommit();
$edDb=new NoticeDb($m);$web=new EditionWeb();$stages=0;
$stage=function(EditionWeb $w,array $x)use(&$stages):void {if(!$w->tx)throw new RuntimeException('no WEB tx');$stages++;$w->written=true;};
$read=static function(EditionWeb $w,array $x):array{
    if(!$w->written)throw new DomainException('WEB snapshot absent');
    return ['edition_id'=>$x['edition_id'],'event_uuid'=>$x['event_uuid'],'manifest_digest'=>$x['digest'],
        'classroom_id'=>12,'state'=>'0','room_cuho'=>13,'legacy_cuho'=>13,'legacy_tutor'=>'0','legacy_udg'=>'',
        'cancelled_children'=>array_column($x['children'],'enrollment_id')];
};
ck($ed->facts($edDb,$m)['edition_commit']==='NOT_STARTED');
$edDb->ownsLocks=false;
rejected(fn()=>$ed->run($edDb,$web,$m,$yes,$stage,$read));
ck($stages===0 && count($edDb->events)===1);
$edDb->ownsLocks=true;
rejected(fn()=>$ed->run($edDb,$web,$m,fn()=>false,$stage,$read));
$actual=$ed->run($edDb,$web,$m,$yes,$stage,$read);
ck($actual['edition_commit']==='COMMITTED' && $actual['edition_commit_ref']!==null && count($edDb->events)===3 && $stages===1);
ck($ed->run($edDb,$web,$m,$yes,$stage,$read)===$actual && $stages===1);
$web->written=false;
rejected(fn()=>$ed->run($edDb,$web,$m,$yes,$stage,$read));
$unknownDb=new NoticeDb($m);$unknownWeb=new EditionWeb();$unknownWeb->commitOK=false;
try{$ed->run($unknownDb,$unknownWeb,$m,$yes,$stage,$read);ck(false);}catch(RuntimeException $e){ck($e->getMessage()==='CUR010 WEB COMMIT unknown');}
ck($ed->facts($unknownDb,$m)['edition_commit']==='UNKNOWN' && count($unknownDb->events)===2);
ck($ed->run($unknownDb,$unknownWeb,$m,$yes,$stage,$read)['edition_commit']==='UNKNOWN' && $stages===2);
$missingDb=new NoticeDb($m2);
rejected(fn()=>$ed->run($missingDb,new EditionWeb(),$m2,$yes,$stage,$read));
ck(count($missingDb->events)===1 && $stages===2);
// A known successful WEB commit can reconcile a lost SIF ACK in
// the SAME invocation. The original academic writer is not executed again.
foreach (['rollback','lost_response'] as $mode) {
    $dbAck=new NoticeDb($m);$dbAck->ackFailure=$mode;$wAck=new EditionWeb();$before=$stages;
    $ackResult=$ed->run($dbAck,$wAck,$m,$yes,$stage,$read);
    ck($ackResult['edition_commit']==='COMMITTED' && count($dbAck->events)===3 && $stages===$before+1);
}
$dbLost=new NoticeDb($m);$dbLost->ackFailure='lost_lock';$wLost=new EditionWeb();$before=$stages;
try {$ed->run($dbLost,$wLost,$m,$yes,$stage,$read);ck(false);} catch (RuntimeException) {ck(true);}
ck($ed->facts($dbLost,$m)['edition_commit']==='UNKNOWN' && count($dbLost->events)===2 && $stages===$before+1);
$dbLost->ownsLocks=true;
ck($ed->run($dbLost,$wLost,$m,$yes,$stage,$read)['edition_commit']==='UNKNOWN' && $stages===$before+1);
// The external owner can reconcile a lost ACK using the same persisted
// PREPARE and a full independent WEB readback, not a second academic write.
$prepared=$ed->facts($dbLost,$m);
$ref=$prepared['edition_prepare_ref'];
$snapshot=$read($wLost,$m);
rejected(fn()=>$ed->acknowledgeExternal($dbLost,$m,'00000000-0000-0000-0000-000000000000',$snapshot,$yes,fn()=>$snapshot));
rejected(fn()=>$ed->acknowledgeExternal($dbLost,$m,$ref,$snapshot,fn()=>false,fn()=>$snapshot));
rejected(fn()=>$ed->acknowledgeExternal($dbLost,$m,$ref,$snapshot,$yes,fn()=>array_replace($snapshot,['legacy_tutor'=>'123'])));
$unknownWeb->written=false;
rejected(fn()=>$ed->acknowledgeExternal($unknownDb,$m,$ed->facts($unknownDb,$m)['edition_prepare_ref'],$snapshot,$yes,fn()=>$read($unknownWeb,$m)));
ck(count($dbLost->events)===2 && count($unknownDb->events)===2);
$recovered=$ed->acknowledgeExternal($dbLost,$m,$ref,$snapshot,$yes,fn()=>$snapshot);
ck($recovered['edition_commit']==='COMMITTED' && count($dbLost->events)===3 && $stages===$before+1);
ck($ed->acknowledgeExternal($dbLost,$m,$ref,$snapshot,$yes,fn()=>$snapshot)===$recovered && count($dbLost->events)===3);
$edDb->events[2]['SNAPSHOT_AFTER_HASH']=str_repeat('f',64);
rejected(fn()=>$ed->facts($edDb,$m));
echo "PASS CUR010 edition COMMIT and uncertainty ($checks total checks; fake PDO, no WEB writes)\n";
