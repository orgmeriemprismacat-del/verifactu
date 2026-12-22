<?php
declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/ManualLinkedSettlementPolicy.php';
require __DIR__.'/../src/Service/ManualWorkspaceSharedCollection.php';
require __DIR__.'/../src/Service/SharedDeclaredPayerIdentityPolicy.php';

use Prisma\Sif\Service\ManualWorkspaceSharedCollection as C;
use Prisma\Sif\Service\SharedDeclaredPayerIdentityPolicy;
use Prisma\Sif\Exception\SifException;
function check(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);}
function deny(callable $fn):void {try{$fn();}catch(SifException|DomainException){return;}throw new RuntimeException('Unexpected acceptance');}
$f1='37102ea8-5cc1-4c67-bd75-82fe4e4cb850';$f2='b2c19cab-03e4-4d18-83ad-2467c0454ea3';
$op='a7663007-0c54-4f4e-9e97-e62132473a05';
$c=['mode'=>'TRANSFER','reference'=>'test-bank-only','bank'=>'BBVA','date'=>'2026-01-02','amount'=>'85.00'];
$obs=['coverage_state'=>'RECONCILED_OBSERVATION','scope'=>['kind'=>'PACK','idpag'=>12,'member_ids'=>[31,32],'net'=>'150.00','paid'=>'20.00'],
    'plan'=>['owner'=>'SHARED_RECEIPT','action'=>'REGISTER_COLLECTION_ON_ISSUED_INVOICES','receipt'=>null,'new_invoice_amount'=>null,
        'collection_amount'=>'85.00','invoice_allocations'=>[['uuid_factura'=>$f1,'amount'=>'60.00'],['uuid_factura'=>$f2,'amount'=>'25.00']]]];
$preview=['preview_only'=>true,'idpag'=>12,'source_type'=>'PACK','uuid_operation'=>$op,'pending_enrollment_lines'=>[
    ['uuid_factura'=>$f1,'invoice_line_id'=>100,'id_insc'=>31,'outstanding'=>'60.00'],
    ['uuid_factura'=>$f2,'invoice_line_id'=>101,'id_insc'=>32,'outstanding'=>'70.00']]];
$payer=SharedDeclaredPayerIdentityPolicy::classify('00000000T');
$r=C::receipt($obs,$c,$preview,$payer);
check($r['invoice_uuids']===[$f1,$f2]&&$r['bank']==='BBVA'&&$r['recorded_payer']===$payer&&!isset($r['allocations']),'One canonical ordered shared receipt');
$bad=$obs;$bad['plan']['new_invoice_amount']='1.00';deny(fn()=>C::receipt($bad,$c,$preview,$payer));
$bad=$preview;$bad['pending_enrollment_lines'][1]['id_insc']=99;deny(fn()=>C::receipt($obs,$c,$bad,$payer));
$bad=$preview;$bad['pending_enrollment_lines']=array_reverse($bad['pending_enrollment_lines']);deny(fn()=>C::receipt($obs,$c,$bad,$payer));
$bad=$obs;$bad['scope']['member_ids']=[31];deny(fn()=>C::receipt($bad,$c,$preview,$payer));
$bad=$obs;$bad['plan']['invoice_allocations'][1]['amount']='24.99';deny(fn()=>C::receipt($bad,$c,$preview,$payer));
deny(fn()=>C::receipt($obs,$c,$preview,['type'=>'PERSON','ref'=>'00000000T']));
$obs['scope']['kind']='GRUP';$preview['source_type']='GRUP';check(C::receipt($obs,$c,$preview,$payer)['source_type']==='GRUP','Group same canonical writer');
check(C::TERMINAL_RELEASED===false,'Transitional fence');
echo "PASS shared workspace complete purchase and ordered receipt\n";
