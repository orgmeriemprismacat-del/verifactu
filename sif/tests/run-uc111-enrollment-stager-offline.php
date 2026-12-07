<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\NovicePromotionEnrollmentStager;
use Prisma\Sif\Exception\SifException;

final class EnrollmentStageStatement extends PDOStatement {
    public function __construct(private array $plan) {}
    public function execute(?array $params=null):bool {return $this->plan['execute_ok']??true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->plan['rows']??[];}
    public function errorCode():?string {return $this->plan['sql_state']??'00000';}
}
final class EnrollmentStagePdo extends PDO {
    public array $queries=[];public bool $active=false;public int $commits=0;public int $rollbacks=0;
    public function __construct(private array $plans,public array $faults=[]) {}
    public function inTransaction():bool {return $this->active;}
    public function beginTransaction():bool {
        if($this->faults['begin_false']??false)return false;
        $this->active=true;return true;
    }
    public function commit():bool {
        ++$this->commits;
        if($this->faults['commit_false']??false)return false;
        $this->active=false;
        if($this->faults['lost_commit']??false)throw new RuntimeException('Simulated lost commit confirmation');
        return true;
    }
    public function rollBack():bool {++$this->rollbacks;$this->active=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        $this->queries[]=$query;$plan=array_shift($this->plans);
        if(!is_array($plan))throw new LogicException('Unexpected staging SQL');
        if(($plan['prepare_ok']??true)===false)return false;
        return new EnrollmentStageStatement($plan);
    }
}
$passed=0;
function stageCheck(bool $ok,string $name):void {global $passed;if(!$ok)throw new RuntimeException('FAIL '.$name);++$passed;}
function stageDenied(callable $fn,int $code):void {
    try{$fn();}catch(SifException $error){stageCheck($error->getCode()===$code,'exact refusal');return;}
    throw new RuntimeException('Uncertain/advanced stage returned success');
}
function legacyStage():EnrollmentStagePdo {
    return new EnrollmentStagePdo([['rows'=>[['ID'=>77,'CURS'=>'JASOM','DNI'=>'12345678Z','NOM'=>'Offline',
        'COGNOMS'=>'Fixture','A_PAGAR'=>'90.00','ANY'=>2026,'MES'=>'10','VALIDAT'=>0]]]]);
}
function newStagePlans():array {return [['rows'=>[]],['rows'=>[]],[],[],['rows'=>[]],[]];}
$price=['gross_amount'=>'100.00','discount_amount'=>'10.00','net_amount'=>'90.00',
    'price_rule_version'=>'OFFLINE_TEST','tax_snapshot'=>['regime'=>'EXEMPT','rate'=>'0.00','tax_amount'=>'0.00','exemption_reason'=>'E1']];
$key='legacy-dni-sha256:'.hash('sha256','12345678Z');
$stager=new NovicePromotionEnrollmentStager(new UuidGenerator());
$sif=new EnrollmentStagePdo(newStagePlans());
$result=$stager->stage($sif,legacyStage(),77,$key,$price);
stageCheck($result['status']==='PENDING_VALIDATION'&&$result['idempotency_reused']===false,'new stage succeeds');
stageCheck($sif->commits===1&&!$sif->active&&$sif->rollbacks===0,'actual commit required');
stageCheck(count(array_filter($sif->queries,static fn($sql)=>str_contains($sql,'INSERT INTO')))===3,'only operation/participant/pending validation writes');
$operation=['UUID_OPERATION'=>$result['uuid_operation'],'STATUS'=>'PENDING_VALIDATION','NET_AMOUNT'=>'90.00',
    'PRICE_SNAPSHOT_JSON'=>json_encode($price,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)];
$party=['PARTY_KEY'=>$key,'NIF_CIF'=>'12345678Z'];
$validation=['UUID_VALIDATION'=>$result['uuid_validation'],'STATUS'=>'PENDING','SUBJECT_PARTY_KEY'=>$key];
$replay=[['rows'=>[$operation]],['rows'=>[$party]],['rows'=>[$validation]]];
$sif=new EnrollmentStagePdo($replay);$reused=$stager->stage($sif,legacyStage(),77,$key,$price);
stageCheck($reused['idempotency_reused']===true&&$reused['uuid_operation']===$result['uuid_operation'],'exact pending replay');
stageCheck(count($sif->queries)===3&&!array_filter($sif->queries,static fn($sql)=>str_contains($sql,'INSERT')),'replay does not recreate records');
foreach(['VALIDATED','REJECTED','CANCELLED'] as $status) {
    $plans=$replay;$plans[0]['rows'][0]['STATUS']=$status;$sif=new EnrollmentStagePdo($plans);
    stageDenied(static fn()=>$stager->stage($sif,legacyStage(),77,$key,$price),409);
    stageCheck($sif->commits===0&&$sif->rollbacks===1,'advanced operation cannot ACK');
}
foreach(['VALIDATED','REJECTED'] as $status) {
    $plans=$replay;$plans[2]['rows'][0]['STATUS']=$status;$sif=new EnrollmentStagePdo($plans);
    stageDenied(static fn()=>$stager->stage($sif,legacyStage(),77,$key,$price),409);
    stageCheck($sif->commits===0&&$sif->rollbacks===1,'advanced validation cannot ACK');
}
foreach([0,1,2] as $at) {
    $plans=$replay;$plans[$at]['rows'][]=$plans[$at]['rows'][0];$sif=new EnrollmentStagePdo($plans);
    stageDenied(static fn()=>$stager->stage($sif,legacyStage(),77,$key,$price),409);
    stageCheck($sif->commits===0,'ambiguous source cannot ACK');
}
foreach([['begin_false'=>true],['commit_false'=>true]] as $fault) {
    $sif=new EnrollmentStagePdo(newStagePlans(),$fault);
    stageDenied(static fn()=>$stager->stage($sif,legacyStage(),77,$key,$price),503);
    stageCheck(!$sif->active,'failed transaction leaves no active staged writes');
}
foreach([newStagePlans(),$replay] as $plans) {
    $sif=new EnrollmentStagePdo($plans,['lost_commit'=>true]);
    try{$stager->stage($sif,legacyStage(),77,$key,$price);throw new LogicException('Lost commit returned ACK');}
    catch(RuntimeException $error){stageCheck($error->getMessage()==='Simulated lost commit confirmation','lost commit remains uncertain');}
    stageCheck($sif->commits===1&&$sif->rollbacks===0,'never pretend to roll back committed stage');
}
foreach(range(0,5) as $at) {
    foreach(['prepare_ok','execute_ok'] as $fault) {
        $plans=newStagePlans();$plans[$at][$fault]=false;$sif=new EnrollmentStagePdo($plans);
        stageDenied(static fn()=>$stager->stage($sif,legacyStage(),77,$key,$price),503);
        stageCheck($sif->commits===0&&$sif->rollbacks===1,'failed SQL never commits positive stage');
    }
}
$dirtyWeb=legacyStage();$dirtyWeb->active=true;$sif=new EnrollmentStagePdo([]);
try{$stager->stage($sif,$dirtyWeb,77,$key,$price);throw new RuntimeException('Uncommitted WEB accepted');}
catch(LogicException $error){stageCheck($dirtyWeb->queries===[]&&$sif->queries===[],'reject caller WEB transaction before reads');}
echo "UC111 actual enrollment stager: {$passed} PASS / 0 FAIL; fake PDO only, no DB or fiscal effects.\n";

