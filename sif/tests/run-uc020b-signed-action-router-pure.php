<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionRequestBoundary.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionCoordinator.php';
require __DIR__.'/../src/Service/SensitiveDiscountAuthorizedProjectionAdapter.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionSignedActionRouter.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountProjectionCoordinator as Coordinator;
use Prisma\Sif\Service\SensitiveDiscountAuthorizedProjectionAdapter as Adapter;
use Prisma\Sif\Service\SensitiveDiscountProjectionSignedActionRouter as Router;
final class FakeDb extends PDO{public bool $active=false;public function __construct(){}public function inTransaction():bool{return $this->active;}}
$passes=0;$fails=0;
function ok(bool $yes,string $label):void{global $passes,$fails;if($yes){++$passes;echo "[PASS] $label\n";}else{++$fails;fwrite(STDERR,"[FAIL] $label\n");}}
function blocked(int $status,callable $call,string $label):void{try{$call();ok(false,$label);}catch(SifException $e){ok($e->getCode()===$status,$label);}catch(Throwable $e){ok(false,$label.' unexpected '.$e::class);}}
$case='22222222-2222-4222-8222-222222222222';$request='uc020b:request:01';$events=[];
$sif=new FakeDb();$web=new FakeDb();
$coordinator=new Coordinator(
 static fn()=>throw new LogicException('not used'),
 static fn()=>throw new LogicException('not used'),
 static fn()=>throw new LogicException('not used'),
 static function()use(&$events,$case){$events[]='finalize';return ['uuid_validation'=>$case,'status'=>'DONE','idempotency_reused'=>true,'web_applied'=>true,'payment_enabled'=>false];}
);
$adapter=new Adapter($coordinator,static function($actor,$id,$action)use(&$events){$events[]='authorize-action';return true;});
$allow=true;
$router=new Router($adapter,
 static function($db,$actor,$id,$uuid,$action)use(&$events,&$allow,$case,$request){$events[]='authorize-case';return $allow&&$actor==='secretary'&&$id===$request&&$uuid===$case;},
 static function($sif,$web,$actor,$uuid)use(&$events,$case){$events[]='inspect';return ['uuid_validation'=>$case,'proposal_fingerprint'=>str_repeat('a',64),'payment_enabled'=>false,'price_applied'=>false,'private_reason'=>'DO_NOT_LEAK'];}
);
$raw=static fn(string $action,?string $uuid=null)=>json_encode(['action'=>$action,'request_id'=>$request,'uuid_validation'=>$uuid??$case],JSON_THROW_ON_ERROR);
$r=$router->execute($sif,$web,'secretary',$raw('inspect'));
ok($r['status']==='RECONFIRMATION_REQUIRED'&&$r['price_applied']===false,'read-only inspection is not a price write');
ok(!isset($r['private_reason'])&&$r['payment_enabled']===false,'inspect output strips private data');
ok($events===['authorize-case','inspect'],'case grant checked before quote resolver');
$events=[];$done=$router->execute($sif,$web,'secretary',$raw('reconcile'));
ok($done['status']==='DONE'&&$events===['authorize-case','authorize-action','finalize'],'reconciliation is authorized twice and never writes WEB');
$events=[];$allow=false;
blocked(403,fn()=>$router->execute($sif,$web,'secretary',$raw('inspect')),'revoked per-case grant denies read');
ok($events===['authorize-case'],'revoked grant invokes no proposal service');
$allow=true;$events=[];
blocked(403,fn()=>$router->execute($sif,$web,'other',$raw('reconcile')),'actor cannot borrow case binding');
ok($events===['authorize-case'],'foreign actor cannot invoke finalizer');
$events=[];blocked(422,fn()=>$router->execute($sif,$web,'secretary',$raw('complete')),'client cannot request unapproved mutating action');
ok($events===[],'invalid action invokes no case callback');
$events=[];blocked(422,fn()=>$router->execute($sif,$web,'secretary',$raw('inspect','not-uuid')),'foreign/malformed UUID refused before resolver');
$sif->active=true;$events=[];
blocked(409,fn()=>$router->execute($sif,$web,'secretary',$raw('inspect')),'external SIF transaction prohibited');
ok($events===[],'borrowed SIF transaction invokes no closures');$sif->active=false;
echo "UC020b signed action router: $passes PASS / $fails FAIL\n";exit($fails?1:0);
