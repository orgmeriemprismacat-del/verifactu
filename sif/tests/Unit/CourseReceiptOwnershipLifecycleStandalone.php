<?php
declare(strict_types=1);

namespace Prisma\Sif\Service {
    // The receipt-scope DB reader is tested separately; never use this double in runtime.
    final class LateDiscountVerifiedReceiptPayerReader {
        public function receiptScope(\PDO $db,string $payment,int $id,bool $owner=true):array {
            if (!$db->inTransaction()||!$db->flow||!$owner||$payment!==$GLOBALS['payment']||$id!==42)
                throw new \DomainException('Unbound receipt');
            return $GLOBALS['receipt'];
        }
    }
}
namespace {
    use Prisma\Sif\Service\CourseReceiptOwnershipJournal as Journal;
    use Prisma\Sif\Service\CourseReceiptOwnershipProducer as Producer;
    use Prisma\Sif\Service\SharedReceiptVerifiedOwnerResolver as Resolver;
    use Prisma\Sif\Exception\SifException;
    $src=__DIR__.'/../../src/';
    foreach (['Domain/UuidGenerator','Exception/SifException','Repository/SifAuditEventRepository',
        'Repository/EnrollmentPaymentFlowLockRepository','Service/ManualFirstFractionRuntimeDatabaseGuard','Service/CourseReceiptOwnershipJournal',
        'Service/CourseReceiptOwnershipProducer','Service/CourseReceiptOwnershipSource','Service/SharedReceiptVerifiedOwnerResolver'] as $name)
        require_once $src.$name.'.php';

    final class OwnerLifecycleDb extends PDO {
        public bool $active=false,$flow=false,$failAudit=false,$loseCommit=false;
        public string $database='sif_dev',$driver='mysql';
        public ?array $row=null;
        public array $events=[],$backup=[];
        public string $now='2026-12-17 00:00:00.000000';
        public function __construct() {}
        public function inTransaction():bool {return $this->active;}
        public function getAttribute(int $attribute):mixed {return $attribute===PDO::ATTR_DRIVER_NAME?$this->driver:PDO::ERRMODE_EXCEPTION;}
        public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
            $stmt=new OwnerLifecycleStatement($this,$query);$stmt->execute();return $stmt;
        }
        public function beginTransaction():bool {
            if ($this->active) throw new LogicException('nested');
            $this->backup=[$this->row,$this->events];$this->active=true;$this->flow=false;return true;
        }
        public function commit():bool {
            $this->active=false;$this->flow=false;
            if ($this->loseCommit) {$this->loseCommit=false;throw new PDOException('lost ACK');}
            return true;
        }
        public function rollBack():bool {
            [$this->row,$this->events]=$this->backup;$this->active=false;$this->flow=false;return true;
        }
        public function prepare(string $query,array $options=[]):PDOStatement|false {
            if (!$this->active) throw new LogicException('unbound query');
            return new OwnerLifecycleStatement($this,$query);
        }
    }
    final class OwnerLifecycleStatement extends PDOStatement {
        private array $rows=[];private mixed $value=false;private int $affected=0;
        public function __construct(private OwnerLifecycleDb $db,private string $sql) {}
        public function execute(?array $params=null):bool {
            $s=$this->sql;$db=$this->db;
            if (str_contains($s,'INSERT IGNORE INTO enrollment_payment_flow_lock')) {
                if ($params!==['INSCRIPCIO',42]) throw new LogicException('wrong lock');
                return true;
            }
            if (str_contains($s,'FROM enrollment_payment_flow_lock')) {
                if ($params!==['INSCRIPCIO',42]||!str_contains($s,'FOR UPDATE')) throw new LogicException('wrong lock read');
                $db->flow=true;$this->value=42;return true;
            }
            if ($s==='SELECT DATABASE()') {$this->value=$db->database;return true;}
            if ($s==='SELECT UTC_TIMESTAMP(6)') {$this->value=$db->now;return true;}
            if (str_contains($s,'INSERT INTO shared_receipt_verified_owner')) {
                if (!$db->flow||$db->row!==null) throw new LogicException('unsafe insert');
                $db->row=array_combine(['DS_ORDER','UUID_OPERATION','IDPAG','ID_INSC','PAYER_TYPE','PAYER_REF',
                    'OWNER_TYPE','OWNER_REF','OWNERSHIP_BASIS','EVIDENCE_SOURCE','EVIDENCE_REF','VERIFIED_BY','VERIFIED_AT'],$params);
                $this->affected=1;return true;
            }
            if (str_contains($s,'FROM shared_receipt_verified_owner')) {
                if ($params!==['RDS123456']||!str_contains($s,'FOR UPDATE')) throw new LogicException('unsafe owner read');
                $this->rows=$db->row===null?[]:[$db->row];return true;
            }
            if (str_contains($s,'INSERT INTO sif_audit_event')) {
                if (!$db->flow) throw new LogicException('audit without FLOW');
                if ($db->failAudit) return false;
                $event=array_combine(['UUID_EVENT','REQUEST_ID','CORRELATION_ID','CAUSATION_ID','ACTION','RESULT',
                    'RESOURCE_TYPE','RESOURCE_ID','SOURCE_ENVIRONMENT','SOURCE_CHANNEL','ACTOR_TYPE','ACTOR_ID',
                    'ACTOR_ROLE','REASON_CODE','BEFORE_HASH','AFTER_HASH','CHANGESET_JSON','ERROR_CODE','OCCURRED_AT'],$params);
                // MySQL JSON is not guaranteed to preserve application key order.
                $json=json_decode($event['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);ksort($json);
                $event['CHANGESET_JSON']=json_encode($json,JSON_THROW_ON_ERROR);
                $db->events[]=$event;return true;
            }
            if (str_contains($s,'FROM sif_audit_event')) {
                if (!str_contains($s,'FOR UPDATE')||$params!==['COURSE_OWNER_CERT',substr(Journal::reference('RDS123456',42),strlen(Journal::PREFIX))])
                    throw new LogicException('unsafe audit read');
                $this->rows=$db->events;return true;
            }
            throw new LogicException('Unexpected SQL: '.$s);
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
        public function fetchColumn(int $column=0):mixed {return $this->value;}
        public function rowCount():int {return $this->affected;}
    }

    $payment='11111111-1111-1111-1111-111111111111';$operation='22222222-2222-2222-2222-222222222222';
    $request='33333333-3333-3333-3333-333333333333';$revoke='44444444-4444-4444-4444-444444444444';
    $other='55555555-5555-5555-5555-555555555555';$actor='accounting-1';
    $route=['receipt_reference'=>'RDS123456','uuid_operation'=>$operation,'idpag'=>27,
        'uuid_payment'=>$payment,'coverage_fingerprint'=>str_repeat('c',64)];
    $GLOBALS['receipt']=['route'=>$route,'global'=>['confirmed_charge_cents'=>5000,'snapshot_fingerprint'=>str_repeat('c',64)]];
    $grant=true;$override=[];
    $producer=new Producer(static function($db,$a,$action,$context)use(&$grant,$actor){
        if (!$db->flow||$a!==$actor||$context['action']!==$action) throw new LogicException('bad grant scope');
        return $grant;
    },static function($db,$a,$context)use(&$override){
        if (!$db->flow) throw new LogicException('unbound proof');
        if ($context['action']==='REVOKE') return $override+['verified'=>true,'context'=>$context,'proof_hash'=>str_repeat('d',64)];
        return $override+['verified'=>true,'scope'=>$context['scope'],'proof_reference'=>$context['proof_reference'],
            'proof_hash'=>str_repeat('b',64),'valid_until'=>'2026-12-18 00:00:00.000000',
            'payer_type'=>'ENTITY','payer_ref'=>'company-7','owner_type'=>'PERSON','owner_ref'=>'owner-8',
            'basis'=>'THIRD_PARTY','evidence_source'=>'ACCOUNTING_APPROVED'];
    });
    $db=new OwnerLifecycleDb();$n=0;
    $ok=static function(bool $v)use(&$n):void {if (!$v) throw new RuntimeException('Assertion '.($n+1));++$n;};
    $deny=static function(Closure $f)use($ok):void {
        try {$f();} catch (DomainException|SifException $e) {$ok(true);return;}
        throw new RuntimeException('Expected REVIEW');
    };
    $issue=static fn(?string $id=null)=>$producer->issue($db,$id??$request,$actor,42,$payment,'private-proof-1');
    $resolve=static function(array $r,bool $private=false)use($db):array {
        $db->beginTransaction();try {return (new Resolver())->resolve($db,$r,[['id_insc'=>42]],$private);}
        finally {$db->rollBack();}
    };
    putenv('SIF_ENV=development');putenv('SIF_COURSE_OWNER_CERT_DEV=0');
    try {$issue();throw new RuntimeException('Expected disabled');}catch (LogicException $e){$ok(!$db->active&&$db->row===null);}
    putenv('SIF_COURSE_OWNER_CERT_DEV=1');
    foreach (['factures','sif_pre','sif_test'] as $name) {
        $db->database=$name;$deny($issue);$ok(!$db->active&&$db->row===null&&$db->events===[]);
    }$db->database='sif_dev';
    $db->driver='sqlite';$deny($issue);$ok(!$db->active&&$db->row===null);$db->driver='mysql';
    $unsafe=new Producer(static function($db){$db->database='factures';return true;},static fn()=>throw new LogicException('Proof must not run'));
    $contextFailure=static function(callable $fn)use($ok):void {
        try {$fn();}catch (\Throwable $e) {$ok($e::class===LogicException::class);return;}
        throw new RuntimeException('Expected unsafe certificate context');
    };
    $contextFailure(static fn()=>$unsafe->issue($db,$request,$actor,42,$payment,'private-proof-1'));
    $ok(!$db->active&&$db->row===null&&$db->events===[]);$db->database='sif_dev';
    // Closing a transaction is not evidence that the owner's operation
    // rolled back. Even a domain denial must require historical recovery.
    $uncertain=static function(callable $fn)use($ok):void {
        try {$fn();}catch (\Throwable $e) {
            $ok($e::class===RuntimeException::class
                &&str_contains($e->getMessage(),'transaction outcome uncertain')
                &&$e->getPrevious()!==null);
            return;
        }
        throw new RuntimeException('Expected uncertain outcome');
    };
    $closeCallbacks=[
        static function($db){$db->commit();throw new DomainException('ordinary review');},
        static function($db){$db->rollBack();throw SifException::conflict('ordinary conflict');},
        static function($db){$db->commit();return true;},
    ];
    foreach ($closeCallbacks as $close) {
        foreach ([new Producer($close,static fn()=>throw new LogicException('Proof must not run')),
            new Producer(static fn()=>true,$close)] as $interrupted) {
            $uncertain(static fn()=>$interrupted->issue($db,$request,$actor,42,$payment,'private-proof-1'));
            $ok(!$db->active&&$db->row===null&&$db->events===[]);
        }
    }
    // Context failures are fatal even when the callback throws REVIEW.
    $badContext=[
        static function($db){$db->database='factures';throw new DomainException('ordinary review');},
        static function($db){$db->driver='sqlite';throw SifException::conflict('ordinary conflict');},
        static function(){putenv('SIF_ENV=production');throw new DomainException('ordinary review');},
    ];
    $resetContext=static function()use($db):void {
        $db->database='sif_dev';$db->driver='mysql';putenv('SIF_ENV=development');
    };
    foreach ($badContext as $fail) {
        foreach ([new Producer($fail,static fn()=>throw new LogicException('Proof must not run')),
            new Producer(static fn()=>true,$fail)] as $interrupted) {
            try {
                $contextFailure(static fn()=>$interrupted->issue($db,$request,$actor,42,$payment,'private-proof-1'));
                $ok(!$db->active&&$db->row===null&&$db->events===[]);
            } finally {$resetContext();}
        }
    }
    foreach ([false,1] as $grant) {$deny($issue);$ok(!$db->active&&$db->row===null&&$db->events===[]);}
    $grant=true;
    foreach (['verified'=>false,'scope'=>[],'proof_reference'=>'other','proof_hash'=>'invalid',
        'valid_until'=>$db->now,'payer_type'=>'UNKNOWN','owner_ref'=>'','basis'=>'DIRECT','evidence_source'=>'OTP'] as $k=>$v) {
        $override=[$k=>$v];$deny($issue);$ok($db->row===null&&$db->events===[]&&!$db->active);
    }
    $override=[];$db->failAudit=true;$deny($issue);$ok($db->row===null&&$db->events===[]);$db->failAudit=false;
    $db->loseCommit=true;
    try {$issue();throw new LogicException('Expected uncertain commit');}
    catch (RuntimeException $e) {$ok(str_contains($e->getMessage(),'COMMIT uncertain')&&$db->row!==null&&count($db->events)===1);}
    $recover=static function(string $op,string $id,string $ref)use($producer,$db,$actor):array {
        $db->beginTransaction();$db->flow=true;
        try {return $producer->reconcileLocked($db,$id,$actor,42,'RDS123456',$op,$ref);}
        finally {$db->rollBack();}
    };
    $override=['verified'=>false];
    $ack=$recover('ISSUE',$request,'private-proof-1');
    $ok($ack['status']==='RECORDED'&&$ack['lifecycle_state']==='UNEXPIRED'
        &&!$ack['current_evidence_verified']&&!$ack['financial_effect_authorized']);
    $deny(static fn()=>$recover('ISSUE',$other,'private-proof-1'));
    $deny(static fn()=>$recover('ISSUE',$request,'wrong-reference'));
    $grant=false;$deny(static fn()=>$recover('ISSUE',$request,'private-proof-1'));$grant=true;
    $ok(count($db->events)===1);
    $override=[];
    $issued=$issue();$ok($issued['status']==='ISSUED'&&$issued['idempotency_reused']===true&&$issued['financial_effect_authorized']===false);
    $ok($db->row['PAYER_REF']==='company-7'&&$db->row['OWNER_REF']==='owner-8');
    $ok(count($db->events)===1&&$issued['audit_event']===$db->events[0]['UUID_EVENT']);
    $fp=$issued['certificate_fingerprint'];$initial=$db->row;
    $p=$resolve($route,true);$ok($p['owners'][42]['certificate_fingerprint']===$fp&&$p['owners'][42]['managed_approval']['proof_hash']===str_repeat('b',64));
    $p=$resolve($route,false);
    foreach (['managed_approval','certificate_fingerprint'] as $field)
        $ok(!array_key_exists($field,$p['owners'][42]));
    foreach (['uuid_payment'=>$other,'coverage_fingerprint'=>str_repeat('e',64)] as $k=>$v) {$deny(static fn()=>$resolve([$k=>$v]+$route));}
    $old=$db->events;$db->events=[];$deny(static fn()=>$resolve($route));$db->events=$old;
    foreach (['valid_until'=>'2027-01-01 00:00:00.000000','proof_hash'=>str_repeat('f',64),
        'proof_reference_hash'=>str_repeat('e',64)] as $field=>$value) {
        $p=json_decode($old[0]['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
        $p[$field]=$value;$db->events[0]['CHANGESET_JSON']=json_encode($p,JSON_THROW_ON_ERROR);
        $deny(static fn()=>$resolve($route));$db->events=$old;
    }
    $db->events[0]['REQUEST_ID']=$other;$deny(static fn()=>$resolve($route));$db->events=$old;
    $deny(static fn()=>$issue($other));
    $override=['proof_hash'=>str_repeat('e',64)];$deny($issue);$override=[];
    $ok($db->row===$initial&&count($db->events)===1);
    $db->now='2026-12-18 00:00:00.000000';$deny(static fn()=>$resolve($route));$deny($issue);
    $ack=$recover('ISSUE',$request,'private-proof-1');$ok($ack['lifecycle_state']==='EXPIRED'&&!$ack['financial_effect_authorized']);
    foreach ($closeCallbacks as $close) {
        foreach ([new Producer($close,static fn()=>throw new LogicException('Proof must not run')),
            new Producer(static fn()=>true,$close)] as $interrupted) {
            $uncertain(static fn()=>$interrupted->revoke($db,$revoke,$actor,42,'RDS123456',$fp,'revocation-proof-1'));
            $ok(!$db->active&&$db->row===$initial&&count($db->events)===1);
        }
    }
    foreach ($badContext as $fail) {
        foreach ([new Producer($fail,static fn()=>throw new LogicException('Proof must not run')),
            new Producer(static fn()=>true,$fail)] as $interrupted) {
            try {
                $contextFailure(static fn()=>$interrupted->revoke($db,$revoke,$actor,42,'RDS123456',$fp,'revocation-proof-1'));
                $ok(!$db->active&&$db->row===$initial&&count($db->events)===1);
            } finally {$resetContext();}
        }
        // Historical ACK uses the same grant and leaves rollback to its caller.
        $interrupted=new Producer($fail,static fn()=>throw new LogicException('Proof must not run'));
        $db->beginTransaction();$db->flow=true;
        try {
            $contextFailure(static fn()=>$interrupted->reconcileLocked($db,$request,$actor,42,'RDS123456','ISSUE','private-proof-1'));
            $ok($db->active&&$db->row===$initial&&count($db->events)===1);
        } finally {
            $db->rollBack();$resetContext();
        }
    }
    $revokeCall=static fn(?string $id=null)=>$producer->revoke($db,$id??$revoke,$actor,42,'RDS123456',$fp,'revocation-proof-1');
    $grant=false;$deny($revokeCall);$grant=true;
    $override=['context'=>[]];$deny($revokeCall);$override=[];
    $db->failAudit=true;$deny($revokeCall);$db->failAudit=false;$ok($db->row===$initial&&count($db->events)===1);
    $revoked=$revokeCall();$ok($revoked['status']==='REVOKED'&&!$revoked['idempotency_reused']&&$db->row===$initial&&count($db->events)===2);
    $ok($revokeCall()['idempotency_reused']===true&&count($db->events)===2);
    $ack=$recover('REVOKE',$revoke,'revocation-proof-1');$ok($ack['lifecycle_state']==='REVOKED'&&$ack['audit_event']===$revoked['audit_event']);
    $ack=$recover('ISSUE',$request,'private-proof-1');$ok($ack['lifecycle_state']==='REVOKED'&&!$ack['current_evidence_verified']);
    $deny(static fn()=>$recover('REVOKE',$revoke,'wrong-reference'));
    $old=$db->events;$rp=json_decode($old[1]['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
    $rp['revocation_proof_hash']=str_repeat('f',64);$db->events[1]['CHANGESET_JSON']=json_encode($rp,JSON_THROW_ON_ERROR);
    $deny(static fn()=>$recover('REVOKE',$revoke,'revocation-proof-1'));$db->events=$old;
    $deny(static fn()=>$revokeCall($other));$override=['proof_hash'=>str_repeat('f',64)];$deny($revokeCall);$override=[];
    $db->now='2026-12-17 12:00:00.000000';
    $deny(static fn()=>$resolve($route));$deny(static fn()=>$resolve($route,true));$deny($issue);
    // Corruption of the journal is never interpreted as an active certificate.
    $old=$db->events;$db->events[1]['CAUSATION_ID']=$other;$deny(static fn()=>$resolve($route));$db->events=$old;
    $db->events[]=$old[1];$deny(static fn()=>$resolve($route));$db->events=$old;
    $db->row['OWNER_REF']='altered-owner';$deny(static fn()=>$resolve($route));$db->row=$initial;
    // Unmanaged historic rows retain the legacy path; no audit query required.
    $db->row['EVIDENCE_REF']='legacy-proof';$db->events=[];$legacy=$resolve($route);
    $ok($legacy['owners'][42]['evidence_ref']==='legacy-proof'&&!isset($legacy['owners'][42]['managed_approval']));
    putenv('SIF_ENV=production');
    try {$issue();throw new RuntimeException('Expected environment guard');}catch (LogicException $e){$ok(!$db->active);}
    echo "Ownership lifecycle: $n assertions PASS\n";
}
