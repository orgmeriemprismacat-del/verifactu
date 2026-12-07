<?php
declare(strict_types=1);

/**
 * UC088: next independent payment under one IDPAG with historical F1/CHARGE.
 * Uses actual pure policy source. No PDO, HTTP, bank, invoice writes or AEAT.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackRecipientSubsequentReceiptLedgerPolicy as Ledger;

const A = 'NIF:12345678Z';
const B = 'NIF:B12345678';
const U1 = '11111111-1111-4111-8111-111111111111';
const U2 = '22222222-2222-4222-8222-222222222222';
const U3 = '33333333-3333-4333-8333-333333333333';
const F1 = '44444444-4444-4444-8444-444444444444';
const F2 = '55555555-5555-4555-8555-555555555555';
const F3 = '66666666-6666-4666-8666-666666666666';
const P1 = '77777777-7777-4777-8777-777777777777';

function fixture(): array {
    $lines = [
        ['idpag'=>940,'id_insc'=>11,'uuid_line'=>U1,'recipient_key'=>A,
            'commercial_net_amount'=>'100.00','coverage_status'=>'LOCKED_RECONCILED'],
        ['idpag'=>940,'id_insc'=>12,'uuid_line'=>U2,'recipient_key'=>B,
            'commercial_net_amount'=>'80.00','coverage_status'=>'LOCKED_RECONCILED'],
        ['idpag'=>940,'id_insc'=>13,'uuid_line'=>U3,'recipient_key'=>A,
            'commercial_net_amount'=>'50.00','coverage_status'=>'LOCKED_RECONCILED'],
    ];
    // Valid earlier invoice and one separate preinvoice for B.
    $fiscal = [
        ['uuid_factura'=>F1,'uuid_line'=>U1,'recipient_key'=>A,
            'covered_amount'=>'40.00','status'=>'ISSUED_VALID'],
        ['uuid_factura'=>F2,'uuid_line'=>U1,'recipient_key'=>A,
            'covered_amount'=>'60.00','status'=>'ISSUED_VALID'],
        ['uuid_factura'=>F3,'uuid_line'=>U2,'recipient_key'=>B,
            'covered_amount'=>'80.00','status'=>'ISSUED_VALID'],
    ];
    $charges = [
        ['uuid_payment'=>P1,'ds_order'=>'123456789012','idpag'=>940,
            'recipient_key'=>A,'amount'=>'40.00','status'=>'PROCESSED'],
    ];
    $allocations = [
        ['uuid_payment'=>P1,'uuid_factura'=>F1,'uuid_line'=>U1,'amount'=>'40.00'],
    ];
    return [$lines,$fiscal,$charges,$allocations,[]];
}
/** PHP does not permit positional args after an unpacked array. */
function nextPlan(array $data, string $recipient, array $ids, string $amount): array {
    return Ledger::planNext(...array_merge([940], $data, [$recipient, $ids, $amount]));
}
$passes=0;
$check=static function(bool $truth, string $label) use (&$passes):void{
    if (!$truth) throw new RuntimeException('FAIL ledger '.$label);
    ++$passes;
};
$deny=static function(array $data, string $receiver, array $ids, string $amount,
    int $code, string $label) use($check):void{
    try {nextPlan($data,$receiver,$ids,$amount);}
    catch(SifException $e){$check($e->getCode()===$code,$label);return;}
    throw new RuntimeException('Accepted invalid ledger '.$label);
};
$data=fixture();
$next=nextPlan($data,A,[11],'30.00');
$check($next['paid_before']==='40.00','historic physical CHARGE total');
$check($next['selected_available_before']==='60.00','A enrollment 11 old paid removed');
$check($next['receipt_amount']==='30.00','next payment amount');
$check($next['selected_remaining_after']==='30.00','A enrollment 11 remainder');
$check($next['recipient_remaining_after']==='80.00','A total includes enrollment 13');
$check($next['previous_charge_count']===1,'one historical bank CHARGE');
$check($next['selected_inscription_ids']===[11],'selected enrollment only');
$check($next['allocations']=== [['id_insc'=>11,'uuid_line'=>U1,'amount'=>'30.00']],
    'one selected immutable commercial line');
$other=nextPlan($data,B,[12],'50.00');
$check($other['recipient_key']===B && $other['recipient_remaining_after']==='30.00',
    'B separate CHARGE under same IDPAG');
$check($other['allocations'][0]['uuid_line']===U2,'B never borrows A invoice');
$multi=nextPlan($data,A,[11,13],'70.00');
$check(array_column($multi['allocations'],'amount')===['60.00','10.00'],
    'A next partial distributes exact cents in selected order');
$check($multi['selected_remaining_after']==='40.00',
    'A selected two enrollments remaining verified');
$reordered=nextPlan([array_reverse($data[0]),array_reverse($data[1]),
    $data[2],$data[3],[]],A,[11,13],'70.00');
$check($reordered['allocations']===$multi['allocations'],
    'locked row order cannot change allocation');
$reversedIds=nextPlan($data,A,[13,11],'70.00');
$check($reversedIds['allocations']===$multi['allocations'],
    'selected input order does not alter actual fund allocation');
$check($reversedIds['selected_inscription_ids']===[11,13],
    'selected enrollment identity canonical sorted');


// Two fully reconciled prior physical bank receipts can share an IDPAG
// only when they have separate UUID_PAYMENT/DS_ORDER and fiscal recipients.
$twice=$data;
$twice[2][]=[
    'uuid_payment'=>U3,'ds_order'=>'123456789013','idpag'=>940,
    'recipient_key'=>B,'amount'=>'20.00','status'=>'PROCESSED',
];
$twice[3][]=[
    'uuid_payment'=>U3,'uuid_factura'=>F3,'uuid_line'=>U2,'amount'=>'20.00',
];
$afterTwo=nextPlan($twice,A,[11],'30.00');
$check($afterTwo['previous_charge_count']===2,'separate already settled receivers under one IDPAG');
$check($afterTwo['paid_before']==='60.00','old distinct CHARGEs sum only when allocated');
$check($afterTwo['recipient_remaining_after']==='80.00',
    'A remains unaffected by fully allocated B receipt');
$nextB=nextPlan($twice,B,[12],'40.00');
$check($nextB['selected_available_before']==='60.00',
    'B second receipt begins after its own 20.00 payment');
$check($nextB['recipient_remaining_after']==='20.00',
    'B third receipt exact remaining after 20.00 and 40.00');
$bad=$twice;
$bad[2][1]['uuid_payment']=P1;
$deny($bad,A,[11],'30.00',409,'duplicate UUID_PAYMENT across historical receptors');
$bad=$twice;
$bad[3][1]['amount']='30.00';
$deny($bad,A,[11],'30.00',409,'B old CHARGE cannot have unbalanced allocation');

$bad=$data; $bad[4]=[['uuid_intent'=>U3]];
$deny($bad,A,[11],'30.00',409,'outstanding bank intent blocks next CHARGE');
$bad=$data; $bad[2][0]['status']='PENDING';
$deny($bad,A,[11],'30.00',409,'historical CHARGE not final');
$bad=$data; $bad[2][0]['recipient_key']=B;
$deny($bad,A,[11],'30.00',409,'cross-recipient past CHARGE');
$bad=$data; $bad[2][0]['amount']='39.99';
$deny($bad,A,[11],'30.00',409,'charge total and allocations differ');
$bad=$data; $bad[3][0]['amount']='40.01';
$deny($bad,A,[11],'30.00',409,'history cannot double spend issued F1 40');
$bad=$data; $bad[3][]=$bad[3][0];
$deny($bad,A,[11],'30.00',409,'duplicate historical allocation identity');
$bad=$data; $bad[3][0]['uuid_factura']=F3;
$deny($bad,A,[11],'30.00',409,'one CHARGE cannot use B F1');
$bad=$data; $bad[1][2]['recipient_key']=A;
$deny($bad,A,[11],'30.00',409,'B invoice recipient cannot change');
$bad=$data; $bad[1][]=[
  'uuid_factura'=>F1,'uuid_line'=>U2,'recipient_key'=>B,
  'covered_amount'=>'10.00','status'=>'ISSUED_VALID',
];
$deny($bad,A,[11],'30.00',409,'one F1 cannot serve A and B');
$bad=$data; $bad[1][1]['covered_amount']='70.00';
$deny($bad,A,[11],'30.00',409,'old F1 coverage exceeds commercial net');
$bad=$data; $bad[0][0]['commercial_net_amount']='39.00';
$deny($bad,A,[11],'30.00',409,'old payment exceeds reduced commercial net');
$bad=$data; $bad[0][0]['recipient_key']=null;
$deny($bad,A,[11],'30.00',409,'existing allocation cannot have unknown recipient');
$bad=$data; $bad[2][]=[
  'uuid_payment'=>U3,'ds_order'=>'123456789012','idpag'=>940,
  'recipient_key'=>B,'amount'=>'10.00','status'=>'PROCESSED',
];
$deny($bad,A,[11],'30.00',409,'DS_ORDER reuse under another recipient');
$bad=$data; $bad[0][2]['id_insc']=11;
$deny($bad,A,[11],'30.00',409,'duplicate commercial enrollment');
$bad=$data; $bad[3][0]['uuid_line']=U3;
$deny($bad,A,[11],'30.00',409,'allocation cannot target a different invoice line');
$bad=$data; $bad[1][0]['status']='RECTIFIED';
$deny($bad,A,[11],'30.00',409,'rectified F1 not valid prior coverage');
$deny($data,A,[11,12],'30.00',409,'mixed selected fiscal recipients');
$deny($data,A,[11],'60.01',409,'selected amount cannot consume other A enrollment');
$deny($data,A,[11,13],'60.00',409,'selected enrollment 13 must receive positive cents');
$deny($data,A,[11,11],'30.00',422,'duplicate selected ids');
$deny($data,A,[11],'0.001',422,'subcent requested amount');

echo "UC088 subsequent single-recipient ledger: {$passes} PASS (pure, no DB/bank).\n";
