<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Contract\LegacyReconciliationStore;
use Prisma\Sif\Service\LegacyReconciliationBatchService;

// Only replace the concrete planner in this isolated process. The production
// batch service, query service, authorization and store interface are real.
final class Uc082RecheckPlanDouble {
    public int $calls=0;
    public function prepare(array $manifest,string $sif,string $web):array {
        $this->calls++;
        return ['scope_hash'=>'same-scope','rule_version'=>'UC082-IDENTITY-V2','items'=>[],
            'source_evidence'=>[
                'SIF'=>['captured_at'=>'2026-10-18T11:00:00Z'],
                'WEB'=>['captured_at'=>'2026-10-18T11:00:01Z']]];
    }
}
if (class_exists(\Prisma\Sif\Service\LegacyReconciliationBatchPlan::class, false))
    throw new RuntimeException('Planner already loaded; do not replace production class');
class_alias(Uc082RecheckPlanDouble::class,\Prisma\Sif\Service\LegacyReconciliationBatchPlan::class);

final class Uc082RecheckStoreDouble implements LegacyReconciliationStore {
    public string $status='RUNNING';
    public int $opens=0;
    public int $links=0;
    public function open(array $plan,array $actor):array { $this->opens++;return ['uuid_run'=>'22222222-2222-4222-8222-222222222222']; }
    public function append(string $run,array $plan,array $item,array $actor):void {}
    public function complete(string $run,array $plan,array $actor):array {return ['uuid_run'=>$run,'status'=>'COMPLETED'];}
    public function read(string $run,array $actor):array {
        return ['status'=>$this->status,'summary'=>['environment'=>'development',
            'scope_hash'=>'same-scope','rule_version'=>'UC082-IDENTITY-V2',
            'source_evidence'=>[
               'SIF'=>['captured_at'=>'2026-10-18T10:00:00Z'],
               'WEB'=>['captured_at'=>'2026-10-18T10:00:01Z']]]];
    }
    public function page(int $afterId,int $limit,array $actor):array{return [] ;}
    public function linkRevalidation(string $previous,string $current,array $actor):array {
        $this->links++;return ['uuid_event'=>'33333333-3333-4333-8333-333333333333','reused'=>false];
    }
    public function recordFailure(string $run,array $plan,array $actor):void {}
}
$actor=['actor_id'=>'synthetic','request_id'=>'request-1','correlation_id'=>'correlation-1',
    'environment'=>'development','role'=>'TECHNICAL_RECONCILER','source_channel'=>'CLI'];
$store=new Uc082RecheckStoreDouble();$plan=new Uc082RecheckPlanDouble();
$service=new LegacyReconciliationBatchService($plan,$store);
$original='11111111-1111-4111-8111-111111111111';
$check=0;
try{$service->revalidate($original,[], '{"environment":"development"}', '{}',$actor);
    throw new RuntimeException('Incorrectly accepted RUNNING previous run');
}catch(DomainException $e){
    if($e->getMessage()!=='UC082_RECHECK_PREVIOUS_INCOMPLETE')throw $e;
    if($plan->calls!==0||$store->opens!==0||$store->links!==0)throw new RuntimeException('Partial previous caused later side effects');
    $check++;echo "PASS incomplete predecessor rejected before planning or opening another run\n";
}
$store->status='COMPLETED';
$result=$service->revalidate($original,[], '{"environment":"development"}', '{}',$actor);
if(($result['current']['status']??null)!=='COMPLETED'||$store->opens!==1||$store->links!==1
    ||$plan->calls!==2||$result['can_close_incident']!==false||$result['repairs_executed']!==false){
    throw new RuntimeException('Completed predecessor no longer rechecks normally');
}
$check++;echo "PASS completed predecessor uses the normal recheck path and never repairs\n";
echo "UC082_PREDECESSOR_PURE: $check PASS / 0 FAIL; fake planner/store, real service and query\n";
