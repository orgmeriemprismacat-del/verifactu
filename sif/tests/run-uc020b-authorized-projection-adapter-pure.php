<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionCoordinator.php';
require __DIR__.'/../src/Service/SensitiveDiscountAuthorizedProjectionAdapter.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountProjectionCoordinator as Coordinator;
use Prisma\Sif\Service\SensitiveDiscountAuthorizedProjectionAdapter as Adapter;
final class NoIoDb extends PDO {public bool $active=false;public function __construct(){}public function inTransaction():bool{return $this->active;}}
$events=[];$pass=0;$fail=0;
function ok(bool $yes,string $label):void{global $pass,$fail;if($yes){++$pass;echo "[PASS] $label\n";}else{++$fail;fwrite(STDERR,"[FAIL] $label\n");}}
function deny(int $code,callable $action,string $label):void{try{$action();ok(false,$label);}catch(SifException $e){ok($e->getCode()===$code,$label);}catch(Throwable $e){ok(false,$label.' '.get_class($e));}}
$id='uc020b:request:test:1';$validation='22222222-2222-4222-8222-222222222222';
$stages=new Coordinator(
 static function($db,$actor,$rid,$quote)use(&$events){$events[]='prepare';return ['request_id'=>$rid,'status'=>'WAITING_RECONFIRMATION','requires_reconfirmation'=>true,'idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false];},
 static function($db,$actor,$rid,$quote,$proof,$now)use(&$events){$events[]='acknowledge';return ['request_id'=>$rid,'status'=>'READY_FOR_WEB','idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false];},
 static function($sif,$web,$actor,$rid,$quote)use(&$events){$events[]='web';return ['request_id'=>$rid,'status'=>'WEB_APPLIED_AWAITING_SIF','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false,'receipt'=>['committed'=>true]];},
 static function($sif,$web,$actor,$rid)use(&$events,$validation){$events[]='finalize';return ['request_id'=>$rid,'uuid_validation'=>$validation,'status'=>'DONE','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false];},
 static function($sif,$web,$actor,$rid)use(&$events){$events[]='notice';return ['request_id'=>$rid,'uuid_validation'=>'22222222-2222-4222-8222-222222222222','uuid_notification'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','status'=>'PENDING','idempotency_reused'=>false,'delivery_performed'=>false,'payment_enabled'=>false];}
);
$approved=new Adapter($stages,static function($actor,$request,$action)use(&$events){$events[]='auth:'.$action;return true;});
$denyAll=new Adapter($stages,static fn()=>false);
$sif=new NoIoDb();$web=new NoIoDb();
deny(403,fn()=>$denyAll->dispatch($sif,$web,'operator',$id,'complete',['proposal'=>[]]),'no case grant denied');
ok($events===[],'unauthorized request never enters projection services');
deny(422,fn()=>$approved->dispatch($sif,$web,'operator',$id,'refund'), 'non-approved action refused');
deny(422,fn()=>$approved->dispatch($sif,$web,'operator','bad','reconcile'), 'malformed business id refused');
deny(422,fn()=>$approved->dispatch($sif,$web,'operator',$id,'reconcile',['proposal'=>[]]),'recovery rejects supplied price');
deny(422,fn()=>$approved->dispatch($sif,$web,'operator',$id,'acknowledge',['proposal'=>[]]),'consent proof and time required');
$events=[];$p=$approved->dispatch($sif,$web,'operator',$id,'prepare',['proposal'=>[]]);
ok($p['status']==='WAITING_RECONFIRMATION'&&$events===['auth:prepare','prepare'],'prepare authorized and routed');
$events=[];$p=$approved->dispatch($sif,$web,'operator',$id,'acknowledge',['proposal'=>[],'proof'=>str_repeat('a',20),'now'=>new DateTimeImmutable()]);
ok($p['status']==='READY_FOR_WEB'&&$events===['auth:acknowledge','acknowledge'],'reconfirmation authorized and routed');
$events=[];$done=$approved->dispatch($sif,$web,'operator',$id,'complete',['proposal'=>[]]);
ok($done['status']==='DONE'&&$events===['auth:complete','web','finalize','notice'],'WEB SIF notice ordering');
ok($done['payment_enabled']===false&&$done['notification_delivery_performed']===false,'completion never grants payment or SMTP');
$events=[];$done=$approved->dispatch($sif,$web,'operator',$id,'reconcile');
ok($done['status']==='DONE'&&$events===['auth:reconcile','finalize','notice'],'SIF recovery avoids WEB CAS');
$events=[];$n=$approved->dispatch($sif,$web,'operator',$id,'reconcile-notification');
ok($n['notification_recorded']===true&&$events===['auth:reconcile-notification','notice'],'notification-only recovery avoids SIF finalizer and WEB');
$sif->active=true;$events=[];
deny(409,fn()=>$approved->dispatch($sif,$web,'operator',$id,'reconcile'),'external SIF transaction refused');
ok($events===[],'active transaction blocks even authorization callback');$sif->active=false;
echo "UC020b authorized projection adapter: $pass PASS / $fail FAIL\n";
exit($fail?1:0);
