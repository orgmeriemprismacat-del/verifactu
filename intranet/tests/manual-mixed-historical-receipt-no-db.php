<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/ManualInvoiceRelatedInvoiceReadModel.php';
$a='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';$b='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$one=['kind'=>'CURS','idpag'=>71,'member_ids'=>[31],'net'=>'60.00','paid'=>'60.00'];
$two=['kind'=>'CURS','idpag'=>72,'member_ids'=>[32],'net'=>'40.00','paid'=>'40.00'];
$preview=['status'=>'HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW','creates_payment'=>false,'creates_invoice'=>false,'amount'=>'100.00',
    'scope'=>['kind'=>'MIXED_ORDINARY','member_ids'=>[31,32],'purchases'=>[$one,$two]],
    'allocations'=>[['uuid_factura'=>$b,'amount_cents'=>4000]],
    'mixed_receipt'=>['binding_count'=>1,'full_allocations'=>[['uuid_factura'=>$a,'amount_cents'=>6000],['uuid_factura'=>$b,'amount_cents'=>4000]]]];
$receipt=['mixed_purchase_receipt'=>true,'total'=>'100.00','unreconciled'=>'40.00'];
$row=static fn($uuid,$num)=>['uuid_factura'=>$uuid,'num_visible'=>$num,'tipus_factura'=>'F1','estat_factura'=>'ISSUED',
    'estat_cobrament'=>'PENDING','is_before_payment'=>true,'is_rectificative'=>false];
$response=static fn($rows)=>['_http_status'=>200,'ok'=>true,'results'=>$rows,'count'=>count($rows),'has_more'=>false];
$all=static function($criteria)use($row,$response,$a,$b){
    if($criteria['source_ids']!==[31,32])throw new RuntimeException('Scope not complete');
    return $response([$row($a,'A1'),$row($b,'A2')]);
};
$partial=static fn($criteria)=>$response([$row($a,'A1')]);
$check=static function($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";};
$out=ManualInvoiceRelatedInvoiceReadModel::mixedHistorical($preview,$one,$receipt,$all);
$check($out!==null&&$out['mixed_purchase_count']===2&&$out['assignments'][0]['pending_amount']==='0.00'&&$out['assignments'][1]['pending_amount']==='40.00','whole receipt and visible fiscal amounts');
$check(ManualInvoiceRelatedInvoiceReadModel::mixedHistorical($preview,$one,$receipt,$partial)===null,'foreign or invisible invoice blocks approval');
$check(ManualInvoiceRelatedInvoiceReadModel::mixedHistorical($preview,array_replace($one,['paid'=>'0.00']),$receipt,$all)===null,'stale selection blocks approval');
$check(ManualInvoiceRelatedInvoiceReadModel::mixedHistorical($preview,$one,array_replace($receipt,['unreconciled'=>'39.00']),$all)===null,'delta mismatch blocks approval');
$preview['allocations']=[];$receipt['unreconciled']='0.00';
$check(ManualInvoiceRelatedInvoiceReadModel::mixedHistorical($preview,$one,$receipt,$all)!==null,'binding-only recovery still shows full scope');
