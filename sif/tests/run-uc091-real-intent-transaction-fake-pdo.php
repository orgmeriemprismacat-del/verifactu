<?php
declare(strict_types=1);
namespace {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    require_once __DIR__.'/support/Uc091TwoPhaseFixture.php';
    require_once __DIR__.'/../src/Exception/SifException.php';
}
// Only infrastructure and pre-existing non-UC091 collaborators are replaced.
// The real RedsysGroupPaymentIntentService and all six UC091 classes execute.
namespace Prisma\Sif\Repository {
    final class LegacyGroupSnapshotRepository {
        public function loadByIdpag(\PDO $db,int $idpag,mixed $amount):array {return \Uc091IntentScenario::$raw;}
    }
    final class CommercialOperationRepository {
        public function findByUuid(\PDO $db,string $uuid,bool $locked=false):array {
            return ['UUID_OPERATION'=>$uuid,'UUID_FACTURA'=>\Uc091IntentScenario::$paid==='0.00'?'':'invoice-test',
                'UUID_INTENT'=>$db->linkedIntent];
        }
        public function linkIntent(\PDO $db,string $operation,string $intent):void {$db->linkedIntent=$intent;}
    }
    final class RedsysNotificationRepository {}
    final class RedsysPaymentIntentRepository {
        public function findUnnotifiedBySource(\PDO $db,string $source,string $event,bool $verified,int $idpag,bool $locked):array {return $db->pending;}
        public function hasValidatedNotificationForSource(\PDO $db,string $source,string $event):bool {return false;}
    }
    final class SharedInstallmentCommercialCoverageRepository {
        public function lockForNewInvoice(\PDO $db,string $operation,int $idpag):array {
            $db->coverageLocked=true;
            if (\Uc091IntentScenario::$mutateAtLock) (\Uc091IntentScenario::$mutateAtLock)();
            return ['fiscal'=>['source_type'=>'GRUP','uuid_operation'=>$operation,'contract_total'=>'300.00',
                'paid_before'=>\Uc091IntentScenario::$lockedPaid,'issued_coverage'=>[]],'recipient_key'=>'TEST'];
        }
    }
}
namespace Prisma\Sif\Service {
    final class LegacyGroupInvoicePayloadBuilder {
        public function build(array $snapshot):array {return \uc091phaseBuilder($snapshot);}
    }
    final class GroupInvoiceCommercialStager {
        public function stageAndEnrich(\PDO $db,array $snapshot,array $payload,int $idpag,bool $shared):array {
            $db->effects[]='stage';$payload['uuid_operation']='00000000-0000-4000-8000-000000000077';
            foreach ($payload['lines'] as $i=>$_) $payload['lines'][$i]['uuid_operation_line']='line-'.($i+1);
            if (\Uc091IntentScenario::$mutateStage) (\Uc091IntentScenario::$mutateStage)($payload);
            return $payload;
        }
    }
    final class RedsysPaymentIntentService {
        public function create(\PDO $db,array $input):array {
            $db->effects[]='intent';
            $db->pending[]=['UUID_INTENT'=>'00000000-0000-4000-8000-000000000001','DS_ORDER'=>$input['ds_order'],
                'IDPAG'=>$input['idpag'],'SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>$input['source_id'],
                'EXPECTED_AMOUNT'=>$input['expected_amount'],'CURRENCY'=>'EUR','TERMINAL'=>$input['terminal'],
                'STATUS'=>'PENDING','EXPIRES_AT'=>null,'SNAPSHOT_JSON'=>json_encode($input['snapshot'],JSON_THROW_ON_ERROR)];
            return ['uuid_intent'=>$db->pending[0]['UUID_INTENT'],'ds_order'=>$input['ds_order'],'idempotency_reused'=>false];
        }
    }
    final class RedsysDsOrderGenerator {
        public function generate():string {
            if (!\Uc091IntentScenario::$sif->coverageLocked) throw new \RuntimeException('Bank order before SIF coverage');
            $quotes=array_filter(\Uc091IntentScenario::$web->queries,static fn($q)=>str_contains($q,'uc091_group_quote_snapshot'));
            if (count($quotes)<2) throw new \RuntimeException('Bank order before final WEB reread');
            ++\Uc091IntentScenario::$orders;return '0001TEST'.\Uc091IntentScenario::$orders;
        }
    }
    final class SharedPaymentFractionIngressBoundary {public static function assertNoIgnoredSelection(array $input):void {}}
    final class GroupBillingConfirmationPolicy {
        public static function normalize(mixed $input,array $snapshot,int $idpag,string $amount):array {
            return ['billing'=>['name'=>'Synthetic Recipient','nif'=>'TEST-ONLY'], 'payer'=>['name'=>'Test'],
                'confirmed_at'=>'2026-10-27 06:00:00','group_scope'=>['idpag'=>$idpag,'amount'=>$amount,'inscription_ids'=>[101,102,103]]];
        }
        public static function assertSameFrozen(array $snapshot,array $confirmation):void {}
    }
    final class SharedReceiptRuntimePolicy {
        public function enabled():bool {return getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED')==='1';}
        public function assertDevelopmentDatabase(\PDO $db):void {}
    }
    final class GroupSchoolPayerTakeoverGuard {public function assertOriginalGroupCheckoutAllowed(\PDO $db,int $idpag):void {}}
    final class SharedAtomicIntentConfirmationGate {public function assertConfirmed(array $s,string $source,int $idpag,string $amount):void {}}
    final class GroupPaymentNotificationService {public static function assertFrozenSourceReady(array $snapshot):void {}}
    final class SharedCheckoutFiscalRecipientPreflightGuard {public function assertLockedCompatible(\PDO $db,string $uuid,array $billing,string $key):void {}}
    final class ConfirmedReceiptInvoiceRoutingPolicy {public function plan(mixed ...$args):array {return [];}}
}
namespace {
    require_once __DIR__.'/../src/Service/RedsysGroupPaymentIntentService.php';
    require_once __DIR__.'/../src/Service/GroupIntentSnapshotValidator.php';
    use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
    use Prisma\Sif\Exception\SifException;
    final class Uc091IntentDb extends Uc091PhaseDb {
        public bool $beginFails=false;
        public bool $commitFails=false;
        public bool $commitAckLost=false;
        public bool $committed=false;
        public bool $coverageLocked=false;
        public int $rollbacks=0;
        public array $effects=[];
        public array $pending=[];
        public string $linkedIntent='';
        public array $bankEvidence=[];
        public array $bankFaults=[];
        private array $saved=[];
        private array $savepoints=[];
        public function beginTransaction():bool {
            if($this->beginFails)return false;
            $this->saved=[$this->effects,$this->pending,$this->linkedIntent];$this->active=true;return true;
        }
        public function commit():bool {
            if($this->commitFails)return false;
            $this->active=false;$this->committed=true;
            if($this->commitAckLost){$this->commitAckLost=false;throw new PDOException('Synthetic lost COMMIT acknowledgement');}
            return true;
        }
        public function rollBack():bool {
            ++$this->rollbacks;
            if($this->saved!==[])[$this->effects,$this->pending,$this->linkedIntent]=$this->saved;
            $this->active=false;return true;
        }
        public function exec(string $statement):int|false {
            $this->queries[]=$statement;
            if(str_starts_with($statement,'SET TRANSACTION'))return 0;
            if(preg_match('/^SAVEPOINT ([a-zA-Z0-9_]+)$/D',$statement,$m)){$this->savepoints[$m[1]]=[$this->effects,$this->pending,$this->linkedIntent];return 0;}
            if(preg_match('/^ROLLBACK TO SAVEPOINT ([a-zA-Z0-9_]+)$/D',$statement,$m)){
                [$this->effects,$this->pending,$this->linkedIntent]=$this->savepoints[$m[1]];return 0;
            }
            if(preg_match('/^RELEASE SAVEPOINT ([a-zA-Z0-9_]+)$/D',$statement,$m)){unset($this->savepoints[$m[1]]);return 0;}
            throw new RuntimeException('Unexpected transaction SQL: '.$statement);
        }
        public function prepare(string $query,array $options=[]):PDOStatement|false {
            foreach(['redsys_signed_callback_evidence','redsys_notifications','payment_transaction',
                'payment_external_receipt_claim','redsys_callback_queue'] as $table) {
                if(str_contains($query,'FROM '.$table.' ')){
                    $this->queries[]=$query;$fault=$this->bankFaults[$table]??[];
                    if($fault['prepare']??false)return false;
                    return new Uc091PhaseStmt($this->bankEvidence[$table]??[], $fault);
                }
            }
            return parent::prepare($query,$options);
        }
    }
    final class Uc091IntentScenario {
        public static array $raw=[];
        public static string $paid='0.00';
        public static string $lockedPaid='0.00';
        public static int $orders=0;
        public static Uc091IntentDb $web;
        public static Uc091IntentDb $sif;
        public static ?Closure $mutateStage=null;
        public static ?Closure $mutateAtLock=null;
    }
    function intentFixture(string $requested='75.00',string $paid='0.00'):array {
        [$web,$sif,$raw]=uc091phaseFixture($requested);$w=new Uc091IntentDb();$s=new Uc091IntentDb();
        foreach(get_object_vars($web)as$k=>$v)$w->$k=$v;
        foreach(get_object_vars($sif)as$k=>$v)$s->$k=$v;
        $w->active=false;$s->active=false;
        [$whole,$fraction]=explode('.',$paid);$cents=(int)$whole*100+(int)$fraction;
        foreach($raw['items']as$i=>$_){$n=intdiv($cents,3)+($i<$cents%3?1:0);$raw['items'][$i]['inscription']['PAGAMENT']=intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT);}
        Uc091IntentScenario::$web=$w;Uc091IntentScenario::$sif=$s;Uc091IntentScenario::$raw=$raw;
        Uc091IntentScenario::$paid=$paid;Uc091IntentScenario::$lockedPaid=$paid;Uc091IntentScenario::$orders=0;
        Uc091IntentScenario::$mutateStage=null;Uc091IntentScenario::$mutateAtLock=null;
        putenv('SIF_ENV=development');putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1');putenv('SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED=1');
        $svc=new RedsysGroupPaymentIntentService(new \Prisma\Sif\Repository\LegacyGroupSnapshotRepository(),
            new \Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder(),new \Prisma\Sif\Service\GroupInvoiceCommercialStager(),
            new \Prisma\Sif\Service\RedsysPaymentIntentService(),new \Prisma\Sif\Service\RedsysDsOrderGenerator());
        return [$svc,$s,$w,['idpag'=>77,'requested_amount'=>$requested,'terminal'=>'1','billing_confirmation'=>[]]];
    }
    $passed=0;$failures=[];
    $test=static function(string $name,callable $fn)use(&$passed,&$failures):void{try{$fn();++$passed;}catch(Throwable $e){$failures[]=$name.': '.$e::class.': '.$e->getMessage();}};
    $assert=static function(bool $x,string $why='Invariant failed'):void{if(!$x)throw new RuntimeException($why);};
    $deny=static function(callable $fn):void{try{$fn();}catch(DomainException|SifException|PDOException $e){return;}throw new RuntimeException('Invalid request was accepted');};
    foreach([['75.00','0.00'],['75.00','75.00'],['225.00','75.00'],['0.01','299.99']]as[$charge,$paid]){
        $test('real-producer-'.$charge.'-'.$paid,static function()use($charge,$paid,$assert){[$svc,$s,$w,$input]=intentFixture($charge,$paid);$r=$svc->create($s,$w,$input);
            $assert($s->committed&&$r['paid_before']===$paid&&Uc091IntentScenario::$orders===1);
            $assert(!$w->active&&$w->rollbacks===1);$snapshot=json_decode($s->pending[0]['SNAPSHOT_JSON'],true,512,JSON_THROW_ON_ERROR);
            $assert($snapshot['items'][0]['inscription']['DESC_IMPORT']==='20.00');$assert($snapshot['payment']['amount']===$charge);
        });
    }
    $test('same-pending-order-reused',static function()use($assert){[$svc,$s,$w,$input]=intentFixture();$a=$svc->create($s,$w,$input);$b=$svc->create($s,$w,$input);
        $assert($a['ds_order']===$b['ds_order']&&$b['idempotency_reused']===true&&Uc091IntentScenario::$orders===1);});
    $test('commit-ack-lost-recovered-without-new-order',static function()use($assert,$deny){[$svc,$s,$w,$input]=intentFixture();$s->commitAckLost=true;
        $deny(static fn()=>$svc->create($s,$w,$input));$a=$svc->create($s,$w,$input);$assert($a['idempotency_reused']===true&&Uc091IntentScenario::$orders===1);});
    $test('failed-begin-cannot-stage',static function()use($assert,$deny){[$svc,$s,$w,$input]=intentFixture();$s->beginFails=true;
        $deny(static fn()=>$svc->create($s,$w,$input));$assert($s->effects===[]&&Uc091IntentScenario::$orders===0,'Writes occurred without SIF transaction');});
    $test('failed-commit-never-reports-bank-authority',static function()use($assert,$deny){[$svc,$s,$w,$input]=intentFixture();$s->commitFails=true;
        $deny(static fn()=>$svc->create($s,$w,$input));$assert($s->pending===[]&&$s->rollbacks===1);});
    $test('external-transaction-failure-reverts-only-this-operation',static function()use($assert,$deny){[$svc,$s,$w,$input]=intentFixture();$s->active=true;$s->effects=['caller-work'];
        Uc091IntentScenario::$lockedPaid='1.00';$deny(static fn()=>$svc->create($s,$w,$input));
        $assert($s->active&&$s->effects===['caller-work']&&Uc091IntentScenario::$orders===0,'Unverified stage leaked into caller transaction');});
    foreach(['quote-drift','staged-relation','locked-paid-drift','missing-billing','duplicate-pending']as$case){
        $test('rollback-before-bank-'.$case,static function()use($case,$assert,$deny){[$svc,$s,$w,$input]=intentFixture();
            if($case==='quote-drift')Uc091IntentScenario::$mutateAtLock=static function()use($w){$w->quote[0]['SNAPSHOT_SHA256']=str_repeat('0',64);};
            if($case==='staged-relation')Uc091IntentScenario::$mutateStage=static function(&$p){$p['relations'][1]['source_id']=999;};
            if($case==='locked-paid-drift')Uc091IntentScenario::$lockedPaid='1.00';
            if($case==='missing-billing')unset($input['billing_confirmation']);
            if($case==='duplicate-pending')$s->pending=[[],[]];
            $deny(static fn()=>$svc->create($s,$w,$input));$assert($s->effects===[]&&Uc091IntentScenario::$orders===0&&$s->rollbacks===1);
        });
    }
    foreach(['redsys_signed_callback_evidence','redsys_notifications','payment_transaction','payment_external_receipt_claim','redsys_callback_queue']as$table){
        $test('bank-evidence-denies-reuse-'.$table,static function()use($table,$assert,$deny){[$svc,$s,$w,$input]=intentFixture();$svc->create($s,$w,$input);$s->bankEvidence[$table]=[[1]];
            $deny(static fn()=>$svc->create($s,$w,$input));$assert(Uc091IntentScenario::$orders===1);});
        foreach(['execute','fetch','close']as$fault){
            $test('bank-read-failure-denies-reuse-'.$table.'-'.$fault,static function()use($table,$fault,$assert,$deny){[$svc,$s,$w,$input]=intentFixture();$svc->create($s,$w,$input);
                $s->bankFaults[$table]=$fault==='fetch'?['at'=>0,'state'=>'HY000']:[$fault=>true];
                $deny(static fn()=>$svc->create($s,$w,$input));$assert(Uc091IntentScenario::$orders===1);
            });
        }
    }
    foreach(['production','preproduction']as$env){$test('forbidden-env-'.$env,static function()use($env,$assert,$deny){[$svc,$s,$w,$input]=intentFixture();putenv('SIF_ENV='.$env);
        $deny(static fn()=>$svc->create($s,$w,$input));$assert($w->queries===[]&&$s->queries===[]);});}
    putenv('SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED');putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED');putenv('SIF_ENV');
    echo json_encode(['scope'=>'UC091_REAL_INTENT_PRODUCER_WITH_REAL_UC091_SERVICES','passed'=>$passed,'failed'=>count($failures),'failures'=>$failures,
        'infrastructure'=>'PDO, ledger, billing policy and fiscal builder doubles','mysql'=>'NOT_EXECUTED','bank'=>'NOT_EXECUTED'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
    exit($failures===[]?0:1);
}
