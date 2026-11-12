<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
require __DIR__.'/../../intranet/app/UC020bSecretaryEvidenceGate.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountEvidenceReviewGate as Gate;
use Prisma\Sif\Service\DiscountEvidenceResolutionService as Resolution;
use Prisma\Sif\Service\DiscountEvidenceReviewRecord as Record;

final class DenialRows extends PDO
{
    public array $case;public array $proofs=[];public ?array $review=null;public bool $tx=false;public int $writes=0;private array $backup=[];
    public function __construct(string $type){$this->case=['UUID_VALIDATION'=>'22222222-2222-4222-8222-222222222222','UUID_OPERATION'=>'11111111-1111-4111-8111-111111111111','SUBJECT_PARTY_KEY'=>'INSCRIPCIO:712','DISCOUNT_TYPE'=>$type,'STATUS'=>'PENDING'];}
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->backup=[$this->case,$this->review,$this->proofs];$this->tx=true;return true;}
    public function rollBack():bool{[$this->case,$this->review,$this->proofs]=$this->backup;$this->tx=false;return true;}
    public function commit():bool{$this->tx=false;return true;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return new DenialStmt($this,preg_replace('/\s+/',' ',trim($sql)));}
}
final class DenialStmt extends PDOStatement
{
    private array $rows=[];private int $affected=0;
    public function __construct(private DenialRows $db,private string $sql){}
    public function execute(?array $parameters=null):bool{
        $p=$parameters??[];$s=$this->sql;$this->rows=[];
        if(str_starts_with($s,'SELECT STATUS FROM discount_validation'))$this->rows=[['STATUS'=>$this->db->case['STATUS']]];
        elseif(str_contains($s,'FROM discount_validation'))$this->rows=[$this->db->case];
        elseif(str_contains($s,'FROM discount_evidence_work'))$this->rows=$this->db->review?[$this->db->review]:[];
        elseif(str_contains($s,'FROM discount_evidence'))$this->rows=$this->db->proofs;
        elseif(str_starts_with($s,'INSERT INTO discount_evidence_work')){
            if($this->db->review!==null)throw new RuntimeException('Duplicate REVIEW');
            $this->db->review=array_combine(['REQUEST_ID','UUID_VALIDATION','ACTOR_ID','PAYLOAD_HASH','PAYLOAD_JSON'],$p)
                +['WORK_KIND'=>'REVIEW','UUID_EVIDENCE'=>null,'STATUS'=>'PENDING_PROJECTION'];
            ++$this->db->writes;$this->affected=1;
        }elseif(str_starts_with($s,"UPDATE discount_validation SET STATUS='REJECTED'")){
            $this->db->case+=['VALIDATED_AT'=>$p[0],'VALIDATED_BY'=>$p[1],'REJECTION_REASON'=>$p[2]];
            $this->db->case['STATUS']='REJECTED';++$this->db->writes;$this->affected=1;
        }elseif(str_starts_with($s,'UPDATE discount_evidence SET DELETE_AFTER=')){
            $this->affected=0;
            foreach($this->db->proofs as &$proof){
                if(($proof['STORAGE_STATUS']??null)!=='DELETED'&&($proof['DELETED_AT']??null)===null&&($proof['DELETE_AFTER']??null)===null){$proof['DELETE_AFTER']=$p[0];++$this->affected;++$this->db->writes;}
            }unset($proof);
        }else throw new RuntimeException('Unexpected SQL: '.$s);
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->rows[0]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return array_values($this->rows[0]??[])[$column]??false;}
    public function rowCount():int{return $this->affected;}
    public function errorCode():?string{return '00000';}
}
$count=0;
function affirm(bool $ok,string $what):void{global $count;if(!$ok)throw new RuntimeException('FAIL '.$what);++$count;}
function denyError(int $expected,Closure $fn,string $what):void{try{$fn();}catch(SifException $e){affirm($e->getCode()===$expected,$what);return;}throw new RuntimeException('ALLOWED '.$what);}
foreach(['5','6','7','8'] as $type){
    foreach([[null,'NOT_PROVIDED'],['FAILED','UNAVAILABLE'],['LEGACY_UNVERIFIED','LEGACY_UNVERIFIED'],['READY','UNAVAILABLE']] as [$storage,$reason]){
        $db=new DenialRows($type);$granted=true;
        if($storage!==null)$db->proofs=[['UUID_EVIDENCE'=>'33333333-3333-4333-8333-333333333333','UUID_VALIDATION'=>$db->case['UUID_VALIDATION'],'STORAGE_STATUS'=>$storage,'CONTENT_HASH'=>str_repeat('a',64),'DELETED_AT'=>null,'EVIDENCE_TYPE'=>'SOCIAL_DISCOUNT_PROOF','ACCESS_CLASSIFICATION'=>'RESTRICTED','PURPOSE_CODE'=>'DISCOUNT_VALIDATION','RETENTION_POLICY_CODE'=>'TEST_RETENTION','STORAGE_REF'=>'discount-evidence/33333333-3333-4333-8333-333333333333.bin','SIZE_BYTES'=>128,'MIME_TYPE'=>'application/pdf','STORED_AT'=>'2026-11-12 00:00:00','DELETE_AFTER'=>null]];
        $gate=new Gate(['READ_EVIDENCE'=>['SECRETARY'],'DECIDE_DISCOUNT'=>['SECRETARY']],['5','6','7','8'],'TEST_RETENTION',
            static function()use(&$granted){return $granted;},static fn()=>throw SifException::unavailable('Synthetic unavailable bytes'));
        $args=[$db,'secretary',['SECRETARY'],$db->case['UUID_VALIDATION'],$db->case['UUID_OPERATION'],$db->case['SUBJECT_PARTY_KEY']];
        $state=$gate->administrativeState(...$args);
        affirm($state['evidence_state']===$reason&&$state['allowed_decisions']===['REJECTED'],"$type $reason preflight");
        $public=UC020bSecretaryEvidenceGate::publicResult('review-state',$state,$db->case['UUID_VALIDATION']);
        affirm($public['ok']===true&&$public['allowed_decisions']===['REJECTED'],"$type $reason real SIF state passes real INTRA gate");
        $service=new Resolution($gate);
        $approve=array_merge($args,['audit:approval:01','APPROVED',str_repeat('a',64),new DateTimeImmutable('2026-11-12T00:00:00Z')]);
        denyError($storage==='READY'?503:409,fn()=>$service->resolve(...$approve),"$type $reason approval still blocked");
        $request=array_merge($args,['audit:denial:0001',$reason,$state['evidence_state_hash'],new DateTimeImmutable('2026-11-12T00:00:00Z')]);
        $result=$service->rejectWithoutEvidence(...$request);
        $public=UC020bSecretaryEvidenceGate::publicResult('resolve-without-evidence',$result,$db->case['UUID_VALIDATION'],'REJECTED');
        affirm($public['ok']===true&&$public['status']==='REJECTED'&&$public['notification_sent']===false,"$type $reason real result passes real INTRA gate");
        $expectedWrites=$storage===null?2:3;
        affirm($result['status']==='REJECTED'&&$db->review['UUID_EVIDENCE']===null&&$db->writes===$expectedWrites,"$type $reason deliberate review writes, no fake evidence");
        affirm($storage===null?$result['retention_scheduled']===false:
            ($result['retention_scheduled']===true&&$db->proofs[0]['DELETE_AFTER']==='2027-02-12 00:00:00'),"$type $reason existing retention deadline preserved");
        affirm(Record::decode($db->case,$db->review)['reason']===$reason,"$type $reason journal authenticated");
        $repeat=$service->rejectWithoutEvidence(...$request);
        affirm($repeat['idempotency_reused']===true&&$db->writes===$expectedWrites&&!$db->inTransaction(),"$type $reason retry has no second effect");
        $changed=$request;$changed[8]=str_repeat('f',64);
        denyError(409,fn()=>$service->rejectWithoutEvidence(...$changed),"$type $reason changed snapshot retry denied");
        $granted=false;
        denyError(403,fn()=>$service->rejectWithoutEvidence(...$request),"$type $reason revoked case permission denied on retry");
    }
    // A valid proof cannot be reclassified as absent merely to bypass review.
    $db=new DenialRows($type);$db->proofs=[$proof= ['UUID_EVIDENCE'=>'33333333-3333-4333-8333-333333333333','UUID_VALIDATION'=>$db->case['UUID_VALIDATION'],'STORAGE_STATUS'=>'READY','CONTENT_HASH'=>str_repeat('a',64),'DELETED_AT'=>null,'EVIDENCE_TYPE'=>'SOCIAL_DISCOUNT_PROOF','ACCESS_CLASSIFICATION'=>'RESTRICTED','PURPOSE_CODE'=>'DISCOUNT_VALIDATION','RETENTION_POLICY_CODE'=>'TEST_RETENTION','STORAGE_REF'=>'discount-evidence/33333333-3333-4333-8333-333333333333.bin','SIZE_BYTES'=>128,'MIME_TYPE'=>'application/pdf','STORED_AT'=>'2026-11-12 00:00:00','DELETE_AFTER'=>null]];
    $gate=new Gate(['READ_EVIDENCE'=>['READER'],'DECIDE_DISCOUNT'=>['SECRETARY']],['5','6','7','8'],'TEST_RETENTION',
        static fn()=>true,static fn()=>['content_hash'=>str_repeat('a',64),'size_bytes'=>128,'mime_type'=>'application/pdf']);
    $args=[$db,'secretary',['SECRETARY'],$db->case['UUID_VALIDATION'],$db->case['UUID_OPERATION'],$db->case['SUBJECT_PARTY_KEY']];
    $ready=$gate->administrativeState(...$args);
    affirm($ready['evidence_state']==='REVIEWABLE'&&$ready['allowed_decisions']===['APPROVED','REJECTED'],"$type READY still uses evidence review");
    denyError(403,fn()=>$gate->preview(...$args),"$type DECIDE permission cannot download proof");
    $service=new Resolution($gate);
    denyError(409,fn()=>$service->rejectWithoutEvidence(...array_merge($args,['audit:validproof:01','UNAVAILABLE',$ready['evidence_state_hash'],new DateTimeImmutable('2026-11-12T00:00:00Z')])),"$type valid proof cannot use administrative denial");
    affirm($db->writes===0&&$db->review===null,"$type forbidden administrative decision has no writes");
    $db->proofs=[];$absent=$gate->administrativeState(...$args);$db->proofs=[$proof];
    denyError(409,fn()=>$service->rejectWithoutEvidence(...array_merge($args,['audit:raceproof:01','NOT_PROVIDED',$absent['evidence_state_hash'],new DateTimeImmutable('2026-11-12T00:00:00Z')])),"$type proof arriving after preflight blocks stale denial");
    $db->proofs[0]['STORAGE_STATUS']='PREPARED';
    affirm($gate->administrativeState(...$args)['allowed_decisions']===[],"$type in-progress storage cannot be denied as absent");
    $db->proofs[0]['STORAGE_STATUS']='FAILED';$db->proofs[0]['DELETE_AFTER']='2026-11-20 00:00:00';
    $failed=$gate->administrativeState(...$args);
    $service->rejectWithoutEvidence(...array_merge($args,['audit:retention:01','UNAVAILABLE',$failed['evidence_state_hash'],new DateTimeImmutable('2026-11-12T00:00:00Z')]));
    affirm($db->proofs[0]['DELETE_AFTER']==='2026-11-20 00:00:00',"$type earlier retention deadline is never prolonged");
}
echo "Administrative no-document denials: $count PASS / 0 FAIL (no real DB, storage or SMTP).\n";
