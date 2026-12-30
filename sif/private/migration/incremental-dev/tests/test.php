<?php
declare(strict_types=1);
$base=is_file(__DIR__.'/base.php')?__DIR__:__DIR__.'/../panell';
require $base.'/base.php';
function reject(callable $fn):void{
    try{$fn();}catch(DomainException){return;}
    throw new Exception('Expected rejection');
}
guard(cents('1.01')===101&&cents('-0.09')===-9&&euros(19)==='0.19','MONEY_TEST');
reject(fn()=>cents('0.009'));
guard(matches(['IMPORT'=>'80.00'],['IMPORT'=>'80']),'DECIMAL');
guard(!matches(['x'=>null],['x'=>'']),'NULL_VS_EMPTY');
guard(!matches(['x'=>'a'],['x'=>'A']),'CASE');
guard(ident('OBS CERT')==='`OBS CERT`','IDENT');
if(is_file(__DIR__.'/SifException.php')){
 require __DIR__.'/SifException.php';
 require __DIR__.'/HistoricalInvoicePayloadBuilder.php';
 require __DIR__.'/PaymentPayloadValidator.php';
 $v=['total'=>'40.00','import_base'=>'40.00','taxable_base'=>'40.00','iva_regim'=>'EXEMPT','exemption_reason'=>'E1'];
 $p=['legacy_id'=>1,'issuer'=>['name'=>'Test','nif'=>'TEST'],'billing'=>['nif'=>'TEST','name'=>'Test','country'=>'ES'],'num_visible'=>'A2025/1','type'=>'F1','issue_date'=>'2025-01-01 10:00:00','legacy_e_fact'=>1,'emesa_abans_cobrament'=>0,'totals'=>$v,'lines'=>[$v+['concept'=>'Test','quantity'=>'1','unit_price'=>'40.00','source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>1]],'relations'=>[['source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>1,'relation_type'=>'HISTORIC_LINK']]];
 $r=(new Prisma\Sif\Service\HistoricalInvoicePayloadBuilder())->build($p);
 guard($r['invoice_status']==='HISTORICAL'&&$r['aeat_status']==='NO_VERIFACTU'&&$r['emesa_abans_cobrament']===0,'BUILDER');
 $r=(new Prisma\Sif\Service\PaymentPayloadValidator())->validate(['idempotency_key'=>'MIG3|CHARGE|123','movement_type'=>'CHARGE','method'=>'REDSYS','source_channel'=>'MIGRATION','ds_order'=>'123','idpag'=>1,'amount'=>'40.00','movement_date'=>'2025-01-01 10:00:00','allocations'=>[['uuid_factura'=>'12345678-1234-4123-a123-123456789abc','amount'=>'40.00','allocation_type'=>'INVOICE_PAYMENT']]]);
 echo "SIF contract OK\n";
}
echo "PHP OK\n";
require __DIR__.'/proves.php';
require $base.'/rang.php';
$fixture=tempnam(sys_get_temp_dir(),'test-range-');
try{
    $line=json_encode(['id'=>str_repeat('a',64),'kind'=>'ROWS'])."\n";
    file_put_contents($fixture,$line.$line.$line);
    $sha=hash_file('sha256',$fixture);
    guard(array_keys(verifiedRange($fixture,$sha,2,500))===[2,3],'LAST_BATCH');
    reject(fn()=>verifiedRange($fixture,$sha,4,1));
    reject(fn()=>verifiedRange($fixture,$sha,1,501));
    file_put_contents($fixture,$line.$line);
    reject(fn()=>verifiedRange($fixture,$sha,1,1));
}finally{unlink($fixture);}
echo "Range integrity OK\n";
