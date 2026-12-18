<?php
declare(strict_types=1);

namespace Prisma\Sif\Service {
    // Only the external identity, receipt and snapshot are doubles. The
    // consent service, commercial evidence verifier and audit are original.
    final class LateDiscountPayerIdentity {
        public bool $active=true;
        public function __construct(public string $key) {}
        public function lockCurrent(\PDO $db):array {
            $GLOBALS['consentLockTrace'][]='identity';
            if (!$db->inTransaction()||!$this->active) throw new \DomainException('Identity revoked');
            return [];
        }
        public function assertControlsPayerKey(string $key):void {
            if ($key!==$this->key) throw new \DomainException('Other owner');
        }
        public function fingerprint():string {return hash('sha256',$this->key);}
        public function actorId():string {return 'UC090.PAYER.'.hash('sha256',$this->key);}
    }
    final class CourseTermsFundEvidence {
        public static function verifiedReceiptReader(\Closure $approval,bool $private=false):\Closure {
            return static function($sif,$web,$id,$root,$source)use($approval,$private):array {
                if (!$private||$approval($sif,$web,$GLOBALS['receipt'])!==true) return [];
                return $GLOBALS['receipt']+['_private_receipt'=>$GLOBALS['anchors']];
            };
        }
    }
    final class TransitionalEnrollmentFundSnapshot {
        public function read(\PDO $db,int $id,callable $evidence,?int $destination=null):array {
            $roots=$GLOBALS['roots'];$r=$evidence($db,$id,$roots,$destination);
            return ['receipts_verified'=>true,'ledger_cents'=>$GLOBALS['ledger'],'web_cents'=>$r['web_cents'],
                'receipt_attributions_by_lot'=>$roots,'eligible_lots'=>array_map(static fn($v)=>$v['remaining_cents'],$roots)];
        }
    }
}
namespace {
    use Prisma\Sif\Service\CourseDestinationConsent as Consent;
    use Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence as Shared;
    use Prisma\Sif\Service\LateDiscountPayerIdentity as Identity;
    $src=__DIR__.'/../../src/';
    foreach (['Domain/UuidGenerator','Exception/SifException','Repository/SifAuditEventRepository',
        'Repository/EnrollmentPaymentFlowLockRepository','Service/SensitiveDiscountPaymentFence',
        'Service/ManualFirstFractionRuntimeDatabaseGuard','Service/CourseReceiptOwnershipJournal','Service/TransitionalEnrollmentCommercialEvidence',
        'Service/CourseDestinationConsent'] as $name) require_once $src.$name.'.php';
    final class ConsentDb extends PDO {
        public bool $active=true;
        public string $database='sif_dev',$driver='mysql';
        public array $events=[],$webRows=[];
        public ?int $pendingDocumentary=null;
        public bool $pendingOnlyWhenLocked=false;
        public string $now='2026-12-17 01:00:00.000000';
        public function __construct() {}
        public function inTransaction():bool {return $this->active;}
        public function getAttribute(int $attribute):mixed {return $attribute===PDO::ATTR_DRIVER_NAME?$this->driver:PDO::ERRMODE_EXCEPTION;}
        public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
            $stmt=new ConsentStmt($this,$query);$stmt->execute();return $stmt;
        }
        public function prepare(string $sql,array $options=[]):PDOStatement|false {
            if (!$this->active) throw new LogicException('Unbound query');
            return new ConsentStmt($this,$sql);
        }
    }
    final class ConsentStmt extends PDOStatement {
        private array $rows=[];
        private mixed $value=false;
        public function __construct(private ConsentDb $db,private string $sql) {}
        public function execute(?array $params=null):bool {
            $s=$this->sql;$db=$this->db;
            if ($s==='SELECT DATABASE()') {$this->value=$db->database;return true;}
            if ($s==='SELECT UTC_TIMESTAMP(6)') {$this->value=$db->now;return true;}
            if (str_contains($s,'FROM commercial_operation o WHERE')) {
                $id=(int)$params[0];$locked=str_contains($s,'FOR UPDATE');
                $GLOBALS['consentLockTrace'][]=($locked?'documentary-locked:':'documentary-preflight:').$id;
                $this->rows=$db->pendingDocumentary===$id&&(!$db->pendingOnlyWhenLocked||$locked)
                    ?[['UUID_OPERATION'=>'pending-operation']]:[];return true;
            }
            if (str_contains($s,'FROM discount_validation WHERE UUID_OPERATION=?')) {
                $this->rows=[];return true;
            }
            if (str_contains($s,'INSERT IGNORE INTO enrollment_payment_flow_lock')) {
                if (($params[0]??null)!=='INSCRIPCIO') throw new LogicException('Wrong FLOW type');
                return true;
            }
            if (str_contains($s,'FROM enrollment_payment_flow_lock')) {
                if (($params[0]??null)!=='INSCRIPCIO'||!str_contains($s,'FOR UPDATE')) throw new LogicException('Wrong FLOW read');
                $GLOBALS['consentLockTrace'][]='flow:'.$params[1];$this->value=$params[1];return true;
            }
            if (str_contains($s,'FROM inscripcions WHERE ID=?')) {
                $GLOBALS['consentLockTrace'][]='web:'.$params[0];
                $this->rows=isset($db->webRows[$params[0]])?[$db->webRows[$params[0]]]:[];return true;
            }
            if (str_contains($s,'FROM inscripcions WHERE IDPAG=?')) {
                $this->rows=array_values(array_map(static fn($r)=>['ID'=>$r['ID']],
                    array_filter($db->webRows,static fn($r)=>(int)$r['IDPAG']===$params[0])));return true;
            }
            if (str_contains($s,'INSERT INTO sif_audit_event')) {
                $event=array_combine(['UUID_EVENT','REQUEST_ID','CORRELATION_ID','CAUSATION_ID','ACTION','RESULT',
                    'RESOURCE_TYPE','RESOURCE_ID','SOURCE_ENVIRONMENT','SOURCE_CHANNEL','ACTOR_TYPE','ACTOR_ID',
                    'ACTOR_ROLE','REASON_CODE','BEFORE_HASH','AFTER_HASH','CHANGESET_JSON','ERROR_CODE','OCCURRED_AT'],$params);
                $json=json_decode($event['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);ksort($json);
                $event['CHANGESET_JSON']=json_encode($json,JSON_THROW_ON_ERROR);
                $db->events[]=$event;return true;
            }
            if (str_contains($s,'FROM sif_audit_event')&&str_contains($s,'FOR UPDATE')) {
                $GLOBALS['consentLockTrace'][]='audit';
                $this->rows=array_values(array_filter($db->events,static fn($r)=>$r['RESOURCE_TYPE']===$params[0]
                    &&(str_contains($s,'AND UUID_EVENT=?')?$r['UUID_EVENT']:$r['CORRELATION_ID'])===$params[1]));return true;
            }
            throw new LogicException('Unexpected SQL: '.$s);
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
            return $mode===PDO::FETCH_COLUMN?array_column($this->rows,'ID'):$this->rows;
        }
        public function fetchColumn(int $column=0):mixed {return $this->value;}
        public function errorCode():?string {return '00000';}
    }
    putenv('SIF_ENV=development');putenv('SIF_COURSE_TRANSFER_CONSENT_DEV=1');
    $GLOBALS['consentLockTrace']=[];
    $sif=new ConsentDb();$web=new ConsentDb();$web->database='web_dev';
    $web->webRows=[42=>['ID'=>'42','IDPAG'=>'27','TIPUS_INSC'=>'I','PAGAMENT'=>'50.00','A_PAGAR'=>'20.00','INSC CURS'=>'X'],
        43=>['ID'=>'43','IDPAG'=>'28','TIPUS_INSC'=>'I','PAGAMENT'=>'0.00','A_PAGAR'=>'70.00','INSC CURS'=>'1']];
    $lot='11111111-1111-1111-1111-111111111111';$payment='22222222-2222-2222-2222-222222222222';
    $invoice='33333333-3333-3333-3333-333333333333';$request='44444444-4444-4444-4444-444444444444';
    $other='55555555-5555-5555-5555-555555555555';$owner=hash('sha256','PERSON|owner-42');
    $root=['root_movement_uuid'=>$lot,'uuid_payment'=>$payment,'uuid_factura'=>$invoice,
        'line_id'=>5,'root_enrollment_id'=>42,'remaining_cents'=>5000,'current_invoice_uuid'=>$invoice];
    $GLOBALS['roots']=[$lot=>$root];$GLOBALS['ledger']=5000;
    $receipt=['verified'=>true,'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>'accounting:42',
        'lot_uuid'=>$lot,'root_movement_uuid'=>$lot,'uuid_payment'=>$payment,'uuid_factura'=>$invoice,
        'line_id'=>5,'root_enrollment_id'=>42,'current_enrollment_id'=>42,'current_idpag'=>27,
        'remaining_cents'=>5000,'owner_key'=>$owner];
    $anchors=['certificate_fingerprint'=>str_repeat('a',64),'coverage_fingerprint'=>str_repeat('b',64)];
    $GLOBALS['receipt']=$receipt;$GLOBALS['anchors']=$anchors;
    $identity=new Identity('verified-receipt-'.$owner);$destOverride=[];$consentOverride=[];$approved=true;
    $service=new Consent(static function($db,$legacy,$scope)use(&$destOverride,$owner){
        return $destOverride+['verified'=>true,'scope_hash'=>Consent::digest($scope),'owner_key'=>$owner,
            'proof_hash'=>str_repeat('c',64)];
    },static function($db,$legacy,$scope,$request)use(&$consentOverride,$identity){
        return $consentOverride+['verified'=>true,'purpose'=>Consent::PURPOSE,'request_id'=>$request,
            'scope_hash'=>Consent::digest($scope),'accepted'=>true,'proof_hash'=>str_repeat('d',64),
            'valid_until'=>'2026-12-18 00:00:00.000000','identity'=>$identity];
    });
    $source=Shared::lockedIndividual($web,42);$target=Shared::lockedIndividual($web,43);
    $provider=$service->provider();$read=static fn()=>$provider($sif,$web,$lot,$root,$source,$target,$owner,$receipt,$anchors);
    $capture=static function(?string $id=null)use($service,$sif,$web,$lot,$request,&$approved){
        return $service->captureFromSnapshot($sif,$web,$id??$request,42,43,$lot,static fn()=>[],
            static fn()=>$approved);
    };
    $n=0;$ok=static function(bool $v)use(&$n){if (!$v) throw new RuntimeException('Consent assertion '.($n+1));++$n;};
    $deny=static function(callable $f)use($ok){try {$f();}catch (DomainException $e){$ok(true);return;}throw new RuntimeException('Expected REVIEW');};
    $ok($read()===[]&&$sif->events===[]);
    $unsafe=static function(callable $f)use($ok){try {$f();}catch (LogicException|\Prisma\Sif\Exception\SifException $e){$ok(true);return;}throw new RuntimeException('Expected unsafe target rejection');};
    $sif->database='factures';$unsafe($capture);$unsafe($read);$sif->database='sif_dev';
    $web->database='gestio';$unsafe($capture);$unsafe($read);$web->database='web_dev';
    $web->driver='sqlite';$unsafe($capture);$web->driver='mysql';
    $bad=new Consent(static function($db,$legacy){$legacy->database='gestio';return [];},static fn()=>throw new LogicException('Consent callback must not run'));
    $unsafe(static fn()=>$bad->captureFromSnapshot($sif,$web,$request,42,43,$lot,static fn()=>[],static fn()=>true));
    $ok($sif->events===[]);$web->database='web_dev';
    // Both scopes must be fenced before a WEB row or audit lookup.
    foreach ([42,43] as $pending) {
        $sif->pendingDocumentary=$pending;$GLOBALS['consentLockTrace']=[];
        $unsafe($capture);
        $trace=$GLOBALS['consentLockTrace'];
        $ok(count(array_filter($trace,static fn($v)=>str_starts_with($v,'web:')))===0&&$sif->events===[]);
    }
    $sif->pendingDocumentary=43;$sif->pendingOnlyWhenLocked=true;$GLOBALS['consentLockTrace']=[];
    $unsafe($capture);
    $ok($GLOBALS['consentLockTrace']===['documentary-preflight:42','documentary-preflight:43',
        'flow:42','documentary-locked:42','flow:43','documentary-locked:43']&&$sif->events===[]);
    $sif->pendingDocumentary=null;$sif->pendingOnlyWhenLocked=false;
    $GLOBALS['consentLockTrace']=[];
    $deny(static fn()=>$service->captureFromSnapshot($sif,$web,$request,43,42,$lot,static fn()=>[],static fn()=>false));
    $ok(array_slice($GLOBALS['consentLockTrace'],0,8)===['documentary-preflight:42','documentary-preflight:43',
        'flow:42','documentary-locked:42','flow:43','documentary-locked:43','web:42','web:43']);
    $GLOBALS['consentLockTrace']=[];
    $unsafe(static fn()=>$service->captureFromSnapshot($sif,$web,$request,0,43,$lot,static fn()=>[],static fn()=>true));
    $ok($GLOBALS['consentLockTrace']===[]);
    $approved=false;$deny($capture);$approved=true;
    $GLOBALS['ledger']=4999;$deny($capture);$GLOBALS['ledger']=5000;
    $GLOBALS['roots']=[];$deny($capture);$GLOBALS['roots']=[$lot=>$root];
    foreach (['verified'=>false,'owner_key'=>str_repeat('f',64),'scope_hash'=>'bad','proof_hash'=>'bad'] as $k=>$v) {
        $destOverride=[$k=>$v];$deny($capture);$ok($sif->events===[]);
    }$destOverride=[];
    foreach (['accepted'=>false,'purpose'=>'UC090_PAYER_CHOICE_V1','verified'=>false,'scope_hash'=>'bad',
        'request_id'=>$other,'proof_hash'=>str_repeat('c',64),'valid_until'=>$sif->now,'identity'=>new Identity('verified-receipt-'.str_repeat('f',64))] as $k=>$v) {
        $consentOverride=[$k=>$v];$deny($capture);$ok($sif->events===[]);
    }$consentOverride=[];
    $GLOBALS['consentLockTrace']=[];
    $first=$capture();$ok(!$first['idempotency_reused']&&!$first['financial_effect_authorized']&&count($sif->events)===1);
    $ok(array_slice($GLOBALS['consentLockTrace'],0,8)===['documentary-preflight:42','documentary-preflight:43',
        'flow:42','documentary-locked:42','flow:43','documentary-locked:43','web:42','web:43']);
    $ok($capture()['consent_ref']===$first['consent_ref']&&count($sif->events)===1);
    // Ordinary proof denial can be REVIEW; an unsafe context must not be.
    $exactFailure=static function(callable $fn,string $expected)use($ok):void {
        try {$fn();}catch (\Throwable $e) {$ok($e::class===$expected);return;}
        throw new RuntimeException('Expected callback failure');
    };
    $validDestination=static fn($db,$legacy,$scope)=>[
        'verified'=>true,'scope_hash'=>Consent::digest($scope),'owner_key'=>$owner,
        'proof_hash'=>str_repeat('c',64)];
    $validConsent=static fn($db,$legacy,$scope,$request)=>[
        'verified'=>true,'purpose'=>Consent::PURPOSE,'request_id'=>$request,
        'scope_hash'=>Consent::digest($scope),'accepted'=>true,'proof_hash'=>str_repeat('d',64),
        'valid_until'=>'2026-12-18 00:00:00.000000','identity'=>$identity];
    $ordinary=static fn()=>throw new DomainException('ordinary review');
    $badWeb=static function($db,$legacy){$legacy->database='gestio';throw new DomainException('ordinary review');};
    $badSif=static function($db,$legacy){$db->database='factures';throw \Prisma\Sif\Exception\SifException::conflict('ordinary conflict');};
    $badTx=static function($db,$legacy){$legacy->active=false;throw new DomainException('ordinary review');};
    $reset=static function()use($sif,$web):void {
        $sif->database='sif_dev';$sif->active=true;
        $web->database='web_dev';$web->active=true;
    };
    foreach ([$badWeb,$badSif,$badTx] as $failure) {
        foreach ([new Consent($failure,$validConsent),new Consent($validDestination,$failure)] as $badService) {
            $badProvider=$badService->provider();
            try {$exactFailure(static fn()=>$badProvider($sif,$web,$lot,$root,$source,$target,$owner,$receipt,$anchors),LogicException::class);}
            finally {$reset();}
            try {$exactFailure(static fn()=>$badService->captureFromSnapshot($sif,$web,$request,42,43,$lot,static fn()=>[],static fn()=>true),LogicException::class);}
            finally {$reset();}
        }
        try {$exactFailure(static fn()=>$service->captureFromSnapshot($sif,$web,$request,42,43,$lot,$failure,static fn()=>true),LogicException::class);}
        finally {$reset();}
        try {$exactFailure(static fn()=>$service->captureFromSnapshot($sif,$web,$request,42,43,$lot,static fn()=>[],$failure),LogicException::class);}
        finally {$reset();}
    }
    foreach ([new Consent($ordinary,$validConsent),new Consent($validDestination,$ordinary)] as $deniedService) {
        $deniedProvider=$deniedService->provider();
        $ok($deniedProvider($sif,$web,$lot,$root,$source,$target,$owner,$receipt,$anchors)===[]);
        $exactFailure(static fn()=>$deniedService->captureFromSnapshot($sif,$web,$request,42,43,$lot,static fn()=>[],static fn()=>true),DomainException::class);
    }
    $ok(count($sif->events)===1);
    $originalScope=Consent::scope($lot,$root,$source,$target,$owner,$receipt,$anchors);
    $recover=static fn()=>$service->reconcileLocked($sif,$originalScope,$request,$identity);
    $history=static fn()=>$service->historicalCaptureLocked($sif,$first['consent_ref']);
    $record=$history();
    $ok($record['status']==='CAPTURE_RECORDED'&&$record['scope']===$originalScope
        &&$record['request_id']===$request&&!$record['consumption_verified']
        &&!$record['current_consent_verified']&&!$record['financial_effect_authorized']);
    $deny(static fn()=>$service->historicalCaptureLocked($sif,$other));
    $originalEvents=$sif->events;
    $payload=json_decode($originalEvents[0]['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
    $changed=$originalScope;$changed['remaining_cents']=4999;
    $payload['scope_json']=json_encode($changed,JSON_THROW_ON_ERROR);
    $sif->events[0]['CHANGESET_JSON']=json_encode($payload,JSON_THROW_ON_ERROR);
    $deny($history);$ok($read()===[]);$sif->events=$originalEvents;
    // V1 ACK remains readable only with its supplied original scope.
    $payload=json_decode($originalEvents[0]['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
    $payload['version']=1;unset($payload['scope_json']);$v1=[];
    foreach (['version','request_id','scope_hash','destination_proof_hash','consent_proof_hash','identity_hash','actor_id','valid_until'] as $key)
        $v1[$key]=$payload[$key];
    $sif->events[0]['CHANGESET_JSON']=json_encode($v1,JSON_THROW_ON_ERROR);
    $sif->events[0]['AFTER_HASH']=Consent::digest($v1);
    $ok($recover()['status']==='RECORDED');$deny($history);$ok($read()===[]);
    $sif->events=$originalEvents;
    $duplicate=$originalEvents[0];$duplicate['UUID_EVENT']=$other;$sif->events[]=$duplicate;
    $deny($history);$sif->events=$originalEvents;
    $destOverride=['verified'=>false];$consentOverride=['accepted'=>false];
    $GLOBALS['consentLockTrace']=[];
    $ack=$recover();$ok($GLOBALS['consentLockTrace']===['audit','identity']);
    $ok($ack['status']==='RECORDED'&&$ack['consent_ref']===$first['consent_ref']
        &&!$ack['current_consent_verified']&&!$ack['financial_effect_authorized']);
    $deny(static fn()=>$service->reconcileLocked($sif,$originalScope,$other,$identity));
    $deny(static fn()=>$service->reconcileLocked($sif,['remaining_cents'=>4000]+$originalScope,$request,$identity));
    $deny(static fn()=>$service->reconcileLocked($sif,$originalScope,$request,new Identity('verified-receipt-'.str_repeat('f',64))));
    $destOverride=[];$consentOverride=[];
    $ok(count($sif->events)===1);
    $deny(static fn()=>$capture($other));
    $proof=$read();$ok(Shared::verifiedOwner($lot,$root,$source,$target,$receipt+$proof)===$owner);
    $ok($proof['consent_cents']===5000&&$proof['consent_ref']===$first['consent_ref']&&!isset($proof['identity_hash']));
    $ok($provider($sif,$web,$lot,$root,$source,['price_cents'=>7100]+$target,$owner,$receipt,$anchors)===[]);
    $ok($provider($sif,$web,$lot,$root,$source,['idpag'=>29]+$target,$owner,$receipt,$anchors)===[]);
    $ok($provider($sif,$web,$lot,$root,$source,$target,$owner,$receipt,['certificate_fingerprint'=>str_repeat('e',64)]+$anchors)===[]);
    $ok($provider($sif,$web,$lot,['remaining_cents'=>4000]+$root,$source,$target,$owner,['remaining_cents'=>4000]+$receipt,$anchors)===[]);
    $ok($provider($sif,$web,$lot,$root,$source,$target,$owner,$receipt,null)===[]);
    $destOverride=['owner_key'=>str_repeat('f',64)];$ok($read()===[]);$destOverride=[];
    $consentOverride=['accepted'=>false];$ok($read()===[]);$consentOverride=[];
    $consentOverride=['proof_hash'=>str_repeat('e',64)];$ok($read()===[]);$consentOverride=[];
    $identity->active=false;$ok($read()===[]);$deny($recover);$identity->active=true;
    $sif->now='2026-12-18 00:00:00.000000';$ok($read()===[]);
    $ok($recover()['expiry_state']==='EXPIRED'&&!$recover()['financial_effect_authorized']);
    $ok($history()['status']==='CAPTURE_RECORDED'&&!$history()['current_consent_verified']);
    $sif->now='2026-12-17 01:00:00.000000';
    $old=$sif->events;$sif->events[0]['REQUEST_ID']=$other;$ok($read()===[]);$sif->events=$old;
    $sif->events[0]['CHANGESET_JSON']='bad';$ok($read()===[]);$sif->events=$old;
    $sif->events[]=$old[0];$ok($read()===[]);$sif->events=$old;
    putenv('SIF_COURSE_TRANSFER_CONSENT_DEV=0');$ok($read()===[]);
    try {$capture();throw new RuntimeException('Expected disabled capture');}catch (LogicException $e){$ok(true);}
    $ok($sif->active&&$web->active&&count($sif->events)===1);
    echo "Destination consent: $n assertions PASS\n";
}
