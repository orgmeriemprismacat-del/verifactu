<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualHistoricalReceiptFamily as Family;
use Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand as Receipt;
use Prisma\Sif\Service\SharedReceiptLegacyLedgerPolicy as Ledger;

$op='10101010-1010-4010-8010-101010101010';
$p='11111111-1111-4111-8111-111111111111';
$m='22222222-2222-4222-8222-222222222222';
$a='33333333-3333-4333-8333-333333333333';
$b='44444444-4444-4444-8444-444444444444';
$n=0;
$ok=static function(bool $v,string $why)use(&$n):void{if(!$v)throw new RuntimeException($why);++$n;};
$deny=static function(callable $fn,string $why)use($ok):void{try{$fn();}catch(SifException $e){$ok($e->getCode()===409,$why);return;}throw new RuntimeException($why.' accepted');};
$raw=['UUID_MOVEMENT'=>$m,'UUID_PAYMENT'=>$p,'ID_INSC_DESTI'=>7,'ID_INSC_ORIGEN'=>null,
    'UUID_CREDIT'=>null,'REVERSES_UUID_MOVEMENT'=>null,'CURRENCY'=>'EUR','MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION'];
$lots=[
    $raw+['UUID_FACTURA'=>$a,'ID_FACTURA_LINIA'=>12,'IMPORT'=>'30.00','ORIGINAL_AMOUNT'=>'80.00','FISCAL_SLICE_ID'=>$m.':12'],
    $raw+['UUID_FACTURA'=>$b,'ID_FACTURA_LINIA'=>13,'IMPORT'=>'50.00','ORIGINAL_AMOUNT'=>'80.00','FISCAL_SLICE_ID'=>$m.':13'],
];
$alloc=[['UUID_FACTURA'=>$a,'IMPORT_ASSIGNAT'=>'10.00','TIPUS_ASSIGNACIO'=>'INSTALLMENT_PAYMENT']];
$payments=[$p=>['IMPORT'=>'80.00']];
$lines=[12=>['uuid_factura'=>$a,'id_insc'=>7,'net_cents'=>3000],13=>['uuid_factura'=>$b,'id_insc'=>7,'net_cents'=>5000]];
$invoices=[$a=>['net_cents'=>3000,'issue_order'=>1],$b=>['net_cents'=>5000,'issue_order'=>2]];
$paid=[7=>'80.00'];
$family=Family::reconcile($payments,$lots,[$p=>$alloc],$paid,$lines,$invoices);
$route=Family::route($p,$family,$lines);
$ok($route['prior_delta']===[$a=>2000,$b=>5000],'Append only missing allocations, not full previous amount');
$ok($route['prior_complete']&&$route['collection_after_existing']==='80.00','Complete fiscal coverage without another receipt');
$ok(Family::assignExisting($p,$family,$lines)===[],'Never duplicate already bound slices');
$plan=Receipt::plan('80.00',$alloc,$lots,true);
$ok($plan['append']===[
    ['uuid_factura'=>$a,'amount_cents'=>2000,'allocation_type'=>'INSTALLMENT_PAYMENT'],
    ['uuid_factura'=>$b,'amount_cents'=>5000,'allocation_type'=>'INVOICE_PAYMENT']
],'Existing installment type preserved and deltas exact');
$tooHigh=$alloc;$tooHigh[0]['IMPORT_ASSIGNAT']='30.01';
$deny(fn()=>Family::reconcile($payments,$lots,[$p=>$tooHigh],$paid,$lines,$invoices),'Allocation cannot exceed original lot');
$allocs=[
    ['uuid_payment'=>$p,'uuid_factura'=>$a,'amount'=>'30.00','receipt_amount'=>'80.00','global_allocated'=>'80.00','status'=>'CONFIRMED','movement_type'=>'CHARGE'],
    ['uuid_payment'=>$p,'uuid_factura'=>$b,'amount'=>'50.00','receipt_amount'=>'80.00','global_allocated'=>'80.00','status'=>'CONFIRMED','movement_type'=>'CHARGE'],
];
foreach(['PACK','GRUP'] as $type){
    $projection=[];
    foreach($lots as $lot)$projection[]=['uuid_payment'=>$p,'uuid_factura'=>$lot['UUID_FACTURA'],'amount'=>$lot['IMPORT'],'id_insc'=>7,
        'invoice_line_id'=>$lot['ID_FACTURA_LINIA'],'movement_type'=>'EXTERNAL_ALLOCATION','owner_evidence'=>$m,
        'owner_source_type'=>$type,'fiscal_source_type'=>'INSCRIPCIO','fiscal_source_id'=>7,'line_operation'=>$op,'link_type'=>'MATERIALISED_AS',
        'fiscal_slice_id'=>$lot['FISCAL_SLICE_ID'],'original_amount'=>$lot['ORIGINAL_AMOUNT']];
    $verify=static fn(array $rows)=>(new Ledger())->verify($op,$p,$type,$allocs,$rows,[7=>['cap'=>10000,'paid'=>0]]);
    $ok($verify($projection)['paid_by_enrollment']===[7=>8000],$type.' same original lot, no duplicated payment');
    // A native fiscal root owns the other 50 euros of the very same receipt.
    // The historical original lot must still be fully conserved (no inferred
    // fiscal fragments or duplicated native receipts).
    $legacy=$projection[0];$legacy['original_amount']=null;$legacy['fiscal_slice_id']=null;
    $mixed=(new Ledger())->verify($op,$p,$type,[$allocs[0]],[$legacy],[7=>['cap'=>3000,'paid'=>0]],[$p=>5000]);
    $ok($mixed['paid_by_enrollment']===[7=>3000],$type.' mixed historical and native receipt preserves exact legacy money');
    $deny(fn()=>(new Ledger())->verify($op,$p,$type,[$allocs[0]],[$legacy],[7=>['cap'=>3000,'paid'=>0]],[$p=>4999]),$type.' missing native cent rejected');
    $deny(fn()=>(new Ledger())->verify($op,$p,$type,[$allocs[0]],[$projection[0]],[7=>['cap'=>3000,'paid'=>0]],[$p=>5000]),$type.' cannot split original historical lot without complete proof');
    $bad=$projection;$bad[1]['original_amount']='81.00';
    $deny(fn()=>$verify($bad),$type.' inconsistent original amount');
    $bad=$projection;$bad[0]['fiscal_slice_id']=$m.':99';
    $deny(fn()=>$verify($bad),$type.' forged line identity');
    $bad=$projection;foreach($bad as &$row)$row['original_amount']='81.00';unset($row);
    $deny(fn()=>$verify($bad),$type.' fragments do not conserve original lot');
    $bad=$projection;$bad[1]['fiscal_slice_id']=null;
    $deny(fn()=>$verify($bad),$type.' raw and split movement cannot coexist');
}
echo "PASS $n historical partial assignment and shared slice cases\n";
