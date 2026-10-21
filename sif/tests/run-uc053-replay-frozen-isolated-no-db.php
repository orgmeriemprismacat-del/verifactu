<?php
declare(strict_types=1);
namespace Prisma\Sif\Service {
    // Deliberate test double: the real inspector/DB are not part of this focused service test.
    class LegacyDivergenceSnapshotInspector {
        public function inspect(array $snapshot): array { return ['items'=>$snapshot['items']]; }
    }
}
namespace {
    require dirname(__DIR__) . '/src/autoload.php';
    use Prisma\Sif\Service\LegacyDivergenceContract as C;
    use Prisma\Sif\Service\LegacyDivergenceSource;
    use Prisma\Sif\Service\SifLegacyReconciliationService;
    use Prisma\Sif\Repository\LegacyDivergenceStore;

    final class FakeSource implements LegacyDivergenceSource {
        public int $reads=0;
        public array $items;
        public function __construct(array $items){$this->items=$items;}
        public function read(array $scope): array {
            $this->reads++;
            $snapshot=['scope_complete'=>true,'detail_version'=>1,'requested_scope'=>$scope,'items'=>$this->items];
            return ['snapshot'=>$snapshot,'state_hash'=>C::hash($snapshot),'read_started_at'=>'2026-10-21T10:00:00Z','read_finished_at'=>'2026-10-21T10:00:01Z'];
        }
    }
    final class FakeStore implements LegacyDivergenceStore {
        public array $items=[], $receipts=[], $intents=[];
        public bool $failFinish=false;
        public function locked(string $identity,callable $cb): mixed {return $cb();}
        public function atomic(callable $cb): mixed {return $cb();}
        public function item(string $uuid):?array{return $this->items[$uuid]??null;}
        public function receipt(string $uuid):?array{return $this->receipts[$uuid]??null;}
        public function requested(array $event):void {$this->intents[$event['uuid_event']]=$event;}
        public function finish(array $item,array $event):void {
            if($this->failFinish) throw new \RuntimeException('simulated failed terminal',503);
            if(($this->items[$item['uuid_item']]['version']??null)!==$event['expected_version'])throw new \RuntimeException('stale',409);
            $this->items[$item['uuid_item']]=$item;
            $this->receipts[$event['uuid_event']]=$event;
        }
    }
    $passed=0;
    function check(bool $condition,string $name):void {global $passed; if(!$condition)throw new \RuntimeException("FAIL: $name");$passed++; echo "PASS $name\n";}
    function reject(callable $fn,string $name):void {try{$fn();}catch(\Throwable $e){check($e->getCode()===409,$name);return;}throw new \RuntimeException("FAIL expected rejection $name");}
    $uuid='00000000-0000-4000-8000-000000000001';
    $run=C::stableUuid('batch');
    $scope=C::scope(['invoice_uuids'=>[$uuid],'enrollment_ids'=>[5]]);
    $target=['source_type'=>'INSCRIPCIO','source_id'=>'5','uuid_factura'=>$uuid,'relation_type'=>'ORIGIN'];
    $diagnostic=['diagnostic_code'=>'REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED'];
    $state=['contract'=>C::VERSION,'uuid_item'=>$uuid,'uuid_run'=>$run,'base_evidence_hash'=>str_repeat('b',64),'scope'=>$scope,'target'=>$target,'diagnostic'=>$diagnostic,'sequence'=>0,'result'=>'NOT_VERIFIED','resolution_status'=>'PENDING'];
    $state['version']=C::hash($state);
    $item=['source_type'=>'INSCRIPCIO','source_id'=>'5','uuid_factura'=>$uuid,'relation_type'=>'ORIGIN','checks_complete'=>true,'comparison_codes'=>[]];
    $source=new FakeSource([$item]);$store=new FakeStore();$store->items[$uuid]=$state;
    $service=new SifLegacyReconciliationService($source,$store,['TECH'],['TECH']);
    $actor=['actor_id'=>'operator','roles'=>['TECH'],'request_id'=>'req1','correlation_id'=>'case1'];
    $first=$service->resolve($uuid,$state['version'],'RECHECK','CHECK',$actor);
    check($first['resolution_status']==='RESOLVED','first RECHECK resolves supported dimension');
    check($source->reads===2,'first RECHECK makes two fresh source reads');
    $receiptId=C::stableUuid('RESOLVE|'.$uuid.'|'.$actor['request_id']);
    check(count($store->receipts)===1 && isset($store->intents[$receiptId]),'intent and terminal persisted by fake store');
    $replay=$service->resolve($uuid,$state['version'],'RECHECK','CHECK',$actor);
    check($replay['idempotency_reused']===true && $source->reads===2,'identical replay reuses historic receipt without WEB read');
    $orig=$store->receipts[$receiptId];
    foreach(['forged_scope','forged_run','forged_diagnostic'] as $attack){
        $forged=$orig;
        if($attack==='forged_scope')$forged['item_state']['scope']['enrollment_ids']=['6'];
        if($attack==='forged_run')$forged['item_state']['uuid_run']=C::stableUuid('alien');
        if($attack==='forged_diagnostic')$forged['item_state']['diagnostic']['diagnostic_code']='FOREIGN';
        unset($forged['item_state']['version']);
        $forged['item_state']['version']=C::hash($forged['item_state']);
        $forged['response']['version']=$forged['item_state']['version'];
        $forged['after_hash']=$forged['item_state']['version'];
        $store->receipts[$receiptId]=$forged;
        reject(fn()=> $service->resolve($uuid,$state['version'],'RECHECK','CHECK',$actor),"$attack rehashed terminal rejected");
    }
    $store->receipts[$receiptId]=$orig;
    check($source->reads===2,'all fully-rehashed forgery rejects avoid WEB reads');
    reject(fn()=> $service->resolve($uuid,$state['version'],'RECHECK','CHECK',array_replace($actor,['correlation_id'=>'other-case'])), 'changed correlation id rejected');
    check($source->reads===2,'correlation mismatch avoids WEB read');
    $source->items[0]['checks_complete']=false;
    $source->items[0]['comparison_codes']=['PAYMENT_AMOUNT_CONFLICT'];
    $newActor=array_replace($actor,['request_id'=>'req2']);
    $second=$service->resolve($uuid,$first['version'],'RECHECK','REVIEW',$newActor);
    check($second['resolution_status']==='PENDING','new RECHECK records PENDING divergence');
    check($source->reads===4,'new RECHECK performs exactly two reads');
    $oldReplay=$service->resolve($uuid,$state['version'],'RECHECK','CHECK',$actor);
    check($oldReplay['idempotency_reused']===true && $oldReplay['resolution_status']==='RESOLVED','historical receipt remains RESOLVED after newer PENDING');
    check($source->reads===4,'historic replay does not rerun reconciliation');
    $store->items[$uuid]['target']['relation_type']='CHANGED';
    reject(fn()=> $service->resolve($uuid,$state['version'],'RECHECK','CHECK',$actor),'changed current frozen target rejects old receipt');
    check($source->reads===4,'source not reread after frozen target mismatch');
    echo "UC053_REPLAY_EXACT_SERVICE: {$passed} PASS / 0 FAIL; no DB, inspector stub\n";
}
