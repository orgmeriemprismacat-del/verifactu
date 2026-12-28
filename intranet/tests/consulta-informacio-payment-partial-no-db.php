<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once __DIR__.'/../app/IntranetEnrollmentPaymentReader.php';
use IntranetEnrollmentPaymentReader as Payment;
function check(bool $ok,string $why):void {if(!$ok) throw new RuntimeException($why);}
function denied(callable $fn):void {try {$fn();} catch(RuntimeException $e){return;} throw new RuntimeException('Unexpected authorization');}
$id=17;
$sif=static function(string $method) use($id):array {
    if($method==='Manual') throw new RuntimeException('Unavailable',503);
    return ['matches'=>$method==='TPV'?[$id]:[],'next_after'=>null];
};
$partial=Payment::methodEvidence($id,$sif,true);
check($partial===['matched'=>['TPV'],'review'=>[],'unavailable'=>['Manual']],'positive evidence retained; failed method explicit');
denied(fn()=>Payment::methodEvidence($id,$sif)); // cancellation and writer unchanged.
denied(fn()=>Payment::methodEvidence($id,static fn()=>throw new RuntimeException('Unavailable',503),true));
denied(fn()=>Payment::methodEvidence($id,static fn($m)=>$m==='Manual'?throw new RuntimeException('Denied',403):['matches'=>[$id],'next_after'=>null],true));
denied(fn()=>Payment::methodEvidence($id,static fn()=>['matches'=>[99],'next_after'=>null],true));
$row=['A_PAGAR'=>'80.00','PAGAMENT'=>'0.00','DATA_PAG'=>null,'IDPAG'=>null,'PAG_OBSERVACIONS'=>'','FRACCIONAT'=>0,
  'FRACCIO'=>'','FACTURA_RELACIONADA'=>null,'DATA_RECLAMACIO'=>null,'RECLAMAT'=>'','TIPUS_INSC'=>'I',
  'PREVIEW'=>['active'=>true,'course'=>'Test','tariff'=>'80.00']];
$html=Payment::render($row,$partial,$id,true,true,'SHOULD NOT RENDER');
check(str_contains($html,'data-info-payment-unavailable="1"') && str_contains($html,'Consulta parcial de mètodes:'),'partial status/retry');
check(str_contains($html,'80.00') && str_contains($html,'TPV'),'real WEB projection and proved method remain visible');
check(!str_contains($html,'prisma-edit-payment')&&!str_contains($html,'v3-preview-source')&&!str_contains($html,'Gestionar pagador')&&!str_contains($html,'SHOULD NOT RENDER'),'no write shortcuts on incomplete evidence');
check(str_contains($html,'Consultar factures de la matrícula'),'independently authorized read retained');
echo "OK Consulta informació payment partial evidence
";

$all=static fn()=>throw new RuntimeException('Unavailable',503);
$authorized=0;
$allPartial=Payment::methodEvidence($id,$all,true,static function()use(&$authorized):void {++$authorized;});
check($authorized===1 && $allPartial===['matched'=>[],'review'=>[],'unavailable'=>['TPV','Transferència','Manual','Compensació']],'independent full authorization for degraded read');
denied(fn()=>Payment::methodEvidence($id,$all,true,static fn()=>throw new RuntimeException('Denied',403)));
denied(fn()=>Payment::methodEvidence($id,static fn($m)=>throw new RuntimeException('Denied',$m==='TPV'?403:503),true,static fn()=>null));
denied(fn()=>Payment::methodEvidence($id,static fn()=>throw new RuntimeException('Review',409),true,static fn()=>null));
foreach ([401,403,404,200,null] as $status) check(Payment::modalFailureStatus(503,['status'=>$status])===403,'normalized error is not genuine outage');
check(Payment::modalFailureStatus(503,null)===403,'unknown transport failure is not proof');
check(Payment::modalFailureStatus(503,['status'=>503])===503,'genuine temporary outage');
check(Payment::modalFailureStatus(409,['status'=>409])===409,'review stays review');
$html=Payment::render($row,$allPartial,$id,true,true,'SHOULD NOT RENDER');
check(str_contains($html,'80.00') && str_contains($html,'data-info-payment-unavailable="1"') && !str_contains($html,'prisma-edit-payment')&&!str_contains($html,'SHOULD NOT RENDER'),'degraded independently authorized WEB read only');
