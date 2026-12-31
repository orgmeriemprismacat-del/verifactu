<?php
declare(strict_types=1);
// Pure contract only: no real database, fiscal record, or migration.
define('PRISMA_MIGRATION_ANALYSIS',true);
require_once dirname(__DIR__).'/sif-dev-transfer.php';
require_once dirname(__DIR__).'/sif-dev-pending-review-cron.php';
$C=SifDevPendingReview::class;$n=0;
function pendingOk(bool $condition):void{global $n;if(!$condition)throw new RuntimeException('Pending review contract');$n++;}
function pendingReject(callable $f,string $code):void{
    try{$f();}catch(DomainException $e){pendingOk($e->getMessage()===$code);return;}
    throw new RuntimeException('Expected rejection');
}
$page=['table'=>'factura','from'=>20,'after'=>24,'entries'=>[
    ['key'=>'INVOICE:14','status'=>'CANDIDATE_REVIEW'],
    ['key'=>'DEV_BRIDGE:21','status'=>'TRANSFER_BRIDGE_REVIEW'],
    ['key'=>'DEV_INVOICE:22','status'=>'TRANSFER_LINK_EXTRA'],
    ['key'=>'DEV_INVOICE:23','status'=>'TRANSFER_RECTIFICATION_REVIEW'],
    ['key'=>'DEV_INVOICE:24','status'=>'EXCLUDED_NATIVE_OR_TEST'],
]];
$t=$C::targets($page);pendingOk(count($t)===4&&!isset($t['INVOICE:14']));
pendingOk($C::targets(array_replace($page,['table'=>'payment_transaction']))===[]);
pendingReject(fn()=>$C::targets(array_replace($page,['after'=>22])),'PENDING_TARGET');
$bad=$page;$bad['entries'][]=$page['entries'][1];pendingReject(fn()=>$C::targets($bad),'PENDING_TARGET');
$bad=$page;$bad['entries'][1]['status']='TRANSFER_LINK_EXTRA';pendingReject(fn()=>$C::targets($bad),'PENDING_STATUS');
$base=['ID_FACTURA_LINIA'=>null,'DS_ORDER'=>null,'VISIBLE_ALUMNE'=>'0','FACTURA_RELACIONADA'=>'77'];
pendingOk($C::linkReasons([$base],77)===[]);
pendingOk(array_keys($C::linkReasons([array_replace($base,['VISIBLE_ALUMNE'=>'1'])],77))===['LINK_VISIBILITY_NONZERO']);
pendingOk(count($C::linkReasons([array_replace($base,['ID_FACTURA_LINIA'=>1,'DS_ORDER'=>'private-test','FACTURA_RELACIONADA'=>99])],77))===3);
$bridge=['FACTURA_RELACIONADA'=>'77','TIPUS_DOCUMENT'=>'NIF','FORMA_PAGAMENT'=>'TRANSFERENCIA'];
pendingOk($C::bridgeReasons([$bridge],77,true)===[]);
pendingOk(array_keys($C::bridgeReasons([array_replace($bridge,['TIPUS_DOCUMENT'=>'','FORMA_PAGAMENT'=>null])],77,true))===['BRIDGE_DOCUMENT_MISSING','BRIDGE_PAYMENT_METHOD_MISSING']);
pendingOk(isset($C::bridgeReasons([$bridge,$bridge],77,true)['BRIDGE_MULTIPLE_ROWS']));
pendingOk(isset($C::bridgeReasons([],0,false)['BRIDGE_ABSENT']));
$f=['ID'=>21,'TIPUS_FACTURA'=>'F1'];$s=['id'=>4,'factura_relacionada'=>77];$claims=[['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES']];
$classify=fn($target,$f,$c,$s,$l=[],$b=[],$m=false,$r=[],$p=[])=>$C::classify($target,$f,$c,$s,$l,$b,$m,$r,$p);
pendingOk($classify($t['DEV_BRIDGE:21'],$f,$claims,$s,[],[$bridge],true)===['NOT_REPRODUCED_OR_OTHER_GUARD_REQUIRES_NEW_REVIEW']);
pendingOk($classify($t['DEV_BRIDGE:21'],$f,$claims,$s,[],[array_replace($bridge,['TIPUS_DOCUMENT'=>''])],true)===['BRIDGE_DOCUMENT_MISSING']);
pendingOk($classify($t['DEV_BRIDGE:21'],null,$claims,$s)===['DEV_ROW_NO_LONGER_PRESENT']);
pendingOk($classify($t['DEV_INVOICE:24'],$f,$claims,$s)===['EXCLUDED_BY_EXISTING_POLICY']);
pendingOk($classify($t['DEV_INVOICE:22'],$f,[],$s)===['ORIGINAL_CLAIM_MISSING_OR_AMBIGUOUS']);
$r=['UUID_FACTURA_RECTIFICADA'=>'test-parent','MODE_RECTIFICACIO'=>'I','MOTIU'=>'Fixture','DETAILS'=>null];
pendingOk($C::rectReasons(['TIPUS_FACTURA'=>'R1'],[$r],['test-parent'=>['source_id'=>3,'historical'=>true]],4)===[]);
pendingOk(isset($C::rectReasons(['TIPUS_FACTURA'=>'R1'],[$r],[],4)['RECTIFICATION_PARENT_MISSING_OR_AMBIGUOUS']));
pendingOk(isset($C::rectReasons(['TIPUS_FACTURA'=>'R1'],[array_replace($r,['DETAILS'=>'example'])],['test-parent'=>['source_id'=>4,'historical'=>true]],4)['RECTIFICATION_DETAILS_PRESENT']));
pendingOk(isset($C::rectReasons(['TIPUS_FACTURA'=>'R1'],[],[],4)['RECTIFICATION_RELATION_OR_TYPE']));
$orig=['num'=>'A2000/1','data'=>'2000-01-01','E_FACT'=>'0','rao'=>'Fixture','cif'=>'TEST','adreca'=>'','cp'=>'','poblacio'=>'','import'=>'100'];
$invoice=['NUM_VISIBLE'=>'A2000/1','DATA_EMISSIO'=>'2000-01-01 00:00:00','E_FACT'=>'0','BILLING_NOM_RAO'=>'Fixture',
    'BILLING_NIF_CIF'=>'TEST','BILLING_ADRECA'=>'','BILLING_CP'=>'','BILLING_POBLACIO'=>'','TOTAL'=>'100.00'];
pendingOk($C::originalReasons($orig,$invoice)===[]);
pendingOk(array_keys($C::originalReasons($orig,array_replace($invoice,['TOTAL'=>'101.00','BILLING_NIF_CIF'=>'DIFFERENT'])))===['ORIGINAL_DIFF_BILLING_NIF_CIF','ORIGINAL_TOTAL_MISMATCH_OR_FORMAT']);
$counts=[];
foreach($t as $target)$C::aggregate($counts,$target,['REASON_A','REASON_B']);
$sealed=['factura'=>['CANDIDATE_REVIEW'=>1,'TRANSFER_BRIDGE_REVIEW'=>1,'TRANSFER_LINK_EXTRA'=>1,'TRANSFER_RECTIFICATION_REVIEW'=>1,'EXCLUDED_NATIVE_OR_TEST'=>1]];
$C::reconcile($counts,$sealed);pendingOk(true);
pendingOk($counts['BRIDGE']['TRANSFER_BRIDGE_REVIEW']['records']===1&&array_sum($counts['BRIDGE']['TRANSFER_BRIDGE_REVIEW']['reasons'])===2);
$bad=$counts;unset($bad['INVOICE']['TRANSFER_LINK_EXTRA']);pendingReject(fn()=>$C::reconcile($bad,$sealed),'PENDING_COUNT');
pendingOk(!str_contains(json_encode($counts,JSON_THROW_ON_ERROR),'private-test'));
echo "SIF DEV PENDING REVIEW {$n} checks PASS\n";
