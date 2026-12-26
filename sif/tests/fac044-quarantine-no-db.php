<?php
declare(strict_types=1);
use Prisma\Sif\Service\RedsysQuarantinedReceiptOwner as Owner;
require dirname(__DIR__).'/src/Service/RedsysUnallocatedReceiptOwner.php';
require dirname(__DIR__).'/src/Service/RedsysQuarantinedReceiptOwner.php';
function check(bool $ok):void {if (!$ok) throw new LogicException('Quarantine assertion');}
function reject(callable $fn):void {try {$fn();} catch (DomainException|JsonException) {return;} throw new LogicException('Invalid evidence accepted');}
function receipt(string $raw,string $amount,string $state):array {
    $hash=hash('sha256',$raw);
    return ['DS_ORDER'=>'1234A','PAYLOAD_HASH'=>$hash,'IMPORT'=>$amount,'RESPONSE_CODE'=>'0000','SIGNATURE_VERSION'=>'HMAC_SHA256_V1',
        'STATUS'=>$state,'SIGNED_PAYLOAD_JSON'=>json_encode(['schema'=>'REDSYS_SIGNED_CALLBACK/1','ds_order'=>'1234A','amount'=>$amount,
        'response_code'=>'0000','currency'=>'EUR','signature_version'=>'HMAC_SHA256_V1','merchant_parameters'=>$raw,
        'received_signature'=>'fixture','signed_parameters_sha256'=>$hash])];
}
$a=receipt('fixture-a','72.00','REVIEW_REQUIRED');$b=receipt('fixture-b','80.00','CAPTURED');
$p=Owner::proof('1234A',[$a]);
check($p['reported_cents']===7200 && Owner::display($p)['charges']===[]);
check(Owner::display($p)['allocation_status']==='QUARANTINE_REVIEW');
$p=Owner::proof('1234A',[$a,$b]);
check($p===Owner::proof('1234A',[$b,$a])&&$p['reported_cents']===null);
check(count($p['evidence'])===2&&!str_contains(json_encode($p),'fixture-a'));
reject(fn()=>Owner::proof('1234A',[$b]));
reject(fn()=>Owner::proof('1234A',[$a,$a]));
reject(fn()=>Owner::proof('1234B',[$a]));
reject(fn()=>Owner::proof('1234A',[array_replace($a,['IMPORT'=>'7.00'])]));
reject(fn()=>Owner::proof('1234A',[array_replace($a,['PAYLOAD_HASH'=>str_repeat('a',64)])]));
reject(fn()=>Owner::proof('1234A',array_fill(0,101,$a)));
echo "PASS quarantine proof ordering, ambiguity, integrity, bounds and non-monetary display\n";
