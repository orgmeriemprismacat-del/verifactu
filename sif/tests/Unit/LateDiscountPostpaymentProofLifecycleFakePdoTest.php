<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    /** Test double with real file hashes, size checks and MIME sniffing. */
    final class DiscountEvidencePrivateStorage {
        public function __construct(private string $root) {}
        public function inspectSource(string $file):array {
            if (!is_file($file) || is_link($file)) throw new \DomainException('No source file');
            $bytes=file_get_contents($file);$mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            if(strlen($bytes)<1||strlen($bytes)>2097152||!in_array($mime,['image/png','image/jpeg','application/pdf'],true))
                throw new \DomainException('Unsupported file');
            return ['content_hash'=>hash('sha256',$bytes),'mime_type'=>$mime,'size_bytes'=>strlen($bytes)];
        }
        public function putVerified(string $file,string $ref,string $hash,int $size):array {
            $this->inspectSource($file);
            $target=$this->root.'/'.$ref;
            if (!is_file($target)) {copy($file,$target);chmod($target,0600);}
            $this->verifyPrivate($ref,$hash,$size);
            return ['storage_ref'=>$ref,'content_hash'=>$hash,'size_bytes'=>$size];
        }
        public function verifyPrivate(string $ref,string $hash,int $size):array {
            $file=$this->root.'/'.$ref;
            if(is_link($file)||!is_file($file))throw new \DomainException('Private object missing');
            $meta=$this->inspectSource($file);
            if($meta['content_hash']!==$hash||$meta['size_bytes']!==$size)
                throw new \DomainException('Private bytes changed');
            return ['storage_ref'=>$ref]+$meta;
        }
        public function readVerified(string $ref,string $hash,int $size):array {
            $meta=$this->verifyPrivate($ref,$hash,$size);
            return ['bytes'=>file_get_contents($this->root.'/'.$ref)]+$meta;
        }
    }
    final class LateDiscountPostpaymentRequestEvidenceReader {
        public function inspect(\PDO $db,string $request,int $id,string $pay):array {
            $i=$GLOBALS['UC090_INTAKE'];
            if($request!==$i['request_id']||$id!==$i['id_insc']||$pay!==$i['uuid_payment'])
                throw new \DomainException('Foreign case');
            return $i;
        }
    }
    final class LateDiscountPostpaymentRuleRegistryReader {
        public function inspect(\PDO $db,array $intake):array{return $GLOBALS['UC090_RULE'];}
    }
    final class LateDiscountPostpaymentOriginalInvoiceQuoteReader {
        public function inspect(\PDO $db,array $intake):array{return $GLOBALS['UC090_ORIGINAL'];}
    }
    final class LateDiscountPostpaymentPriceAuthorizationJournal {
        public function readForPreparation(\PDO $db,array $intake,array $rule,array $original,string $actor):array {
            if($GLOBALS['UC090_NO_PRICE'])throw new \DomainException('Price not approved');
            if($actor!=='pricing-reviewer')throw new \DomainException('Different price authority');
            return [
                'origin'=>'AUTHORIZED_CASE_PRICE_DECISION',
                'original_quote_hash'=>$original['original_quote_hash'],
                'after_net_cents'=>8000,'approved_at'=>'2026-10-26 13:00:00',
            ];
        }
    }
}
namespace {
require_once __DIR__.'/../../src/Exception/SifException.php';
require_once __DIR__.'/../../src/Repository/EnrollmentPaymentFlowLockRepository.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentCaseAccess.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentApprovedPriceReader.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentProofUploadService.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentProofCaseJournal.php';

use Prisma\Sif\Service\DiscountEvidencePrivateStorage;
use Prisma\Sif\Service\LateDiscountPostpaymentProofUploadService;
use Prisma\Sif\Service\LateDiscountPostpaymentProofCaseJournal;
use Prisma\Sif\Service\LateDiscountPostpaymentPriceAuthorizationJournal;

final class Uc090ProofPdo extends \PDO {
    public bool $active=false;
    public array $upload=[];
    public array $attachment=[];
    public array $review=[];
    public array $grants=['UC090_ATTACH_PROOF'=>true,'UC090_REVIEW_PROOF'=>true];
    public bool $failFinalize=false;
    public int $lockCount=0;
    public int $commits=0;
    public int $rollbacks=0;
    private array $saved=[];
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{
        if($this->active)throw new \LogicException('Unexpected nested DB tx');
        $this->active=true;
        $this->saved=[$this->upload,$this->attachment,$this->review];
        return true;
    }
    public function commit():bool{if(!$this->active)throw new \LogicException('No DB transaction');$this->active=false;++$this->commits;return true;}
    public function rollBack():bool{
        [$this->upload,$this->attachment,$this->review]=$this->saved;
        $this->active=false;++$this->rollbacks;return true;
    }
    public function prepare(string $sql,array $options=[]):\PDOStatement|false{return new Uc090ProofStmt($this,$sql);}
}
final class Uc090ProofStmt extends \PDOStatement {
    private array $rows=[];
    private int $affected=0;
    public function __construct(private Uc090ProofPdo $db,private string $sql) {}
    public function execute(?array $args=null):bool {
        $this->rows=[];$this->affected=0;
        if(str_contains($this->sql,'INSERT IGNORE INTO enrollment_payment_flow_lock')){
            if($args!==['INSCRIPCIO',42])throw new \RuntimeException('Wrong lock scope');
        }elseif(str_contains($this->sql,'FROM enrollment_payment_flow_lock')){
            if($args!==['INSCRIPCIO',42])throw new \RuntimeException('Wrong flow row');
            ++$this->db->lockCount;$this->rows=[['SOURCE_ID'=>'42']];
        }elseif(str_contains($this->sql,'FROM uc090_postpayment_request')){
            $i=$GLOBALS['UC090_INTAKE'];
            $this->rows=[['REQUEST_ID'=>$i['request_id'],'SOURCE_REF'=>$i['source_ref'],
                'SOURCE_HASH'=>$i['source_fingerprint'],'ID_INSC'=>'42','UUID_PAYMENT'=>$i['uuid_payment'],
                'REQUESTED_DISCOUNT_TYPE'=>'5','STATUS'=>'PENDING_COMMERCIAL_REVIEW']];
        }elseif(str_contains($this->sql,'FROM uc090_postpayment_reviewer_grant')){
            $action=$args[2];
            if(($this->db->grants[$action]??false) && ($args[1]??null)==='pricing-reviewer'){
                $this->rows=[['REQUEST_ID'=>$args[0],'ACTOR_ID'=>$args[1],
                    'ACTION_CODE'=>$action,'GRANTED_BY'=>'direction']];
            }
        }elseif(str_contains($this->sql,'SELECT * FROM uc090_postpayment_proof_upload')){
            $this->rows=$this->db->upload===[]?[]:[$this->db->upload];
        }elseif(str_contains($this->sql,'SELECT * FROM uc090_postpayment_proof_attachment')){
            $this->rows=$this->db->attachment===[]?[]:[$this->db->attachment];
        }elseif(str_contains($this->sql,'SELECT * FROM uc090_postpayment_proof_decision')){
            $this->rows=$this->db->review===[]?[]:[$this->db->review];
        }elseif(str_contains($this->sql,'INSERT INTO uc090_postpayment_proof_upload')){
            if($this->db->upload!==[])return false;
            [$request,$uuid,$id,$payment,$type,$source,$ref,$hash,$size,$mime,$actor,$digest]=$args;
            $this->db->upload=['REQUEST_ID'=>$request,'UPLOAD_ID'=>$uuid,'ID_INSC'=>(string)$id,
                'UUID_PAYMENT'=>$payment,'DISCOUNT_TYPE'=>(string)$type,
                'INTAKE_SOURCE_HASH'=>$source,'EVIDENCE_REF'=>$ref,'EVIDENCE_HASH'=>$hash,
                'EVIDENCE_SIZE_BYTES'=>(string)$size,'EVIDENCE_MIME'=>$mime,'UPLOADED_BY'=>$actor,
                'STATUS'=>'PREPARED','SNAPSHOT_HASH'=>$digest];
            $this->affected=1;
        }elseif(str_contains($this->sql,'UPDATE uc090_postpayment_proof_upload SET STATUS')){
            if($this->db->failFinalize)return false;
            if($this->db->upload['STATUS']==='PREPARED'){$this->db->upload['STATUS']='READY';$this->affected=1;}
        }elseif(str_contains($this->sql,'INSERT INTO uc090_postpayment_proof_attachment')){
            if($this->db->attachment!==[])return false;
            [$request,$id,$payment,$type,$source,$ref,$hash,$size,$mime,$actor,$state,$digest]=$args;
            $this->db->attachment=['REQUEST_ID'=>$request,'ID_INSC'=>(string)$id,
                'UUID_PAYMENT'=>$payment,'DISCOUNT_TYPE'=>(string)$type,
                'INTAKE_SOURCE_HASH'=>$source,'EVIDENCE_REF'=>$ref,'EVIDENCE_HASH'=>$hash,
                'EVIDENCE_SIZE_BYTES'=>(string)$size,'EVIDENCE_MIME'=>$mime,
                'ATTACHED_BY'=>$actor,'STATUS'=>$state,'SNAPSHOT_HASH'=>$digest];
            $this->affected=1;
        }elseif(str_contains($this->sql,'INSERT INTO uc090_postpayment_proof_decision')){
            if($this->db->review!==[])return false;
            [$request,$id,$type,$rule,$version,$source,$attachHash,$priceHash,$originalHash,
                $actor,$when,$reason,$evidenceHash,$state,$digest]=$args;
            $this->db->review=['REQUEST_ID'=>$request,'ID_INSC'=>(string)$id,'DISCOUNT_TYPE'=>(string)$type,
                'RULE_REF'=>$rule,'RULE_VERSION'=>$version,'INTAKE_SOURCE_HASH'=>$source,
                'ATTACHMENT_HASH'=>$attachHash,'APPROVED_PRICE_HASH'=>$priceHash,
                'ORIGINAL_QUOTE_HASH'=>$originalHash,'REVIEWER_ID'=>$actor,
                'REVIEWED_AT'=>$when,'REASON_CODE'=>$reason,'EVIDENCE_HASH'=>$evidenceHash,
                'STATUS'=>$state,'SNAPSHOT_HASH'=>$digest];
            $this->affected=1;
        }else throw new \RuntimeException('Unexpected SQL: '.$this->sql);
        return true;
    }
    public function fetchColumn(int $column=0):mixed{return $this->rows[0]['SOURCE_ID']??false;}
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function rowCount():int{return $this->affected;}
}

$pass=0;
$check=static function(bool $v,string $label)use(&$pass):void{
    if(!$v)throw new \RuntimeException('UC090 proof flow FAIL: '.$label);
    ++$pass;
};
$deny=static function(callable $do,string $label)use($check):void{
    try{$do();}catch(\DomainException|\InvalidArgumentException|\LogicException|\RuntimeException $e){$check(true,$label);return;}
    throw new \RuntimeException('UC090 proof expected rejection: '.$label);
};
$request='44444444-4444-4444-8444-444444444444';
$payment='11111111-1111-4111-8111-111111111111';
$uploadId='66666666-6666-4666-8666-666666666666';
$ref='discount-evidence/'.$uploadId.'.bin';
$originalHash=str_repeat('b',64);
$GLOBALS['UC090_INTAKE']=[
    'request_id'=>$request,'source_ref'=>'UC090.REQUEST.'.hash('sha256','42|5'),
    'source_fingerprint'=>str_repeat('a',64),'id_insc'=>42,
    'uuid_payment'=>$payment,'requested_discount_type'=>5,
    'status'=>'PENDING_COMMERCIAL_REVIEW',
    'snapshot'=>['charge_at'=>'2026-10-26 12:00:00'],
];
$GLOBALS['UC090_RULE']=[
    'rule_ref'=>'DOC-RULE-5','rule_version'=>'v1','max_retroactive_days'=>90,
    'allows_stacking'=>true,
];
$GLOBALS['UC090_ORIGINAL']=['before_net_cents'=>10000,'original_quote_hash'=>$originalHash];
$GLOBALS['UC090_NO_PRICE']=false;
$actor=['actor_id'=>'pricing-reviewer','roles'=>['PRICE_ATTACH','PRICE_REVIEW']];
$storageRoot=sys_get_temp_dir().'/uc090-proof-flow-'.bin2hex(random_bytes(6));
mkdir($storageRoot,0700);mkdir($storageRoot.'/discount-evidence',0700);
$local=$storageRoot.'/input.png';
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScL/nwAAAABJRU5ErkJggg==',true);
file_put_contents($local,$png);chmod($local,0600);
$sha=hash('sha256',$png);$size=strlen($png);
$db=new Uc090ProofPdo();
$storage=new DiscountEvidencePrivateStorage($storageRoot);
$uploader=new LateDiscountPostpaymentProofUploadService($storage,['PRICE_ATTACH']);
$journal=new LateDiscountPostpaymentProofCaseJournal($storage,['PRICE_ATTACH'],['PRICE_REVIEW'],
    new LateDiscountPostpaymentPriceAuthorizationJournal());
$upload=static fn()=> $uploader->upload($db,$actor,$request,42,$payment,$uploadId,$local);
$wrap=static function(callable $fn)use($db){$db->beginTransaction();try{$result=$fn();$db->commit();return $result;}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}};
try {
    $deny(fn()=> $wrap(fn()=> $journal->attachUploaded($db,$actor,$request,42,$payment)),
        'never attach without ready upload');
    $db->grants['UC090_ATTACH_PROOF']=false;
    $deny($upload,'no upload without specific attach grant');
    $db->grants['UC090_ATTACH_PROOF']=true;
    $db->failFinalize=true;
    $deny($upload,'failed ready phase does not confirm upload');
    $check($db->upload['STATUS']==='PREPARED','prepared survives failed finalization');
    $check(is_file($storageRoot.'/'.$ref),'private file survives phase 2 DB failure');
    $db->failFinalize=false;
    $first=$upload();
    $check($first['status']==='PRIVATE_UPLOAD_READY_PENDING_ATTACHMENT','two-phase upload ready');
    $check($db->upload['STATUS']==='READY','ready intent durable');
    $check($first['reused']===false,'prepared recovered safely');
    $again=$upload();
    $check($again['reused']===true,'idempotent private upload replay');
    file_put_contents($local,'tampered');
    $deny($upload,'same upload UUID rejects different bytes');
    file_put_contents($local,$png);chmod($local,0600);
    $db->grants['UC090_ATTACH_PROOF']=false;
    $deny(fn()=> $wrap(fn()=> $journal->attachUploaded($db,$actor,$request,42,$payment)),
        'attach requires current independent grant');
    $db->grants['UC090_ATTACH_PROOF']=true;
    $attached=$wrap(fn()=> $journal->attachUploaded($db,$actor,$request,42,$payment));
    $check($attached['status']==='PROOF_ATTACHED_PENDING_REVIEW','attached but not approved');
    $check($attached['commercial_grant_recorded']===false,'no implicit commercial approval');
    $check($wrap(fn()=> $journal->attachUploaded($db,$actor,$request,42,$payment))['reused']===true,
        'attachment idempotent');
    $db->grants['UC090_REVIEW_PROOF']=false;
    $deny(fn()=> $wrap(fn()=> $journal->preview($db,$actor,$request,42,$payment)),
        'review preview needs distinct REVIEW_PROOF grant');
    $db->grants['UC090_REVIEW_PROOF']=true;
    $preview=$wrap(fn()=> $journal->preview($db,$actor,$request,42,$payment));
    $check($preview['content_hash']===$sha,'review metadata follows physical file SHA');
    $check(!isset($preview['evidence_ref'])&&!isset($preview['bytes']),
        'metadata preview reveals no file path or bytes');
    $data=$wrap(fn()=> $journal->readForDelivery($db,$actor,$request,42,$payment));
    $check(hash('sha256',$data['bytes'])===$sha,'authorized reviewer receives matching bytes');
    $check($data['mime_type']==='image/png','verified MIME delivered');
    $date=new \DateTimeImmutable('2026-10-27 02:30:00',new \DateTimeZone('UTC'));
    $GLOBALS['UC090_NO_PRICE']=true;
    $deny(fn()=> $wrap(fn()=> $journal->approveReview($db,$actor,$request,42,$payment,
        $sha,'REVISAT', $date,['eligibility'=>true,'retroactivity'=>true,'subject'=>true])), 'no human review without prior approved price');
    $GLOBALS['UC090_NO_PRICE']=false;
    $deny(fn()=> $wrap(fn()=> $journal->approveReview($db,$actor,$request,42,$payment,
        str_repeat('0',64),'REVISAT', $date,['eligibility'=>true,'retroactivity'=>true,'subject'=>true])), 'reviewed SHA must match delivered file');
    $deny(fn()=> $wrap(fn()=> $journal->approveReview($db,$actor,$request,42,$payment,
        $sha,'REVISAT',$date,['eligibility'=>true,'retroactivity'=>true,'subject'=>false])),
        'review cannot silently infer subject confirmation');
    $deny(fn()=> $wrap(fn()=> $journal->approveReview($db,$actor,$request,42,$payment,
        $sha,'REVISAT',$date,['eligibility'=>true,'retroactivity'=>true])),
        'review cannot omit a human confirmation');
    $deny(fn()=> $wrap(fn()=> $journal->approveReview($db,$actor,$request,42,$payment,
        $sha,'REVISAT',new \DateTimeImmutable('2026-10-26 12:10:00',new \DateTimeZone('UTC')),
        ['eligibility'=>true,'retroactivity'=>true,'subject'=>true])),
        'review cannot predate human price authorization');
    $review=$wrap(fn()=> $journal->approveReview($db,$actor,$request,42,$payment,
        $sha,'REVISAT',$date,['eligibility'=>true,'retroactivity'=>true,'subject'=>true]));
    $check($review['status']==='PRIVATE_REVIEW_AUTHORIZED_PENDING_GRANT','human review recorded');
    $check($db->review['ORIGINAL_QUOTE_HASH']===$originalHash,
        'review binds exact historical F1 price');
    $replay=$wrap(fn()=> $journal->approveReview($db,$actor,$request,42,$payment,
        $sha,'REVISAT',new \DateTimeImmutable('2026-10-27 03:30:00',new \DateTimeZone('UTC')),['eligibility'=>true,'retroactivity'=>true,'subject'=>true]));
    $check($replay['reused']===true,'review replay keeps original human timestamp');
    $deny(fn()=> $wrap(fn()=> $journal->approveReview($db,$actor,$request,42,$payment,
        $sha,'DIFFERENT', $date,['eligibility'=>true,'retroactivity'=>true,'subject'=>true])), 'changed human review reason denied');
    $price=[
        'request_id'=>$request,'id_insc'=>42,'uuid_payment'=>$payment,
        'intake_source_hash'=>str_repeat('a',64),'discount_type'=>5,
        'rule_ref'=>'DOC-RULE-5','rule_version'=>'v1',
        'original_quote_hash'=>$originalHash,'before_net_cents'=>10000,
        'reduction_cents'=>2000,'after_net_cents'=>8000,
        'approved_by'=>'pricing-reviewer','approved_at'=>'2026-10-26 13:00:00',
        'currency'=>'EUR','status'=>'APPROVED',
    ];
    $proof=$wrap(fn()=> $journal->readForPreparation($db,$GLOBALS['UC090_INTAKE'],
        $GLOBALS['UC090_RULE'],$price,'pricing-reviewer',$actor['roles']));
    $check(($proof['origin']??null)==='AUTHORIZED_PRIVATE_CASE_REVIEW',
        'independent trusted review source can feed atomic preparation');
    $check($proof['eligibility_confirmed']===true && $proof['subject_confirmed']===true,
        'human decision booleans come from review journal not POST');
    $price['after_net_cents']=7000;
    $deny(fn()=> $wrap(fn()=> $journal->readForPreparation($db,$GLOBALS['UC090_INTAKE'],
        $GLOBALS['UC090_RULE'],$price,'pricing-reviewer',$actor['roles'])),
        'changed prepared amount cannot inherit human review');
    $db->review['SNAPSHOT_HASH']=str_repeat('0',64);
    $deny(fn()=> $wrap(fn()=> $journal->approveReview($db,$actor,$request,42,$payment,
        $sha,'REVISAT',$date,['eligibility'=>true,'retroactivity'=>true,'subject'=>true])), 'tampered review digest denied');
    $db->review['SNAPSHOT_HASH']=\Prisma\Sif\Service\LateDiscountPostpaymentProofUploadService::digest([]);
    $check($db->lockCount>10, 'all proof operations take canonical enrollment mutex');
    echo "$pass PASS / 0 FAIL\n";
} finally {
    @unlink($storageRoot.'/'.$ref);@unlink($local);
    @rmdir($storageRoot.'/discount-evidence');@rmdir($storageRoot);
}
}
