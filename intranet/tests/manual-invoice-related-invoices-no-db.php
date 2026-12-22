<?php
declare(strict_types=1);
require_once __DIR__.'/../app/ManualInvoiceRelatedInvoiceReadModel.php';
function ensure(bool $condition,string $message):void{
    if(!$condition)throw new RuntimeException($message);
}
$invoice=['uuid_factura'=>'abcdabcd-abcd-4abc-8abc-abcdefabcdef','num_visible'=>'TEST-001',
    'tipus_factura'=>'F1','estat_factura'=>'ISSUED','estat_cobrament'=>'PENDING',
    'is_before_payment'=>true,'is_rectificative'=>false,'billing'=>['email'=>'not-disclosed@example.invalid']];
$queries=[];
$search=static function(array $criteria)use(&$queries,$invoice):array{
    $queries[]=$criteria;
    return ['_http_status'=>200,'ok'=>true,'results'=>[$invoice],'count'=>1,'has_more'=>false];
};
$result=ManualInvoiceRelatedInvoiceReadModel::read([1,2],$search);
ensure(count($result['items'])===1&&$result['items'][0]['before_payment']===true,'deduplicate two source aliases');
ensure($queries===[['source_type'=>'INSCRIPCIO','source_ids'=>[1,2]],['source_type'=>'ENROLLMENT','source_ids'=>[1,2]]],'exact selected scope');
ensure(!array_key_exists('billing',$result['items'][0])&&$result['coverage_confirmed']===false,'minimal positive evidence only');
$empty=static fn(array $criteria):array=>['_http_status'=>200,'ok'=>true,'results'=>[],'count'=>0,'has_more'=>false];
$result=ManualInvoiceRelatedInvoiceReadModel::read([1],$empty);
ensure($result['items']===[]&&$result['coverage_confirmed']===false,'absence never proven');
$partial=static fn(array $criteria):array=>['_http_status'=>200,'ok'=>true,'results'=>[$invoice],'count'=>1,'has_more'=>true];
ensure(ManualInvoiceRelatedInvoiceReadModel::read([1],$partial)['state']==='PARTIAL','truncated');
$conflict=static function(array $criteria)use($invoice):array{
    $row=$invoice;
    if($criteria['source_type']==='ENROLLMENT')$row['estat_cobrament']='PAID';
    return ['_http_status'=>200,'ok'=>true,'results'=>[$row],'count'=>1,'has_more'=>false];
};
ensure(ManualInvoiceRelatedInvoiceReadModel::read([1],$conflict)['state']==='UNAVAILABLE','conflicting pages fail closed');
$denied=static fn(array $criteria):array=>['_http_status'=>403,'ok'=>false];
ensure(ManualInvoiceRelatedInvoiceReadModel::read([1],$denied)['state']==='UNAVAILABLE','permission denied');
$queries=[];
ManualInvoiceRelatedInvoiceReadModel::read(range(1,201),$search);
ensure(count($queries)===4&&count($queries[0]['source_ids'])===200&&$queries[2]['source_ids']===[201],'bounded chunks');
try{ManualInvoiceRelatedInvoiceReadModel::read([1,1],$search);throw new RuntimeException('duplicate accepted');}
catch(InvalidArgumentException $expected){}
echo "Manual related invoice positive evidence: PASS\n";
