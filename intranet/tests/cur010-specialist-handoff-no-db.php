<?php
declare(strict_types=1);
require __DIR__.'/../../sif/src/autoload.php';
require __DIR__.'/../app/CourseCancellationBatchExecutor.php';
require __DIR__.'/../app/CourseCancellationSpecialistBridge.php';
putenv('SIF_ENV=development');

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function reject(Closure $f,string $label):void {try{$f();}catch(DomainException){check(true,$label);return;}throw new RuntimeException('FAIL '.$label);}
$id=str_repeat('a',32);$event='11111111-2222-3333-4444-555555555555';
$command=['actor'=>'secretaria','edition'=>['any'=>'2027','mes'=>'01','curs'=>'ACO'],'from'=>'ACTIU','to'=>'ANUL·LAT','reason'=>'CURS ANUL·LAT'];
$source=['edition'=>['key'=>'2027:01:ACO','state'=>'1'],'rooms'=>[],'legacy_rooms'=>[],'tutors'=>[],'future_editions'=>[],'enrollments'=>[]];
$base=['state'=>'0','web_paid_cents'=>1200,'web_due_cents'=>1200,'invoice_hint'=>true,'payment_link_hint'=>true];
foreach(CourseCancellationSpecialistBridge::OWNERS as $i=>$owner)
    $source['enrollments'][]=$base+['id'=>$i+1,'commercial_owner'=>$owner];
$m=CourseCancellationBatchPlan::freeze($id,$event,$command['actor'],$source);
$changed=$source;$changed['enrollments'][0]['commercial_owner']='GRUP';
check(CourseCancellationPreview::build($changed)['fingerprint']!==CourseCancellationPreview::build($source)['fingerprint'],'commercial owner changes preview fingerprint');
$unconfigured=new CourseCancellationSpecialistBridge();
$noDb=new class extends PDO {public function __construct(){}};
$held=$unconfigured->facts($noDb,$noDb,$m,$m['children'][0],static fn()=>true);
check(($held['specialist']??null)==='PACK'&&!isset($held['specialist_phase']),'factory with no native port remains held without DB writes');
check(CourseCancellationSpecialistBridge::missingOwners($m,null)===['GRUP','PACK','REGAL','USOC'],'new root refuses all missing native owners');
$ordinary=['children'=>[['commercial_owner'=>'ORDINARY']]];
check(CourseCancellationSpecialistBridge::missingOwners($ordinary,null)===[],'ordinary roster available without specialist registry');
check(CourseCancellationSpecialistBridge::missingOwners(['children'=>[[],['commercial_owner'=>'CERTIFICATE_REVIEW']]],$unconfigured)===['REVIEW'],'unknown ownership and certificate require review before fresh root');
$port=new class implements CourseCancellationSpecialistReservationPort {
    public function owner():string{return 'PACK';}
    public function readReservationApproval(PDO $sif,PDO $web,array $binding,array $native,Closure $assertFence):array{throw new LogicException('not expected');}
    public function read(PDO $sif,PDO $web,array $binding,Closure $assertFence):array{throw new LogicException('not expected');}
    public function step(PDO $sif,PDO $web,array $binding,string $phase,string $proofHash,Closure $assertFence):void{throw new LogicException('not expected');}
};
check(CourseCancellationSpecialistBridge::missingOwners($m,new CourseCancellationSpecialistBridge([$port]))===['GRUP','REGAL','USOC'],'only unregistered owners are rejected');
$fixture=static function(array $m,array $child,string $phase):array {
    $b=CourseCancellationSpecialistBridge::binding($m,$child);
    return ['binding'=>$b,'phase'=>$phase,'pay_verified'=>true,'approval_ref'=>'approval-'.$b['owner'],
        'proof_hash'=>hash('sha256',$phase.$b['child_key']),'decision_hash'=>hash('sha256',$b['child_key']),
        'economic_ref'=>'economic-'.$b['owner'],'uuid_academic_event'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'individual_notice_excluded'=>true,'case_id'=>null,'released_cents'=>0,'fac044_evidence_ref'=>'ack-'.$b['owner'],
        'academic'=>['legacy_status'=>'CANCELLED','moodle_status'=>'NOT_APPLICABLE','recipient_hash'=>hash('sha256','test@example.invalid')],
        'economic_snapshot_confirmed'=>true,'recipient_money_scope'=>'SELF_VERIFIED','recipient_payment_evidence_ref'=>'recipient-attribution','paid_cents'=>1200,'payment_method_label'=>'transferència bancària'];
};
$ack=static function(array $b,array $n):array{return ['uuid'=>$n['fac044_evidence_ref'],'proof'=>[
    'event_uuid'=>$b['event_uuid'],'manifest_digest'=>$b['manifest_digest'],'enrollment_id'=>$b['enrollment_id'],
    'baixa_request'=>$b['baixa_request'],'child_key'=>$b['child_key'],'baixa_decision_hash'=>$n['decision_hash'],
    'uuid_academic_event'=>$n['uuid_academic_event'],'case_id'=>$n['case_id'],'released_cents'=>$n['released_cents'],
    'reservation'=>$n['case_id']===null?'NO_CASE_VERIFIED':($n['released_cents']===0?'FISCAL_ONLY':'RESERVED')]];};
$row=['state'=>'X','PERENNE'=>'X','QUI_BAIXA'=>'secretaria','MOTIU_BAIXA'=>'CURS ANUL·LAT','CORREU'=>'test@example.invalid'];
$terminal=[];
foreach ($m['children'] as $c) {
    $b=CourseCancellationSpecialistBridge::binding($m,$c);
    // A positive fixture uses a real-shaped case reference and immutable
    // initial amount; local tests do not attest a real receipt or approval.
    $n=$fixture($m,$c,'ACKNOWLEDGED');
    $n['case_id']='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb'.($c['enrollment_id']-1);$n['released_cents']=1200;
    $a=$ack($b,$n);
    $terminal[$b['enrollment_id']]=CourseCancellationSpecialistBridge::completed($b,$c,$n,$a,$row);
    check($terminal[$b['enrollment_id']]['reservation']==='RESERVED' && $terminal[$b['enrollment_id']]['notice_evidence']['paid_cents']===1200,
        $b['owner'].' verified fixture maps to existing FAC044 and notice contract');
    reject(fn()=>CourseCancellationSpecialistBridge::completed($b,$c,$n,[],$row),$b['owner'].' missing FAC044 ACK rejected');
    $bad=$n;$bad['binding']['owner']='OTHER';
    reject(fn()=>CourseCancellationSpecialistBridge::validateNative($b,$bad),$b['owner'].' wrong owner rejected');
    $bad=$n;$bad['individual_notice_excluded']=false;
    reject(fn()=>CourseCancellationSpecialistBridge::completed($b,$c,$bad,$a,$row),$b['owner'].' unsuppressed individual notice rejected');
    $bad=$row;$bad['state']='0';
    reject(fn()=>CourseCancellationSpecialistBridge::completed($b,$c,$n,$a,$bad),$b['owner'].' unclosed academic row rejected');
    $bad=$a;$bad['proof']['released_cents']=1199;
    reject(fn()=>CourseCancellationSpecialistBridge::completed($b,$c,$n,$bad,$row),$b['owner'].' incorrect released amount rejected');
    $third=$n;$third['recipient_money_scope']='THIRD_PARTY_REVIEW';$third['paid_cents']=null;$third['payment_method_label']='';
    $fact=CourseCancellationSpecialistBridge::completed($b,$c,$third,$a,$row);
    check($fact['notice_evidence']['paid_cents']===null && $fact['initial_reserved_cents']===1200,$b['owner'].' recipient notice scope separate from FAC044 amount');
    $third['paid_cents']=1200;
    reject(fn()=>CourseCancellationSpecialistBridge::completed($b,$c,$third,$a,$row),$b['owner'].' third-party disclosure blocked');
}
$owner=new class($m,$fixture,$terminal) implements CourseCancellationBatchOwner {
    public array $steps=[];public array $f;public bool $stall=false;public bool $fail=false;
    public function __construct(private array $m,private Closure $fixture,private array $terminal) {
        $this->f=['manifest_digest'=>$m['digest'],'event_uuid'=>$m['event_uuid'],'operation_id'=>$m['operation_id'],
            'owner_protocol_verified'=>true,'edition_fence'=>'VERIFIED','roster_verified'=>true,'children'=>[],
            'edition_commit'=>'NOT_STARTED','notifications'=>'NOT_STARTED'];
        foreach ($m['children'] as $c) $this->set($c,'ECONOMIC_READY');
    }
    private function set(array $c,string $phase):void {
        $n=($this->fixture)($this->m,$c,$phase);
        $this->f['children'][$c['enrollment_id']]=$c+['specialist'=>$c['commercial_owner'],'pay'=>'UNKNOWN',
            'specialist_phase'=>$phase,'specialist_proof_hash'=>$n['proof_hash']];
    }
    public function previewSource(array $command):array {throw new LogicException();}
    public function withOperation(array $command,string $requestId,string $fingerprint,Closure $run):array{return $run($this->m);}
    public function facts(array $manifest):array{return $this->f;}
    public function step(array $m,array $action):void {
        $this->steps[]=$action;
        if ($this->fail) throw new RuntimeException('lost native response');
        if ($this->stall) return;
        $id=$action['enrollment_id'];$kind=$action['action'];
        if ($kind==='OWNER_ADVANCE_SPECIALIST') {
            $c=$this->m['children'][$id-1];
            switch ($action['phase']) {
                case 'ECONOMIC_READY':$this->set($c,'ACADEMIC_READY');break;
                case 'ACADEMIC_READY':$this->set($c,'FAC044_READY');break;
                case 'FAC044_READY':$this->f['children'][$id]=$this->terminal[$id];break;
                default:throw new LogicException('wrong phase');
            }
        } elseif ($kind==='OWNER_FINALIZE_ACADEMIC_EDITION') {$this->f['edition_commit']='COMMITTED';$this->f['edition_commit_ref']='edition-ack';}
        elseif ($kind==='OWNER_STAGE_SHARED_NOTICES') {$this->f['notifications']='ACKNOWLEDGED';$this->f['notification_ack_ref']='notice-ack';}
        else throw new LogicException('ordinary action reached specialist');
    }
};
$run=new CourseCancellationBatchExecutor($owner);$owner->fail=true;
check($run->confirm($command,$id,'')['status']==='OWNER_RESULT_UNKNOWN'&&count($owner->steps)===1,'native uncertainty stops before later effects');
$owner->fail=false;$owner->steps=[];$owner->stall=true;
check($run->confirm($command,$id,'')['status']==='OWNER_ACK_PENDING'&&count($owner->steps)===4,'one attempt per ready specialist when no new evidence');
$owner->stall=false;$owner->steps=[];
$result=$run->confirm($command,$id,'');
check($result['status']==='ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE'&&count($owner->steps)===14,'four specialist fixtures progress 12 phases then edition and shared notices');
$proof=CourseCancellationBatchPlan::terminalEvidence($m,$owner->f);
check(count($proof['children'])===4,'four native receipts reach canonical terminal proof');
$owner->steps=[];check($run->confirm($command,$id,'')['http_status']===200&&$owner->steps===[],'terminal recovery never replays effects');
$bad=$owner->f;unset($bad['children'][1]['specialist_owner']);
check(CourseCancellationBatchPlan::next($m,$bad)['pending'][0]['action']==='SPECIALIST_REVIEW_REQUIRED','frozen owner cannot become ordinary by omission');
echo "CUR010 specialist handoff fixtures only PASS\n";
