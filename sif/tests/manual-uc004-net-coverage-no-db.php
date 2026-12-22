<?php
declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/ManualLinkedSettlementPolicy.php';
require __DIR__.'/../src/Service/ManualUc004NetCoverage.php';
require __DIR__.'/../src/Service/InvoiceDiscountLineSplitter.php';

use Prisma\Sif\Service\ManualUc004NetCoverage as Net;
use Prisma\Sif\Service\InvoiceDiscountLineSplitter;
use Prisma\Sif\Exception\SifException;
function assertTrue(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function deny(callable $fn):void {try{$fn();}catch(SifException|DomainException){return;}throw new RuntimeException('Unexpected acceptance');}

$id=31;$idpag=12;
$original=['uc004_invoice_before_payment'=>1,'idempotency_key'=>'INTRANET|FACTURA_ABANS_COBRAR|WORKSPACE:31:12',
    'uc004_context'=>['workspace_schema'=>'UC004_MANUAL_CURS_V1','inscription_ids'=>[$id]],
    'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>$id,'idpag'=>$idpag,'relation_type'=>'ORIGIN']],
    'totals'=>['import_base'=>'120.00','discount'=>'25.00','total'=>'95.00'],
    'lines'=>[['concept'=>'Curs de prova','import_base'=>'120.00','discount_amount'=>'25.00',
        'total'=>'95.00','source_type'=>'INSCRIPCIO','source_id'=>$id]]];
$approved=(new InvoiceDiscountLineSplitter())->split($original,[
    ['amount'=>'20.00','origin'=>'ALUMNE','text'=>'Descompte alumne'],
    ['amount'=>'5.00','origin'=>'PROMO','text'=>'Promoció de prova']]);
$rows=[];
foreach($approved['lines'] as $i=>$line)$rows[]=[
    'ID'=>100+$i,'ORDRE'=>$i+1,'SOURCE_TYPE'=>$line['source_type']??null,'SOURCE_ID'=>$line['source_id']??null,
    'CONCEPTE'=>$line['concept'],'TOTAL'=>$line['total'],'IMPORT_BASE'=>$line['import_base'],
    'DESC_IMPORT'=>$line['discount_amount'],'DESC_ORIGEN'=>$line['discount_origin']??null];
$capacity=Net::capacity($approved,$rows,$id,$idpag,'95.00');
assertTrue($capacity['ID']===100&&$capacity['TOTAL']==='95.00'&&$capacity['DISCOUNT_LINE_IDS']===[101,102],'Only the course line receives net funds');
$bad=$rows;$bad[1]['SOURCE_ID']='31';deny(fn()=>Net::capacity($approved,$bad,$id,$idpag,'95.00'));
$bad=$rows;$bad[1]['TOTAL']='-19.00';deny(fn()=>Net::capacity($approved,$bad,$id,$idpag,'95.00'));
$bad=$rows;$bad[1]['DESC_ORIGEN']='OTHER';deny(fn()=>Net::capacity($approved,$bad,$id,$idpag,'95.00'));
$bad=$rows;$bad[0]['SOURCE_TYPE']='PACK';deny(fn()=>Net::capacity($approved,$bad,$id,$idpag,'95.00'));
$bad=$rows;$bad[2]['ID']=101;deny(fn()=>Net::capacity($approved,$bad,$id,$idpag,'95.00'));
$bad=$approved;$bad['payment']=['amount'=>'95.00'];deny(fn()=>Net::capacity($bad,$rows,$id,$idpag,'95.00'));
$bad=$approved;$bad['relations'][0]['idpag']=99;deny(fn()=>Net::capacity($bad,$rows,$id,$idpag,'95.00'));
deny(fn()=>Net::capacity($approved,$rows,$id,$idpag,'120.00'));
assertTrue(Net::isWorkspace($original['idempotency_key'])&&!Net::isWorkspace('INTRANET|FACTURA_ABANS_COBRAR|REF:31'),'Legacy receipt not reclassified');
$noDiscount=$original;$noDiscount['totals']['discount']='0.00';$noDiscount['totals']['total']='120.00';
$noDiscount['lines'][0]['total']='120.00';$noDiscount['lines'][0]['discount_amount']='0.00';
$result=Net::capacity($noDiscount,[$rows[0]],$id,$idpag,'120.00');
assertTrue($result['TOTAL']==='120.00'&&$result['DISCOUNT_LINE_IDS']===[],'Un-discounted UC004 stays ordinary');
echo "PASS UC004 exact net capacity for collection and WEB projection\n";
