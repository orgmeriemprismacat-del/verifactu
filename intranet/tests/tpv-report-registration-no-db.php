<?php
declare(strict_types=1);
// Unit test only: no connections, payment writes, fiscal issuance or callbacks.
require __DIR__.'/../app/IntranetTpvManualHandoff.php';
require __DIR__.'/../app/ManualExternalTpvWorkspaceSession.php';
$src=__DIR__.'/../../sif/src/';
foreach(['Exception/SifException','Domain/StrictMoneyCents','Contract/PayloadIdempotencyValidatorInterface','Service/PayloadIdempotencyValidator','Service/SharedDeclaredPayerIdentityPolicy','Service/ManualIndependentHistoricalAuthorization','Service/ManualIndependentHistoricalTpvService','Service/ManualExternalTpvReceipt','Service/ManualExternalTpvWorkspace'] as $name)require $src.$name.'.php';
use IntranetTpvManualHandoff as H;
use Prisma\Sif\Service\ManualExternalTpvWorkspace as W;
function ok(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);}
function rejects(callable $f,string $why):void {
    try{$f();}catch(RuntimeException|InvalidArgumentException $e){return;}
    throw new RuntimeException($why);
}
$row=['record'=>2,'type'=>'AUTHORIZATION','status'=>'MISSING_SOURCE','sif_status'=>'MISSING_SOURCE','legacy_status'=>'NOT_FOUND','sif_movement_count'=>0,
    'holder'=>'12345678X','order'=>'00001234','eur_cents'=>1250,'amount_cents'=>1250,'date'=>'2025-01-21',
    'time'=>'12:34:56','terminal'=>'001','currency'=>'978','returned_cents'=>0,'concept'=>'12345678X | Formació'];
$hash=hash('sha256','test-only CSV content');
$make=static fn(array $rows)=>['sif_available'=>true,'history_available'=>true,'rows'=>$rows];
$r=$make([$row]);$session=[];H::remember($session,'operator',$r,$hash);
$token=$r['rows'][0]['manual_handoff'];
$display=H::resolve($session,'operator',$token);
ok($display['report_available']===true&&$display['terminal']==='001'&&!isset($display['report_hash'])&&!isset($display['evidence']),'safe display projection');
$input=['ds_order'=>'00001234','date'=>'2025-01-21','amount'=>'12.50','confirmed'=>true];
$proof=H::evidence($session,'operator',$input)+['anchor'=>19];
ok($proof['report_hash']===$hash&&$proof['time']==='12:34:56'&&$proof['terminal']==='001','exact original report custody');
$web=['ID'=>19,'IDPAG'=>123,'DNI'=>'12345678X','TIPUS_INSC'=>'I'];
$p=W::linkedReportProof($proof,$web,'123456789');
ok($p['amount']==='12.50'&&$p['movement_date']==='2025-01-21 12:34:56'&&$p['idpag']===123&&$p['bank_hash']===$hash,'canonical native receipt');
ok($p['bank_reference']==='REDSYS-CSV:123456789:N:1234'&&$p['commercial_confirmed']===true,'stable bank claim, explicit confirmation');
ok(W::linkedReportProof($proof,$web,'123456789')===$p,'exact replay');
foreach([['confirmed'=>false],['amount'=>'12.51'],['date'=>'2025-01-22'],['ds_order'=>'00012345']] as $change)rejects(fn()=>H::evidence($session,'operator',array_replace($input,$change)),'changed input accepted');
rejects(fn()=>H::evidence($session,'other',$input),'different actor accepted');
rejects(fn()=>W::linkedReportProof($proof,array_replace($web,['DNI'=>'87654321X']),'123456789'),'unrelated payer accepted');
rejects(fn()=>W::linkedReportProof($proof,array_replace($web,['TIPUS_INSC'=>'P']),'123456789'),'group treated as individual');
rejects(fn()=>W::linkedReportProof($proof,$web,''),'unknown merchant accepted');
foreach([[$row,array_replace($row,['type'=>'REFUND'])],[$row,array_replace($row,['order'=>'01234'])],
    [array_replace($row,['returned_cents'=>100])],[array_replace($row,['currency'=>'USD'])],
    [array_replace($row,['terminal'=>''])],[array_replace($row,['sif_status'=>'MATCHED'])]] as $rows){
    $r=$make($rows);H::remember($session,'operator',$r,$hash);rejects(fn()=>H::evidence($session,'operator',$input),'unqualified report evidence accepted');
}
$r=$make([$row]);H::remember($session,'operator',$r,$hash);$session['_tpv_manual_handoff']['at']-=901;
rejects(fn()=>H::evidence($session,'operator',$input),'expired report accepted');
$s=[];$result=['status'=>'ELIGIBLE','execution_available'=>true,'fingerprint'=>str_repeat('a',64)];
$t=ManualExternalTpvWorkspaceSession::record($s,'operator','REPORT_LINKED',$proof,$result);
$cmd=ManualExternalTpvWorkspaceSession::reserve($s,'operator',$t,true);
ok($cmd['proof']===$proof&&$cmd['mode']==='REPORT_LINKED','frozen report and confirmation');
ok(ManualExternalTpvWorkspaceSession::reserve($s,'operator',$t,true)===$cmd,'same original retry');
ManualExternalTpvWorkspaceSession::complete($s,'operator',$t,['status'=>'PROJECTED','uuid_payment'=>'original']);
ok(ManualExternalTpvWorkspaceSession::pending($s,'operator')===null,'committed result clears recovery slot');
echo "PASS analyzed TPV report custody, exact match, ownership, refusal and immutable retry\n";

$report=array_diff_key($proof,['anchor'=>true])+['selection'=>['kind'=>'PACK','anchor'=>19,'choice'=>['family'=>'PACK']]];
$native=W::reportBankProof($report,'A12345678','PACK:123','123456789');
ok($native['recipient_nif']==='A12345678'&&$native['bank_hash']===$hash&&$native['amount']==='12.50','shared payer and fiscal recipient are distinct');
ok($native===W::reportBankProof($report,'A12345678','PACK:123','123456789'),'stable native proof');
$changed=$report;$changed['selection']['choice']['family']='GRUP';
ok($native['commercial_hash']!==W::reportBankProof($changed,'A12345678','PACK:123','123456789')['commercial_hash'],'commercial selection bound');
$single=$report;$single['selection']['kind']='REGAL';
rejects(fn()=>W::reportBankProof($single,'A12345678','REGAL:19','123456789'),'unrelated specialist payer accepted');
$single['selection']=['entity_id'=>7,'choice'=>['operation_reference'=>'Servei']];
$i=W::reportBankProof($single,'12345678X','Servei','123456789');
ok($i['bank_reference']===$native['bank_reference']&&$i['commercial_hash']!==$native['commercial_hash'],'same bank alias across modes');
foreach(['REPORT_FIRST'=>'PROJECTED','REPORT_INVOICE'=>'PROJECTED','REPORT_INDEPENDENT'=>'AUTHORIZED','REPORT_INDEPENDENT_EXISTING'=>'RECONCILED'] as $mode=>$status){
    $session=[];$frozen=$report+['native'=>$native+['invoice_uuid'=>'original-invoice']];
    $result=['status'=>'ELIGIBLE','execution_available'=>true,'fingerprint'=>str_repeat('b',64)];
    $token=ManualExternalTpvWorkspaceSession::record($session,'operator',$mode,$frozen,$result);
    $reserved=ManualExternalTpvWorkspaceSession::reserve($session,'operator',$token,true);
    ok($reserved['proof']===$frozen,'native proof frozen');
    ManualExternalTpvWorkspaceSession::complete($session,'operator',$token,['status'=>'ELIGIBLE']);
    ok(ManualExternalTpvWorkspaceSession::pending($session,'operator')!==null,'nonterminal retains pending');
    ManualExternalTpvWorkspaceSession::complete($session,'operator',$token,['status'=>$status,'uuid_payment'=>'original','uuid_factura'=>'original-invoice']);
    ok(ManualExternalTpvWorkspaceSession::pending($session,'operator')===null,'confirmed terminal clears recovery');
}
echo "PASS shared and independent report proof, payer separation, global alias and session recovery
";

foreach(['PREVIEW','STATUS','APPLY'] as $step){
    foreach([false,true] as $ack){
        $r=W::reportStatus($step,['status'=>'REGISTERED','uuid_payment'=>'original','projection_complete'=>$ack]);
        ok($r['status']===($step==='STATUS'&&$ack?'PROJECTED':'REGISTERED'),'only durable projection acknowledgement completes read-only status');
    }
}
ok(W::reportStatus('STATUS',['status'=>'REGISTERED','projection_complete'=>true])['status']==='REGISTERED','missing original payment cannot complete status');
echo "PASS read-only report recovery requires original projection ACK\n";

foreach(['REPORT_FIRST'=>'PROJECTED','REPORT_INVOICE'=>'PROJECTED','REPORT_INDEPENDENT_EXISTING'=>'RECONCILED'] as $mode=>$status){
    $s=[];$proof=['ds_order'=>'00001234','native'=>['invoice_uuid'=>'original-invoice']];
    $t=ManualExternalTpvWorkspaceSession::record($s,'operator',$mode,$proof,['status'=>'ELIGIBLE','execution_available'=>true,'fingerprint'=>str_repeat('c',64)]);
    ManualExternalTpvWorkspaceSession::reserve($s,'operator',$t,true);
    ManualExternalTpvWorkspaceSession::complete($s,'operator',$t,['status'=>$status,'uuid_payment'=>'original','uuid_factura'=>'original-invoice']);
    ok(ManualExternalTpvWorkspaceSession::reserve($s,'operator',$t,false)['proof']===$proof,'read-only refresh of original receipt');
    rejects(fn()=>ManualExternalTpvWorkspaceSession::reserve($s,'operator',$t,true),'completed token dispatched again');
    rejects(fn()=>ManualExternalTpvWorkspaceSession::reserve($s,'other',$t,false),'unauthorized completed token read');
}
echo "PASS completed report token permits only original read-only refresh\n";
