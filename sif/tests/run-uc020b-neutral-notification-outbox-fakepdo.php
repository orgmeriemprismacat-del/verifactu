<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository {
    use Prisma\Sif\Exception\SifException;

    /** Minimal stand-in for the existing NotificationOutboxRepository interface. */
    final class NotificationOutboxRepository {
        public function enqueue(\PDO $db, array $message): array {
            if (!($db instanceof \OutboxSifPdo) || !$db->inTransaction()) {
                throw SifException::conflict('Outbox requires SIF transaction');
            }
            if ($db->failOutbox) throw new \RuntimeException('FAKE_OUTBOX_FAILURE');
            $key=$message['idempotency_key'];
            if (isset($db->outbox[$key])) {
                if ($db->outbox[$key]['message'] !== $message) {
                    throw SifException::conflict('Notification idempotency key has a different payload');
                }
                return ['uuid_notification'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                    'status'=>'PENDING','idempotency_reused'=>true];
            }
            $db->outbox[$key]=['message'=>$message,'status'=>'PENDING'];
            return ['uuid_notification'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'status'=>'PENDING','idempotency_reused'=>false];
        }
    }
}

namespace Prisma\Sif\Service {
    use Prisma\Sif\Exception\SifException;
    /** Canonical payload stand-in; contract is tested separately in PR runner. */
    final class SensitiveDiscountProjectionPayload {
        public const DONE='DONE';
        public static function decodeVerified(mixed $raw,mixed $sha,string $status):array {
            if ($status !== self::DONE || !is_string($raw) || !is_string($sha)) {
                throw SifException::conflict('Projection not completed');
            }
            $json=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(!is_array($json) || !isset($json['review_sha256'],$json['actor_sha256'],
                $json['web_receipt_sha256'],$json['web_receipt_at_utc'])) {
                throw SifException::conflict('Malformed projection');
            }
            $expected=['schema','proposal_sha256','review_sha256','actor_sha256',
                'requires_reconfirmation','confirmation_sha256','confirmation_at_utc',
                'web_receipt_sha256','web_receipt_at_utc'];
            if (array_keys($json)!==$expected || $json['schema']!=='UC020B_PRICE_PROJECTION_V1') {
                throw SifException::conflict('Bad projection schema');
            }
            if(!hash_equals(hash('sha256',json_encode($json,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),$sha)) {
                throw SifException::conflict('Bad projection checksum');
            }
            return $json;
        }
    }
}

namespace {
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountNeutralNotificationOutboxService;
use Prisma\Sif\Service\SensitiveDiscountNeutralNotificationPlan;
use Prisma\Sif\Service\SensitiveDiscountWebReceipt;
use Prisma\Sif\Service\SensitiveDiscountWebReceiptVerifier;
use Prisma\Sif\Repository\NotificationOutboxRepository;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Domain/DecimalAmount.php';
require __DIR__.'/../src/Service/SensitiveDiscountWebReceipt.php';
require __DIR__.'/../src/Service/SensitiveDiscountWebReceiptVerifier.php';
require __DIR__.'/../src/Service/SensitiveDiscountNeutralNotificationPlan.php';
require __DIR__.'/../src/Service/SensitiveDiscountNeutralNotificationOutboxService.php';

const CASE_UUID='22222222-2222-4222-8222-222222222222';
const OP_UUID='11111111-1111-4111-8111-111111111111';
const EVIDENCE_UUID='33333333-3333-4333-8333-333333333333';
const REQ='price:project:request:2026';
const HASH_A='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const HASH_B='bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

final class OutboxSifPdo extends \PDO {
    public bool $active=false,$failOutbox=false,$returnFalseBegin=false,$returnFalseCommit=false;
    public bool $throwOnFetch=false;
    public array $operation,$case,$review,$projection,$outbox=[],$snapshot=[];
    public int $commitCount=0,$rollbackCount=0;
    public function __construct() {
        $this->operation=['UUID_OPERATION'=>OP_UUID,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'712',
            'PRODUCT_CODE'=>'CF01','PRODUCT_EDITION'=>'OCT2026','NET_AMOUNT'=>'80.00'];
        $this->case=['UUID_VALIDATION'=>CASE_UUID,'UUID_OPERATION'=>OP_UUID,
            'DISCOUNT_TYPE'=>'8','STATUS'=>'APPROVED','SUBJECT_PARTY_KEY'=>'BENEF:712',
            'VALIDATED_BY'=>'reviewer','VALIDATED_AT'=>'2026-10-17 08:00:00'];
        $review=['actor'=>'reviewer','validation'=>CASE_UUID,'operation'=>OP_UUID,
            'subject'=>'BENEF:712','decision'=>'APPROVED','content_hash'=>HASH_A];
        $raw=json_encode($review,JSON_THROW_ON_ERROR);
        $this->review=['WORK_KIND'=>'REVIEW','UUID_VALIDATION'=>CASE_UUID,
            'UUID_EVIDENCE'=>EVIDENCE_UUID,'STATUS'=>'DONE','PAYLOAD_JSON'=>$raw,
            'PAYLOAD_HASH'=>hash('sha256',$raw)];
        $receipt=OutboxWebPdo::receipt();
        $payload=[
            'schema'=>'UC020B_PRICE_PROJECTION_V1','proposal_sha256'=>HASH_B,
            'review_sha256'=>$this->review['PAYLOAD_HASH'],
            'actor_sha256'=>hash('sha256','operator'),'requires_reconfirmation'=>true,
            'confirmation_sha256'=>HASH_A,'confirmation_at_utc'=>'2026-10-17 08:00:00',
            'web_receipt_sha256'=>$receipt['RECEIPT_SHA256'],
            'web_receipt_at_utc'=>$receipt['RECORDED_AT_UTC']
        ];
        $raw=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $this->projection=['REQUEST_ID'=>REQ,'WORK_KIND'=>'PRICE_PROJECTION',
            'UUID_VALIDATION'=>CASE_UUID,'UUID_EVIDENCE'=>EVIDENCE_UUID,'STATUS'=>'DONE',
            'ACTOR_ID'=>'operator','PAYLOAD_JSON'=>$raw,'PAYLOAD_HASH'=>hash('sha256',$raw)];
    }
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool {
        if($this->active)throw new \LogicException('Nested SIF transaction');
        if($this->returnFalseBegin)return false;
        $this->snapshot=$this->outbox;$this->active=true;return true;
    }
    public function commit():bool {if($this->returnFalseCommit)return false;++$this->commitCount;$this->active=false;return true;}
    public function rollBack():bool {$this->outbox=$this->snapshot;$this->active=false;++$this->rollbackCount;return true;}
    public function prepare(string $sql,array $options=[]):\PDOStatement|false {return new OutboxSifStatement($this,$sql);}
}
final class OutboxSifStatement extends \PDOStatement {
    private mixed $one=false;
    private array $all=[];
    public function __construct(private OutboxSifPdo $db,private string $sql) {}
    public function execute(?array $params=null):bool {
        $p=$params??[];$this->one=false;$this->all=[];
        if (str_contains($this->sql,'FROM commercial_operation')) {$this->one=$p[0]===OP_UUID?$this->db->operation:false;}
        elseif (str_contains($this->sql,'FROM discount_validation')) {
            $this->one=$p[0]===CASE_UUID?
                (str_contains($this->sql,'SELECT UUID_OPERATION')?['UUID_OPERATION'=>OP_UUID]:$this->db->case):false;
        } elseif (str_contains($this->sql,'FROM discount_evidence_work') && str_contains($this->sql,"WORK_KIND='REVIEW'")) {
            $this->all=$p[0]===CASE_UUID?[$this->db->review]:[];
        } elseif (str_contains($this->sql,'FROM discount_evidence_work') && str_contains($this->sql,"WORK_KIND='PRICE_PROJECTION'")) {
            $this->one=$p[0]===REQ?
                (str_contains($this->sql,'SELECT UUID_VALIDATION')?['UUID_VALIDATION'=>CASE_UUID]:$this->db->projection):false;
        } else { throw new \RuntimeException('Unexpected SIF SQL '.$this->sql); }
        return true;
    }
    public function fetch(int $mode=\PDO::FETCH_DEFAULT,int $cursorOrientation=\PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        if ($this->db->throwOnFetch) throw new \PDOException('UC020B_OUTBOX_SIF_FETCH_FAILED');
        return $this->one;
    }
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->all;}
}
final class OutboxWebPdo extends \PDO {
    public bool $active=false;
    public bool $throwOnFetchAll=false;
    public array $receiptRow,$enrollment;
    public array $engines=[
        ['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB'],
        ['TABLE_NAME'=>'uc020b_web_projection_receipt','ENGINE'=>'InnoDB']
    ];
    public function __construct(){
        $this->receiptRow=self::receipt();
        $this->enrollment=['ID'=>712,'TIPUS_DESC'=>8,'VALID_DESC'=>1,'A_PAGAR'=>'80.00',
            'CURS'=>'CF01','MES'=>'OCT2026','CORREU'=>'student@example.com'];
    }
    public static function receipt():array {
        $raw=SensitiveDiscountWebReceipt::make([
            'request_id'=>REQ,'uuid_validation'=>CASE_UUID,'uuid_operation'=>OP_UUID,'id_insc'=>712,
            'decision'=>'APPROVED','proposal_sha256'=>HASH_B,'confirmation_sha256'=>HASH_A,
            'quote_revision'=>'rev-1','old_net'=>'80.00','net'=>'80.00','valid_desc'=>1,
            'discount_type'=>8,'recorded_at_utc'=>'2026-10-17 08:10:00'
        ]);
        $data=$raw['fields'];return [
            'REQUEST_ID'=>$data['request_id'],'UUID_VALIDATION'=>$data['uuid_validation'],
            'UUID_OPERATION'=>$data['uuid_operation'],'ID_INSC'=>$data['id_insc'],
            'DECISION_CODE'=>$data['decision'],'PROPOSAL_SHA256'=>$data['proposal_sha256'],
            'CONFIRMATION_SHA256'=>$data['confirmation_sha256'],'QUOTE_REVISION'=>$data['quote_revision'],
            'OLD_NET'=>$data['old_net'],'NEW_NET'=>$data['net'],'VALID_DESC'=>$data['valid_desc'],
            'TIPUS_DESC'=>$data['discount_type'],'RECORDED_AT_UTC'=>$data['recorded_at_utc'],
            'RECEIPT_SHA256'=>$raw['receipt_sha256'],
        ];
    }
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool {$this->active=true;return true;}
    public function commit():bool {$this->active=false;return true;}
    public function rollBack():bool {$this->active=false;return true;}
    public function prepare(string $sql,array $options=[]):\PDOStatement|false{return new OutboxWebStatement($this,$sql);}
}
final class OutboxWebStatement extends \PDOStatement {
    private array $rows=[];
    public function __construct(private OutboxWebPdo $db,private string $sql){}
    public function execute(?array $params=null):bool {
        $p=$params??[];$this->rows=[];
        if(str_contains($this->sql,'information_schema.TABLES')) $this->rows=$this->db->engines;
        elseif(str_contains($this->sql,'FROM uc020b_web_projection_receipt')) $this->rows=($p[0]??null)===712?[$this->db->receiptRow]:[];
        elseif(str_contains($this->sql,'FROM inscripcions')) $this->rows=($p[0]??null)===712?[$this->db->enrollment]:[];
        else throw new \LogicException('Unknown WEB SELECT: '.$this->sql);
        return true;
    }
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{
        if ($this->db->throwOnFetchAll) throw new \PDOException('UC020B_OUTBOX_WEB_FETCH_ALL_FAILED');
        return $this->rows;
    }
}

function subject(bool $allow=true,bool $template=true):SensitiveDiscountNeutralNotificationOutboxService {
    return new SensitiveDiscountNeutralNotificationOutboxService(
        new NotificationOutboxRepository(),
        new SensitiveDiscountNeutralNotificationPlan('COURSE_PRICE_UPDATED_ALUMNE','v1'),
        new SensitiveDiscountWebReceiptVerifier(REQ),
        static fn(string $actor,array $case,array $operation):bool=>$allow && $actor==='operator',
        static fn(string $code,string $version,array $case):bool=>$template && $code==='COURSE_PRICE_UPDATED_ALUMNE' && $version==='v1'
    );
}
$passed=0;$failed=0;
function ok(bool $b,string $label):void{global $passed,$failed;if($b){++$passed;echo '[PASS] '.$label.PHP_EOL;}else{++$failed;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}}
function rejects(int $code,callable $c,string $label):void{
    try{$c();ok(false,$label);}catch(SifException $e){ok($e->getCode()===$code,$label);}
    catch(\Throwable $e){ok(false,$label.' unexpected '.$e::class.': '.$e->getMessage());}
}
function send(SensitiveDiscountNeutralNotificationOutboxService $service,OutboxSifPdo $sif,OutboxWebPdo $web):array{
    return $service->enqueue($sif,$web,'operator',REQ);
}
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$service=subject();$done=send($service,$sif,$web);
ok($done['status']==='PENDING'&&$done['idempotency_reused']===false,'first enqueue creates pending notification');
ok(($done['request_id']??null)===REQ&&($done['uuid_validation']??null)===CASE_UUID,'outbox result bound to exact request and validated case');
ok(!$sif->inTransaction()&&count($sif->outbox)===1&&$sif->commitCount===1,'outbox committed in SIF transaction');
ok($done['delivery_performed']===false&&$done['payment_enabled']===false,'no SMTP and no payment granted');
$raw=$sif->outbox[array_key_first($sif->outbox)]['message'];
ok(!str_contains(json_encode($raw,JSON_THROW_ON_ERROR),'reviewer') && !str_contains(json_encode($raw,JSON_THROW_ON_ERROR),'student@example.com'),'recipient is hashed, reviewer private');
ok($raw['payload']['web_receipt_sha256']===$web->receiptRow['RECEIPT_SHA256'],'outbox bound to WEB receipt hash');
$replay=send($service,$sif,$web);
ok($replay['idempotency_reused']===true&&count($sif->outbox)===1,'replay returns same notification without duplication');
ok(($replay['request_id']??null)===REQ&&($replay['uuid_validation']??null)===CASE_UUID,'outbox replay preserves business binding');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();rejects(403,fn()=>send(subject(false),$sif,$web),'no case authority blocks enqueue');ok($sif->outbox===[],'unauthorized actor never enqueued');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();rejects(503,fn()=>send(subject(true,false),$sif,$web),'missing template approval blocks enqueue');ok($sif->outbox===[],'unapproved template has no outbox effects');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->review['STATUS']='PENDING_PROJECTION';rejects(409,fn()=>send(subject(),$sif,$web),'review PENDING not DONE');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->projection['STATUS']='READY_FOR_WEB';rejects(409,fn()=>send(subject(),$sif,$web),'projection not DONE');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->review['PAYLOAD_HASH']=str_repeat('0',64);rejects(409,fn()=>send(subject(),$sif,$web),'tampered review hash');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->projection['PAYLOAD_HASH']=str_repeat('0',64);rejects(409,fn()=>send(subject(),$sif,$web),'tampered projection hash');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->projection['UUID_EVIDENCE']='44444444-4444-4444-8444-444444444444';rejects(409,fn()=>send(subject(),$sif,$web),'foreign evidence blocked');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$web->receiptRow['RECEIPT_SHA256']=str_repeat('0',64);rejects(409,fn()=>send(subject(),$sif,$web),'tampered WEB receipt checksum');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$web->enrollment['CORREU']='invalid';rejects(409,fn()=>send(subject(),$sif,$web),'invalid WEB recipient');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$web->enrollment['CORREU']="student@example.com\r\nBcc:evil@example.com";rejects(409,fn()=>send(subject(),$sif,$web),'email header injection blocked');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$web->enrollment['A_PAGAR']='79.99';rejects(409,fn()=>send(subject(),$sif,$web),'changed WEB amount blocked');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$web->enrollment['TIPUS_DESC']=0;rejects(409,fn()=>send(subject(),$sif,$web),'WEB category changed');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->failOutbox=true;try{send(subject(),$sif,$web);ok(false,'outbox failure surfaces');}catch(\RuntimeException $e){ok($e->getMessage()==='FAKE_OUTBOX_FAILURE','outbox failure surfaces');}ok(!$sif->inTransaction()&&$sif->outbox===[]&&$sif->rollbackCount===1,'outbox insert failure rolls back');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->throwOnFetch=true;
rejects(503,fn()=>send(subject(),$sif,$web),'SIF PDO fetch error blocks neutral outbox');
ok($sif->outbox===[],'SIF PDO fetch failure does not enqueue');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$web->throwOnFetchAll=true;
rejects(503,fn()=>send(subject(),$sif,$web),'WEB PDO fetchAll error blocks neutral outbox');
ok($sif->outbox===[],'WEB PDO fetchAll failure does not enqueue');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->returnFalseBegin=true;rejects(503,fn()=>send(subject(),$sif,$web),'SIF BEGIN false blocked');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->returnFalseCommit=true;rejects(409,fn()=>send(subject(),$sif,$web),'SIF COMMIT false cannot claim enqueued');ok($sif->outbox===[]&&!$sif->inTransaction(),'COMMIT false rolls back provisional outbox');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->case['STATUS']='PENDING';rejects(409,fn()=>send(subject(),$sif,$web),'unresolved case blocked');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->case['DISCOUNT_TYPE']='4';rejects(409,fn()=>send(subject(),$sif,$web),'USOC cannot use sensitive notification');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->operation['SOURCE_TYPE']='PAYMENT';rejects(409,fn()=>send(subject(),$sif,$web),'non enrollment operation blocked');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$sif->active=true;rejects(409,fn()=>send(subject(),$sif,$web),'external SIF transaction blocked');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$web->active=true;rejects(409,fn()=>send(subject(),$sif,$web),'external WEB transaction blocked');
$sif=new OutboxSifPdo();$web=new OutboxWebPdo();$web->enrollment['CORREU']='new@example.com';send(subject(),$sif,$web);
ok(array_values($sif->outbox)[0]['message']['recipient_hash']===hash('sha256','new@example.com'),'WEB recipient resolved at enqueue, not POST');
$web->enrollment['CORREU']='other@example.com';rejects(409,fn()=>send(subject(),$sif,$web),'replay with changed recipient rejected');
echo 'UC020b neutral notification outbox: '.$passed.' PASS / '.$failed.' FAIL'.PHP_EOL;
exit($failed===0?0:1);
}
