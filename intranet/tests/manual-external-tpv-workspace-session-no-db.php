<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/ManualExternalTpvWorkspaceSession.php';
function expect(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function rejects(callable $fn):void{try{$fn();}catch(RuntimeException){return;}throw new RuntimeException('Accepted an unconfirmed command');}
$s=[];$actor='operator';$p=['order'=>'1234ABCD','anchor'=>7];$r=['status'=>'CORRECTION_PREVIEW','execution_available'=>true,'fingerprint'=>str_repeat('a',64)];
expect(ManualExternalTpvWorkspaceSession::record($s,$actor,'CORRECT',$p,['execution_available'=>false])===null,'gate remains closed');
$t=ManualExternalTpvWorkspaceSession::record($s,$actor,'CORRECT',$p,$r);expect(is_string($t),'preview token');
rejects(fn()=>ManualExternalTpvWorkspaceSession::reserve($s,$actor,'wrong',true));
rejects(fn()=>ManualExternalTpvWorkspaceSession::reserve($s,$actor,$t,false));
$cmd=ManualExternalTpvWorkspaceSession::reserve($s,$actor,$t,true);
expect($cmd['proof']===$p&&$cmd['confirmation']['fingerprint']===$r['fingerprint'],'exact confirmed proof');
expect(ManualExternalTpvWorkspaceSession::current($s,$actor)['order']==='1234ABCD','pending visible after lost reply');
expect(ManualExternalTpvWorkspaceSession::reserve($s,$actor,$t,true)===$cmd,'same original retry');
rejects(fn()=>ManualExternalTpvWorkspaceSession::record($s,$actor,'CORRECT',$p,$r));
ManualExternalTpvWorkspaceSession::complete($s,$actor,$t,['status'=>'CORRECTION_PREVIEW']);expect(ManualExternalTpvWorkspaceSession::pending($s,$actor)!==null,'uncertain remains');
ManualExternalTpvWorkspaceSession::complete($s,$actor,$t,['status'=>'CORRECTION_COMMITTED','uuid_payment'=>'payment']);expect(ManualExternalTpvWorkspaceSession::pending($s,$actor)===null,'confirmed clears pending');
$t=ManualExternalTpvWorkspaceSession::record($s,$actor,'LINKED',['ds_order'=>'1234ABCD'],['status'=>'REGISTERED','execution_available'=>true]);expect(is_string($t),'recover exact original');
echo "PASS private TPV workspace session preview, reservation, uncertain recovery, exact retry and closed gate\n";
