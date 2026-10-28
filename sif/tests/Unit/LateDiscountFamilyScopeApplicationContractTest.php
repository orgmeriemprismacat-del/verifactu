<?php

declare(strict_types=1);
namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {public function lockInscription(\PDO $db,int $id):void {if(!$db->inTransaction())throw new \LogicException('flow');$db->locks[]=$id;}}
    final class SifAuditEventRepository {public function append(\PDO $db,array $event):string {if($db->auditFail)throw new \RuntimeException('audit unavailable');$db->audits[]=$event;return 'event';}}
}
namespace Prisma\Sif\Service {
    final class LateDiscountPayerContext {public static function uuid(mixed $s):string {if(!is_string($s)||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$s)!==1)throw new \InvalidArgumentException('uuid');return $s;}}
    final class LateDiscountPostpaymentRequestEvidenceReader {public function inspect(\PDO $db,string $r,int $id,string $p):array {if($r!==$db->intake['request_id']||$id!==$db->intake['id_insc']||$p!==$db->intake['uuid_payment'])throw new \DomainException('intake changed');return $db->intake;}}
    final class LateDiscountPostpaymentCaseAccess {
        public function __construct(private array $roles,private string $action){}
        public function allowed(\PDO $db,string $actor,array $roles,array $intake):bool {if($this->action!=='UC090_AUTHORIZE_PRICE'||$db->denied||$actor!=='reviewer1'||array_intersect($roles,$this->roles)===[])throw new \DomainException('case grant denied');return true;}
    }
    final class LateDiscountFamilyContractScopeReader {public function inspect(\PDO $db,array $intake):array {return $db->quote;}}
    require_once __DIR__.'/../../src/Service/LateDiscountFamilyData.php';
    require_once __DIR__.'/../../src/Service/LateDiscountFamilyContractScopeJournal.php';
    require_once __DIR__.'/../../src/Service/LateDiscountFamilyScopeApplication.php';
}
namespace {
    use Prisma\Sif\Service\LateDiscountFamilyData as Data;
    use Prisma\Sif\Service\LateDiscountFamilyScopeApplication as App;
    use Prisma\Sif\Service\LateDiscountFamilyContractScopeJournal as Journal;
    function scopeAppUuid(int $n):string{return sprintf('%08d-1111-4111-8111-111111111111',$n);}
    final class ScopeAppDb extends PDO {
        public bool $active=false,$denied=false,$auditFail=false,$failPrepare=false,$failExecute=false,$commitLost=false,$committedLost=false,$hasPrice=false;
        public array $intake=[],$quote=[],$locks=[],$audits=[];public ?array $stored=null;
        public int $inserts=0,$commits=0,$rollbacks=0;private array $backup=[];
        public function __construct(){}
        public function inTransaction():bool{return $this->active;}
        public function beginTransaction():bool{if($this->active)throw new LogicException('nested');$this->backup=[$this->stored,$this->audits,$this->inserts];$this->locks=[];return $this->active=true;}
        public function commit():bool{if($this->commitLost){if($this->committedLost)$this->active=false;return false;}$this->active=false;++$this->commits;return true;}
        public function rollBack():bool{[$this->stored,$this->audits,$this->inserts]=$this->backup;$this->active=false;++$this->rollbacks;return true;}
        public function prepare(string $s,array $o=[]):PDOStatement|false{if($this->failPrepare)return false;return new ScopeAppStmt($this,$s);}
    }
    final class ScopeAppStmt extends PDOStatement {
        private int $count=0;private array $rows=[];
        public function __construct(private ScopeAppDb $db,private string $sql){}
        public function execute(?array $p=null):bool{
            if($this->db->failExecute)return false;$this->count=0;
            if(str_contains($this->sql,'SELECT DISTINCT fl2.SOURCE_ID')){$this->rows=[['SOURCE_ID'=>'72'],['SOURCE_ID'=>'71']];return true;}
            if(!$this->db->inTransaction())throw new LogicException('source must be locked');
            if(str_contains($this->sql,'FROM uc090_family_contract_scope')){$this->rows=$this->db->stored===null?[]:[$this->db->stored];return true;}
            if(str_contains($this->sql,'FROM uc090_postpayment_price_authority')){$this->rows=$this->db->hasPrice?[['REQUEST_ID'=>$p[0]]]:[];return true;}
            if(str_starts_with($this->sql,'INSERT INTO uc090_family_contract_scope')){
                if($this->db->stored!==null)throw new LogicException('rewrite');
                $this->db->stored=array_combine(['REQUEST_ID','ID_INSC','INTAKE_SOURCE_HASH','ORIGINAL_QUOTE_HASH','SCOPE_JSON','SCOPE_HASH','CAPTURED_BY'],$p);++$this->db->inserts;$this->count=1;return true;
            }
            throw new LogicException('unknown sql');
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
        public function rowCount():int{return $this->count;}
    }
    $n=0;$ok=static function(bool $v,string $name)use(&$n):void{if(!$v)throw new RuntimeException('UC090 scope app: '.$name);++$n;};
    $deny=static function(Closure $f,string $name)use($ok):void{try{$f();}catch(DomainException|RuntimeException|LogicException|InvalidArgumentException $e){$ok(true,$name);return;}throw new RuntimeException('Expected reject '.$name);};
    $db=new ScopeAppDb();$request=scopeAppUuid(1);$payment=scopeAppUuid(2);$invoice=scopeAppUuid(3);
    $db->intake=['request_id'=>$request,'id_insc'=>71,'idpag'=>77,'uuid_payment'=>$payment,'source_fingerprint'=>str_repeat('a',64)];
    $source=['version'=>'UC090_FAMILY_CONTRACT_V1','intake_request_id'=>$request,'intake_source_hash'=>str_repeat('a',64),
        'id_insc'=>71,'idpag'=>77,'anchor_uuid_payment'=>$payment,'contract_net_cents'=>10000,'covered_net_cents'=>5000,'unbilled_net_cents'=>5000,
        'invoices'=>[$invoice=>['target_coverage_cents'=>5000]],'operations'=>[],'commercial_lines'=>[],'product'=>['C1','2026-11']];
    $db->quote=['status'=>'ORIGINAL_PRICE_FROZEN_ONLY','id_insc'=>71,'before_net_cents'=>10000,'original_quote_hash'=>Data::digest($source),
        'intake_source_hash'=>str_repeat('a',64),'line_ref'=>'UC090.FAMILY.'.substr(hash('sha256',$request.'|71'),0,48),'invoice_uuid'=>null,'invoice_line_id'=>null,
        'after_net_cents'=>null,'eligible_discount_verified'=>false,'fiscal_effect_authorized'=>false,'financial_effect_authorized'=>false,'affected_enrollment_ids'=>[71,72],'family_source'=>$source];
    $app=new App($db,['PRICE_REVIEW']);$actor=['actor_id'=>'reviewer1','roles'=>['PRICE_REVIEW']];
    $preview=['action'=>'preview','intake_request_id'=>$request,'id_insc'=>71,'uuid_payment'=>$payment];
    $p=$app->run($actor,$preview);
    $ok($p['status']==='FAMILY_CONTRACT_PREVIEW'&&$p['before_net_cents']===10000,'preview actual contract');
    $ok($db->locks===[71,72],'all family enrollments locked in sorted numeric order');
    $ok($db->stored===null&&$db->inserts===0&&$db->commits===0,'preview read only');
    $capture=$preview;$capture['action']='capture';$capture['expected_quote_hash']=$p['original_quote_hash'];
    $c=$app->run($actor,$capture);$frozen=$db->stored;
    $ok($c['status']==='FAMILY_CONTRACT_CAPTURED'&&$c['reused']===false,'immutable capture');
    $ok($db->inserts===1&&count($db->audits)===1&&$db->commits===1,'source and audit one commit');
    $ok($c['commercial_approval_granted']===false&&$c['fiscal_effect_authorized']===false&&$c['financial_effect_authorized']===false,'capture not approval or payout');
    $ok($app->run($actor,$capture)['reused']===true&&$db->inserts===1&&$db->stored===$frozen,'exact replay no source replacement');
    $status=$preview;$status['action']='status';$oldCommits=$db->commits;
    $ok($app->run($actor,$status)['reused']===true&&$db->commits===$oldCommits,'status reads frozen source without commit');
    $db->active=true;$journal=new Journal();$ok($journal->findCurrentQuote($db,$db->intake)===$db->quote,'actual quoted authority consumes same scope');$db->active=false;
    $db->quote['original_quote_hash']=str_repeat('b',64);
    $deny(fn()=>$app->run($actor,$capture),'changed current price denies reuse');
    $ok($db->stored===$frozen,'drift cannot refresh frozen snapshot');
    $db->quote['original_quote_hash']=$capture['expected_quote_hash'];
    $db->denied=true;$deny(fn()=>$app->run($actor,$status),'live grant required for status too');$db->denied=false;
    $db->quote['affected_enrollment_ids'][]=73;$deny(fn()=>$app->run($actor,$preview),'new participant after discovery denied');array_pop($db->quote['affected_enrollment_ids']);
    $db->stored=null;$db->hasPrice=true;$deny(fn()=>$app->run($actor,$capture),'cannot replace original price authority quote');$db->hasPrice=false;
    $db->auditFail=true;$deny(fn()=>$app->run($actor,$capture),'failed audit rolls capture back');$db->auditFail=false;
    $ok($db->stored===null,'no source without durable audit');
    $db->commitLost=true;$deny(fn()=>$app->run($actor,$capture),'uncertain commit not reported success');
    $ok($db->stored===null&&!$db->active,'known uncommitted state rolled back');
    $db->committedLost=true;$deny(fn()=>$app->run($actor,$capture),'lost ACK after actual commit');
    $ok($db->stored!==null,'actually committed source survives uncertainty');
    $db->commitLost=false;$db->committedLost=false;$ok($app->run($actor,$status)['status']==='FAMILY_CONTRACT_CAPTURED','recover same intake, no second record');
    $db->failPrepare=true;$deny(fn()=>$app->run($actor,$preview),'prepare failure fails closed');$db->failPrepare=false;
    $db->failExecute=true;$deny(fn()=>$app->run($actor,$preview),'execute failure fails closed');$db->failExecute=false;
    $db->stored['SCOPE_JSON'].=' ';$deny(fn()=>$app->run($actor,$status),'custody bytes tampered');
    $db->stored=$frozen;$db->stored['ORIGINAL_QUOTE_HASH']=str_repeat('b',64);$deny(fn()=>$app->run($actor,$status),'quote digest changed');
    $db->stored=$frozen;
    $bad=$preview;$bad['id_insc']=71.0;$deny(fn()=>$app->run($actor,$bad),'float enrollment cannot be coerced');
    $bad=$preview;$bad['amount']=2000;$deny(fn()=>$app->run($actor,$bad),'browser cannot assert original price');
    $db->active=true;$deny(fn()=>$app->run($actor,$preview),'nested caller not silently committed');
    echo "$n PASS / 0 FAIL\n";
}
