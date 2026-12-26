<?php
declare(strict_types=1);
use Prisma\Sif\Service\RedsysUnallocatedReceiptOwner as Owner;
use Prisma\Sif\Domain\PendingRefundCasePolicy as Policy;
require dirname(__DIR__).'/src/Service/RedsysUnallocatedReceiptOwner.php';
require dirname(__DIR__).'/src/Domain/PendingRefundCasePolicy.php';
require dirname(__DIR__).'/src/Service/RedsysUnallocatedReceiptReview.php';
// Test the existing UUID helper without a database connection.
require dirname(__DIR__).'/src/Service/CourseReceiptOwnershipJournal.php';
function check(bool $ok):void {if (!$ok) throw new LogicException('FAC044 owner assertion');}
function reject(callable $fn):void {try {$fn();} catch (DomainException|JsonException) {return;} throw new LogicException('Unverified receipt accepted');}
$uuid='10000000-0000-4000-8000-000000000001';$intent='20000000-0000-4000-8000-000000000002';
$incident='30000000-0000-4000-8000-000000000003';
$payload=base64_encode('fixture-bank-parameters');$hash=hash('sha256',$payload);
$a=['UUID_INTENT'=>$intent,'DS_ORDER'=>'1234A','SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'123','IDPAG'=>42,'NOTIFICATION_IDPAG'=>42,
 'EXPECTED_AMOUNT'=>'72.00','IMPORT'=>'72.00','CUSTODY_AMOUNT'=>'72.00','RESPONSE_CODE'=>'0000','CUSTODY_RESPONSE'=>'0000',
 'CURRENCY'=>'EUR','TERMINAL'=>'1','CUSTODY_COUNT'=>1,'CUSTODY_STATUS'=>'CAPTURED','SIGNATURE_VALID'=>1,
 'NOTIFICATION_STATUS'=>'VALIDATED','QUEUE_STATUS'=>'INCIDENT','UUID_PAYMENT'=>null,'PAYLOAD_HASH'=>$hash,
 'SIGNED_PAYLOAD_JSON'=>json_encode(['schema'=>'REDSYS_SIGNED_CALLBACK/1','ds_order'=>'1234A','amount'=>'72.00','currency'=>'EUR',
 'terminal'=>'1','response_code'=>'0000','merchant_code'=>'fixture','signature_version'=>'HMAC_SHA256_V1',
 'received_signature'=>'fixture','merchant_parameters'=>$payload,'signed_parameters_sha256'=>$hash])];
foreach ([
 'CURS'=>['inscription'=>['ID'=>123,'IDPAG'=>42],'payment'=>['idpag'=>42]],
 'USOC_ALUMNE'=>['inscription'=>['ID'=>123,'IDPAG'=>42],'payment'=>['idpag'=>42],'usoc'=>['entity_amount'=>'40.00']],
 'PACK'=>['pack'=>['ID_PACK'=>123],'items'=>[['a'=>1],['b'=>2]],'payment'=>['idpag'=>42]],
 'GRUP'=>['items'=>[['a'=>1]],'payment'=>['idpag'=>42]],
 'REGAL'=>['gift'=>['ID'=>123]],
] as $source=>$snapshot) {
    $r=$a;$r['SOURCE_TYPE']=$source;$r['SNAPSHOT_JSON']=json_encode($snapshot,JSON_THROW_ON_ERROR);
    $p=Owner::proof($r,$uuid,$incident);
    $d=Owner::display($p);
    check($p['bank_cents']===7200 && $d['charges'][0]['cents']===7200 && $d['enrollment_ids']===[] && $d['dni']==='');
    check($d['unallocated_receipt']===true && $d['invoices']===[]);
    $v=Policy::project('REVIEW',$p['bank_cents'],0,0,0);
    check($v['pending_cents']===0 && $v['reserved_cents']===0 && $v['unresolved']);
    foreach (['SIGNATURE_VALID'=>0,'CUSTODY_STATUS'=>'REVIEW_REQUIRED','QUEUE_STATUS'=>'PROCESSED',
        'UUID_PAYMENT'=>$uuid,'CUSTODY_COUNT'=>2,'PAYLOAD_HASH'=>'incorrect','SNAPSHOT_JSON'=>'{}'] as $k=>$val) {
        $bad=$r;$bad[$k]=$val;reject(fn()=>Owner::proof($bad,$uuid,$incident));
    }
}
check(Owner::identity('1234A')===Owner::identity('1234A'));
check(Owner::identity('1234A')!==Owner::identity('1234B'));
reject(fn()=>Owner::identity('malformed'));
check(Owner::roster(['svc-fac044-intake','operador'])===['operador','svc-fac044-intake']);
reject(fn()=>Owner::roster(['svc-fac044-intake']));
reject(fn()=>Owner::roster(['operator','operator']));
$source=file_get_contents(dirname(__DIR__).'/src/Service/PendingRefundCases.php');
$method=substr($source,strpos($source,'public function recordUnallocatedReceiptReview'),strpos($source,'private function event(')-strpos($source,'public function recordUnallocatedReceiptReview'));
check(!str_contains($method,'INSERT INTO pending_refund_lot') && str_contains($method,"'REVIEW',$"."amount,0,0,0"));
check(str_contains($method,'VALUES(?,?,0,0)') && str_contains($method,'unallocated_review'));
$gate=file_get_contents(dirname(__DIR__).'/src/Service/TransitionalCourseChangePaymentGate.php');
check(str_contains($gate,'RedsysUnallocatedReceiptOwner::assertNoUnallocatedCourseCapture'));
$assignment=['original'=>$p,'uuid_payment'=>$uuid];
$reordered=array_reverse($assignment,true);$reordered['original']=array_reverse($p,true);
check(Owner::sameAssignmentProof($assignment,$reordered));
$reordered['original']['bank_cents']='7200';check(!Owner::sameAssignmentProof($assignment,$reordered));
echo "PASS five source owners, bank custody, zero payable balance, roster and UC071 fence\n";
