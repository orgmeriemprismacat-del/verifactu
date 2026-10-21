<?php
declare(strict_types=1);

/**
 * UC-088: commercial fiscal recipient commands, deliberately PURE.
 * Exercises real consent binder and planner; no PDO, data, bank or AEAT.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackBillingConfirmationPolicy;
use Prisma\Sif\Service\PackRecipientCommercialPartyPreparation as Producer;
use Prisma\Sif\Service\PackRecipientPaymentSlicePlanner as Planner;
use Prisma\Sif\Service\PackRecipientScopedPaymentConsentPolicy as Consent;

const OP = '11111111-1111-4111-8111-111111111111';
const A = 'NIF:12345678Z';
const B = 'NIF:B12345678';
$source = ['pack'=>['ID_PACK'=>21,'TITOL'=>'Prova sintètica'],'items'=>[
    ['inscription'=>['ID'=>701,'IDPAG'=>940]],
    ['inscription'=>['ID'=>702,'IDPAG'=>940]],
    ['inscription'=>['ID'=>703,'IDPAG'=>940]],
]];
$commercial = [
    ['idpag'=>940,'source_type'=>'INSCRIPCIO','id_insc'=>701,
        'uuid_line'=>'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa','pending_amount'=>'0.30','commercial_net_amount'=>'0.30'],
    ['idpag'=>940,'source_type'=>'INSCRIPCIO','id_insc'=>702,
        'uuid_line'=>'aaaa0002-aaaa-4aaa-8aaa-aaaaaaaaaaaa','pending_amount'=>'0.20','commercial_net_amount'=>'0.40'],
    ['idpag'=>940,'source_type'=>'INSCRIPCIO','id_insc'=>703,
        'uuid_line'=>'aaaa0003-aaaa-4aaa-8aaa-aaaaaaaaaaaa','pending_amount'=>'0.45','commercial_net_amount'=>'0.45'],
];
$locked = [];
foreach ($commercial as $row) {
    $locked[] = $row + [
        'recipient_key' => $row['id_insc'] === 703 ? B : A,
        'invoice_uuid' => null,
        'coverage_status' => 'LOCKED_RECONCILED',
    ];
}
$plan = Planner::fromReconciledScope(940, $locked);
$confirm = static function (string $receiver, string $amount, array $ids)
    use ($source): array {
    $scope = PackBillingConfirmationPolicy::scope($source, 940, 21, $amount);
    return ['billing'=>[
        'name'=>'Receptor fiscal de prova',
        'nif'=>substr($receiver,4),
        'address'=>'Carrer de Prova 1',
        'cp'=>'17001','city'=>'Girona','province'=>'Girona',
        'country'=>'ES','email'=>'fiscal@example.test',
    ],'payer'=>[
        'name'=>'Pagador separat de prova','document'=>'B12345678',
        'source'=>'PAY_CHECKOUT_DECLARED',
    ],'confirmed_at'=>gmdate('Y-m-d\TH:i:s\Z'),
      'pack_scope'=>$scope,
      'recipient_payment_scope'=>[
          'idpag'=>940,'pack_id'=>21,'recipient_key'=>$receiver,
          'receipt_amount'=>$amount,'inscription_ids'=>$ids,
          'snapshot_sha256'=>$scope['snapshot_sha256'],
      ]];
};
$checks=0;
$ok=static function(bool $value,string $name) use (&$checks):void{
    if (!$value) throw new RuntimeException('FAIL UC088 '.$name);
    ++$checks;
};
$deny=static function(callable $call,string $name) use($ok):void{
    try{$call();}
    catch(SifException $error){
        $ok(in_array($error->getCode(),[409,422],true),'reject '.$name);
        return;
    }
    throw new RuntimeException('Unsafe commercial fiscal recipient accepted: '.$name);
};

$a=Consent::bind($plan,$source,$confirm(A,'0.20',[702]),940,21,'0.20',A);
$result=Producer::prepare(OP,940,$a,$commercial);
$ok($result['idpag']===940 && $result['uuid_operation']===OP,
    'prepared operation identity');
$ok($result['recipient_key']===A && $result['recipient']['nif']==='12345678Z',
    'A only fiscal NIF');
$ok(count($result['commands'])===1 && $result['commands'][0]['id_insc']===702,
    'only selected inscription 702 is staged');
$ok($result['commands'][0]['receipt_allocation']==='0.20'
    && $result['commands'][0]['commercial_net_amount']==='0.40',
    'canonical selected cents');
$ok($result['receipt_amount'] === '0.20',
    'prepared envelope preserves separate exact payment amount');
$ok($result['unselected_inscriptions']===[701,703],
    'other enrollments remain unresolved');
$ok($result['party_key']!=='legacy-nif-sha256:'.hash('sha256','12345678Z'),
    'recipient commercial role key is distinct from legacy PAYER');
$ok(!array_key_exists('ds_order',$result)
    && !array_key_exists('uuid_payment',$result),
    'no bank payment identity created');
$ok(Producer::prepare(OP,940,$a,array_reverse($commercial))===$result,
    'stable producer on reverse locked SQL rows');

$b=Consent::bind($plan,$source,$confirm(B,'0.45',[703]),940,21,'0.45',B);
$preparedB=Producer::prepare(OP,940,$b,$commercial);
$ok($preparedB['recipient_key']===B
    && $preparedB['commands'][0]['id_insc']===703,
    'B gets only its own selected enrollment');
$ok($preparedB['party_key']!==$result['party_key'],
    'different receivers never share commercial party key');

$recommit=static function(array &$candidate):void{
    unset($candidate['snapshot_sha256']);
    $candidate['snapshot_sha256']=hash('sha256',json_encode(
        $candidate,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR
    ));
};
foreach ([
 'changed immutable hash' => static function(array &$p):void {$p['snapshot_sha256']=str_repeat('0',64);},
 'wrong selected idpag' => static function(array &$p):void {$p['recipient_payment_scope']['idpag']=941;},
 'wrong billing identity' => static function(array &$p):void {$p['billing']['nif']='B12345678';},
 'unapproved recipient' => static function(array &$p):void {$p['recipient_key']=B;},
 'missing payment scope' => static function(array &$p):void {unset($p['recipient_payment_scope']);},
 'corrupt selected allocation' => static function(array &$p):void {$p['allocations'][0]['amount']='0.40';},
 'fake second enrollment' => static function(array &$p):void {$p['allocations'][]=['id_insc'=>701,'uuid_line'=>'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa','amount'=>'0.01'];},
 'fake payer provenance' => static function(array &$p):void {$p['payer']['source']='CARDHOLDER_VERIFIED';},
] as $label=>$change) {
    $bad=$a;
    $change($bad);
    if ($label !== 'changed immutable hash') $recommit($bad);
    $deny(static fn()=>Producer::prepare(OP,940,$bad,$commercial),$label);
}
foreach ([
 'different source IDPAG' => static function(array &$rows):void {$rows[2]['idpag']=941;},
 'duplicate enrollment' => static function(array &$rows):void {$rows[2]['id_insc']=701;},
 'duplicate commercial UUID' => static function(array &$rows):void {$rows[2]['uuid_line']=$rows[0]['uuid_line'];},
 'wrong commercial source type' => static function(array &$rows):void {$rows[0]['source_type']='PACK';},
 'bad money' => static function(array &$rows):void {$rows[0]['pending_amount']='1e2';},
 'missing commercial net' => static function(array &$rows):void {unset($rows[1]['commercial_net_amount']);},
 'malformed commercial net' => static function(array &$rows):void {$rows[1]['commercial_net_amount']='0.4';},
 'pending exceeds commercial net' => static function(array &$rows):void {$rows[1]['commercial_net_amount']='0.19';},
 'selected amount overdrawn' => static function(array &$rows):void {$rows[1]['pending_amount']='0.19';},
 'missing selected line' => static function(array &$rows):void {$rows[1]['uuid_line']='bbbb0002-bbbb-4bbb-8bbb-bbbbbbbbbbbb';},
 'missing whole PACK enrollment' => static function(array &$rows):void {array_pop($rows);},
] as $label=>$change){
    $rows=$commercial;$change($rows);
    $deny(static fn()=>Producer::prepare(OP,940,$a,$rows),$label);
}
$deny(static fn()=>Producer::prepare(OP,941,$a,$commercial),'wrong method IDPAG');
$deny(static fn()=>Producer::prepare('bad-uuid',940,$a,$commercial),'bad operation UUID');

echo "UC088 selected fiscal commercial party preparation: {$checks} PASS (pure; NO DB/writes).\n";
