<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\GroupParticipantChangeExecutionRepository;
use Prisma\Sif\Service\GroupParticipantAdditionCoordinator;
use Prisma\Sif\Service\GroupParticipantRemovalCoordinator;
use Prisma\Sif\Service\GroupParticipantChangeFingerprint;
final class Uc016ClaimRow extends PDOStatement {
    public function __construct(private array $row){}
    public function execute(?array $params=null):bool{return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->row;}
}
final class Uc016ClaimPdo extends PDO {
    public function __construct(private array $row){}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if(!str_starts_with($query,'SELECT'))throw new RuntimeException('Unexpected write in rejected/reused claim test');
        return new Uc016ClaimRow($this->row);
    }
}
function uc016Rejected(callable $fn):bool {try{$fn();}catch(SifException $e){if($e->getCode()===409)return true;throw $e;}return false;}
$repo=new GroupParticipantChangeExecutionRepository(new UuidGenerator());
$fingerprints=new GroupParticipantChangeFingerprint();
$input=['change_type'=>'ADD','uuid_factura'=>'invoice-test','id_insc'=>10,'idpag'=>20,'expected_fingerprint'=>str_repeat('a',64),'decision_hash'=>$fingerprints->calculate([]),'actor_id'=>'actor-A','plan'=>['actions'=>[]]];
$row=['CHANGE_TYPE'=>'ADD','UUID_FACTURA'=>'invoice-test','ID_INSC'=>10,'IDPAG'=>20,'EXPECTED_FINGERPRINT'=>$input['expected_fingerprint'],'DECISION_HASH'=>$input['decision_hash'],'ACTOR_ID'=>'actor-A','PLAN_JSON'=>json_encode($input['plan'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),'STATUS'=>'COMPLETED','RESULT_JSON'=>'{"ok":true}'];
$passes=0;
$assert=static function(string $name,bool $value)use(&$passes):void{if(!$value)throw new RuntimeException('FAIL: '.$name);++$passes;echo "PASS: {$name}\n";};
$method=new ReflectionMethod($repo,'assertSameCommand');
$method->invoke($repo,$row,$input);$assert('same repo actor accepted',true);
$other=$input;$other['actor_id']='actor-B';$assert('different repo actor rejected',uc016Rejected(fn()=>$method->invoke($repo,$row,$other)));
foreach(['IN_PROGRESS','FAILED','PLANNED'] as $status){
    $assert('unfinished step blocked: '.$status,uc016Rejected(fn()=>$repo->beginStep(new Uc016ClaimPdo(['STATUS'=>$status,'INPUT_HASH'=>str_repeat('b',64)]),'execution-test','ACADEMIC_ADDITION',1,str_repeat('b',64))));
}
$step=$repo->beginStep(new Uc016ClaimPdo(['STATUS'=>'COMPLETED','INPUT_HASH'=>str_repeat('b',64)]),'execution-test','ACADEMIC_ADDITION',1,str_repeat('b',64));
$assert('completed step readable',$step['STATUS']==='COMPLETED');
$add=(new ReflectionClass(GroupParticipantAdditionCoordinator::class))->newInstanceWithoutConstructor();
(new ReflectionProperty($add,'executions'))->setValue($add,$repo);
(new ReflectionProperty($add,'fingerprints'))->setValue($add,$fingerprints);
$call=fn(string $actor)=>$add->confirm(new Uc016ClaimPdo($row),new Uc016ClaimPdo([]),'invoice-test',['id_insc'=>10],str_repeat('a',64),[],['actor_id'=>$actor,'correlation_id'=>'c','idempotency_key'=>'k']);
$assert('ADD replay rejects different actor',uc016Rejected(fn()=>$call('actor-B')));
$assert('ADD completed replay same actor',($call('actor-A')['ok']??false)===true);
$remove=(new ReflectionClass(GroupParticipantRemovalCoordinator::class))->newInstanceWithoutConstructor();
$checkRemove=new ReflectionMethod($remove,'assertSameCommand');
$removeRow=$row;$removeRow['CHANGE_TYPE']='REMOVE';
$assert('REMOVE replay rejects different actor',uc016Rejected(fn()=>$checkRemove->invoke($remove,$removeRow,'invoice-test',10,str_repeat('a',64),$row['DECISION_HASH'],'actor-B')));
$checkRemove->invoke($remove,$removeRow,'invoice-test',10,str_repeat('a',64),$row['DECISION_HASH'],'actor-A');$assert('REMOVE same actor accepted',true);
echo "UC016 actor and unfinished step: {$passes} PASS / 0 FAIL; PDO fixtures, no academic/fiscal effects\n";
