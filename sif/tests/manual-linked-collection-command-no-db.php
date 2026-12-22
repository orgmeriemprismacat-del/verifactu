<?php
declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/ManualLinkedSettlementPolicy.php';
require __DIR__.'/../src/Service/ConfirmedReceiptInvoiceRoutingPolicy.php';
require __DIR__.'/../src/Service/ManualLinkedCollectionCommand.php';

use Prisma\Sif\Service\ManualLinkedCollectionCommand as C;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as P;
use Prisma\Sif\Exception\SifException;
function check(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);}
function denied(callable $fn):void {try{$fn();}catch(SifException|DomainException){return;}throw new RuntimeException('Unexpected command accepted');}
$id='a7663007-0c54-4f4e-9e97-e62132473a05';
$invoice='37102ea8-5cc1-4c67-bd75-82fe4e4cb850';
$collection=['mode'=>'TRANSFER','reference'=>'test-bank-only','bank'=>'BBVA','date'=>'2026-01-02','amount'=>'35.00'];
$scope=['kind'=>'CURS','idpag'=>12,'member_ids'=>[31],'net'=>'95.00','paid'=>'20.00'];
$coverage=['state'=>'RECONCILED_OBSERVATION','invoices'=>[['uuid_factura'=>$invoice,'issue_order'=>1,'covered_amount'=>'95.00','allocated_before'=>'20.00']]];
$obs=['scope'=>$scope,'coverage_state'=>$coverage['state'],'plan'=>P::decide($collection,$scope,$coverage,null)];
$payload=C::payload($obs,$collection,$id,'actor-1');
check($payload['idempotency_key']==='INTRANET|PAGAMENT|COMMAND:'.$id&&$payload['correlation_id']===$id,'original UC002 command key');
check($payload['allocations']===[['uuid_factura'=>$invoice,'amount'=>'35.00','allocation_type'=>'INVOICE_PAYMENT']],'original F1 only');
check($payload['derive_enrollment_order']===true&&!isset($payload['enrollment_allocations']),'no browser fund plan');
check($payload['manual_linked_scope']===['id_insc'=>31,'net'=>'95.00','paid'=>'20.00'],'scope frozen');
check(!isset($payload['manual_linked_confirmed']),'preview is not a confirmation');
$bad=$obs;$bad['scope']['kind']='PACK';denied(fn()=>C::payload($bad,$collection,$id,'actor-1'));
$bad=$obs;$bad['scope']['member_ids']=[31,32];denied(fn()=>C::payload($bad,$collection,$id,'actor-1'));
$bad=$obs;$bad['plan']['new_invoice_amount']='1.00';denied(fn()=>C::payload($bad,$collection,$id,'actor-1'));
$bad=$obs;$bad['plan']['receipt']=['total'=>'35.00'];denied(fn()=>C::payload($bad,$collection,$id,'actor-1'));
$bad=$obs;$bad['scope']['paid']='80.00';denied(fn()=>C::payload($bad,$collection,$id,'actor-1'));
denied(fn()=>C::payload($obs,['mode'=>'TPV','reference'=>'123456789012'],$id,'actor-1'));
$event=C::audit($payload)['manual_linked_collection'];check($event['command_id']===$id&&$event['reference_sha256']===hash('sha256','test-bank-only')&&!isset($event['reference']),'durable audit without bank reference');
echo "PASS linked UC002 command contract\n";
