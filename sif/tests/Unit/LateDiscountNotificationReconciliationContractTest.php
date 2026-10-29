<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id):void {
            if (!$db->inTransaction() || $id!==71) throw new \DomainException('flow');
            $db->locks[]='FLOW';
        }
    }
    final class SifAuditEventRepository {
        public function append(\PDO $db,array $event):string {
            if($db->auditFail) throw new \RuntimeException('audit unavailable');
            $db->audit=['REQUEST_ID'=>$event['request_id'],'ACTOR_ID'=>$event['actor_id'],
                'RESULT'=>$event['result'],'CHANGESET_JSON'=>json_encode($event['changeset'],JSON_THROW_ON_ERROR)];
            ++$db->auditWrites;
            return 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        }
    }
}
namespace Prisma\Sif\Service {
    final class DiscountEvidencePrivateStorage {
        public bool $fail=false;
        public function verifyPrivate(string $ref,string $hash,int $size):void {
            if($this->fail || $ref!=='private/provider-proof' || $hash!==str_repeat('d',64) || $size!==100) {
                throw new \DomainException('private proof mismatch');
            }
        }
    }
    final class LateDiscountPayerContext {
        public function locate(\PDO $db,string $case):array {return ['case_id'=>$case,'id_insc'=>71,'intake_request_id'=>'intake-ref'];}
        public function locked(\PDO $db,string $case):array {
            if(!$db->inTransaction() || end($db->locks)!=='FLOW') throw new \LogicException('lock order');
            return $this->locate($db,$case);
        }
    }
    final class LateDiscountPostpaymentRequestEvidenceReader {
        public function inspect(\PDO $db,string $request,int $id,string $payment):array {
            return ['request_id'=>$request,'id_insc'=>$id,'uuid_payment'=>$payment];
        }
    }
    final class LateDiscountPostpaymentCaseAccess {
        public function __construct(private array $roles,private string $action) {}
        public function allowed(\PDO $db,string $actor,array $roles,array $intake):bool {
            if($this->action!=='UC090_RECONCILE_NOTIFICATION' || $db->denyGrant || $actor==='' || array_intersect($this->roles,$roles)===[]) {
                throw new \DomainException('live recovery grant denied');
            }
            return true;
        }
    }
    final class LateDiscountNotificationDeliveryJournal {
        public function __construct(private \Closure $authorize,private \Closure $ack) {}
        public function acknowledge(\PDO $db,string $case,string $event,string $lease):array {
            if(!$db->inTransaction() || $db->row['LEASE_TOKEN']!==$lease || $db->row['CASE_ID']!==$case) throw new \DomainException('bad original claim');
            $source=['case_id'=>$case,'event_type'=>$event,'event_key'=>$db->row['EVENT_KEY'],
                'source_fingerprint'=>$db->row['EVIDENCE_HASH'],'lease_token'=>$lease,
                'recipient_hash'=>$db->row['RECIPIENT_HASH'],'authorization_hash'=>$db->row['AUTHORIZATION_HASH']];
            $proof=($this->ack)($db,$source);
            if(($proof['provider_accepted']??null)!==true || $proof['provider_idempotency_key']!==$source['event_key']) throw new \DomainException('ack rejected');
            $db->row['STATUS']='SENT';$db->row['LEASE_TOKEN']=null;$db->row['LEASE_UNTIL']=null;
            $db->row['PROVIDER_ACK_HASH']=$proof['provider_ack_hash'];++$db->ackCalls;
            return ['status'=>'SENT','should_send'=>false];
        }
    }
    require_once __DIR__.'/../../src/Service/LateDiscountNotificationRecoveryInput.php';
    require_once __DIR__.'/../../src/Service/LateDiscountNotificationReconciliationService.php';
}
namespace {
    use Prisma\Sif\Service\DiscountEvidencePrivateStorage;
    use Prisma\Sif\Service\LateDiscountNotificationReconciliationService as Recovery;
    use Prisma\Sif\Service\LateDiscountNotificationRecoveryInput as Input;
    final class RecoveryDb extends \PDO {
        public bool $active=false,$denyGrant=false,$auditFail=false,$prepareFail=false,$executeFail=false;
        public bool $commitUnknown=false,$committedButUnknown=false,$missingChoice=false;
        public array $row=[],$locks=[];
        public ?array $audit=null;
        public int $ackCalls=0,$auditWrites=0,$commits=0,$rollbacks=0;
        private array $backup=[];
        public function __construct() {}
        public function inTransaction():bool{return $this->active;}
        public function beginTransaction():bool {
            if($this->active)throw new \LogicException('nested transaction');
            $this->backup=[$this->row,$this->audit,$this->ackCalls,$this->auditWrites];$this->locks=[];
            return $this->active=true;
        }
        public function commit():bool {
            if($this->commitUnknown){if($this->committedButUnknown)$this->active=false;return false;}
            ++$this->commits;$this->active=false;return true;
        }
        public function rollBack():bool {
            [$this->row,$this->audit,$this->ackCalls,$this->auditWrites]=$this->backup;
            $this->active=false;++$this->rollbacks;return true;
        }
        public function prepare(string $sql,array $options=[]):\PDOStatement|false {
            if($this->prepareFail)return false;
            if(!str_contains($sql,'FOR UPDATE'))throw new \LogicException('unlocked recovery read');
            return new RecoveryStmt($this,$sql);
        }
    }
    final class RecoveryStmt extends \PDOStatement {
        public function __construct(private RecoveryDb $db,private string $sql){}
        public function execute(?array $params=null):bool{return !$this->db->executeFail;}
        public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array {
            if(str_contains($this->sql,'FROM uc090_postpayment_request'))return [['UUID_PAYMENT'=>'11111111-1111-4111-8111-111111111111']];
            if(str_contains($this->sql,'FROM uc090_late_discount_choice')) {
                $this->db->locks[]='CHOICE';return $this->db->missingChoice?[]:[['CASE_ID'=>'UC090-CASE-ONE']];
            }
            if(str_contains($this->sql,'FROM uc090_canonical_outcome')){$this->db->locks[]='TERMINAL';return [['CASE_ID'=>'UC090-CASE-ONE']];}
            if(str_contains($this->sql,'FROM uc090_notification_outbox')){$this->db->locks[]='OUTBOX';return [$this->db->row];}
            if(str_contains($this->sql,'FROM sif_audit_event'))return $this->db->audit===null?[]:[$this->db->audit];
            throw new \LogicException('unknown query');
        }
    }
    $n=0;
    $ok=static function(bool $v,string $label)use(&$n):void {if(!$v)throw new \RuntimeException('UC090 recovery: '.$label);++$n;};
    $deny=static function(\Closure $fn,string $label)use($ok):void {
        try{$fn();}catch(\DomainException|\RuntimeException|\LogicException|\InvalidArgumentException $e){$ok(true,$label);return;}
        throw new \RuntimeException('Expected rejection: '.$label);
    };
    $case='UC090-CASE-ONE';$type='CHOICE_REQUESTED';$lease=str_repeat('1',32);
    $row=['EVENT_KEY'=>hash('sha256','UC090|NOTIFY|'.$case.'|'.$type),'CASE_ID'=>$case,'EVENT_TYPE'=>$type,
        'EVIDENCE_HASH'=>str_repeat('a',64),'STATUS'=>'SENDING','ATTEMPTS'=>'1','LEASE_TOKEN'=>$lease,
        'LEASE_UNTIL'=>'2026-01-01 00:00:00','DELIVERY_LEASE_HASH'=>hash('sha256',$lease),
        'RECIPIENT_HASH'=>str_repeat('b',64),'AUTHORIZATION_HASH'=>str_repeat('c',64),
        'PROVIDER_ACK_HASH'=>null,'STALE_FOR_REVIEW'=>'1'];
    $db=new RecoveryDb();$db->row=$row;$storage=new DiscountEvidencePrivateStorage();
    $service=new Recovery($db,$storage,['RECONCILER']);
    $actor=['actor_id'=>'secretaria1','roles'=>['RECONCILER']];
    $inspect=['action'=>'inspect','case_id'=>$case,'event_type'=>$type];
    $p=['action'=>'preview','case_id'=>$case,'event_type'=>$type,'request_id'=>'22222222-2222-4222-8222-222222222222',
        'provider_ref'=>'<mail-12345@provider.test>','evidence_ref'=>'private/provider-proof','evidence_hash'=>str_repeat('d',64),'evidence_size'=>100];
    $r=$service->run($actor,$inspect);
    $ok($r['status']==='SENDING' && $r['sent_another_email']===false,'inspect no delivery');
    $ok($db->commits===0 && $db->ackCalls===0,'inspect no mutation');
    $r=$service->run($actor,$p);
    $ok($r['recovery_ready']===true && Input::hash($r['preview_fingerprint']),'bound preview');
    $ok($db->row===$row && $db->audit===null,'preview rolled back');
    $confirm=$p;$confirm['action']='confirm';$confirm['expected_fingerprint']=$r['preview_fingerprint'];
    $r=$service->run($actor,$confirm);
    $ok($r['status']==='SENT' && $r['reused']===false,'manual positive acceptance confirmed');
    $ok($db->commits===1 && $db->ackCalls===1 && $db->auditWrites===1,'outbox and audit same commit');
    $ok($r['sent_another_email']===false && $r['financial_effect_authorized']===false,'no external/economic side effect');
    $again=$service->run($actor,$confirm);
    $ok($again['reused']===true && $db->ackCalls===1 && $db->auditWrites===1,'replay no second ACK or audit');
    $bad=$confirm;$bad['request_id']='33333333-3333-4333-8333-333333333333';
    $deny(fn()=>$service->run($actor,$bad),'different business request cannot take completed event');
    $bad=$confirm;$bad['provider_ref']='<other@provider.test>';
    $deny(fn()=>$service->run($actor,$bad),'different provider receipt denied');
    $db->row=$row;$db->audit=null;$db->ackCalls=0;$db->auditWrites=0;
    $db->row['STALE_FOR_REVIEW']='0';
    $deny(fn()=>$service->run($actor,$p),'do not race in-flight worker');
    $db->row=$row;$db->row['LEASE_TOKEN']=str_repeat('2',32);
    $deny(fn()=>$service->run($actor,$p),'changed lease denied');
    $db->row=$row;$db->row['ATTEMPTS']='2';
    $deny(fn()=>$service->run($actor,$p),'not original one-shot claim');
    $db->row=$row;$db->row['STATUS']='PENDING';
    $deny(fn()=>$service->run($actor,$p),'never mark an unattempted message sent');
    $db->row=$row;$db->denyGrant=true;
    $deny(fn()=>$service->run($actor,$p),'separate case grant required');$db->denyGrant=false;
    $deny(fn()=>$service->run(['actor_id'=>'secretaria1','roles'=>['SECRETARIA']],$p),'generic staff role insufficient');
    $storage->fail=true;$deny(fn()=>$service->run($actor,$p),'private evidence must verify');$storage->fail=false;
    $bad=$confirm;$bad['expected_fingerprint']=str_repeat('0',64);
    $deny(fn()=>$service->run($actor,$bad),'preview drift denied');
    $db->auditFail=true;$deny(fn()=>$service->run($actor,$confirm),'audit failure rolls back ACK');$db->auditFail=false;
    $ok($db->row['STATUS']==='SENDING' && $db->audit===null && $db->ackCalls===0,'atomic audit rollback');
    $db->commitUnknown=true;$deny(fn()=>$service->run($actor,$confirm),'commit false cannot be success');
    $ok($db->row['STATUS']==='SENDING' && !$db->active,'safe rollback of uncommitted outcome');
    $db->committedButUnknown=true;$deny(fn()=>$service->run($actor,$confirm),'committed but lost ACK not reported success');
    $ok($db->row['STATUS']==='SENT' && $db->audit!==null,'retain actual committed evidence');
    $db->commitUnknown=false;$db->committedButUnknown=false;
    $ok($service->run($actor,$confirm)['reused']===true,'recover lost ACK with exact same request');
    $db->row=$row;$db->audit=null;$db->prepareFail=true;
    $deny(fn()=>$service->run($actor,$p),'prepare failure fails closed');$db->prepareFail=false;
    $db->executeFail=true;$deny(fn()=>$service->run($actor,$p),'execute failure fails closed');$db->executeFail=false;
    $db->missingChoice=true;$deny(fn()=>$service->run($actor,$p),'missing source cannot be recovered');$db->missingChoice=false;
    $bad=$p;$bad['send']=true;$deny(fn()=>$service->run($actor,$bad),'cannot ask recovery to resend');
    $bad=$p;$bad['evidence_ref']='https://example.test/proof';$deny(fn()=>$service->run($actor,$bad),'public proof forbidden');
    $bad=$p;$bad['evidence_size']=100.0;$deny(fn()=>$service->run($actor,$bad),'noninteger evidence size');
    $bad=$p;$bad['provider_ref']="bad\r\nreceipt";$deny(fn()=>$service->run($actor,$bad),'header injection forbidden');
    $db->row['EVENT_TYPE']='SETTLEMENT_VERIFIED';$db->row['EVENT_KEY']=hash('sha256','UC090|NOTIFY|'.$case.'|SETTLEMENT_VERIFIED');
    $terminal=$inspect;$terminal['event_type']='SETTLEMENT_VERIFIED';$service->run($actor,$terminal);
    $ok($db->locks===['FLOW','CHOICE','TERMINAL','OUTBOX'],'terminal lock order before outbox');
    echo "$n PASS / 0 FAIL\n";
}
