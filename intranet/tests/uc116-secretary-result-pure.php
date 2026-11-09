<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/UC116SecretaryResolutionResult.php';
$n=0;function ok(bool $x):void{global $n;if(!$x)throw new RuntimeException('FAIL');$n++;}
$base=['uuid_validation'=>'case-123','status'=>'REJECTED','projection_status'=>'PENDING_PROJECTION','idempotency_reused'=>false];
foreach(['PENDING_PROJECTION','PROJECTED','AWAITING_RECONFIRMATION'] as $state){
    $row=$base;$row['projection_status']=$state;$row['idempotency_reused']=$state!=='PENDING_PROJECTION';
    ok(UC116SecretaryResolutionResult::confirmed($row,'case-123','REJECTED')['projection_status']===$state);
}
foreach([
['projection_status'=>'PROJECTED'],['projection_status'=>'AWAITING_RECONFIRMATION'],
['uuid_validation'=>'different'],['status'=>'APPROVED'],['projection_status'=>'UNKNOWN']
] as $change){$row=array_replace($base,$change);
    try{UC116SecretaryResolutionResult::confirmed($row,'case-123','REJECTED');throw new RuntimeException('Unexpected acceptance');}
    catch(RuntimeException $e){ok($e->getCode()===409);}
}
echo "UC116 secretary resolution reply: {$n} PASS / 0 FAIL\n";
