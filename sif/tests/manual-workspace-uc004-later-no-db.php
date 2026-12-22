<?php
declare(strict_types=1);
foreach (['Exception/SifException','Service/ManualLinkedSettlementPolicy','Service/ConfirmedReceiptInvoiceRoutingPolicy',
    'Service/ManualUncoveredInstallmentPreflight','Service/CourseInstallmentDiscountAllocator',
    'Service/CourseInstallmentDiscountComponentsAllocator','Service/ManualFirstFractionFiscalDraftBuilder',
    'Service/ManualWorkspaceInvoiceMail','Service/ManualWorkspaceUc004Command','Service/ManualWorkspaceLaterInstallmentPreview',
    'Service/InvoiceDiscountLineSplitter','Service/InvoiceBeforePaymentPayloadBuilder'] as $file) require __DIR__.'/../src/'.$file.'.php';
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as P;
use Prisma\Sif\Service\ManualWorkspaceUc004Command as U4;
use Prisma\Sif\Service\ManualWorkspaceLaterInstallmentPreview as Later;
use Prisma\Sif\Service\ManualFirstFractionFiscalDraftBuilder as Draft;
use Prisma\Sif\Exception\SifException;
function check(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);}
function denied(callable $fn):void {try{$fn();}catch(SifException|DomainException){return;}throw new RuntimeException('Unexpected acceptance');}

$scope=['kind'=>'CURS','idpag'=>12,'member_ids'=>[31],'net'=>'95.00','paid'=>'0.00'];
$empty=['state'=>'RECONCILED_OBSERVATION','invoices'=>[]];
$obs=['scope'=>$scope,'coverage_state'=>$empty['state'],'plan'=>P::decide(['mode'=>'NONE'],$scope,$empty,null)];
check(U4::scope($obs)===$scope,'UC004 candidate');
$not=$obs;$not['scope']['paid']='35.00';denied(fn()=>U4::scope($not));
$not=$obs;$not['plan']['owner']='UC007';denied(fn()=>U4::scope($not));
$not=$obs;$not['scope']['kind']='PACK';denied(fn()=>U4::scope($not));
$contract=['context'=>['inscription'=>['ID'=>31,'IDPAG'=>12,'CURS'=>'C1','ANY'=>2026,'MES'=>'12','NOM'=>'Example student'],
    'course'=>['NOM_CURS'=>'Formació de prova']],
    'price'=>['gross'=>'110.00','discount'=>'15.00','components'=>[['amount'=>'10.00','origin'=>'PROMOCIO_TEMPORAL','text'=>'Promoció'],['amount'=>'5.00','origin'=>'CODI_PROMO','text'=>'Codi promocional']],'source'=>'TEST'],
    'source_sha256'=>str_repeat('a',64)];
$billing=['name'=>'Example recipient','nif'=>'12345678Z','address'=>'Test','city'=>'Test','cp'=>'08001','province'=>'Barcelona','country'=>'ES'];
$input=U4::buildInput($scope,$contract,$billing,['billing_mode'=>'ORIGINAL'],'operator');
$payload=(new Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder())->build($input);
check(!isset($payload['payment'])&&!isset($payload['operation_date'])&&$payload['uc004_invoice_before_payment']===1,'UC004 no receipt or fabricated operation date');
check(array_column($payload['lines'],'total')===['110.00','-10.00','-5.00'],'UC004 explicit discount lines');
check(!str_contains(json_encode($payload),'Example student'),'no student in invoice concepts');
check($payload['totals']['total']==='95.00'&&!U4::TERMINAL_RELEASED,'UC004 totals and release control');
$bad=$contract;$bad['price']['gross']='111.00';denied(fn()=>U4::buildInput($scope,$bad,$billing,['billing_mode'=>'ORIGINAL'],'operator'));

$scope['paid']='35.00';
$collection=['mode'=>'TRANSFER','reference'=>'test-later','bank'=>'BBVA','date'=>'2026-01-02','amount'=>'60.00'];
$prior=[['uuid_factura'=>'37102ea8-5cc1-4c67-bd75-82fe4e4cb850','issue_order'=>1,'covered_amount'=>'35.00','allocated_before'=>'35.00']];
$obs=['scope'=>$scope,'coverage_state'=>$empty['state'],'plan'=>P::decide($collection,$scope,['state'=>'RECONCILED_OBSERVATION','invoices'=>$prior],null)];
check(Later::scope($obs,$collection)===$scope,'later candidate');
$frozen=['inscription_id'=>31,'idpag'=>12,'paid_before'=>'35.00','contract_gross'=>'110.00','contract_discount'=>'15.00',
    'contract_total'=>'95.00','discount_components'=>$contract['price']['components'],'uuid_operation'=>'a7663007-0c54-4f4e-9e97-e62132473a05',
    'billing_nif'=>'12345678Z','fiscal_timing'=>'ON_RECEIPT','fiscal_classification'=>'ADVANCE'];
$receipt=['status'=>'CONFIRMED','source_channel'=>'INTRANET','method'=>'TRANSFERENCIA','reference'=>'test-later',
    'movement_date'=>'2026-01-02','bank'=>'BBVA','amount'=>'60.00'];
$draft=(new Draft())->buildLater($frozen,$receipt,$prior);
check($draft['lines'][0]['total']==='69.47'&&$draft['frozen_discount_share']==='9.47'&&$draft['totals']['total']==='60.00','cumulative second fraction');
denied(fn()=>(new Draft())->build($frozen,$receipt));
$bad=$prior;$bad[0]['allocated_before']='34.00';denied(fn()=>(new Draft())->buildLater($frozen,$receipt,$bad));
$bad=$prior;$bad[]=$prior[0];denied(fn()=>(new Draft())->buildLater($frozen,$receipt,$bad));
$bad=$receipt;$bad['amount']='60.01';denied(fn()=>(new Draft())->buildLater($frozen,$bad,$prior));
// Three fractions: the entire contract discount must reconcile exactly despite rounding.
$builder=new Draft();$frozen['paid_before']='0.00';$receipt['amount']='20.00';
$a=$builder->build($frozen,$receipt);
$frozen['paid_before']='20.00';$receipt['amount']='15.00';
$one=$prior;$one[0]['covered_amount']=$one[0]['allocated_before']='20.00';
$b=$builder->buildLater($frozen,$receipt,$one);
$frozen['paid_before']='35.00';$receipt['amount']='60.00';
$one[]=['uuid_factura'=>'20dd2790-3fa0-4860-906e-e06de120d35e','issue_order'=>2,'covered_amount'=>'15.00','allocated_before'=>'15.00'];
$c=$builder->buildLater($frozen,$receipt,$one);
check(array_sum(array_map(fn($x)=>P::cents($x['frozen_discount_share']),[$a,$b,$c]))===1500,'all fractional discounts conserve exact original total');
echo "PASS UC004 and later fraction commercial/fiscal preparation\n";

foreach (['Service/Uc023ManualCommercialSnapshotProducer','Service/Uc023LaterCommercialSnapshotProducer',
    'Service/CourseCommercialReceiptScope','Service/Uc023FirstManualSettlementDispatcher',
    'Repository/Uc023FrozenFiscalApprovalRepository'] as $file) require_once __DIR__.'/../src/'.$file.'.php';
$single=['kind'=>'CURS','idpag'=>12,'member_ids'=>[31],'net'=>'95.00','paid'=>'0.00'];
$context=['inscription'=>['ID'=>'31','IDPAG'=>12,'ANY'=>'2026','MES'=>'2','CURS'=>'C1','A_PAGAR'=>'95.00','PAGAMENT'=>'0.00',
    'INSC CURS'=>'0','FACTURA_RELACIONADA'=>null,'FRACCIONAT'=>'1','TIPUS_DESC'=>'0','VALID_DESC'=>'1'],
    'course'=>['NOM_CURS'=>'Curs de prova','DATAI'=>'2026-02-01','DATAF'=>'2026-03-01'],
    'qualification'=>'NOT_DOCUMENTARY','promotion_snapshot_present'=>false];
$firstUuid='a7663007-0c54-4f4e-9e97-e62132473a05';
$laterUuid='7d2621df-8888-4d12-8d74-8a4c06615e12';
$firstCollection=$collection;$firstCollection['amount']='35.00';
$first=Prisma\Sif\Service\Uc023ManualCommercialSnapshotProducer::build($context,$single,$firstCollection,$firstUuid);
$approval=['uuid_operation'=>$firstUuid,'billing'=>['nif'=>'12345678Z'],'inscription_id'=>31,'idpag'=>12,'receipt_amount'=>'35.00'];
$fs=Prisma\Sif\Service\Uc023FirstManualSettlementDispatcher::scopeFromFrozenOperation($first,$approval,31,12,'35.00');
$fs['paid_before']='35.00';
$proposed=Prisma\Sif\Service\Uc023LaterCommercialSnapshotProducer::build($first,$fs,$prior,$collection,$laterUuid);
$op=$proposed['operation'];
check($op['SOURCE_ID']==='ID_INSC:31|IDPAG:12|PAID_BEFORE:3500'&&$op['NET_AMOUNT']==='60.00','distinct canonical commercial event for later payment');
check($op['UUID_PAYMENT']===null&&$op['UUID_FACTURA']===null&&$op['UUID_INTENT']===null,'no fiscal/receipt/TPV identity invented');
check($proposed['draft']['payment']['amount']==='60.00'&&$proposed['scope']['paid_before']==='35.00','new payment draft bound to original price');
$bad=$fs;$bad['contract_total']='96.00';
denied(fn()=>Prisma\Sif\Service\Uc023LaterCommercialSnapshotProducer::build($first,$bad,$prior,$collection,$laterUuid));
echo "PASS typed later commercial snapshot and canonical receipt identity\n";
require_once __DIR__.'/../src/Service/ManualWorkspaceLaterInstallmentCommand.php';
require_once __DIR__.'/../src/Service/ManualWorkspaceUc023Command.php';
require_once __DIR__.'/../src/Service/ManualFirstFractionCommercialAmountGuard.php';
$terminal=['action'=>'CONFIRM_WORKSPACE_LATER_MANUAL','command_id'=>'37102ea8-5cc1-4c67-bd75-82fe4e4cb850','anchor'=>31,
    'collection'=>$collection,'billing'=>['mode'=>'ORIGINAL','province'=>'Barcelona'],'fingerprint'=>str_repeat('a',64),
    'fiscal_fingerprint'=>str_repeat('b',64),'uuid_operation'=>$laterUuid,'confirmed'=>true,'delivery'=>['destination'=>'GESTIO','fingerprint'=>str_repeat('c',64)]];
Prisma\Sif\Service\ManualWorkspaceLaterInstallmentCommand::validate($terminal);
$bad=$terminal;$bad['confirmed']=false;denied(fn()=>Prisma\Sif\Service\ManualWorkspaceLaterInstallmentCommand::validate($bad));
$bad=$terminal;$bad['collection']=['mode'=>'NONE'];denied(fn()=>Prisma\Sif\Service\ManualWorkspaceLaterInstallmentCommand::validate($bad));
check(!Prisma\Sif\Service\ManualWorkspaceLaterInstallmentCommand::enabled(['env'=>'development']),'later release remains blocked');
check(!U4::enabled(['env'=>'development']),'UC004 release remains blocked');
$amountGuard=new Prisma\Sif\Service\ManualFirstFractionCommercialAmountGuard();
$fiscalPayload=['payment'=>['amount'=>'60.00'],'totals'=>['import_base'=>'60.00','discount'=>'0.00','taxable_base'=>'60.00','total'=>'60.00'],
    'lines'=>[['total'=>'60.00','source_type'=>'INSCRIPCIO','source_id'=>31]],'relations'=>[['source_id'=>31]]];
$amountGuard->assertMatches($op,['contract_total'=>'95.00'],$fiscalPayload,'35.00');
denied(fn()=>$amountGuard->assertMatches($op,['contract_total'=>'95.00'],$fiscalPayload));
denied(fn()=>$amountGuard->assertMatches($op,['contract_total'=>'95.00'],$fiscalPayload,'34.00'));
echo "PASS later command and exact cumulative issuance guard\n";
