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
echo "FAC044 USOC native entity invoice: $n assertions PASS (command, authorization parameters and scoped identity; no fiscal issuance)\n";
