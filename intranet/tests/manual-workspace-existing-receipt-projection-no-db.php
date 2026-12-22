<?php
declare(strict_types=1);
require __DIR__.'/../app/ManualInvoiceRelatedInvoiceReadModel.php';
function check(bool $ok):void {if(!$ok)throw new RuntimeException('check failed');}
$a='70b4d5ba-ea9f-45bc-995e-2f2c8a9e3ea1';$b='7545c1ef-b10b-41fd-ad36-b798ea03480f';
$r=['assigned'=>'95.00','available'=>'0.00','invoice_assignments'=>[['uuid_factura'=>$a,'amount'=>'60.00'],['uuid_factura'=>$b,'amount'=>'35.00']]];
$v=['items'=>[['uuid_factura'=>$a,'num_visible'=>'A-1','rectificative'=>false]]];
$p=ManualInvoiceRelatedInvoiceReadModel::receipt($r,$v);
check(!isset($p['invoice_assignments'])&&$p['invoice_visibility_complete']===false&&count($p['invoices'])===1);
check($p['invoices'][0]['uuid_factura']===$a&&$p['invoices'][0]['amount']==='60.00'&&$p['available']==='0.00');
$v['items'][]=['uuid_factura'=>$b,'num_visible'=>'A-2','rectificative'=>false];
$p=ManualInvoiceRelatedInvoiceReadModel::receipt($r,$v);
check($p['invoice_visibility_complete']===true&&count($p['invoices'])===2);
$bad=$r;$bad['invoice_assignments'][1]['amount']='30.00';
check(ManualInvoiceRelatedInvoiceReadModel::receipt($bad,$v)['invoices']===[]);
$bad=$r;$bad['invoice_assignments'][1]['uuid_factura']=$a;
check(ManualInvoiceRelatedInvoiceReadModel::receipt($bad,$v)['invoices']===[]);
$p=ManualInvoiceRelatedInvoiceReadModel::receipt($r,['items'=>[]]);
check(!$p['invoice_visibility_complete']&&$p['invoices']===[]&&!isset($p['invoice_assignments']));
echo "manual existing receipt projection: PASS\n";
