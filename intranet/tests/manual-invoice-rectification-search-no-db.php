<?php
declare(strict_types=1);
require __DIR__.'/../app/ManualInvoiceRectificationSearch.php';
function ensure(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function reject(callable $fn,string $label):void{
    try{$fn();}catch(InvalidArgumentException|RuntimeException $e){return;}
    throw new RuntimeException('Unexpected acceptance: '.$label);
}
ensure(ManualInvoiceRectificationSearch::criteria('factNum','f-2026-001')===['num_visible'=>'F-2026-001'],'exact invoice number');
ensure(ManualInvoiceRectificationSearch::criteria('dni','01234567a')===['billing_nif'=>'01234567A'],'exact NIF');
ensure(ManualInvoiceRectificationSearch::criteria('factRel','310')===['factura_relacionada'=>'310'],'legacy relation');
foreach([['factRel','31 OR 1=1'],['dni','%ABC'],['factNum',''],['other','F-01'],['factRel','9223372036854775808']] as [$field,$term])
    reject(fn()=>ManualInvoiceRectificationSearch::criteria($field,$term),'invalid criterion');
$invoice=['uuid_factura'=>'abcdabcd-abcd-4abc-8abc-abcdefabcdef','num_visible'=>'TEST-001',
    'tipus_factura'=>'F1','estat_factura'=>'ISSUED','estat_cobrament'=>'PENDING','data_emissio'=>'2026-12-21 20:00:00',
    'totals'=>['total'=>'95.00'],'billing'=>['email'=>'not-disclosed@example.invalid'],
    'is_before_payment'=>true,'is_rectificative'=>false,'is_rectified_original'=>false];
$r=['_http_status'=>200,'ok'=>true,'results'=>[$invoice],'count'=>1,'has_more'=>false];
$result=ManualInvoiceRectificationSearch::project($r);
ensure($result['items'][0]['total']==='95.00'&&$result['items'][0]['before_payment']===true,'original details');
ensure($result['items'][0]['can_rectify']===false&&$result['execution_owner']==='UC005','canonical writer remains exclusive');
ensure(!array_key_exists('billing',$result['items'][0]),'minimum information only');
$r['results'][]=$invoice;$r['count']=2;
reject(fn()=>ManualInvoiceRectificationSearch::project($r),'duplicate original');
$r['results']=[];$r['count']=0;$r['has_more']=true;
ensure(ManualInvoiceRectificationSearch::project($r)['has_more']===true,'bounded results');
$r['_http_status']=403;
reject(fn()=>ManualInvoiceRectificationSearch::project($r),'ACL denial');
echo "Manual rectification original search: PASS\n";
