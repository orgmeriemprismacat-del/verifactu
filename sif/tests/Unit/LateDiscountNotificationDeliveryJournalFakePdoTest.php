<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Service/LateDiscountNotificationDeliveryJournal.php';

use Prisma\Sif\Service\LateDiscountNotificationDeliveryJournal;

final class Uc090DeliveryFakePdo extends PDO
{
    public array $choice = [];
    public ?array $terminal = null;
    public array $events = [];
    public bool $active = true;
    public bool $due = true;
    public bool $failSql = false;
    public int $writes = 0;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        if ($this->failSql) return false;
        return new Uc090DeliveryFakeStatement($this, $query);
    }
}
final class Uc090DeliveryFakeStatement extends PDOStatement
{
    private array $rows = [];
    private int $changed = 0;
    public function __construct(private Uc090DeliveryFakePdo $db, private string $sql) {}
    public function execute(?array $params=null):bool
    {
        $this->changed=0;$this->rows=[];
        if (str_contains($this->sql,'FROM uc090_late_discount_choice')) {
            if (($params[0]??null)===($this->db->choice['CASE_ID']??null)) $this->rows=[$this->db->choice];
        } elseif (str_contains($this->sql,'FROM uc090_canonical_outcome')) {
            if ($this->db->terminal!==null && ($params[0]??null)===$this->db->terminal['CASE_ID'])
                $this->rows=[$this->db->terminal];
        } elseif (str_contains($this->sql,'FROM uc090_notification_outbox')) {
            if (isset($this->db->events[$params[0]]))$this->rows=[$this->db->events[$params[0]]];
        } elseif (str_contains($this->sql,"STATUS='REVIEW_REQUIRED'")) {
            $key=$params[0];if(($this->db->events[$key]['STATUS']??'')==='PENDING') {
                $this->db->events[$key]['STATUS']='REVIEW_REQUIRED';
                ++$this->changed;++$this->db->writes;
            }
        } elseif (str_contains($this->sql,"SET STATUS='SENDING'")) {
            [$token,$recipient,$auth,$leaseHash,$key]=$params;
            if ($this->db->due && ($this->db->events[$key]['STATUS']??'')==='PENDING'
                && $this->db->events[$key]['ATTEMPTS']===0) {
                $this->db->events[$key]['STATUS']='SENDING';
                $this->db->events[$key]['ATTEMPTS']=1;
                $this->db->events[$key]['LEASE_TOKEN']=$token;
                $this->db->events[$key]['RECIPIENT_HASH']=$recipient;
                $this->db->events[$key]['AUTHORIZATION_HASH']=$auth;
                $this->db->events[$key]['DELIVERY_LEASE_HASH']=$leaseHash;
                ++$this->changed;++$this->db->writes;
            }
        } elseif (str_contains($this->sql,"STATUS='SENT'")) {
            [$proof,$key,$lease]=$params;
            if (($this->db->events[$key]['STATUS']??'')==='SENDING'
                && ($this->db->events[$key]['LEASE_TOKEN']??null)===$lease) {
                $this->db->events[$key]['STATUS']='SENT';
                $this->db->events[$key]['PROVIDER_ACK_HASH']=$proof;
                $this->db->events[$key]['LEASE_TOKEN']=null;
                ++$this->changed;++$this->db->writes;
            }
        } else throw new RuntimeException('Unexpected UC090 fake SQL: '.$this->sql);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function rowCount():int{return $this->changed;}
}

$pass=0;
$ok=static function(bool $v,string $label)use(&$pass):void {
    if (!$v)throw new RuntimeException('UC090 delivery FAIL '.$label);
    ++$pass;
};
$reject=static function(callable $call,string $label)use($ok):void {
    try{$call();}catch(DomainException|InvalidArgumentException|LogicException|RuntimeException $e){$ok(true,$label);return;}
    throw new RuntimeException('Expected UC090 rejection '.$label);
};
$case='UC090-DELIVERY-CASE-1';$lease=str_repeat('1',32);
$hash=str_repeat('a',64);$decision=str_repeat('b',64);$auth=str_repeat('c',64);
$db=new Uc090DeliveryFakePdo();
$db->choice=['CASE_ID'=>$case,'SOURCE_FINGERPRINT'=>$hash,'PAYER_PARTY_KEY'=>'PAYER:1',
    'STATUS'=>'AWAITING_CHOICE','CHOICE_PAYLOAD_HASH'=>null,'AVAILABLE_SURPLUS_CENTS'=>'2000',
    'CHOICE_OPTION'=>null,'CHOICE_EVIDENCE_HASH'=>null,'CHOICE_REQUEST_ID'=>null];
$event=static fn(string $type,string $proof):array => [
    'EVENT_KEY'=>hash('sha256','UC090|NOTIFY|'.$case.'|'.$type),
    'CASE_ID'=>$case,'EVENT_TYPE'=>$type,'EVIDENCE_HASH'=>$proof,
    'STATUS'=>'PENDING','ATTEMPTS'=>0,'LEASE_TOKEN'=>null,
    'RECIPIENT_HASH'=>null,'AUTHORIZATION_HASH'=>null,
    'DELIVERY_LEASE_HASH'=>null,'PROVIDER_ACK_HASH'=>null,
];
$invite=$event('CHOICE_REQUESTED',$hash);
$db->events[$invite['EVENT_KEY']]=$invite;
$authorized=true;$acknowledged=true;$wrongRecipient=false;
$claimCount=0;$ackCount=0;
$delivery=new LateDiscountNotificationDeliveryJournal(
    static function(PDO $pdo,array $source)use(&$authorized,&$wrongRecipient,&$claimCount,$auth):array {
        ++$claimCount;
        return $source+['verified'=>$authorized,'delivery_authorized'=>$authorized,
            'principal_type'=>'PAYER','channel'=>'SMTP',
            'recipient_hash'=>$wrongRecipient ? 'invalid' : str_repeat('d',64),
            'authorization_hash'=>$auth];
    },
    static function(PDO $pdo,array $source)use(&$acknowledged,&$ackCount):array {
        ++$ackCount;
        return $source+['provider_accepted'=>$acknowledged,
            'provider_idempotency_key'=>$source['event_key'],
            'provider_ack_hash'=>str_repeat('e',64)];
    }
);
$ok($delivery->claim($db,$case,'CHOICE_REQUESTED',$lease)['should_send']===true,'single claim allows sending');
$ok($db->events[$invite['EVENT_KEY']]['STATUS']==='SENDING','durable SENDING state');
$ok($db->events[$invite['EVENT_KEY']]['ATTEMPTS']===1,'only one automatic attempt');
$ok($db->events[$invite['EVENT_KEY']]['DELIVERY_LEASE_HASH']===hash('sha256',$lease),'lease hash persisted');
$ok($delivery->claim($db,$case,'CHOICE_REQUESTED',$lease)['should_send']===false,'no repeat during in-flight');
$ok($claimCount===1,'second claim never repeats recipient read/send');
$reject(fn()=>$delivery->acknowledge($db,$case,'CHOICE_REQUESTED',str_repeat('2',32)),'wrong lease cannot ACK');
$acknowledged=false;
$reject(fn()=>$delivery->acknowledge($db,$case,'CHOICE_REQUESTED',$lease),'provider uncertain not accepted');
$acknowledged=true;
$ok($db->events[$invite['EVENT_KEY']]['STATUS']==='SENDING','unverified ACK leaves state');
$done=$delivery->acknowledge($db,$case,'CHOICE_REQUESTED',$lease);
$ok($done['status']==='SENT' && $done['should_send']===false,'verified provider ACK');
$ok($db->events[$invite['EVENT_KEY']]['PROVIDER_ACK_HASH']===str_repeat('e',64),'acceptance proof persisted');
$ok($delivery->acknowledge($db,$case,'CHOICE_REQUESTED',$lease)['reason']==='ACK_REUSED','exact ACK idempotent');
$ok($delivery->claim($db,$case,'CHOICE_REQUESTED',$lease)['reason']==='ALREADY_ACCEPTED','sent never claimed again');
$ok($db->writes===2,'only claim and acceptance writes');
$db->choice['STATUS']='CHOICE_RECORDED_PENDING_SETTLEMENT';$db->choice['CHOICE_PAYLOAD_HASH']=$decision;
$db->choice['CHOICE_OPTION']='CREDIT_BALANCE';$db->choice['CHOICE_EVIDENCE_HASH']=$hash;
$db->choice['CHOICE_REQUEST_ID']='REQUEST-CHOICE-1';
$stale=$event('CHOICE_REQUESTED',$hash);$stale['EVENT_KEY']=hash('sha256','UC090|NOTIFY|'.$case.'|CHOICE_REQUESTED');
$db->events[$stale['EVENT_KEY']]=$stale;
$obsolete=$delivery->claim($db,$case,'CHOICE_REQUESTED',$lease);
$ok($obsolete['status']==='REVIEW_REQUIRED' && !$obsolete['should_send'],'obsolete invite suppressed');
$ok($claimCount===1,'obsolete invite never resolves contact');
$choice=$event('CHOICE_RECORDED',$decision);$db->events[$choice['EVENT_KEY']]=$choice;
$wrongRecipient=true;
$reject(fn()=>$delivery->claim($db,$case,'CHOICE_RECORDED',$lease),'invalid recipient hash');
$wrongRecipient=false;$authorized=false;
$reject(fn()=>$delivery->claim($db,$case,'CHOICE_RECORDED',$lease),'unverified payer or representative');
$authorized=true;$db->due=false;
$ok($delivery->claim($db,$case,'CHOICE_RECORDED',$lease)['reason']==='NOT_DUE_OR_RACED','DB clock prevents premature claim');
$db->due=true;
$ok($delivery->claim($db,$case,'CHOICE_RECORDED',$lease)['should_send']===true,'verified choice notification claim');
$reject(fn()=>$delivery->claim($db,$case,'X',$lease),'unexpected event type');
$reject(fn()=>$delivery->claim($db,$case,'CHOICE_RECORDED','bad'),'bad lease token');
$reject(fn()=>$delivery->claim($db,'a','CHOICE_RECORDED',$lease),'bad case token');
$db->active=false;
$reject(fn()=>$delivery->claim($db,$case,'CHOICE_RECORDED',$lease),'mandatory transaction');
$db->active=true;
$db->events[$choice['EVENT_KEY']]['EVIDENCE_HASH']=$hash;
$reject(fn()=>$delivery->acknowledge($db,$case,'CHOICE_RECORDED',$lease),'changed choice hash denied');
$db->events[$choice['EVENT_KEY']]['EVIDENCE_HASH']=$decision;
$db->terminal=['CASE_ID'=>$case,'STATUS'=>'CANONICAL_EFFECTS_RECORDED',
    'SOURCE_FINGERPRINT'=>$hash,'CHOICE_PAYLOAD_HASH'=>$decision,
    'CHOICE_OPTION'=>'CREDIT_BALANCE','AMOUNT_CENTS'=>'2000',
    'CERTIFICATE_HASH'=>str_repeat('f',64),'CERTIFICATE_JSON'=>'{}'];
$terminal=$event('SETTLEMENT_VERIFIED',str_repeat('f',64));
$db->events[$terminal['EVENT_KEY']]=$terminal;
$reject(fn()=>$delivery->claim($db,$case,'SETTLEMENT_VERIFIED',$lease),'unverified terminal certificate');
$certificate=json_encode(['case_id'=>$case,'choice'=>'CREDIT_BALANCE','amount_cents'=>2000], JSON_THROW_ON_ERROR);
$db->terminal['CERTIFICATE_JSON']=$certificate;
$db->terminal['CERTIFICATE_HASH']=hash('sha256',$certificate);
$db->events[$terminal['EVENT_KEY']]['EVIDENCE_HASH']=$db->terminal['CERTIFICATE_HASH'];
$ok($delivery->claim($db,$case,'SETTLEMENT_VERIFIED',$lease)['should_send']===true,'canonical terminal source claim');
$ok($db->events[$terminal['EVENT_KEY']]['STATUS']==='SENDING','terminal never effects money');
$ok($db->writes===5,'only allowed outbox state writes');
$db->failSql=true;
$reject(fn()=>$delivery->acknowledge($db,$case,'SETTLEMENT_VERIFIED',$lease),'SQL unavailable fails closed');
$ok($db->events[$terminal['EVENT_KEY']]['STATUS']==='SENDING','SQL failure cannot fake external ACK');
echo "$pass PASS / 0 FAIL\n";
