<?php

declare(strict_types=1);

/**
 * First PACK payment: only the chosen recipient's enrollments are known.
 * Unselected enrollments can remain fiscally unconfirmed until THEIR payment.
 * Pure planner and genuine scoped fiscal binder; no DB or Redsys.
 */
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackRecipientPaymentSlicePlanner as Planner;
use Prisma\Sif\Service\PackRecipientScopedPaymentConsentPolicy as Consent;
use Prisma\Sif\Service\PackBillingConfirmationPolicy as Confirmation;

const A = 'NIF:12345678Z';
const B = 'NIF:B12345678';
$items = [
    ['idpag'=>940,'id_insc'=>701,'uuid_line'=>'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'pending_amount'=>'0.30','recipient_key'=>null,'invoice_uuid'=>null,
        'coverage_status'=>'LOCKED_RECONCILED'],
    ['idpag'=>940,'id_insc'=>702,'uuid_line'=>'aaaa0002-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'pending_amount'=>'0.20','recipient_key'=>A,'invoice_uuid'=>null,
        'coverage_status'=>'LOCKED_RECONCILED'],
    ['idpag'=>940,'id_insc'=>703,'uuid_line'=>'aaaa0003-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'pending_amount'=>'0.45','recipient_key'=>null,'invoice_uuid'=>null,
        'coverage_status'=>'LOCKED_RECONCILED'],
];
$checks=0;
$ok=static function(bool $pass,string $what) use (&$checks):void{
    if (!$pass) throw new RuntimeException('UC088 FAIL: '.$what);
    ++$checks;
};
$reject=static function(callable $call,string $what) use ($ok):void{
    try{$call();}
    catch(SifException $e){
        $ok(in_array($e->getCode(),[409,422],true),'reject '.$what);
        return;
    }
    throw new RuntimeException('UC088 accepted unsafe case: '.$what);
};
$planner=Planner::fromSelectedUnbilledScope(940,$items,A,[702]);
$choices=$planner->payableRecipients();
$ok(count($choices)===1 && $choices[0]['recipient_key']===A,
    'only confirmed selected recipient is payable');
$ok($choices[0]['pending_amount']==='0.20'
    && $choices[0]['inscription_ids']===[702],'unselected 701/703 never become payable');
$a=$planner->selectPayment(A,'0.20',[702]);
$ok($a['allocations'][0]['id_insc']===702
    && $a['allocations'][0]['amount']==='0.20', 'exact selected first payment');
$reject(static fn()=>$planner->selectPayment(A,'0.21',[702]),'cannot debit unselected same family');
$reject(static fn()=>$planner->selectPayment(B,'0.45',[703]),'cannot invent receiver B');
$reject(static fn()=>$planner->selectPayment(A,'0.20',[701]),'unknown receiver is not authorized');

$pack=['pack'=>['ID_PACK'=>21,'TITOL'=>'PACK test'],'items'=>[
    ['inscription'=>['ID'=>701,'IDPAG'=>940]],
    ['inscription'=>['ID'=>702,'IDPAG'=>940]],
    ['inscription'=>['ID'=>703,'IDPAG'=>940]],
]];
$scope=Confirmation::scope($pack,940,21,'0.20');
$consent=['billing'=>[
    'name'=>'Persona de facturació','nif'=>'12345678Z',
    'address'=>'Carrer de prova 1','cp'=>'17001','city'=>'Girona',
    'province'=>'Girona','country'=>'ES','email'=>'fiscal@example.test',
], 'payer'=>[
    'name'=>'Pagador separat','document'=>'B12345678','source'=>'PAY_CHECKOUT_DECLARED',
], 'confirmed_at'=>gmdate('Y-m-d\TH:i:s\Z'),
'pack_scope'=>$scope,
'recipient_payment_scope'=>[
    'idpag'=>940,'pack_id'=>21,'recipient_key'=>A,
    'receipt_amount'=>'0.20','inscription_ids'=>[702],
    'snapshot_sha256'=>$scope['snapshot_sha256'],
]];
$frozen=Consent::bind($planner,$pack,$consent,940,21,'0.20',A);
$ok($frozen['recipient_key']===A && $frozen['allocations'][0]['id_insc']===702,
    'real binder accepts only selected payer-scoped A');
$ok($frozen['full_pack_scope']['inscription_ids']===[701,702,703],
    'full signed commercial family preserved without fake receiver');
$wrong=$consent;
$wrong['recipient_payment_scope']['inscription_ids']=[701,702];
$reject(static fn()=>Consent::bind($planner,$pack,$wrong,940,21,'0.20',A),
    'signed checkout cannot claim extra unconfirmed member');

foreach ([
    'foreign selected enrollment' => static function(array &$rows):void {$rows[1]['recipient_key']=B;},
    'no selected recipient yet' => static function(array &$rows):void {$rows[1]['recipient_key']=null;},
    'prior invoice on unselected' => static function(array &$rows):void {$rows[0]['invoice_uuid']='11111111-1111-4111-8111-111111111111';},
    'duplicate enrollment' => static function(array &$rows):void {$rows[2]['id_insc']=701;},
    'foreign IDPAG in unselected' => static function(array &$rows):void {$rows[0]['idpag']=941;},
    'missing first-split fiscal lock' => static function(array &$rows):void {$rows[2]['coverage_status']='PENDING';},
    'unselected garbage recipient' => static function(array &$rows):void {$rows[0]['recipient_key']='INFERRED_FROM_PAYER';},
    'zero pending selected' => static function(array &$rows):void {$rows[1]['pending_amount']='0.00';},
    'malformed unknown pending' => static function(array &$rows):void {$rows[0]['pending_amount']='1e2';},
    'duplicate line UUID' => static function(array &$rows):void {$rows[2]['uuid_line']=$rows[1]['uuid_line'];},
] as $label=>$change){
    $rows=$items;$change($rows);
    $reject(static fn()=>Planner::fromSelectedUnbilledScope(940,$rows,A,[702]),$label);
}
$reject(static fn()=>Planner::fromSelectedUnbilledScope(940,$items,A,[]),'no selected member');
$reject(static fn()=>Planner::fromSelectedUnbilledScope(940,$items,A,[702,702]),'duplicate selected member');
$reject(static fn()=>Planner::fromSelectedUnbilledScope(940,$items,A,[701]),'only unconfirmed member selected');
$reject(static fn()=>Planner::fromSelectedUnbilledScope(940,$items,A,[704]),'unknown selected enrollment');
$reverse=Planner::fromSelectedUnbilledScope(940,array_reverse($items),A,[702]);
$ok($reverse->selectPayment(A,'0.20',[702])===$a,'source query order immaterial');
echo "UC088 selected first PACK split with future fiscal recipients unconfirmed: {$checks} PASS (pure, no DB).\n";
