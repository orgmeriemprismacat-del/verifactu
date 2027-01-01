<?php
declare(strict_types=1);
foreach(['Exception/SifException','Service/ExpiredRedsysRecoveryProof','Service/RedsysDeferredLaunchCustody','Service/RedsysDeferredLaunchEgress'] as $path)require __DIR__.'/../src/'.$path.'.php';
use Prisma\Sif\Service\RedsysDeferredLaunchEgress as Egress;
$n=0;function ok(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException('FAIL '.$why);++$n;}function refused(callable $fn,string $why,int $code):void{try{$fn();}catch(\Prisma\Sif\Exception\SifException $e){ok($e->getCode()===$code,$why);return;}throw new RuntimeException('FAIL accepted '.$why);}
final class EgressStatement extends PDOStatement {
    function __construct(private array $rows,private ?array $failure=null){}
    function execute(?array $params=null):bool{return $this->failure===null;}
    function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    function errorCode():?string{return $this->failure[0]??'00000';}
    function errorInfo():array{return $this->failure??['00000',null,null];}
}
final class EgressDb extends PDO {
    public array $queries=[];
    function __construct(public array $rows=[],public ?array $failure=null,public bool $throw=false){}
    function prepare(string $query,array $options=[]):PDOStatement|false{$this->queries[]=$query;if($this->throw){$e=new PDOException('test');$e->errorInfo=$this->failure;throw $e;}return new EgressStatement($this->rows,$this->failure);}
}
$i=['uuid_intent'=>'00000000-0000-4000-8000-000000000001','ds_order'=>'9999Test0001'];$r=['UUID_INTENT'=>$i['uuid_intent'],'DS_ORDER'=>$i['ds_order'],'PROTOCOL_VERSION'=>1,'STATE'=>'EXPOSED','EXPOSED_AT'=>'2027-01-01 00:00:00','RETIRED_AT'=>null];
foreach(['CURS','USOC_ALUMNE','PACK','GRUP','REGAL'] as $src){$i['source_type']=$src;
    foreach([new EgressDb(),new EgressDb([$r]),new EgressDb([],['42S02',1146]),new EgressDb([],['42S02',1146],true)] as $db){Egress::assertLegacyResponse($db,$i);ok(count($db->queries)===1,'known legacy or released '.$src);}
    foreach(['STATE'=>'RESERVED','EXPOSED_AT'=>null,'RETIRED_AT'=>'2027-01-01 00:00:00','PROTOCOL_VERSION'=>2,'DS_ORDER'=>'9999test0001','UUID_INTENT'=>'00000000-0000-4000-8000-000000000002'] as $key=>$bad){$x=$r;$x[$key]=$bad;refused(fn()=>Egress::assertLegacyResponse(new EgressDb([$x]),$i),$src.' mismatch '.$key,409);}
    refused(fn()=>Egress::assertLegacyResponse(new EgressDb([$r,$r]),$i),'ambiguous',409);
}
foreach([['42000',1142],['HY000',2006],['42S02',999]] as $err){refused(fn()=>Egress::assertLegacyResponse(new EgressDb([],$err),$i),'db failure',503);refused(fn()=>Egress::assertLegacyResponse(new EgressDb([],$err,true),$i),'db exception',503);}
$bad=$i;$bad['launch_capability']='secret';refused(fn()=>Egress::assertLegacyResponse(new EgressDb(),$bad),'opaque capability cannot leave legacy egress',409);
$bad=$i;unset($bad['uuid_intent']);refused(fn()=>Egress::assertLegacyResponse(new EgressDb(),$bad),'missing identity',409);
echo 'PASS '.$n.' offline checks'.PHP_EOL;
