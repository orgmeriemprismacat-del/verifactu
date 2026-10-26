<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Contract\LegacyReconciliationStore;
use Prisma\Sif\Http\LegacyReconciliationReadController;
use Prisma\Sif\Service\LegacyReconciliationQueryService;

final class Uc082QueryPort implements LegacyReconciliationStore
{
    public int $reads=0;
    public function open(array $plan,array $actor):array{throw new RuntimeException('Unexpected write');}
    public function append(string $run,array $plan,array $item,array $actor):void{throw new RuntimeException('Unexpected write');}
    public function complete(string $run,array $plan,array $actor):array{throw new RuntimeException('Unexpected write');}
    public function linkRevalidation(string $previous,string $current,array $actor):array{throw new RuntimeException('Unexpected write');}
    public function recordFailure(string $run,array $plan,array $actor):void{throw new RuntimeException('Unexpected write');}
    public function read(string $run,array $actor):array{$this->reads++;return ['uuid_run'=>$run,'summary'=>['environment'=>'development'],'financially_verified'=>false];}
    public function page(int $afterId,int $limit,array $actor):array{$this->reads++;return ['runs'=>[],'has_more'=>false,'next_after_id'=>$afterId];}
}
function queryCheck082(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;}
function queryReject082(callable $work,string $name):void{
    try{$work();}catch(DomainException|InvalidArgumentException){echo 'PASS '.$name.PHP_EOL;return;}
    throw new RuntimeException('FAIL '.$name);
}
$port=new Uc082QueryPort();$controller=new LegacyReconciliationReadController(new LegacyReconciliationQueryService($port));
$actor=LegacyReconciliationReadController::actor(['actor_id'=>'operator','roles'=>['AUDITOR']],
    ['AUDITOR'],'development','SIF_PANEL','synthetic-request');
$uuid='aaaaaaaa-1111-4111-8111-000000000001';
queryCheck082($controller->handle(['action'=>'status','uuid_run'=>$uuid],$actor)['uuid_run']===$uuid,'query works without loading runtime comparators');
queryCheck082($controller->handle(['action'=>'list'],$actor)['runs']===[],'empty inventory is a valid authorized page');
queryCheck082(!class_exists('Prisma\\Sif\\Tools\\Uc082\\RunIdentity',false)
    && !class_exists('Prisma\\Sif\\Service\\LegacyDivergenceSnapshotInspector',false),'neither #926 nor #918 class loaded for read actions');
$before=$port->reads;
queryReject082(fn()=>$controller->handle(['action'=>'resolve','uuid_run'=>$uuid],$actor),'resolution cannot be routed by a read controller');
queryReject082(fn()=>$controller->handle(['action'=>'status','uuid_run'=>'invalid'],$actor),'invalid UUID rejected before query');
queryReject082(fn()=>$controller->handle(['action'=>'list','limit'=>101],$actor),'oversized page rejected before query');
queryReject082(fn()=>$controller->handle(['action'=>'list','after_id'=>-1],$actor),'negative cursor rejected before query');
queryReject082(fn()=>$controller->handle(['action'=>'list','actor_id'=>'someone-else'],$actor),'payload cannot inject actor metadata');
queryCheck082($port->reads===$before,'rejected read actions never reach the persistence port');
queryReject082(fn()=>LegacyReconciliationReadController::actor(['actor_id'=>'operator','roles'=>['OTHER']],
    ['AUDITOR'],'development','SIF_PANEL','request'),'unlisted authenticated role denied');
echo "QUERY_CONTRACT_ONLY; NO MYSQL_OR_HTTP_AUTHENTICATION_EXECUTED\n";
