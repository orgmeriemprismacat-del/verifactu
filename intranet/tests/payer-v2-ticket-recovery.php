<?php
declare(strict_types=1);
// No database/network: exercise actual session ticket transitions.
require_once dirname(__DIR__).'/app/IntranetPayerV2.php';
function check(bool $value,string $message):void {if (!$value) throw new LogicException($message);}
function denied(Closure $fn):void {
    try {$fn();} catch (RuntimeException $e) {check($e->getCode()===409,'wrong failure');return;}
    throw new LogicException('Expected refusal');
}
$actor='actor-fixture';$dni='fixture';$id=8;
$ticket=static fn(int $n):string=>str_pad(dechex($n),32,'0',STR_PAD_LEFT);
$make=static function(int $n,string $action='SET') use ($ticket,$actor,$dni):array {
    return ['ticket'=>$ticket($n),'actor'=>$actor,'expires'=>1,'scope'=>'fixture',
        'command'=>['action'=>$action,'scope_dni'=>hash('sha256',$dni),'request'=>$ticket($n)]];
};
$session=['payer_v2'=>[$id=>$make(1)]];
check(IntranetPayerV2::resolveTicket($session,$id,$actor,$dni,$ticket(1))['active']===true,'initial active');
IntranetPayerV2::retireTicket($session,$id);
$session['payer_v2'][$id]=$make(2,'WITHDRAW_ACCESS');
$retired=IntranetPayerV2::resolveTicket($session,$id,$actor,$dni,$ticket(1));
check($retired['active']===false&&$retired['saved']===$make(1),'read-only superseded recovery');
check(IntranetPayerV2::resolveTicket($session,$id,$actor,$dni,$ticket(2))['active']===true,'new withdrawal remains active');
denied(fn()=>IntranetPayerV2::resolveTicket($session,9,$actor,$dni,$ticket(1)));
denied(fn()=>IntranetPayerV2::resolveTicket($session,$id,'other',$dni,$ticket(1)));
denied(fn()=>IntranetPayerV2::resolveTicket($session,$id,$actor,'other',$ticket(1)));
denied(fn()=>IntranetPayerV2::resolveTicket($session,$id,$actor,$dni,[]));
IntranetPayerV2::retireTicket($session,$id);
check(IntranetPayerV2::resolveTicket($session,$id,$actor,$dni,$ticket(2))['active']===false,'withdrawal superseded');
$session['payer_v2'][$id]=$make(21)+['attempted'=>false];
IntranetPayerV2::retireTicket($session,$id);
denied(fn()=>IntranetPayerV2::resolveTicket($session,$id,$actor,$dni,$ticket(21)));
for ($i=3;$i<=20;$i++) {
    $session['payer_v2'][$id]=$make($i);
    IntranetPayerV2::retireTicket($session,$id);
}
check(count($session['payer_v2_receipt_recovery'])===16,'bounded history across enrollments');
denied(fn()=>IntranetPayerV2::resolveTicket($session,$id,$actor,$dni,$ticket(1)));
check(IntranetPayerV2::resolveTicket($session,$id,$actor,$dni,$ticket(20))['active']===false,'last superseded');
echo "PASS exact active/superseded payer tickets and bounded recovery\n";
