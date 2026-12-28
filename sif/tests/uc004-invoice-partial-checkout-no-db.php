<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceCollectionInstallmentPolicy as Installment;
use Prisma\Sif\Service\InvoicePaymentLinkService as Link;
use Prisma\Sif\Service\SharedInvoicePaymentLinkScope as Shared;

function eq(mixed $actual,mixed $expected):void {
    if($actual!==$expected)throw new RuntimeException('Unexpected result: '.json_encode($actual));
}
function reject(callable $fn):void {
    try{$fn();}catch(SifException $e){if(in_array($e->getCode(),[409,422],true))return;throw $e;}
    throw new RuntimeException('Expected rejection');
}
$uuid='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$operation='bbbbbbbb-aaaa-cccc-dddd-eeeeeeeeeeee';
$base=['uuid_factura'=>$uuid,'pending_cents'=>12000,'members'=>[
    ['id_insc'=>11,'idpag'=>701,'line_id'=>15,'pending_cents'=>5000],
    ['id_insc'=>12,'idpag'=>702,'line_id'=>15,'pending_cents'=>7000]
]];
$snapshot=['invoice_collection'=>$base,Installment::KEY=>6001];
eq(Link::expectedAmount(['invoice_collection'=>$base]),'120.00');
eq(Link::expectedAmount($snapshot),'60.01');
eq(Installment::members($snapshot),[11=>5000,12=>1001]);
eq(Installment::plan($snapshot),[
    ['uuid_factura'=>$uuid,'id_insc'=>11,'amount'=>'50.00'],
    ['uuid_factura'=>$uuid,'id_insc'=>12,'amount'=>'10.01']
]);
eq(Installment::requestedCents($base,null),12000);
eq(Installment::requestedCents($base,'0.01'),1);
foreach(['0','120.01','1.001','1e1','-1','1,00',''] as $bad)reject(fn()=>Installment::requestedCents($base,$bad));
foreach([0,12001,'6001',null] as $bad)reject(fn()=>Link::expectedAmount(array_replace($snapshot,[Installment::KEY=>$bad])));
$v7=$base+['kind'=>'UC004_MULTILINE','target_allocations'=>['M:11'=>5000,'M:12'=>7000]];
eq(Installment::plan(['invoice_collection'=>$v7,Installment::KEY=>6001]),['M:11'=>5000,'M:12'=>1001]);
$entity=$v7;$entity['pending_cents']+=200;$entity['target_allocations']['E:2']=200;
eq(Installment::supported($entity),false);
foreach([
    ['kind'=>'USOC_ENTITY'],
    ['fiscal_document'=>$operation],
    ['historical_lots'=>['old'=>[]]],
    ['partial_coverage'=>true],
    ['installment_excluded'=>true],
    ['bank_review_required'=>true]
] as $edit)eq(Installment::supported(array_replace($base,$edit)),false);
foreach(['corrected_net_cents','original_pending_cents'] as $key){
    $bad=$base;$bad['members'][0][$key]=5000;eq(Installment::supported($bad),false);
}
$current=$base;$current['pending_cents']=5999;$current['members'][0]['pending_cents']=0;$current['members'][1]['pending_cents']=5999;
Installment::assertRemaining($snapshot,$current);
$bad=$current;$bad['members'][0]['pending_cents']=1;$bad['members'][1]['pending_cents']=5998;
reject(fn()=>Installment::assertRemaining($snapshot,$bad));
$bad=$current;$bad['members'][1]['idpag']=999;reject(fn()=>Installment::assertRemaining($snapshot,$bad));
foreach(['PACK','GRUP'] as $kind){
    $shared=$base+['kind'=>$kind,'shared_idpag'=>701,'uuid_operation'=>$operation,'issue_order'=>1,'recipient_key'=>'NIF:TEST'];
    $shared['members'][1]['idpag']=701;$shared['members'][1]['line_id']=16;
    $payer=['type'=>'PERSON','ref'=>'DOC-SHA256:'.str_repeat('a',64)];
    $native=Shared::settlement($shared,$payer,'123456789012',6001);
    eq(array_column($native['attributions'],'amount'),['50.00','10.01']);
    eq($native['route']['invoice_allocations'],[['uuid_factura'=>$uuid,'amount'=>'60.01']]);
    eq($native['route']['new_invoice_amount'],null);
    $shared['shared_native']=true;
    $shared['shared_invoices']=[['uuid_factura'=>$uuid,'issue_order'=>1,'covered_amount'=>'120.00','allocated_before'=>'0.00','recipient_key'=>'NIF:TEST']];
    $shared['shared_lines']=[
        ['uuid_factura'=>$uuid,'invoice_line_id'=>15,'id_insc'=>11,'total'=>'50.00','line_total'=>'50.00','paid_before'=>'0.00'],
        ['uuid_factura'=>$uuid,'invoice_line_id'=>16,'id_insc'=>12,'total'=>'70.00','line_total'=>'70.00','paid_before'=>'0.00']
    ];
    $native=Shared::settlement($shared,$payer,'123456789012',6001);
    eq(array_column($native['attributions'],'amount'),['50.00','10.01']);
    eq($native['route']['invoice_allocations'],[['uuid_factura'=>$uuid,'amount'=>'60.01']]);
    eq($native['route']['new_invoice_amount'],null);
    $shared['shared_invoices'][]=['uuid_factura'=>$operation];
    eq(Installment::supported($shared),false);
}
echo "UC004 partial checkout pure contract: PASS\n";
