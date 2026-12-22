<?php
declare(strict_types=1);
require_once __DIR__.'/../app/CourseCancellationBatchPlan.php';
require_once __DIR__.'/../../sif/src/Domain/UuidGenerator.php';
require_once __DIR__.'/../../sif/src/Repository/EditionCancellationManifestRepository.php';
require_once __DIR__.'/../../sif/src/autoload.php';
use Prisma\Sif\Service\CourseCancellationIngressFence as Ingress;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Root;

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function rejected(Closure $f):bool {try{$f();}catch(DomainException){return true;}return false;}

final class RootStatement extends PDOStatement {
    private array $rows=[]; private mixed $column=false;
    public function __construct(private RootDb $db,private string $sql){}
    public function execute(?array $p=null):bool {
        $p??=[]; $s=$this->sql; $d=$this->db; $r=$d->row; $all=array_merge($r===null?[]:[$r],$d->events,$d->pending===null?[]:[$d->pending]);
        if($s==='SELECT DATABASE()')$this->column='sif_dev';
        elseif(str_contains($s,'IS_USED_LOCK'))$this->column=in_array($p[0],$d->locks,true)?1:0;
        elseif(str_contains($s,'GET_LOCK')) {if($d->busy===$p[0]){$this->column=0;}else{$d->locks[]=$p[0];$this->column=1;}}
        elseif(str_contains($s,'FROM factura WHERE')){$this->rows=isset($d->invoices[$p[0]])?[['UUID_FACTURA'=>$p[0]]]:[];}
        elseif(str_contains($s,'FROM factura_linia WHERE')){$this->rows=$d->invoices[$p[0]]['factura_linia']??[];}
        elseif(str_contains($s,'FROM fact_rels WHERE')){$this->rows=$d->invoices[$p[0]]['fact_rels']??[];}
        elseif(str_contains($s,'FROM enrollment_cancellation_case')){$this->rows=[];}
        elseif(str_contains($s,'RELEASE_LOCK')) {check(array_pop($d->locks)===$p[0],'release in reverse order');$this->column=1;}
        elseif(str_starts_with($s,'INSERT')) {
            check($d->tx && (count($d->locks)===2 || $p[4]==='CUR010_CANCEL_CHILD_ACK') && count($p)===15 && substr_count($s,'?')===15,'insert exact bindings under locks and transaction');
            $d->pending=array_combine(['UUID_EDITION_EVENT','PRODUCT_TYPE','PRODUCT_CODE','PRODUCT_EDITION',
              'ACTION','RESULT','STATUS_BEFORE','STATUS_AFTER','REASON_CODE','AFFECTED_OPERATION_COUNT',
              'ACTOR_ID','CORRELATION_ID','SNAPSHOT_BEFORE_HASH','SNAPSHOT_AFTER_HASH','METADATA_JSON'],$p);
        } elseif(str_contains($s,'CORRELATION_ID=?')) {$this->rows=array_values(array_filter($all,fn($row)=>$row['ACTION']===$p[0]&&$row['CORRELATION_ID']===$p[1]));}
        elseif(str_contains($s,'PRODUCT_EDITION=?')) {$this->rows=array_values(array_filter($all,fn($row)=>$row['ACTION']===$p[0]&&$row['PRODUCT_EDITION']===$p[2]));}
        elseif(str_contains($s,'UUID_EDITION_EVENT=?')) {$this->rows=array_values(array_filter($all,fn($row)=>$row['UUID_EDITION_EVENT']===$p[0]&&(!isset($p[1])||$row['ACTION']===$p[1])));}
        else throw new RuntimeException('Unexpected SQL '.$s);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
    public function fetchColumn(int $column=0):mixed{return $this->column;}
}
final class RootDb extends PDO {
    public array $invoices=[];public bool $tx=false;public ?string $busy=null;public array $locks=[];public array $events=[];public ?array $row=null;public ?array $pending=null;
    public function __construct(){}
    public function getAttribute(int $a):mixed{return PDO::ERRMODE_EXCEPTION;}
    public function prepare(string $q,array $options=[]):PDOStatement|false{return new RootStatement($this,$q);}
    public function query(string $q,?int $mode=null,mixed ...$args):PDOStatement|false{$s=$this->prepare($q);$s->execute();return $s;}
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->tx=true;return true;}
    public function commit():bool{if ($this->pending!==null) {if($this->row===null)$this->row=$this->pending;else $this->events[]=$this->pending;} $this->pending=null;$this->tx=false;return true;}
    public function rollBack():bool{$this->pending=null;$this->tx=false;return true;}
}
putenv('SIF_ENV=development');
$source=['edition'=>['key'=>'2026:12:ABC','state'=>'P'],'rooms'=>[],'legacy_rooms'=>[],'tutors'=>[],'future_editions'=>[],'enrollments'=>[]];
foreach([2=>'0',1=>'0',3=>'X'] as $id=>$state)$source['enrollments'][]=['id'=>$id,'state'=>$state,'web_paid_cents'=>0,'web_due_cents'=>0,'invoice_hint'=>false,'payment_link_hint'=>false];
$command=['edition'=>['any'=>'2026','mes'=>'12','curs'=>'ABC'],'actor'=>'operator','from'=>'PENDENT','to'=>'ANUL·LAT'];
$id=str_repeat('a',32);$calls=0;
$builder=function(string $uuid)use($command,$id,$source,&$calls):array{$calls++;return CourseCancellationBatchPlan::freezeConfirmed($command,$id,$uuid,$source);};
$fence=static fn(PDO $db,string $edition,string $request):bool=>$edition==='2026:12:ABC' && count($db->locks)===2;
$db=new RootDb();$repo=new Root();
$run=function(array $root)use($db):array{check($db->row!==null&&!$db->tx,'effect callback only after root commit');return $root;};
$call=fn(string $fp='',?Closure $build=null,?Closure $lease=null,?string $request=null)=>$repo->withRoot($db,$request??$id,'2026:12:ABC','operator','PENDENT',$fp,$build??$builder,$lease??$fence,$run);
check(rejected(fn()=>$call(str_repeat('b',64)))&&$db->row===null,'stale fingerprint before insert');
check(rejected(fn()=>$call('',null,static fn()=>false))&&$db->row===null,'no root without edition fence');
$beforeResume=$calls;
check(rejected(fn()=>$repo->withRoot($db,$id,'2026:12:ABC','operator','PENDENT','',$builder,$fence,$run,null,true))
    && $db->row===null && $calls===$beforeResume,'resume absent root never builds or inserts');
$root=$call();$m=$root['manifest'];
check(array_keys($root['baixa_requests'])===[1,2],'exact sorted original roster');
check($root['baixa_requests'][1]!==$root['baixa_requests'][2]&&preg_match('/^CANCEL-[a-f0-9]{32}$/D',$root['baixa_requests'][1])===1,'distinct UC006 request keys');
check($db->row['STATUS_AFTER']==='PENDENT'&&$db->row['RESULT']==='PREPARED','preparation is not academic commit');
$before=$calls;
check($call('',static fn()=>throw new RuntimeException('must not rebuild'))===$root&&$calls===$before,'recovery does not reread roster');
check($repo->withRoot($db,$id,'2026:12:ABC','operator','PENDENT','',static fn()=>throw new RuntimeException('must not build'),$fence,$run,null,true)===$root,
    'resume only recovers exact existing root');
check(rejected(fn()=>$call(str_repeat('c',64))),'recovery rejects conflicting fingerprint');
check(rejected(fn()=>$call('',null,null,str_repeat('d',32))),'second root blocked until canonical terminal protocol');
$metadata=json_decode($db->row['METADATA_JSON'],true,64,JSON_THROW_ON_ERROR);
$metadata['baixa_requests']=array_reverse($metadata['baixa_requests'],true);
$db->row['METADATA_JSON']=json_encode(array_reverse($metadata,true),JSON_THROW_ON_ERROR);
check(Root::decode($db->row)===$root,'MySQL JSON key order does not alter identity');
$db->beginTransaction();
$child=$repo->child($db,$m['event_uuid'],$m['edition_id'],1,$m['actor']);
check($child['baixa_request']===$root['baixa_requests'][1]&&$child['manifest']===$m,'FAC044 child read from durable root');
check(rejected(fn()=>$repo->child($db,$m['event_uuid'],$m['edition_id'],3,$m['actor'])),'non-roster enrollment rejected');
check(rejected(fn()=>$repo->child($db,$m['event_uuid'],$m['edition_id'],1,'other')),'wrong actor rejected');
$db->rollBack();
$metadata['baixa_requests'][1]='CANCEL-'.str_repeat('f',32);$db->row['METADATA_JSON']=json_encode($metadata,JSON_THROW_ON_ERROR);
check(rejected(fn()=>Root::decode($db->row)),'tampered request rejected');

// Restore valid original root and exercise terminal persistence separately.
$metadata['baixa_requests'][1]=$root['baixa_requests'][1];
$db->row['METADATA_JSON']=json_encode($metadata,JSON_THROW_ON_ERROR);
$done=static fn()=>['status'=>'ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE'];
$terminal=fn(?Closure $read=null,?Closure $run=null)=>$repo->withRoot($db,$id,$m['edition_id'],$m['actor'],$m['previous_state'],'',$builder,$fence,$run??$done,$read);
check($terminal()['status']==='OWNER_TERMINAL_ACK_PENDING'&&$db->events===[],'executor success alone is not terminal ACK');
$proof=['operation_id'=>$id,'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
    'edition_id'=>$m['edition_id'],'edition_state'=>'ANUL·LAT','edition_commit'=>'COMMITTED',
    'notifications'=>'ACKNOWLEDGED','edition_commit_ref'=>'web-event-fixture','notification_ack_ref'=>'mail-ack-fixture','children'=>[]];
foreach ($m['children'] as $c) {
    $i=$c['enrollment_id'];
    $proof['children'][$i]=$c+['baixa_request'=>$root['baixa_requests'][$i],'pay'=>'VERIFIED','academic'=>'COMMITTED',
        'individual_notice_excluded'=>true,'reservation'=>'NO_CASE_VERIFIED','uuid_academic_event'=>'academic-fixture-'.$i,
        'fac044_evidence_ref'=>'fac044-fixture-'.$i,'baixa_decision_hash'=>str_repeat('b',64)];
}
$facts=['operation_id'=>$id,'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
    'owner_protocol_verified'=>true,'edition_fence'=>'VERIFIED','roster_verified'=>true,
    'edition_commit'=>'COMMITTED','notifications'=>'ACKNOWLEDGED','edition_commit_ref'=>'web-event-fixture',
    'notification_ack_ref'=>'mail-ack-fixture','children'=>[]];
foreach ($proof['children'] as $i=>$c) $facts['children'][$i]=$c+['handoff'=>'VERIFIED','terminal_evidence'=>$c];
$bridged=CourseCancellationBatchPlan::terminalEvidence($m,$facts);
check(Root::terminalProof($root,$bridged)===Root::terminalProof($root,$proof),'planner terminal references bind to SIF root');
$bad=$proof;$bad['children'][1]['reservation']='UNKNOWN';
check(rejected(fn()=>$terminal(static fn()=>$bad))&&$db->events===[],'uncertain economic disposition prevents ACK');
$bad=$proof;$bad['notifications']='STAGED';
check(rejected(fn()=>$terminal(static fn()=>$bad))&&$db->events===[],'staging is not notification ACK');
check(rejected(fn()=>$terminal(static fn()=>$bridged))&&$db->events===[],'missing canonical child receipt prevents terminal ACK');
foreach ($proof['children'] as $i=>&$c) {
    $db->beginTransaction();
    $child=$repo->child($db,$m['event_uuid'],$m['edition_id'],$i,$m['actor']);
    $committed=['case'=>['ENROLLMENT_ID'=>$i],'baixa_request'=>$child['baixa_request'],
        'uuid_academic_event'=>$c['uuid_academic_event'],'baixa_decision_hash'=>$c['baixa_decision_hash']];
    $ack=$repo->recordChildAck($db,$child,$committed,null,0);
    check($repo->recordChildAck($db,$child,$committed,null,0)===$ack,'child ACK idempotent inside canonical transaction');
    check(rejected(fn()=>$repo->recordChildAck($db,$child,$committed,'11111111-2222-4333-8444-555555555555',1)),
        'changed child disposition cannot overwrite ACK');
    $db->commit();
    $c['fac044_evidence_ref']=$ack['uuid'];
    $facts['children'][$i]['terminal_evidence']=$c;
}
unset($c);
$bridged=CourseCancellationBatchPlan::terminalEvidence($m,$facts);
$result=$terminal(static fn()=>$bridged);
check($result['status']==='ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE'&&count($db->events)===3
    && $db->events[2]['STATUS_AFTER']==='ANUL·LAT','terminal ACK committed in canonical event table');
check($result['summary']['academic']['enrollments_total']===2 && $result['summary']['academic']['enrollments_withdrawn']===2
    && $result['summary']['money']['initial_reserved_cents']===0 && $result['summary']['money']['linked_cases']===0,
    'terminal summary uses the original verified children and their NO_CASE receipts');
check($terminal(static fn()=>throw new RuntimeException('must not reread'),static fn()=>throw new RuntimeException('must not replay'))===$result
    &&count($db->events)===3,'terminal replay reads original receipt only');
$new=str_repeat('d',32);
$next=$call('',static fn($uuid)=>CourseCancellationBatchPlan::freezeConfirmed($command,$new,$uuid,$source),null,$new);
check($next['manifest']['operation_id']===$new && count($db->events)===4,'new root permitted with terminal ACK and fresh reopened edition');
$badack=$db->events[2];$db->events[2]['SNAPSHOT_AFTER_HASH']=str_repeat('0',64);
check(rejected(fn()=>$terminal()),'tampered terminal digest rejected');
$db->events[2]=$badack;

function denied(Closure $f,int $code):bool {try{$f();}catch(SifException $e){return $e->getCode()===$code;}return false;}
class IngressWeb extends PDO {
    public array $rows=[['ID'=>1,'IDPAG'=>17,'ANY'=>'2026','MES'=>'12','CURS'=>'ABC','state'=>'0','DATA_BAIXA'=>'']];
    public string $editionState='P';public array $locks=[];public int $reads=0;public bool $changed=false;
    public function __construct(){}
    public function inTransaction():bool{return false;}
    public function getAttribute(int $a):mixed{return PDO::ERRMODE_EXCEPTION;}
    public function prepare(string $q,array $options=[]):PDOStatement|false{return new IngressWebStmt($this,$q);}
    public function query(string $q,?int $mode=null,mixed ...$args):PDOStatement|false{$s=$this->prepare($q);$s->execute();return $s;}
}
class IngressWebStmt extends PDOStatement {
    private array $rows=[];private mixed $value=false;
    public function __construct(private IngressWeb $d,private string $q){}
    public function execute(?array $p=null):bool{
        if ($this->q==='SELECT DATABASE()')$this->value='web_dev';
        elseif(str_contains($this->q,'GET_LOCK')){$this->d->locks[]=$p[0];$this->value=1;}
        elseif(str_contains($this->q,'RELEASE_LOCK')){$this->value=array_pop($this->d->locks)===$p[0]?1:0;}
        elseif(str_contains($this->q,'FROM curs'))$this->rows=[['ANY'=>$p[0],'MES'=>$p[1],'CURS'=>$p[2],'ESTAT'=>$this->d->editionState]];
        elseif(str_contains($this->q,'FROM inscripcions')){
            $this->d->reads++;
            $this->rows=array_values(array_filter($this->d->rows,fn($r)=>str_contains($this->q,'WHERE IDPAG')?$r['IDPAG']==$p[0]:$r['ID']==$p[0]));
            if($this->d->changed&&$this->d->reads===2)$this->rows[0]['CURS']='OTHER';
        }else throw new RuntimeException('Unexpected WEB SQL '.$this->q);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
}
$web=new IngressWeb();$expected=$web->rows[0];$calls=0;$sif=new RootDb();
$effect=function()use(&$calls,$sif):array {check(in_array(Root::editionLock('2026:12:ABC'),$sif->locks,true),'native operation retains root edition lock');$calls++;return ['ok'=>true];};
$ingress=fn()=>Ingress::withEnrollment($sif,$web,1,17,$expected,$effect);
check($ingress()===['ok'=>true]&&$calls===1&&$sif->locks===[],'ordinary ingress holds and releases exact root mutex');
$sif->busy=Root::editionLock('2026:12:ABC');
check(denied($ingress,503)&&$calls===1,'busy edition is retryable without effect');
$sif->busy=null;$sif->row=$db->row;
check(denied($ingress,409)&&$calls===1&&$sif->locks===[],'durable open root blocks ingress after lock release');
$sif->events=array_slice($db->events,0,3);
check($ingress()===['ok'=>true]&&$calls===2,'terminal historical root permits active reopened edition');
$web->editionState='0';
check(denied($ingress,409)&&$calls===2,'cancelled edition blocks ingress even after terminal ACK');
$web->editionState='P';$web->reads=0;$web->changed=true;
check(denied($ingress,409)&&$calls===2,'changed WEB membership under lock blocked');
$web->changed=false;$sif->events[2]['SNAPSHOT_AFTER_HASH']=str_repeat('f',64);
check(denied($ingress,503)&&$calls===2,'corrupt terminal is not absence of cancellation');
$sif->row=null;$sif->events=[];
$web->rows[]=['ID'=>2,'IDPAG'=>17,'ANY'=>'2026','MES'=>'11','CURS'=>'ZZZ','state'=>'0','DATA_BAIXA'=>''];
$group=fn()=>Ingress::withIdpag($sif,$web,17,function()use($sif):array {
    check($sif->locks===[Root::editionLock('2026:11:ZZZ'),Root::editionLock('2026:12:ABC')],'group locks sorted full roster');
    return ['ok'=>true];
});
check($group()===['ok'=>true]&&$sif->locks===[],'group checkout fenced across all original editions');
$sif->busy=Root::editionLock('2026:12:ABC');
check(denied($group,503)&&$sif->locks===[],'partial multi-edition acquisition releases earlier lock');
$sif->busy=null;
$job=['SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'1','SNAPSHOT_JSON'=>json_encode(['payment'=>['idpag'=>17],'inscription'=>$expected])];
$callback=new Prisma\Sif\Service\RedsysCancellationCallbackFence();
$receive=fn()=>$callback->run($web,$job,function()use($sif,$web):array {
    check($sif->locks===[Root::editionLock('2026:12:ABC')]&&$web->locks===['intra-cancel-2008:1'],'callback holds both existing locks across settlement');
    return ['ok'=>true];
},$sif);
check($receive()===['ok'=>true]&&$sif->locks===[]&&$web->locks===[],'callback exact original owner remains connected');
$sif->row=$db->row;
check(denied($receive,409)&&$web->locks===[],'signed callback blocked by durable cancellation before native settlement');
$sif->row=null;$web->rows[0]['state']='X';
check(denied($receive,409)&&$web->locks===[],'native withdrawn callback still blocked');
putenv('SIF_ENV=production');
check(Ingress::withEditions($sif,[],fn()=>42)===42,'production bypass unchanged');
putenv('SIF_ENV=development');

$web->rows[0]['state']='0';
$sharedJob=['SOURCE_TYPE'=>'PACK','SOURCE_ID'=>'13','SNAPSHOT_JSON'=>json_encode(['payment'=>['idpag'=>17],
    'items'=>array_map(fn($i)=>['inscription'=>$i],$web->rows)])];
check($callback->run($web,$sharedJob,fn()=>['ok'=>count($sif->locks)===2],$sif)===['ok'=>true],'PACK callback protects every original edition');
$sif->row=$db->row;
check(denied(fn()=>$callback->run($web,$sharedJob,fn()=>throw new LogicException('no settlement'),$sif),409),'PACK callback blocks open root in one member');
$sif->row=null;
$invalid=json_decode($sharedJob['SNAPSHOT_JSON'],true);$invalid['items'][0]['inscription']['CURS']='OTHER';
$sharedJob['SNAPSHOT_JSON']=json_encode($invalid);
check(denied(fn()=>$callback->run($web,$sharedJob,fn()=>throw new LogicException('no settlement'),$sif),409),'shared frozen edition mismatch refused');
$usoc=$job;$usoc['SOURCE_TYPE']='USOC_ALUMNE';
check($callback->run($web,$usoc,fn()=>['ok'=>count($sif->locks)===1],$sif)===['ok'=>true],'USOC native callback shares edition fence');

$web->rows[0]['state']='C'; // original native recovery after source closure
$web->rows[1]['IDPAG']=18;
$web->rows[1]['state']='0';
$approval=['source_edition'=>[2026,'12','ABC'],'target_edition'=>[2026,'11','ZZZ'],
    'baseline'=>[1=>['idpag'=>17],2=>['idpag'=>18]]];
$changeCalls=0;
$change=fn()=>Ingress::withStagedCourseChange($sif,$web,1,2,function(array $scope)use($sif,$approval,&$changeCalls):array {
    check($sif->locks===[Root::editionLock('2026:11:ZZZ'),Root::editionLock('2026:12:ABC')],'course change holds both edition locks sorted');
    Ingress::assertStagedCourseChangeApproval($sif,$scope,$approval,1,2);
    $changeCalls++;
    return ['ok'=>true];
});
check($change()===['ok'=>true]&&$sif->locks===[],'staged ordinary change and source-C recovery share edition exclusion');
$sif->busy=Root::editionLock('2026:12:ABC');
check(denied($change,503)&&$sif->locks===[],'staged change releases partial target lock on origin contention');
$sif->busy=Root::editionLock('2026:11:ZZZ');
check(denied($change,503)&&$sif->locks===[],'staged change refuses target contention');
$sif->busy=null;$sif->row=$db->row;
check(denied($change,409)&&$sif->locks===[],'staged ordinary change blocked by durable cancellation root');
$sif->row=null;$web->editionState='0';
check(denied($change,409)&&$sif->locks===[],'staged change into or from cancelled edition rejected');
$web->editionState='P';
$web->rows[0]['state']='X';
check(denied($change,409)&&$sif->locks===[],'withdrawn source cannot enter ordinary staged change');
$web->rows[0]['state']='0';
$badApproval=$approval;$badApproval['target_edition']=[2026,'10','ZZZ'];
check(denied(fn()=>Ingress::withStagedCourseChange($sif,$web,1,2,
    fn($scope)=>Ingress::assertStagedCourseChangeApproval($sif,$scope,$badApproval,1,2)),409)
    &&$sif->locks===[],'durable approval target cannot differ from held edition');
$badApproval=$approval;$badApproval['baseline'][2]['idpag']=19;
check(denied(fn()=>Ingress::withStagedCourseChange($sif,$web,1,2,
    fn($scope)=>Ingress::assertStagedCourseChangeApproval($sif,$scope,$badApproval,1,2)),409)
    &&$sif->locks===[],'durable approval IDPAG cannot differ from original membership');
check(denied(fn()=>Ingress::assertStagedCourseChangeApproval($sif,[
    1=>['scope'=>'2026:12:ABC','edition'=>[2026,'12','ABC'],'idpag'=>17],
    2=>['scope'=>'2026:11:ZZZ','edition'=>[2026,'11','ZZZ'],'idpag'=>18]],$approval,1,2),503),
    'approval cannot authorize effect without held edition lock');

$web->rows[0]['state']='X';$web->editionState='0';
$debt=fn()=>Ingress::withExistingDebt($sif,$web,1,17,fn()=>['ok'=>$sif->locks===[Root::editionLock('2026:12:ABC')]]);
check($debt()===['ok'=>true]&&$sif->locks===[],'existing issued debt retains its native eligibility after withdrawal');
$sif->row=$db->row;
check(denied($debt,409)&&$sif->locks===[],'even existing debt cannot race an open original cancellation root');
$sif->row=null;$sif->busy=Root::editionLock('2026:12:ABC');
check(denied($debt,503)&&$sif->locks===[],'issued debt postponed on edition contention');
$sif->busy=null;$web->reads=0;$web->changed=true;
check(denied($debt,409)&&$sif->locks===[],'issued debt must retain its exact enrollment edition');

$web->changed=false;$web->reads=0;
$invoice='aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
$other='ffffffff-bbbb-4ccc-8ddd-eeeeeeeeeeee';
$sif->invoices=[$invoice=>['factura_linia'=>[
    ['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'1'],['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'2']],
    'fact_rels'=>[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'1']]],
    $other=>['factura_linia'=>[['SOURCE_TYPE'=>'PRODUCT','SOURCE_ID'=>'X']],'fact_rels'=>[]]];
$charge=fn()=>Ingress::withInvoiceDebt($sif,[$invoice],fn()=>$web,function($verify)use($sif){
    check($sif->locks===[Root::editionLock('2026:11:ZZZ'),Root::editionLock('2026:12:ABC')],'manual receipt locks all fiscal members');
    $sif->beginTransaction();try{$verify($sif);return ['ok'=>true];}finally{$sif->rollBack();}
});
check($charge()===['ok'=>true]&&$sif->locks===[],'invoice receipt preserves historical debt and full multi-edition coverage');
$sif->busy=Root::editionLock('2026:11:ZZZ');
check(denied($charge,503)&&$sif->locks===[],'shared manual receipt blocked on any member');
$sif->busy=null;$sif->row=$db->row;
check(denied($charge,409)&&$sif->locks===[],'manual receipt blocked by durable cancellation root');
$sif->row=null;
check(Ingress::withInvoiceDebt($sif,[$other],fn()=>throw new LogicException('no WEB read'),function($verify)use($sif){
    $sif->beginTransaction();try{$verify($sif);return 42;}finally{$sif->rollBack();}
})===42,'noncourse invoice retains native authority without WEB credentials');
$old=$sif->invoices[$invoice];
check(denied(fn()=>Ingress::withInvoiceDebt($sif,[$invoice],fn()=>$web,function($verify)use($sif,$invoice){
    $sif->invoices[$invoice]['factura_linia'][1]['SOURCE_ID']='3';
    $sif->beginTransaction();try{$verify($sif);}finally{$sif->rollBack();}
}),409)&&$sif->locks===[],'drift in fiscal lines is rejected inside native transaction');
$sif->invoices[$invoice]=$old;
$sif->invoices[$invoice]['factura_linia']=[['SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'ABC']];
$sif->invoices[$invoice]['fact_rels']=[];
check(denied($charge,409)&&$sif->locks===[],'course alias alone cannot authorize an unknown edition');
$sif->invoices[$invoice]=$old;
$web->rows[1]['IDPAG']=18;
check(denied(fn()=>Ingress::withInvoiceDebt($sif,[$invoice],fn()=>$web,function($verify)use($sif,$web){
    $web->rows[1]['IDPAG']=99;
    $sif->beginTransaction();try{$verify($sif);}finally{$sif->rollBack();}
}),409)&&$sif->locks===[],'changed enrollment payment identity is rejected before money commit');
