<?php
declare(strict_types=1);
use Prisma\Sif\Service\Fac044UsocEntityInvoice as Owner;
require dirname(__DIR__).'/src/autoload.php';
$n=0;
function ck(bool $b):void{global $n;if(!$b)throw new RuntimeException('Unexpected result '.($n+1));$n++;}
function reject(Closure $f):void{try{$f();}catch(DomainException|\Prisma\Sif\Exception\SifException $e){ck(true);return;}throw new RuntimeException('Expected REVIEW');}
$r='11111111-1111-4111-8111-111111111111';
$id=Owner::commandId($r,'actor',42);
ck($id===Owner::commandId($r,'actor',42));
ck($id!==Owner::commandId($r,'actor',43)&&$id!==Owner::commandId($r,'another',42)&&$id!==$r);
$c=['action'=>'recover_usoc_entity_invoice','selected'=>['id'=>42,'dni'=>'TEST'],'request_id'=>$r];
ck(Owner::command($c)===['recover_usoc_entity_invoice',$r,['id'=>42,'dni'=>'TEST'],null]);
reject(fn()=>Owner::command($c+['uuid_factura'=>$r]));
reject(fn()=>Owner::command(array_replace($c,['request_id'=>'../file'])));
reject(fn()=>Owner::command(array_replace($c,['action'=>'confirm_usoc_entity_invoice'])));
reject(fn()=>Owner::command(array_replace($c,['selected'=>['id'=>42,'dni'=>'TEST','actor'=>'admin']])));
$b=['name'=>'Entitat de prova','nif'=>'B12345674','address'=>'Carrer de Prova 123','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'entity@example.org'];
$p=array_replace($c,['action'=>'preview_usoc_entity_invoice'])+['billing'=>$b];
$valid=Owner::command($p);ck($valid[3]['country']==='ES'&&$valid[3]['nif']===$b['nif']);
reject(fn()=>Owner::command($p+['amount'=>'10.00']));
reject(fn()=>Owner::command(array_replace($p,['billing'=>$b+['student_invoice'=>$r]])));
reject(fn()=>Owner::command(array_replace($p,['billing'=>array_replace($b,['country'=>'FR'])])));
$confirm=array_replace($p,['action'=>'confirm_usoc_entity_invoice'])+['review_token'=>str_repeat('a',64),'delivery'=>['destination'=>'GESTIO','fingerprint'=>str_repeat('b',64)]];
ck(Owner::command($confirm)[0]==='confirm_usoc_entity_invoice');
reject(fn()=>Owner::command(array_replace($confirm,['delivery'=>['destination'=>'OTHER','fingerprint'=>str_repeat('b',64)]])));
// Fiscal proof comes from the native journal. Recovery can continue only
// the original command and invoice, never a new fiscal or receipt operation.
$f='22222222-2222-4222-8222-222222222222';
$issued=['status'=>'SPECIALIST_COMMITTED','command_id'=>$id,'can_repeat'=>false,'kind'=>'USOC',
    'operation'=>'ISSUE','uuid_payment'=>null,'uuid_factura'=>$f,'num_visible'=>'A/2026/42','total'=>'80.00'];
ck(Owner::issuedReceipt($issued,$r,$id)['mail_reservation']==='NOT_CHECKED');
$calls=[];
$resume=function(string $command,string $invoice)use(&$calls):string{$calls[]=[$command,$invoice];return 'RESERVED';};
$ack=Owner::issuedReceipt($issued,$r,$id,$resume);
ck($ack['status']==='ISSUED'&&$ack['request_id']===$r&&$ack['uuid_factura']===$f
    &&$ack['mail_reservation']==='RESERVED'&&$calls===[[$id,$f]]);
foreach(['PENDING_DISABLED','PENDING_RECOVERY','NOT_REQUESTED'] as $mail){
    $ack=Owner::issuedReceipt($issued,$r,$id,static fn()=>$mail);
    ck($ack['status']==='ISSUED'&&$ack['mail_reservation']===$mail);
}
ck(Owner::issuedReceipt($issued,$r,$id,static fn()=>throw new RuntimeException('Outbox unavailable'))['mail_reservation']==='PENDING_RECOVERY');
ck(Owner::issuedReceipt($issued,$r,$id,static fn()=>'SENT')['mail_reservation']==='PENDING_RECOVERY');
foreach(['status'=>'SPECIALIST_OUTCOME_UNCERTAIN','command_id'=>$r,'can_repeat'=>true,'kind'=>'REGAL',
    'operation'=>'COLLECT','uuid_payment'=>$r,'uuid_factura'=>'','num_visible'=>'','total'=>'0.00'] as $k=>$v){
    reject(fn()=>Owner::issuedReceipt(array_replace($issued,[$k=>$v]),$r,$id,$resume));
}
ck($calls===[[$id,$f]]);
$source=file_get_contents(dirname(__DIR__).'/src/Service/Fac044UsocEntityInvoice.php');
ck(str_contains($source,"$". "action==='recover_usoc_entity_invoice'")&&str_contains($source,"ManualWorkspaceInvoiceMail::continueCommitted("));
$mailOwner=file_get_contents(dirname(__DIR__).'/src/Service/ManualWorkspaceInvoiceMail.php');
ck(str_contains($mailOwner,"if(!self::enabled())return 'PENDING_DISABLED'")&&str_contains($mailOwner,"?'RESERVED':'PENDING_RECOVERY'"));
echo "FAC044 USOC native entity invoice: $n assertions PASS (command, scoped fiscal ACK and original mail reservation continuation; no fiscal issuance or mail)\n";
