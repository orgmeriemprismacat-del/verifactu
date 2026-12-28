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

use Prisma\Sif\Service\Uc004MultilineEconomicPlan as Economic;
$t=Economic::targets($p); $bals=Economic::balances($t);$paid=array_fill_keys(array_keys($t),0);
check(array_column($t,'total')===[14333,11467,17200,4840,1000],'economic targets preserve membership and free line VAT');
check(array_sum(Economic::charge($t,$bals,$paid,48840))===48840,'full native receipt conserves gross after discount');
check(Economic::charge($t,$bals,$paid,15000)===['M:11'=>14333,'M:22'=>667],'partial entity receipt stops at exact member net capacity');
check(Economic::charge($t,$bals,$paid,4840,['E:2'=>4840])===['E:2'=>4840],'free line payment stays with entity');
reject(fn()=>Economic::charge($t,$bals,$paid,14334,['M:11'=>14334]),'reject overcollection of discounted member');
reject(fn()=>Economic::charge($t,$bals,$paid,1,['E:77'=>1]),'reject invented free line');
$paid['M:11']=14333;$paid['E:2']=4840;
$c=Economic::correction($t,$bals,$paid,['M:11'=>0,'E:2'=>2000],'DIFERENCIES');
check($c['total']===-16753 && $c['excess']['M:11']===14333 && $c['excess']['E:2']===2420,'partial correction conserves net discount and line VAT');
check($c['pending']['M:22']===11467 && $c['pending']['M:33']===17200,'unrelated members retain original debt');
$sub=Economic::correction($t,$c['after'],$paid,['E:3'=>0],'SUBSTITUCIO');
check($sub['total']===31087 && array_keys($sub['lines'])===[1,2],'replacement after difference keeps remaining fiscal bases and rates');
$root='00000000-0000-0000-0000-000000000001';$rect='00000000-0000-0000-0000-000000000002';$refund='00000000-0000-0000-0000-000000000003';
$events=[
 ['kind'=>'CHARGE','uuid'=>$root,'amount'=>19173,'allocations'=>['M:11'=>14333,'E:2'=>4840]],
 ['kind'=>'CORRECTION','uuid'=>$rect,'mode'=>'DIFERENCIES','total'=>-16753,'final_bases'=>['M:11'=>0,'E:2'=>2000]],
 ['kind'=>'REFUND','uuid'=>$refund,'amount'=>2420,'refunds'=>[['target'=>'E:2','charge_uuid'=>$root,'amount'=>2420]]],
];
$state=Economic::replay($t,$events);
check($state['excess']['E:2']===0 && $state['excess']['M:11']===14333 && $state['paid']['E:2']===2420,'free line return cannot consume member funds');
check($state['roots'][$root]['E:2']['returned']===2420,'refund remains attached to original charge');
reject(fn()=>Economic::replay($t,array_merge($events,[$events[2]])),'reject duplicate return event');
$bad=$events;$bad[2]['uuid']='00000000-0000-0000-0000-000000000004';$bad[2]['refunds'][0]['target']='M:22';
reject(fn()=>Economic::replay($t,$bad),'reject return against unrelated member');
$bad=$events;$bad[2]['refunds'][0]['amount']=2421;$bad[2]['amount']=2421;
reject(fn()=>Economic::replay($t,$bad),'reject return beyond corrected free-line excess');
$bad=$events;$bad[1]['total']=-16752;reject(fn()=>Economic::replay($t,$bad),'reject inconsistent native correction total');
check(Economic::vat(3,21)===1 && Economic::vat(2,21)===0,'round each remaining base exactly in cents');

use Prisma\Sif\Service\Uc004MultilineCommercialBinding as Commercial;
check(Commercial::matchesPrice($t['M:11'],15000)&&Commercial::matchesPrice($t['M:11'],14333),'commercial member accepts only original net or signed additional discount');
check(!Commercial::matchesPrice($t['M:11'],14999),'commercial member rejects arbitrary price drift');
$commercialAccount=['targets'=>$t,'state'=>['balances'=>$bals,'paid'=>array_fill_keys(array_keys($t),0)]];
check(Commercial::effective($commercialAccount,11,15000,14333)===14333,'discounted commercial cap has no uncovered invoice difference');
$commercialAccount['state']['balances']['M:11']=['base'=>10000,'vat'=>0,'total'=>10000];
check(Commercial::effective($commercialAccount,11,15000,14333)===10000,'corrected positive commercial remainder uses current fiscal debt');
$commercialAccount['state']['paid']['M:11']=11000;
reject(fn()=>Commercial::effective($commercialAccount,11,15000,14333),'specialist remainder waits for excess reconciliation');
$secondCharge='00000000-0000-0000-0000-000000000005';
$batchState=Economic::replay($t,[
 ['kind'=>'CHARGE','uuid'=>$root,'amount'=>3000,'allocations'=>['E:2'=>2400,'E:3'=>600]],
 ['kind'=>'CHARGE','uuid'=>$secondCharge,'amount'=>2840,'allocations'=>['E:2'=>2440,'E:3'=>400]],
 ['kind'=>'CORRECTION','uuid'=>$rect,'mode'=>'DIFERENCIES','total'=>-5840,'final_bases'=>['E:2'=>0,'E:3'=>0]],
]);
$batchAccount=['targets'=>$t,'state'=>$batchState];
$parts=[['target'=>'E:3','charge_uuid'=>$secondCharge,'amount'=>400],['target'=>'E:2','charge_uuid'=>$root,'amount'=>2400],['target'=>'E:2','charge_uuid'=>$secondCharge,'amount'=>2440],['target'=>'E:3','charge_uuid'=>$root,'amount'=>600]];
$batch=Economic::refundBatch($batchAccount,$parts);
check(array_sum(array_column($batch,'amount'))===5840&&$batch[0]['target']==='E:2','one external return can cover two free lines and two original receipts');
reject(fn()=>Economic::refundBatch($batchAccount,array_merge($parts,[$parts[0]])),'joint return cannot consume an original slice twice');
$bad=$parts;$bad[0]['amount']=401;reject(fn()=>Economic::refundBatch($batchAccount,$bad),'joint return cannot overconsume an original charge');
$quotaSnapshot=['inscription'=>['ID'=>11,'IDPAG'=>111,'ANY'=>2027,'MES'=>1,'CURS'=>'TEL','NOM'=>'Example','DNI'=>'12345678Z','TIPUS_DESC'=>4,'VALID_DESC'=>1,'A_PAGAR'=>'10.00','USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING'],
    'course'=>['NOM_CURS'=>'Course','ID_PREU'=>1],'usoc_checkout_model'=>'ENTITY_FINANCING',
    'payment'=>['idpag'=>111,'amount'=>'10.00'],'usoc'=>['tipus_desc'=>4,'valid_desc'=>1,'contract_ref'=>'CONTRACT','approval_ref'=>'APPROVED','price_id'=>1,'base_amount'=>'100.00','discount_amount'=>'20.00','contract_amount'=>'80.00','student_amount'=>'10.00','entity_amount'=>'70.00']];
$quotaAccount=['targets'=>['M:11'=>['gross'=>1000,'total'=>1000,'idpag'=>111]],'billing'=>['nif'=>'12345678Z'],'context'=>['course_year'=>2027,'course_month'=>1,'course_code'=>'TEL']];
check(\Prisma\Sif\Service\Uc004MultilineUsocQuota::approvedProof($quotaAccount,11,$quotaSnapshot)['quote']['entity_amount']==='70.00','approved financed student quota freezes the independent entity amount');
$bad=$quotaSnapshot;$bad['usoc']['entity_amount']='71.00';reject(fn()=>\Prisma\Sif\Service\Uc004MultilineUsocQuota::approvedProof($quotaAccount,11,$bad),'financing cannot change approved entity share');
$bad=$quotaAccount;$bad['billing']['nif']='00000000T';reject(fn()=>\Prisma\Sif\Service\Uc004MultilineUsocQuota::approvedProof($bad,11,$quotaSnapshot),'cannot bind financing to a different fiscal debtor');
$nativeCard=$quotaSnapshot;
$nativeCard['inscription']['PAGAMENT']='4.25';
$nativeCard['confirmed_billing']=['name'=>'Example','nif'=>'12345678Z'];
$nativeCard['payment']=['amount'=>'5.75','idpag'=>111,'contract_total'=>'10.00','paid_before'=>'4.25','before_payment_invoice_uuid'=>$root,'uc004_student_collection'=>'V7'];
$v=new \Prisma\Sif\Service\UsocIntentSnapshotValidator();
$v->validateFrozenForEmission($nativeCard);
check(\Prisma\Sif\Service\Uc004MultilineUsocQuota::approvedProof($quotaAccount,11,$nativeCard)['quote']===$quotaSnapshot['usoc'],'native card remainder preserves original student entity quote');
$bad=$nativeCard;$bad['payment']['amount']='5.76';reject(fn()=>$v->validateFrozenForEmission($bad),'UC004 card cannot cross student cap');
$bad=$nativeCard;$bad['payment']['paid_before']='0.00';reject(fn()=>$v->validateFrozenForEmission($bad),'UC004 card cannot erase prior cash');
$bad=$nativeCard;$bad['payment']['before_payment_invoice_uuid']='unknown';reject(fn()=>$v->validateFrozenForEmission($bad),'UC004 card requires frozen origin UUID');
$closed=['targets'=>['M:11'=>['gross'=>1000,'total'=>1000]],'state'=>['balances'=>['M:11'=>['total'=>0]],'paid'=>['M:11'=>0]]];
check(\Prisma\Sif\Service\Uc004MultilineCommercialBinding::effective($closed,11,1000,1000)===0,'settled zero commercial member remains in the immutable family');
$closed['state']['paid']['M:11']=1;reject(fn()=>\Prisma\Sif\Service\Uc004MultilineCommercialBinding::effective($closed,11,1000,1000),'unreturned excess cannot become closed commercial product');
$closedLines=[['uuid_line'=>$root,'id_insc'=>11,'ordinal'=>1,'net_amount'=>'0.00','covered_before'=>'0.00','native_closed'=>true],
    ['uuid_line'=>$secondCharge,'id_insc'=>22,'ordinal'=>2,'net_amount'=>'12.50','covered_before'=>'2.50']];
$ordered=new \Prisma\Sif\Service\SharedEnrollmentOrderedNetSharePlanner();
check($ordered->plan($closedLines,'10.00')[$root]==='0.00','closed member never receives a later commercial receipt');
$bad=$closedLines;unset($bad[0]['native_closed']);reject(fn()=>$ordered->plan($bad,'10.00'),'unproven zero commercial row still rejected');

// Receipt plan remains one actual fiscal allocation even when an E target
// and several enrollment lots share its original invoice.
$memberPart=['uuid_factura'=>$root,'source_enrollment_id'=>11,'amount'=>'30.00','origin_payment_uuids'=>[$rect],
    'owner_type'=>'ENTITY','owner_ref'=>'NIF:EXAMPLE','ownership_basis'=>'DIRECT','ownership_evidence_ref'=>'test-proof','consent_evidence_ref'=>null,'uuid_credit'=>null];
$entityPart=$memberPart;$entityPart['source_enrollment_id']=null;$entityPart['uc004_entity_line']=2;$entityPart['amount']='10.00';
$evidence=['version'=>'UC028-EXTERNAL-REFUND-v1','status'=>'SETTLED','currency'=>'EUR','environment'=>'development','method'=>'TRANSFERENCIA','amount'=>'40.00','beneficiary'=>['type'=>'ENTITY','ref'=>'NIF:EXAMPLE'],
    'allocations'=>[$entityPart,$memberPart]];
$resolver=new \Prisma\Sif\Service\RefundRegistrationSourceResolver();
$plan=$resolver->receiptPlan($evidence);
check(count($plan['parts'])===2&&$plan['allocations']===[['uuid_factura'=>$root,'amount'=>'40.00','allocation_type'=>'INVOICE_REFUND']],
    'mixed signed receipt retains one original fiscal allocation');
check(\Prisma\Sif\Service\RefundRegistrationSourceResolver::memberCents($evidence)===3000,'FAC044 reserve and WEB debit excludes 10 EUR entity refund');
$bad=$evidence;$bad['amount']='39.99';reject(fn()=>$resolver->receiptPlan($bad),'mixed receipt must conserve every cent');
$bad=$evidence;$bad['allocations'][]=$entityPart;$bad['amount']='50.00';reject(fn()=>$resolver->receiptPlan($bad),'duplicate E line/source receipt refused');
$bad=$evidence;$bad['allocations'][0]['owner_ref']='NIF:OTHER';reject(fn()=>$resolver->receiptPlan($bad),'mixed E receipt cannot change beneficiary');
$entityOnly=$evidence;$entityOnly['allocations']=[$entityPart];$entityOnly['amount']='10.00';
check($resolver->receiptPlan($entityOnly)['amount']==='10.00','entity-only attestation can be imported without fictitious enrollment');
reject(fn()=>$resolver->plan($entityOnly),'entity-only receipt is still not an enrollment plan');

// Test-local environment only; no runtime configuration or deployed flags.
$testEnv=['SIF_ENV'=>'development','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0'];
$saved=[];foreach($testEnv as $key=>$v){$saved[$key]=getenv($key);putenv($key.'='.$v);}
try{
    $credit='00000000-0000-0000-0000-000000000071';
    $binding=['uuid_credit'=>$credit,'owner_type'=>'ENTITY','owner_ref'=>'NIF:EXAMPLE','ownership_basis'=>'DIRECT','ownership_evidence_ref'=>'test-credit-proof','consent_evidence_ref'=>null];
    $indirect=$evidence;$indirect['allocations'][1]['credit_ownership_bindings']=[$binding];
    $lineage=['credits'=>[$credit=>['credit'=>['UUID_CREDIT'=>$credit],'backing'=>[['UUID_CREDIT'=>$credit]],'applications'=>[['UUID_PAYMENT'=>$rect]]]],
        'movements'=>[['MOVEMENT_TYPE'=>'COMPENSATION_ALLOCATION','UUID_CREDIT'=>$credit],['MOVEMENT_TYPE'=>'CREDIT_CREATE','UUID_CREDIT'=>$credit]]];
    $sources=['lineage'=>[$root.'|11'=>['lineage'=>$lineage]]];
    \Prisma\Sif\Service\RefundRegistrationTransitionalScope::assertPlan($indirect,$resolver->receiptPlan($indirect));
    \Prisma\Sif\Service\RefundRegistrationTransitionalScope::assertSources($sources,$indirect);
    check(true,'already applied compensation requires individually signed credit backing, not a second credit redemption');
    reject(fn()=>\Prisma\Sif\Service\RefundRegistrationTransitionalScope::assertSources($sources,$evidence),'unattested intermediate compensation denied');
    $bad=$sources;$bad['lineage'][$root.'|11']['lineage']['credits'][$credit]['backing']=[];
    reject(fn()=>\Prisma\Sif\Service\RefundRegistrationTransitionalScope::assertSources($bad,$indirect),'compensation without monetary backing denied');
    $bad=$sources;$bad['credits']=[$credit=>[]];reject(fn()=>\Prisma\Sif\Service\RefundRegistrationTransitionalScope::assertSources($bad,$indirect),'direct wallet redemption still closed');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
    reject(fn()=>\Prisma\Sif\Service\RefundRegistrationTransitionalScope::assertSources($sources,$indirect),'existing cross-channel fence remains mandatory');
}finally{foreach($saved as $key=>$v)putenv($v===false?$key:$key.'='.$v);}

// Native compensation is not a second cash receipt, and cannot fund E slices.
$credit='00000000-0000-0000-0000-000000000910';
$compensation='00000000-0000-0000-0000-000000000911';
$creditEvent=['kind'=>'CREDIT_CREATE','uuid'=>$credit,'amount'=>2000,'rectification_uuid'=>$rect,
    'refunds'=>[['target'=>'M:11','charge_uuid'=>$root,'amount'=>2000]]];
$compensationEvent=['kind'=>'COMPENSATION','uuid'=>$compensation,'credit_uuid'=>$credit,'amount'=>2000,'allocations'=>['M:22'=>2000]];
$creditEvents=[$events[0],$events[1],$creditEvent,$compensationEvent];
$creditState=Economic::replay($t,$creditEvents);
check($creditState['credit_created']===2000&&$creditState['paid']['M:22']===2000&&$creditState['excess']['M:11']===12333,'multiline credit and application conserve the two members independently');
$invalid=$creditEvent;$invalid['rectification_uuid']=$credit;
reject(fn()=>Economic::replay($t,[$events[0],$events[1],$invalid]),'unknown correction cannot create monetary credit');
$invalid=$compensationEvent;$invalid['allocations']=['E:2'=>2000];
reject(fn()=>Economic::replay($t,[$events[0],$events[1],$creditEvent,$invalid]),'compensation cannot invent free line ownership');
$diagnostic=\Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot::movementDiagnostic([$credit=>1200,$compensation=>800],[],[$credit=>'EXTERNAL_ALLOCATION',$compensation=>'COMPENSATION_ALLOCATION'],2000);
check($diagnostic['direct_allocation_cents']===1200&&$diagnostic['compensation_allocation_cents']===800,'reservation diagnostic counts applied credit once');

// Historical ownership partition retains the approved immediate owner and
// every ancestor; a change without explicit assignment is never inferred.
$creditOne='00000000-0000-0000-0000-000000000081';
$creditTwo='00000000-0000-0000-0000-000000000082';
$owners=[$creditOne=>['owner_key'=>str_repeat('a',64),'basis'=>'DIRECT','approval_hash'=>str_repeat('b',64)],
    $creditTwo=>['owner_key'=>str_repeat('c',64),'basis'=>'ASSIGNMENT','approval_hash'=>str_repeat('d',64)]];
$proof=\Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot::compensationOwnerPartition($owners,$creditTwo);
check($proof['mixed']&&count($proof['approvals'])===2,'assigned historic mixed ownership retains all credit approvals');
$owners[$creditTwo]['basis']='DIRECT';
try{\Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot::compensationOwnerPartition($owners,$creditTwo);check(false,'unassigned owners reject');}
catch(\DomainException $e){check(true,'unassigned historic mixed ownership remains review');}
$owners[$creditTwo]['owner_key']=$owners[$creditOne]['owner_key'];
check(!\Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot::compensationOwnerPartition($owners,$creditTwo)['mixed'],'same holder historic credit chain remains valid');
