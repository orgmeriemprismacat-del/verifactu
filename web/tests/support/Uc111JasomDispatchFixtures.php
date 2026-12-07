<?php

declare(strict_types=1);
/**
 * Real #1109 inspector, CAS delivery, and dispatcher wired together against a
 * deterministic MySQL statement emulator, with an approved-context stub and
 * a PAY transport stub. NO actual MySQL, HMAC, HTTP, SMTP, or fiscal mutation.
 * Run php -n web/tests/uc111_jasom_dispatch_integrated_fake_mysqli.php
 */
if (class_exists('mysqli',false)) { fwrite(STDERR,"Requires php -n\n"); exit(2); }
if (!class_exists('mysqli',false)) {
class mysqli {
    public string $state='PENDING';
    public ?string $token=null;
    public int $attempts=0;
    public bool $changedAfterClaim=false;
    public bool $failClaim=false;
    public bool $failAck=false;
    public bool $failReview=false;
    public bool $badFingerprint=false;
    public bool $changeIntentAtAck=false;
    public bool $ackCommittedThenError=false;
    public ?string $commercialJson=null;
    public ?string $ackResource=null;
    public ?array $tariffRow=null;
    public ?array $personRow=null;
    public ?array $priceEnrollmentRow=null;
    public bool $changeCommercialAtAck=false;
    public string $sourceId='77';
    public bool $noviceApproved=false;
    public array $sql=[];
    public array $statements=[];
    public function prepare(string $sql): MockUc111Statement|false {
        if ($this->changeIntentAtAck && str_contains($sql,"SET STATUS='ACKNOWLEDGED'"))
            $this->badFingerprint=true;
        if ($this->changeCommercialAtAck && str_contains($sql,"SET STATUS='ACKNOWLEDGED'"))
            $this->commercialJson.=' changed';
        $this->sql[]=$sql;
        $stmt=new MockUc111Statement($this,$sql);
        $this->statements[]=$stmt;
        return $stmt;
    }
}
}
final class MockUc111Statement {
    public int $num_rows=1;
    public int $affected_rows=0;
    public bool $closed=false;
    public array $inputs=[];
    private array $output=[];
    private bool $fetched=false;
    public function __construct(private mysqli $db,private string $sql) {}
    public function bind_param(string $types,&...$values):bool {
        $this->inputs=['types'=>$types,'values'=>$values];return true;
    }
    public function store_result():bool {
        $this->num_rows=(str_contains($this->sql,'SELECT o.SOURCE_KIND')||$this->authorityRow()!==null)?1:0;
        return true;
    }
    public function bind_result(&...$refs):bool {
        foreach($refs as &$r)$this->output[]=&$r;
        return true;
    }
    public function execute():bool {
        if(str_contains($this->sql,"SET STATUS='PROCESSING'")) {
            $this->affected_rows=$this->db->failClaim?0:1;
            if($this->affected_rows===1){
                $this->db->state='PROCESSING';$this->db->token=$this->inputs['values'][0];$this->db->attempts++;
            }
        }elseif(str_contains($this->sql,"SET STATUS='ACKNOWLEDGED'")){
            $values=$this->inputs['values'];
            $currentFingerprint=$this->db->badFingerprint?str_repeat('b',64):hash('sha256','uc111:stage-intent:v1|77|90');
            $this->affected_rows=(!$this->db->failAck && $this->db->state==='PROCESSING'
                && $this->db->token===$values[2] && $this->db->sourceId===$values[3]
                && $currentFingerprint===$values[4]
                && (!isset($values[5]) || ($this->db->commercialJson!==null
                    && hash('sha256',$this->db->commercialJson)===$values[5])))?1:0;
            if($this->affected_rows===1){$this->db->state='ACKNOWLEDGED';$this->db->token=null;$this->db->ackResource=$values[0];}
            if($this->affected_rows===1 && $this->db->ackCommittedThenError)
                throw new RuntimeException('simulated lost ACK confirmation after commit');
        }elseif(str_contains($this->sql,"SET STATUS='REVIEW_REQUIRED'")){
            $this->affected_rows=(!$this->db->failReview && $this->db->state==='PROCESSING'
                && $this->db->token===$this->inputs['values'][2])?1:0;
            if($this->affected_rows===1){$this->db->state='REVIEW_REQUIRED';$this->db->token=null;}
        }
        return true;
    }
    public function fetch():?bool {
        if($this->fetched)return null;
        $this->fetched=true;
        if(!str_contains($this->sql,'SELECT o.SOURCE_KIND')) {
            $row=$this->authorityRow();
            if($row===null)return null;
            foreach($row as $i=>$value)$this->output[$i]=$value;
            return true;
        }
        if(str_contains($this->sql,'o.STATUS,o.ACK_RESOURCE_UUID,o.CLAIM_TOKEN')) {
            $person=$this->db->personRow??[77,90,'12345678Z','JASOM',0,0,'CURS','COMMITTED',90,'DNI','ES'];
            $price=$this->db->priceEnrollmentRow??[90,'JASOM','100.00',0,2026,'10'];
            $row=['INSCRIPCIO',$this->db->sourceId,'NOVICE_JASOM_STAGE_REQUESTED',
                $this->db->state,$this->db->ackResource,$this->db->token,
                hash('sha256','uc111:stage-intent:v1|77|90'),$this->db->attempts,
                'JASOM',90,0,'CURS','COMMITTED',90,
                $person[2],$person[9],$person[10],'Offline','Fixture',0,$price[4],$price[5],
                $price[2],$price[3],1,0,$this->db->commercialJson];
            foreach($row as $i=>$value)$this->output[$i]=$value;
            return true;
        }
        $idpag=($this->db->changedAfterClaim&&$this->db->state==='PROCESSING')?91:90;
        $digest=hash('sha256','uc111:stage-intent:v1|77|90');
        if($this->db->badFingerprint)$digest=str_repeat('b',64);
        $row=[
            'INSCRIPCIO',$this->db->sourceId,'NOVICE_JASOM_STAGE_REQUESTED',$digest,
            $this->db->state,$this->db->token,null,$this->db->attempts,
            'JASOM',$idpag,'0',$this->db->noviceApproved?1:0,
            'CURS','COMMITTED',90,
        ];
        foreach($row as $i=>$value)$this->output[$i]=$value;
        return true;
    }
    private function authorityRow():?array {
        if(str_contains($this->sql,'SELECT IMPORT, DATAI, DATAF FROM preu'))return $this->db->tariffRow;
        if(str_contains($this->sql,'SELECT i.ID,i.IDPAG,i.DNI'))return $this->db->personRow;
        if(str_contains($this->sql,'SELECT o.SOURCE_ID,o.SNAPSHOT_SHA256,o.SOURCE_SNAPSHOT_JSON')
            && $this->db->priceEnrollmentRow!==null) {
            return [$this->db->sourceId,hash('sha256','uc111:stage-intent:v1|77|90'),
                $this->db->commercialJson,...$this->db->priceEnrollmentRow];
        }
        return null;
    }
    public function close():void {$this->closed=true;}
}
// The real transaction guard has its own fixture against the actual class.
// The coordinator fixture injects failures at each of its four boundaries.
final class Uc111JasomStageSessionGuard {
    public static int $checks=0;
    public static int $failAt=0;
    public static int $failFrom=0;
    public static function assertOutsideTransaction(mysqli $db):void {
        ++self::$checks;
        if (self::$checks===self::$failAt || (self::$failFrom>0 && self::$checks>=self::$failFrom))
            throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNTRUSTED',503);
    }
}
// Deterministic witness of persisted academic facts; real SQL reader is
// independently covered by uc111_jasom_enrollment_facts_fake_mysqli.php.
final class Uc111JasomEnrollmentFacts {
    public static int $reads=0;
    public static int $changeAt=0;
    public static function witness(mysqli $db,int $id):array {
        ++self::$reads;
        return ['sha256'=>self::$reads===self::$changeAt
            ?str_repeat('b',64):str_repeat('a',64),'idpag'=>90];
    }
}
require dirname(__DIR__,2).'/app/inc/Uc111JasomStageDispatchCoordinator.php';
function sortAll(mixed $v):mixed {
    if(!is_array($v))return $v;
    if(array_is_list($v))return array_map('sortAll',$v);
    ksort($v,SORT_STRING);foreach($v as $k=>$value)$v[$k]=sortAll($value);return $v;
}
function trusted(int $id,int $idpag,string $eventFingerprint):array {
    $price=[
        'gross_amount'=>'100.00','discount_amount'=>'10.00','net_amount'=>'90.00',
        'price_rule_version'=>'JASOM_SYNTHETIC_OFFLINE_V1',
        'tax_snapshot'=>['regime'=>'EXEMPT','fiscal_authority'=>'OFFLINE_NOT_APPROVED'],
        'price_source_ref'=>'FROZEN:OFFLINE:77',
        'fiscal_verification_sha256'=>hash('sha256','offline-only'),
    ];
    $price['frozen_snapshot_sha256']=hash('sha256','uc111:approved-fiscal-snapshot:v1|'.json_encode(sortAll($price),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    return [
        'enrollment_id'=>$id,'idpag'=>$idpag,'event_fingerprint'=>$eventFingerprint,
        'person'=>[
            'authority'=>'VERIFIED_PERSON_DIRECTORY','party_key'=>'person:verified-172',
            'person_ref'=>'directory:PERSON-172',
            'verification_sha256'=>hash('sha256','synthetic registry proof'),
        ],'price'=>$price,
    ];
}
final class TrustedContextFake implements Uc111JasomStageTrustedContextSource {
    public int $calls=0;
    public bool $unavailable=false;
    public bool $changeSecond=false;
    public bool $changeThird=false;
    public ?array $personOverride=null;
    public ?string $priceSourceRefOverride=null;
    public function resolve(mysqli $db,int $enrollmentId,int $idpag,string $eventFingerprint):array {
        ++$this->calls;
        if($this->unavailable)throw new RuntimeException('no authority');
        $ctx=trusted($enrollmentId,$idpag,$eventFingerprint);
        if($this->personOverride!==null)$ctx['person']=$this->personOverride;
        if($this->priceSourceRefOverride!==null) {
            $ctx['price']['price_source_ref']=$this->priceSourceRefOverride;
            $snapshot=$ctx['price'];unset($snapshot['frozen_snapshot_sha256']);
            $ctx['price']['frozen_snapshot_sha256']=hash('sha256','uc111:approved-fiscal-snapshot:v1|'
                .json_encode(sortAll($snapshot),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        }
        if($this->changeSecond&&$this->calls===2)$ctx['person']['party_key']='person:verified-but-different';
        if($this->changeThird&&$this->calls===3)$ctx['person']['party_key']='person:verified-but-different';
        return $ctx;
    }
}
final class StageClientFake {
    public int $calls=0;
    public bool $timeout=false;
    public bool $untrusted=false;
    public bool $changeSourceAfterPay=false;
    public ?mysqli $dbForMutation=null;
    public function stageCommitted(int $id,string $person,array $price):array {
        ++$this->calls;
        if($this->timeout)throw new RuntimeException('HTTP outcome unknown');
        if($this->untrusted)return ['status'=>'FAILED'];
        if($id!==77||$person!=='person:verified-172')throw new RuntimeException('unexpected caller');
        if($this->changeSourceAfterPay && $this->dbForMutation!==null) {
            $this->dbForMutation->noviceApproved=true;
        }
        return [
            'uuid_operation'=>'a981d09c-f820-4f54-93aa-e33a17ab2013',
            'uuid_validation'=>'a981d09c-f820-4f54-93aa-e33a17ab2014',
            'status'=>'PENDING_VALIDATION','idempotency_reused'=>false,
        ];
    }
}
function resetRun():void {putenv('SIF_ENV=test');putenv('UC111_STAGE_OUTBOX_DISPATCH_ENABLED=1');putenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=1');Uc111JasomStageSessionGuard::$checks=0;Uc111JasomStageSessionGuard::$failAt=0;Uc111JasomStageSessionGuard::$failFrom=0;Uc111JasomEnrollmentFacts::$reads=0;Uc111JasomEnrollmentFacts::$changeAt=0;}
