<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
require __DIR__.'/../../intranet/app/SifUc004IssueRequestValidator.php';
use Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\GroupedUc004Coverage;
use Prisma\Sif\Service\Uc004MultilineModel;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Exception\SifException;
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(callable $fn,string $label):void {try{$fn();}catch(SifException|InvalidArgumentException $e){check(true,$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
$rows=[];
foreach([[11,'Anna','Garcia','150.00'],[22,'Pol','Fernandez','120.00'],[33,'Marta','López','180.00']] as [$id,$n,$c,$amount])
    $rows[]=['ID'=>$id,'INSC_CURS'=>'0','FACTURA_RELACIONADA'=>null,'PAGAMENT'=>'0.00','A_PAGAR'=>$amount,'ANY'=>2027,'MES'=>1,'CURS'=>'TEL','NOM_CURS'=>'Creativitat','NOM'=>$n,'COGNOMS'=>$c,'IDPAG'=>$id+100];
$b=['entity_id'=>7,'name'=>'Entitat','nif'=>'12345678Z','address'=>'Carrer','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES'];
$a=new InvoiceBeforePaymentServerPayloadAssembler();$builder=new InvoiceBeforePaymentPayloadBuilder();$hash=new PayloadIdempotencyValidator();
$draft=['course_discount'=>'20.00','free_lines'=>[
    ['concept'=>'Material','detail'=>'Quadern','amount'=>'50','discount'=>'10','tax'=>'IVA_21'],
    ['concept'=>'Formació addicional','detail'=>'','amount'=>'10.00','discount'=>'0.00','tax'=>'EXEMPT_E1'],
]];
$p=$builder->build($a->buildInput($rows,$b,['fiscal_year'=>2026,'additional_detail'=>'Text extra','multiline'=>$draft]));
check($p['uc004_context']['line_schema']===Uc004MultilineModel::SCHEMA && count($p['lines'])===3,'versioned course line and independent free lines');
check($p['lines'][0]['detail']==="Realitzat per: Anna Garcia, Pol Fernandez i Marta López.\nText extra",'participant text and additional detail retained');
check($p['lines'][0]['unit_price']==='450.00' && $p['lines'][0]['discount_amount']==='20.00' && $p['lines'][0]['total']==='430.00','course amount and editable discount');
check($p['lines'][1]['total']==='48.40' && $p['totals']['discount']==='30.00' && $p['totals']['total']==='488.40' && $p['totals']['iva_regim']==='MIXED','mixed VAT, exact discount and invoice total');
check(!isset($p['lines'][1]['source_id'])&&!isset($p['lines'][2]['source_id']),'free lines never assigned to arbitrary enrollment');
$ownership=$p['uc004_context']['multiline_ownership'];
check(array_column($ownership['members'],'discount')===['6.67','5.33','8.00'] && array_column($ownership['members'],'net')===['143.33','114.67','172.00'],'largest remainder split preserves exact net capacity');
check($ownership['course_total']==='430.00' && $ownership['entity_total']==='58.40' && array_column($ownership['entity_lines'],'entity_id')===[7,7],'separate entity ownership');
check(array_column(GroupedUc004Coverage::validate($p),'amount')===['143.33','114.67','172.00'],'frozen member proof validated');
(new FiscalMapper())->assertQualifiedInvoiceLines($p['lines'],$p['totals']);
check(true,'central fiscal mapper accepts mixed rates');
$q=$p;$q['uc004_context']['multiline_ownership']['entity_lines'][0]['entity_id']=99;reject(fn()=>GroupedUc004Coverage::validate($q),'cannot forge entity attribution');
$q=$p;$q['relations'][0]['uc004_amount']='143.34';reject(fn()=>GroupedUc004Coverage::validate($q),'cannot forge member amount');
$q=$p;$q['lines'][1]['detail']='Alterat';reject(fn()=>GroupedUc004Coverage::validate($q),'cannot forge signed line text');
$q=$p;$q['totals']['total']='488.41';reject(fn()=>GroupedUc004Coverage::validate($q),'cannot forge invoice totals');
check(array_column(Uc004MultilineModel::memberPricing([3=>100,1=>100,2=>100],2),'discount')===['0.01','0.01','0.00'],'stable tie ordering');
check(array_column(Uc004MultilineModel::memberPricing([1=>500000000000,2=>499999999999],200000000001),'discount')===['1000000000.01','1000000000.00'],'large exact multiplication without overflow');
reject(fn()=>Uc004MultilineModel::memberPricing([1=>1,2=>100],100),'discount may not erase member capacity');
reject(fn()=>Uc004MultilineModel::normalize(['course_discount'=>'1.001','free_lines'=>[]]),'reject subcent amounts');
reject(fn()=>Uc004MultilineModel::normalize(['course_discount'=>'0','free_lines'=>[['concept'=>'X','detail'=>'','amount'=>'1','discount'=>'1','tax'=>'IVA_21']]]),'reject zero net free line');
$wire=['contract_version'=>'UC004-V7','action'=>'preview','inscription_ids'=>[11,22,33],'entity_id'=>7,'e_fact'=>0,'billing_country'=>'ES','billing_id_type'=>'NIF','mail_review'=>true,'additional_detail'=>'extra','multiline'=>$draft];
$normalized=InvoiceBeforePaymentHttpInputValidator::normalize($wire);
check($normalized['context']['multiline']===SifUc004IssueRequestValidator::normalize($wire)['multiline'],'INTRANET and PAY sign identical declaration');
reject(fn()=>InvoiceBeforePaymentHttpInputValidator::normalize(array_replace($wire,['contract_version'=>'UC004-V5'])),'old contract cannot discard multiline');
reject(fn()=>InvoiceBeforePaymentHttpInputValidator::assertRawJsonSelectionArray('{"inscription_ids":[11],"multiline":{"course_discount":"0","free_lines":{"0":{}}}}'),'reject object masquerading as array');
reject(fn()=>Uc004MultilineModel::assertIssueSupported($p),'explicitly blocked irreversible multi-line issuance');
$legacy=$builder->build($a->buildInput($rows,$b,['fiscal_year'=>2026,'additional_detail'=>'Text extra']));
Uc004MultilineModel::assertIssueSupported($legacy);
check(count($legacy['lines'])===1 && $legacy['totals']['total']==='450.00','unmodified grouped contract unchanged');
