<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundDirectRequest as Direct;
use Prisma\Sif\Service\PendingRefundCases as Cases;
require dirname(__DIR__).'/src/autoload.php';

$count=0;
function check(bool $ok):void { global $count; if (!$ok) throw new RuntimeException('Unexpected direct request'); ++$count; }
function reject(callable $fn):void {
    global $count;
    try { $fn(); } catch (DomainException) { ++$count; return; }
    throw new RuntimeException('Unsafe direct request accepted');
}
$pay='11111111-1111-4111-8111-111111111111';
$prior='22222222-2222-4222-8222-222222222222';
$inv='33333333-3333-4333-8333-333333333333';
$lot='44444444-4444-4444-8444-444444444444';
$spent='55555555-5555-4555-8555-555555555555';
$other='66666666-6666-4666-8666-666666666666';
$case='77777777-7777-4777-8777-777777777777';
$event='88888888-8888-4888-8888-888888888888';
$another='99999999-9999-4999-8999-999999999999';
$a=['request_verified'=>true,'request_id'=>$event,'kind'=>'EXCESS','intent'=>'RETURN_REQUESTED',
    'case_id'=>$case,'enrollment_id'=>42,'uuid_payment'=>$pay,'uuid_factura'=>$inv,
    'line_id'=>73,'actor_id'=>'actor','requested_cents'=>3500,'eligible_cents'=>10000,
    'lots'=>[$lot=>['enrollment_id'=>42,'cents'=>3500]],
    'display'=>['origin'=>'Consulta alumne','reason'=>'Acreditat','charges'=>[['reference'=>'TEST']],
        'kept_at_origin_cents'=>6500],
    'grants'=>[['actor_id'=>'actor','manage'=>true,'decide'=>false],
        ['actor_id'=>'other','manage'=>false,'decide'=>true]]];
$normalize=fn(array $change=[]):array=>Direct::normalize(array_replace($a,$change),42,$pay,'actor');
$req=$normalize();
check($req['display']['origin']==='Excés' && !isset($req['display']['kept_at_origin_cents'])
    && $req['evidence']['requested_cents']===3500);
check($normalize(['grants'=>array_reverse($a['grants'])])===$req);
check($normalize(['intent'=>'DECIDE_LATER'])['origin_key']===$req['origin_key']);
check($normalize(['request_id'=>$another])['origin_key']===$req['origin_key']);
$duplicate=$normalize(['kind'=>'DUPLICATE','duplicate_of'=>$prior]);
check($duplicate['origin_key']===$req['origin_key'] && $duplicate['display']['origin']==='Pagament duplicat');
foreach ([
    ['request_verified'=>false],['request_verified'=>1],['intent'=>'KEEP'],['intent'=>null],['kind'=>'OTHER'],
    ['enrollment_id'=>43],['uuid_payment'=>$prior],['uuid_factura'=>'unverified'],['line_id'=>0],
    ['actor_id'=>'other'],['request_id'=>'not-a-uuid'],['case_id'=>'not-a-uuid'],
    ['requested_cents'=>0],['requested_cents'=>3501],['eligible_cents'=>3499],
    ['eligible_cents'=>'10000'],['lots'=>[]],['lots'=>[$lot=>['enrollment_id'=>43,'cents'=>3500]]],
    ['lots'=>[$lot=>['enrollment_id'=>42,'cents'=>'3500']]],['grants'=>[]],
    ['grants'=>[['actor_id'=>'actor','decide'=>true,'manage'=>false]]],
    ['grants'=>[$a['grants'][0],$a['grants'][0]]],['duplicate_of'=>$prior],
    ['kind'=>'DUPLICATE'],['kind'=>'DUPLICATE','duplicate_of'=>$pay],['display'=>[]],
] as $change) reject(fn()=>$normalize($change));
$root=['uuid_payment'=>$pay,'uuid_factura'=>$inv,'line_id'=>73,'root_movement_uuid'=>$lot,
    'root_enrollment_id'=>42,'remaining_cents'=>10000,'current_invoice_uuid'=>$inv];
$source=['receipt_attributions_by_lot'=>[$lot=>$root],'receipts_verified'=>true,'owner_verified'=>true,
    'ledger_cents'=>10000,'web_cents'=>10000,'protected_cents'=>0,'eligible_lots'=>[$lot=>10000]];
Direct::assertSources($req,$source,[]); ++$count;
// The direct receiver still uses the shared aggregate and exact lot caps.
$availability=Cases::availabilityForLots($source,[$lot=>6500]);
check($availability['available_cents']===3500 && $availability['available_by_lot'][$lot]===3500);
$availability=Cases::availabilityForLots($source,[$lot=>10000]);
check($availability['available_cents']===0);
foreach (['uuid_payment'=>$prior,'uuid_factura'=>$another,'current_invoice_uuid'=>$another,
    'line_id'=>74,'root_movement_uuid'=>$other,'root_enrollment_id'=>43,
    'remaining_cents'=>3499,'incoming_transfer_uuid'=>$other] as $field=>$value) {
    reject(fn()=>Direct::assertSources($req,array_replace($source,
        ['receipt_attributions_by_lot'=>[$lot=>array_replace($root,[$field=>$value])]]),[]));
}
reject(fn()=>Direct::assertSources($req,['owner_verified'=>false]+$source,[]));
reject(fn()=>Direct::assertSources($req,['receipts_verified'=>false]+$source,[]));
$proof=['uuid_payment'=>$prior,'uuid_factura'=>$inv,'line_id'=>73,'root_movement_uuid'=>$other,
    'root_enrollment_id'=>42,'original_cents'=>3500];
$inventory=[['uuid_factura'=>$inv,'status'=>'ATTRIBUTED_CHARGE','receipt_roots'=>[$proof]]];
Direct::assertSources($duplicate,$source,$inventory); ++$count;
foreach ([
    [],[['uuid_factura'=>$inv,'status'=>'REVIEW_RECEIPT_ATTRIBUTION','receipt_roots'=>[$proof]]],
    [['uuid_factura'=>$inv,'status'=>'ATTRIBUTED_CHARGE','receipt_roots'=>[$proof,$proof]]],
    [['uuid_factura'=>$inv,'status'=>'ATTRIBUTED_CHARGE','receipt_roots'=>[['uuid_payment'=>$pay]+$proof]]],
    [['uuid_factura'=>$inv,'status'=>'ATTRIBUTED_CHARGE','receipt_roots'=>[['original_cents'=>3499]+$proof]]],
    [['uuid_factura'=>$inv,'status'=>'ATTRIBUTED_CHARGE','receipt_roots'=>[['line_id'=>74]+$proof]]],
] as $bad) reject(fn()=>Direct::assertSources($duplicate,$source,$bad));
// A spent root remains part of the receipt identity: closed case lookup
// must inspect it even when it no longer appears in the source snapshot.
$row=['UUID_MOVEMENT'=>$lot,'UUID_PAYMENT'=>$pay,'ID_INSC_DESTI'=>'42',
    'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR'];
$old=['UUID_MOVEMENT'=>$spent]+$row;
check(Direct::originalLotIds($req,[$old,$row])===[$lot,$spent]);
foreach ([[],[$old],[$row,$row],[$row,['ID_INSC_DESTI'=>43]+$old],
    [$row,['UUID_PAYMENT'=>$prior]+$old],[$row,['MOVEMENT_TYPE'=>'INTERNAL_TRANSFER']+$old]] as $rows) {
    reject(fn()=>Direct::originalLotIds($req,$rows));
}
echo "PASS FAC044 direct request: $count checks\n";
