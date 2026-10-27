<?php
declare(strict_types=1);
require __DIR__.'/Support/RectificationCompositionFixture.php';
$state=[];$pass=0;$fail=0;
function compositionCheck(bool $ok,string $name):void{global $pass,$fail;echo($ok?'[PASS] ':'[FAIL] '),$name,"\n";$ok?++$pass:++$fail;}
function compositionReject(callable $f,int $code,string $name):void{try{$f();compositionCheck(false,$name);}catch(RuntimeException $e){compositionCheck($e->getCode()===$code,$name);}}
$run=function(string $action,array $extra=[])use(&$state,$uuid,&$actor,$reader,$gateway){return InvoiceTreatmentWorkflow::dispatch($uuid,array_merge(['uuid_factura'=>$uuid,'action'=>$action],in_array($action,['approve','preview','confirm'],true)?['view_token'=>$state['view_token']??'']:[],$extra),$state,fn($u)=>$reader->view($actor,$u),$gateway,true);};
$billing=['name'=>'Client Exemple','nif'=>'12345678Z','address'=>'Carrer Corregit 2','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'client@example.test'];
compositionCheck($run('context')['state']==='NONE','actual read and status find no proposal');
$proposal=$run('propose',['billing'=>$billing,'facts'=>'Correcció sintètica del domicili documentada.']);
compositionCheck($proposal['state']==='PROPOSED'&&$proposal['totals']['total']==='120.00','actual producer consumed with authoritative totals');
$approved=$run('approve',['confirmed'=>true]);$decisionA=$state['approved']['decision_event_uuid'];
compositionCheck($approved['state']==='APPROVED'&&!isset($approved['correction']),'actual approval accepted without browser snapshot');
$view=$reader->view($actor,$uuid);
compositionCheck($view['fiscal_correction_decision']['ready_for_uc005_ui']===true,'public reader accepts the actual dedicated approval');
compositionCheck($view['fiscal_correction_decision']['event_uuid']===$decisionA,'reader and private channel reference the same decision');
$preview=$run('preview');
compositionCheck($preview['state']==='PREVIEWED'&&$preview['preview']['fiscal_effect']['amount']==='0.00','actual strict resolver and command preview preserve zero fiscal delta');
compositionCheck($preview['preview']['totals']['total']==='120.00','zero delta does not erase substitution final total');
compositionCheck($db->invoice===$invoice&&$db->writes===0,'preview performs no invoice/payment/document fiscal write');
$db->invoice['TOTAL']='121.00';
compositionReject(fn()=>$run('preview'),409,'actual resolver rejects changed original');$db->invoice=$invoice;
compositionReject(fn()=>$run('confirm',['confirmed'=>true]),409,'failed refresh cannot use older preview');
$run('preview');$lost=true;compositionReject(fn()=>$run('confirm',['confirmed'=>true]),502,'terminal audit fixture plus lost response yields UNKNOWN');
compositionCheck($state['phase']==='UNKNOWN','unknown is retained before recovery');
$count=count($requests);compositionReject(fn()=>$run('preview'),409,'no blind retry before status');compositionCheck(count($requests)===$count,'unknown retry never reaches gateway');
// Operator B approves a different proposal on the same original before A recovers.
$actorA=$actor;$stateA=$state;$actor['actor_id']='operator-B';$state=[];
$billing['address']='Carrer Corregit 3';$run('propose',['billing'=>$billing,'facts'=>'Una segona proposta sintètica, d’un altre operador.']);$run('approve',['confirmed'=>true]);
$decisionB=$state['approved']['decision_event_uuid'];
compositionCheck($decisionB!==$decisionA,'another operator has an independent later approval');
$actor=$actorA;$state=$stateA;$latest=$reader->view($actor,$uuid)['fiscal_correction_decision'];
compositionCheck($latest['event_uuid']===$decisionB&&!$latest['executed'],'latest read decision is not the executed decision A');
$recovered=$run('status');
compositionCheck($recovered['state']==='COMMITTED','recover exact proposal execution even when a later decision is visible');
compositionCheck(($recovered['execution']['uuid_factura_rectificativa']??null)===$r,'recover correct rectification from persisted terminal audit fixture');
$count=count($requests);try{$known=$run('confirm',['confirmed'=>true]);compositionCheck($known['state']==='COMMITTED'&&count($requests)===$count,'known recovery does not send another fiscal confirm');}catch(RuntimeException){compositionCheck(false,'known recovery does not send another fiscal confirm');}
compositionCheck($db->writes===0,'no real fiscal issue was exercised or simulated as a PASS');
echo "UC005 composed recipient producer-reader-resolver-preview/recovery: $pass passed, $fail failed (actual services; synthetic SQL and terminal audit, no fiscal issue/HTTP/MySQL)\n";exit($fail?1:0);
