<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class LateDiscountPayerContext
    {
        public static function token(string $s,int $max=100):void{
            if(preg_match('/^[A-Za-z0-9._:-]{8,'.$max.'}$/D',$s)!==1)throw new \InvalidArgumentException('token');
        }
        public static function uuid(mixed $s):string{
            if(!is_string($s)||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$s)!==1)throw new \InvalidArgumentException('uuid');
            return $s;
        }
    }
    final class LateDiscountPayerConsentStore
    {
        public const TERMS_VERSION='UC090_PAYER_CHOICE_V1';
        public const TERMS='Escullo expressament la devolució al pagador original o el saldo a favor del titular. Això no acredita cap moviment de diners.';
    }
    final class LateDiscountPayerIdentity
    {
        public function __construct(private string $payer,private string $binding='test-identity-001'){}
        public function lockCurrent(\PDO $db):array{return ['verified'=>true];}
        public function assertControlsPayerKey(string $payer):void{
            if($payer!==$this->payer)throw new \DomainException('foreign payer');
        }
        public function bindingId():string{return $this->binding;}
        public function fingerprint():string{return str_repeat('d',64);}
        public function actorId():string{return 'UC090.TEST.PAYER';}
    }
    final class DiscountEvidencePrivateStorage
    {
        public bool $valid=true;
        public function verifyPrivate(string $ref,string $hash,int $size):array {
            if(!$this->valid||$ref!=='discount-evidence/11111111-1111-4111-8111-111111111111.bin'
                ||$hash!==str_repeat('e',64)||$size!==32)throw new \DomainException('private file invalid');
            return [];
        }
    }
    final class LateDiscountFamilyPayerLiveSourceGuard
    {
        public static bool $valid=true;
        public function assert(\PDO $db,int $idInsc,array $slice):void {
            $this->inspect($db,$idInsc,$slice);
        }
        public function inspect(\PDO $db,int $idInsc,array $slice):array {
            if(!self::$valid || $idInsc!==71
                ||($slice['candidate_cents']??null)!==1300){
                throw new \DomainException('UC090 live source no longer authorized.');
            }
            return ['status'=>'FAMILY_ORIGINAL_PAYER_LOTS_LOCKED_VERIFIED',
                'source_scope_fingerprint'=>str_repeat('f',64),
                'candidate_cents'=>1300,
                'financial_effect_authorized'=>false,
                'settlement_ready'=>false];
        }
    }
    final class LateDiscountFamilyPayerLotReservationJournal
    {
        public bool $valid=true;
        public function verify(\PDO $db,array $intake,string $approval,array $allocation):void {
            if(!$this->valid || ($intake['request_id']??null)!=='22222222-2222-4222-8222-222222222222'
                ||$approval!=='UC090-GRANT-12345')throw new \DomainException('reserved family lot missing');
        }
    }
    require_once __DIR__.'/../../src/Service/LateDiscountFamilyData.php';
    require_once __DIR__.'/../../src/Service/LateDiscountFamilyPayerSlicePolicy.php';
    require_once __DIR__.'/../../src/Service/LateDiscountFamilyPayerChoiceJournal.php';
}
namespace {
    use Prisma\Sif\Service\LateDiscountFamilyData;
    use Prisma\Sif\Service\LateDiscountFamilyPayerSlicePolicy;
    use Prisma\Sif\Service\LateDiscountFamilyPayerChoiceJournal;
    use Prisma\Sif\Service\LateDiscountPayerIdentity;
    use Prisma\Sif\Service\DiscountEvidencePrivateStorage;

    final class ConsentStatement extends \PDOStatement
    {
        private int $affected=0;
        private array $rows=[];
        public function __construct(private ConsentDb $db,private string $sql){}
        public function execute(?array $params=null):bool {
            $params??=[];$this->affected=0;
            if(str_contains($this->sql,'SELECT UTC_TIMESTAMP(6)')){
                $this->rows=[['NOW_UTC'=>$this->db->now]];return true;
            }
            if(str_starts_with($this->sql,'SELECT * FROM uc090_family_payer_case')){
                $this->rows=isset($this->db->cases[$params[0]])?[$this->db->cases[$params[0]]]:[];
                return true;
            }
            if(str_starts_with($this->sql,'SELECT * FROM uc090_family_payer_consent')){
                $this->rows=isset($this->db->consents[$params[0]])?[$this->db->consents[$params[0]]]:[];
                return true;
            }
            if(str_starts_with($this->sql,'SELECT REQUEST_ID,APPROVAL_ID,ID_INSC,STATUS,ALLOCATION_JSON')){
                $this->rows=isset($this->db->family[$params[0]])?[$this->db->family[$params[0]]]:[];
                return true;
            }
            if(str_starts_with($this->sql,'INSERT INTO uc090_family_payer_case')){
                [$case,$request,$approval,$id,$payer,$binding,$source,$parent,$slice,$amount,$json,$hash,$expires]=$params;
                if(isset($this->db->cases[$case]))return false;
                $this->db->cases[$case]=['CASE_ID'=>$case,'REQUEST_ID'=>$request,
                    'APPROVAL_ID'=>$approval,'ID_INSC'=>$id,'PAYER_PARTY_KEY'=>$payer,
                    'IDENTITY_BINDING_ID'=>$binding,'SOURCE_FINGERPRINT'=>$source,
                    'PARENT_ALLOCATION_HASH'=>$parent,'PAYER_SLICE_HASH'=>$slice,
                    'AMOUNT_CENTS'=>$amount,'SNAPSHOT_JSON'=>$json,'SNAPSHOT_HASH'=>$hash,
                    'EXPIRES_AT'=>$expires,'STATUS'=>'AWAITING_CHOICE'];
                $this->affected=1;return true;
            }
            if(str_starts_with($this->sql,'INSERT INTO uc090_family_payer_consent')){
                [$case,$request,$actor,$binding,$option,$source,$amount,$json,$hash]=$params;
                if(isset($this->db->consents[$case]))return false;
                $this->db->consents[$case]=[
                    'CASE_ID'=>$case,'REQUEST_ID'=>$request,'ACTOR_ID'=>$actor,
                    'IDENTITY_BINDING_ID'=>$binding,'CHOICE_OPTION'=>$option,
                    'SOURCE_FINGERPRINT'=>$source,'AMOUNT_CENTS'=>$amount,
                    'EVIDENCE_JSON'=>$json,'EVIDENCE_HASH'=>$hash];
                $this->affected=1;return true;
            }
            if(str_starts_with($this->sql,'UPDATE uc090_family_payer_case')){
                $r=$this->db->cases[$params[0]]??null;
                if($r===null||$r['STATUS']!=='AWAITING_CHOICE'
                    ||$r['SNAPSHOT_HASH']!==$params[1])return false;
                $this->db->cases[$params[0]]['STATUS']='CHOICE_RECORDED_PENDING_SETTLEMENT';
                $this->affected=1;return true;
            }
            throw new \RuntimeException('unexpected SQL '.$this->sql);
        }
        public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
        public function rowCount():int{return $this->affected;}
    }
    final class ConsentDb extends \PDO {
        public array $cases=[];public array $family=[];public array $consents=[];
        public string $now='2026-10-28 12:33:00.000000';
        public function __construct(){}
        public function inTransaction():bool{return true;}
        public function prepare(string $sql,array $options=[]):\PDOStatement|false{
            return new ConsentStatement($this,$sql);
        }
    }

    $pass=0;
    $ok=static function(bool $condition,string $label)use(&$pass):void {
        if(!$condition)throw new \RuntimeException('UC090 family consent '.$label);
        ++$pass;
    };
    $reject=static function(\Closure $call,string $label)use($ok):void{
        try{$call();}catch(\DomainException|\InvalidArgumentException $error){
            $ok(true,$label);return;
        }
        throw new \RuntimeException('Expected family choice rejection '.$label);
    };
    putenv('SIF_ENV=development');
    putenv('SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED=1');
    $owner='verified-receipt-'.str_repeat('a',64);
    $source=str_repeat('c',64);
    $request='22222222-2222-4222-8222-222222222222';
    $approval='UC090-GRANT-12345';
    $lot=['uuid_movement'=>'33333333-3333-4333-8333-333333333333',
        'line_ref'=>'F1:101','payer_party_key'=>$owner,'return_cents'=>1300];
    $allocation=[
        'status'=>'FAMILY_OWNER_ALLOCATION_PRIVATE_REVIEW_REQUIRED',
        'case_id'=>$approval,'source_fingerprint'=>$source,
        'allocation_fingerprint'=>LateDiscountFamilyData::digest(['source'=>$source,'lots'=>[$lot]]),
        'total_candidate_surplus_cents'=>1300,
        'by_payer_candidate_cents'=>[$owner=>1300],
        'selected_fund_lots'=>[$lot],
        'owner_legal_review_confirmed'=>false,'payer_consent_verified'=>false,
        'financial_effect_authorized'=>false
    ];
    $db=new ConsentDb();
    $db->family[$request]=[
        'REQUEST_ID'=>$request,'APPROVAL_ID'=>$approval,'ID_INSC'=>71,
        'STATUS'=>'FAMILY_OWNER_REVIEW_REQUIRED',
        'ALLOCATION_JSON'=>LateDiscountFamilyData::json($allocation),
        'ALLOCATION_HASH'=>$allocation['allocation_fingerprint'],
        'CUSTODY_HASH'=>hash('sha256',LateDiscountFamilyData::json($allocation))
    ];
    $slice=(new LateDiscountFamilyPayerSlicePolicy())->preview($allocation,$owner);
    $identity=new LateDiscountPayerIdentity($owner);
    $storage=new DiscountEvidencePrivateStorage();
    $journal=new LateDiscountFamilyPayerChoiceJournal();
    $evidence=['evidence_ref'=>'discount-evidence/11111111-1111-4111-8111-111111111111.bin',
        'evidence_hash'=>str_repeat('e',64),'evidence_size'=>32,
        'ttl_seconds'=>3600,
        'review_statement'=>'Secretaria ha contrastat la representacio documental original.'];
    $intake=['request_id'=>$request,'id_insc'=>71];
    $opened=$journal->open($db,$intake,$approval,$slice,$identity,$storage,
        $evidence,'secretary.staff');
    $ok($opened['status']==='AWAITING_CHOICE','mandate opened');
    $ok($opened['payer_consent_verified']===false,'no staff consent');
    $ok($opened['financial_effect_authorized']===false,'no bank or credit');
    $ok(count($db->cases)===1,'one case per owner');
    $caseSnapshot=json_decode($db->cases[$opened['case_id']]['SNAPSHOT_JSON'],true,
        20,JSON_THROW_ON_ERROR);
    $ok(($caseSnapshot['locked_fund_scope_hash']??null)===str_repeat('f',64),
        'family mandate freezes independently verified original lot fingerprint');
    $ok($journal->open($db,$intake,$approval,$slice,$identity,$storage,
        $evidence,'secretary.staff')['reused']===true,'same proof replay');
    $view=$journal->view($db,$opened['case_id'],$identity,$storage);
    $ok($view['choice']===null,'no default payer choice');
    $ok(strlen($view['view_fingerprint'])===64,'immutable customer preview fingerprint');
    $deny(fn()=>$journal->choose($db,$opened['case_id'],$identity,$storage,
        '44444444-4444-4444-8444-444444444444','REFUND',str_repeat('f',64),
        'UC090_PAYER_CHOICE_V1','55555555-5555-4555-8555-555555555555'),
        'stale fingerprint rejected');
    $originalEvidence=$db->consents[$opened['case_id']];
    $mutated=json_decode($originalEvidence['EVIDENCE_JSON'],true,16,JSON_THROW_ON_ERROR);
    $mutated['mandate_snapshot_hash']=str_repeat('0',64);
    $newEvidence=json_encode($mutated,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES
        |JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
    $db->consents[$opened['case_id']]['EVIDENCE_JSON']=$newEvidence;
    $db->consents[$opened['case_id']]['EVIDENCE_HASH']=hash('sha256',$newEvidence);
    $reject(fn()=>$journal->view($db,$opened['case_id'],$identity,$storage),
        'even rehashed private choice cannot detach from original mandate');
    $db->consents[$opened['case_id']]=$originalEvidence;
    \Prisma\Sif\Service\LateDiscountFamilyPayerLiveSourceGuard::$valid=false;
    $reject(fn()=>$journal->view($db,$opened['case_id'],$identity,$storage),
        'spent or reversed original lot blocks pending consent');
    \Prisma\Sif\Service\LateDiscountFamilyPayerLiveSourceGuard::$valid=true;
    $chosen=$journal->choose($db,$opened['case_id'],$identity,$storage,
        '44444444-4444-4444-8444-444444444444','CREDIT_BALANCE',
        $view['view_fingerprint'],'UC090_PAYER_CHOICE_V1',
        '55555555-5555-4555-8555-555555555555');
    $ok($chosen['status']==='CHOICE_RECORDED_PENDING_SETTLEMENT','explicit choice recorded');
    $ok($chosen['financial_effect_authorized']===false,'chosen amount does not create money');
    $ok(count($db->consents)===1,'single immutable consent');
    $ok($journal->view($db,$opened['case_id'],$identity,$storage)['choice']==='CREDIT_BALANCE',
        'recorded choice visible to original payer');
    \Prisma\Sif\Service\LateDiscountFamilyPayerLiveSourceGuard::$valid=false;
    $ok($journal->view($db,$opened['case_id'],$identity,$storage)['choice']==='CREDIT_BALANCE',
        'historical consent remains readable after legitimate fund consumption');
    \Prisma\Sif\Service\LateDiscountFamilyPayerLiveSourceGuard::$valid=true;
    $ok($journal->choose($db,$opened['case_id'],$identity,$storage,
        '44444444-4444-4444-8444-444444444444','CREDIT_BALANCE',
        $view['view_fingerprint'],'UC090_PAYER_CHOICE_V1',
        '55555555-5555-4555-8555-555555555555')['reused']===true,
        'same request idempotent');
    $reject(fn()=>$journal->choose($db,$opened['case_id'],$identity,$storage,
        '44444444-4444-4444-8444-444444444444','REFUND',
        $view['view_fingerprint'],'UC090_PAYER_CHOICE_V1',
        '55555555-5555-4555-8555-555555555555'),'contradictory option rejected');
    $reject(fn()=>$journal->choose($db,$opened['case_id'],$identity,$storage,
        '66666666-6666-4666-8666-666666666666','CREDIT_BALANCE',
        $view['view_fingerprint'],'UC090_PAYER_CHOICE_V1',
        '55555555-5555-4555-8555-555555555555'),'changed request id rejected');
    $other=new LateDiscountPayerIdentity('verified-receipt-'.str_repeat('b',64));
    $reject(fn()=>$journal->view($db,$opened['case_id'],$other,$storage),
        'another payer cannot view private case');
    $storage->valid=false;
    $reject(fn()=>$journal->view($db,$opened['case_id'],$identity,$storage),
        'removed or altered private mandate denied');
    $storage->valid=true;
    $db->family[$request]['CUSTODY_HASH']=str_repeat('f',64);
    $reject(fn()=>$journal->view($db,$opened['case_id'],$identity,$storage),
        'mutated family allocation denied');
    $db->family[$request]['CUSTODY_HASH']=hash('sha256',LateDiscountFamilyData::json($allocation));
    $db->now='2026-11-01 12:33:00.000000';
    $reject(fn()=>$journal->view($db,$opened['case_id'],$identity,$storage),
        'expired mandate denied');
    echo "$pass PASS / 0 FAIL\n";
}
