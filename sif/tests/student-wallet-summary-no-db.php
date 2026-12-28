<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__,2).'/intranet/app/IntranetEnrollmentWalletReader.php';
use Prisma\Sif\Service\StudentWalletSummary as Wallet;
use Prisma\Sif\Service\PendingRefundRuntimeOwner as Owner;
use Prisma\Sif\Service\PendingRefundCases as Cases;
$n=0;
function checkWallet(bool $ok):void {global $n;if (!$ok) throw new RuntimeException("Wallet test ".($n+1));++$n;}
$source=['ledger_cents'=>5000,'web_cents'=>5000,'protected_cents'=>1000,'receipts_verified'=>true,
    'owner_verified'=>true,'eligible_lots'=>['lot-a'=>3000,'lot-b'=>2000],
    'movement_diagnostic'=>['direct_allocation_cents'=>7000,'ledger_residual_cents'=>5000,'registered_refund_exit_cents'=>2000]];
$cases=['reserved'=>2000,'confirmed'=>2000,'confirmed_verified'=>true,'committed'=>800,'undecided'=>1200];
$view=Cases::availabilityForLots($source,['lot-a'=>2000]);
$result=Wallet::project(42,$source,$view,$cases);
checkWallet($result['status']==='CALCULATED');
checkWallet($result['metrics']===['original'=>7000,'returned'=>2000,'retained'=>3000,'available'=>2000,'committed'=>800,'undecided'=>1200]);
checkWallet(IntranetEnrollmentWalletReader::project($result,42)===$result);
checkWallet(Wallet::project(42,$source,$view,array_replace($cases,['confirmed_verified'=>false]))['metrics']['returned']===null);
checkWallet(Wallet::project(42,$source,$view,array_replace($cases,['confirmed'=>1999]))['metrics']['returned']===null);
foreach ([
    Wallet::project(42,$source,$view,null),
    Wallet::project(42,$source,$view,array_replace($cases,['reserved'=>1999])),
    Wallet::project(42,$source,array_replace($view,['available_cents'=>2001]),$cases),
    Wallet::project(42,$source,Cases::availabilityForLots($source,['foreign'=>2000]),$cases),
    Wallet::project(42,$source,Cases::availabilityForLots(array_replace($source,['owner_verified'=>false]),['lot-a'=>2000]),$cases),
    Wallet::project(42,$source,Cases::availabilityForLots(array_replace($source,['web_cents'=>4999]),['lot-a'=>2000]),$cases),
] as $review) {
    checkWallet($review['status']==='REVIEW' && !array_filter($review['metrics'],static fn($v)=>$v!==null));
    checkWallet(IntranetEnrollmentWalletReader::project($review,42)===$review);
}
foreach ([array_replace($result,['id'=>43]),array_replace($result,['status'=>'REVIEW']),
    array_replace($result,['read_only'=>false]),array_replace($result,['metrics'=>array_replace($result['metrics'],['available'=>'2000'])])] as $bad) {
    try {IntranetEnrollmentWalletReader::project($bad,42);checkWallet(false);} catch (UnexpectedValueException) {checkWallet(true);}
}
checkWallet(Owner::directSelection(['id'=>42,'dni'=>'TEST'])===['id'=>42,'dni'=>'TEST']);
foreach ([null,['id'=>'42','dni'=>'TEST'],['id'=>0,'dni'=>'TEST'],['id'=>42,'dni'=>''],['id'=>42,'dni'=>'TEST','amount'=>1]] as $bad) {
    try {Owner::directSelection($bad);checkWallet(false);} catch (DomainException) {checkWallet(true);}
}
foreach (['OWNER_DISABLED','FENCE_DISABLED','EVIDENCE_UNRECONCILED'] as $reason) {
    $review=Wallet::review(42,$reason);
    checkWallet($review['reason']===$reason && IntranetEnrollmentWalletReader::project($review,42)===$review);
    checkWallet(!array_filter($review['metrics'],static fn($value)=>$value!==null));
}
checkWallet(!isset(Wallet::review(42,'untrusted detail')['reason']));
checkWallet(!isset(IntranetEnrollmentWalletReader::project(Wallet::review(42)+['reason'=>'untrusted detail'],42)['reason']));
checkWallet(!isset(IntranetEnrollmentWalletReader::project($result+['reason'=>'OWNER_DISABLED'],42)['reason']));
$gift=Wallet::giftEntitlement(42);
checkWallet($gift['status']==='GIFT_ENTITLEMENT' && $gift['metrics']===Wallet::review(42)['metrics']);
checkWallet(IntranetEnrollmentWalletReader::project($gift,42)===$gift);
try {IntranetEnrollmentWalletReader::project(array_replace($gift,['metrics'=>array_replace($gift['metrics'],['available'=>0])]),42);checkWallet(false);} catch (UnexpectedValueException) {checkWallet(true);}
$family=\Prisma\Sif\Service\StudentWalletFamilyEvidence::class;
// The zero IDPAG is not a family; only the selected redemption can match it.
$familyReader=file_get_contents(dirname(__DIR__).'/src/Service/StudentWalletFamilyEvidence.php');
checkWallet(str_contains($familyReader,'WHERE i.ID=? OR (? > 0 AND i.IDPAG=?) LIMIT 2'));

foreach ([['I',0,false,null],['P',0,false,'PACK'],['G',0,false,'GRUP'],['I','4',false,'USOC'],
    ['I',0,true,'REGAL'],['R',0,false,'REGAL']] as [$type,$discount,$link,$expected])
    checkWallet($family::classify($type,$discount,$link)===$expected);
foreach ([['P',4,false],['G',0,true],['R',4,false]] as [$type,$discount,$link]) {
    try {$family::classify($type,$discount,$link);checkWallet(false);}catch(DomainException){checkWallet(true);}
}
$pack=['owner'=>'PACK','enrollment_id'=>42,'members'=>[42=>['id'=>42,'edition'=>'2027:01:TEST'],43=>['id'=>43,'edition'=>'2027:02:TEST']]];
checkWallet($family::baselineFamily($pack)===[42=>['owner'=>'PACK','members'=>[42=>'2027:01:TEST',43=>'2027:02:TEST']]]);
$entity=['owner'=>'USOC','enrollment_id'=>42,'members'=>[42=>['id'=>42,'edition'=>'2027:01:TEST','usoc_model'=>'ENTITY_FINANCING']]];
checkWallet($family::baselineFamily($entity)===[42=>['owner'=>'USOC','members'=>[42=>'2027:01:TEST']]]);
$entity['members'][42]['usoc_model']='AFFILIATE_DISCOUNT';
checkWallet($family::baselineFamily($entity)===[]);
checkWallet($family::baselineFamily(['owner'=>'REGAL'])===[]);
$restricted=Wallet::project(42,$source+['wallet_transfer_restricted'=>true],$view,$cases);
checkWallet($restricted['status']==='CALCULATED'&&$restricted['metrics']['available']===2000
    &&$restricted['transfer_available_cents']===0&&$restricted['transfer_restriction']==='HISTORICAL_PROVENANCE_ONLY');
checkWallet(IntranetEnrollmentWalletReader::project($restricted,42)===$restricted);
foreach ([array_replace($restricted,['transfer_available_cents'=>1]),array_replace($restricted,['transfer_restriction'=>'UNKNOWN']),
    $result+['transfer_available_cents'=>0],Wallet::review(42)+['transfer_available_cents'=>0,'transfer_restriction'=>'HISTORICAL_PROVENANCE_ONLY']] as $bad) {
    try {IntranetEnrollmentWalletReader::project($bad,42);checkWallet(false);} catch (UnexpectedValueException) {checkWallet(true);}
}
$historical=\Prisma\Sif\Service\StudentWalletHistoricalReadEvidence::class;
$movement=['MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','SOURCE_UUID_FACTURA'=>null,'DESTINATION_UUID_FACTURA'=>null,'ID_INSC_ORIGEN'=>17,'ID_INSC_DESTI'=>42];
$binding=['source_invoice'=>'00000000-0000-0000-0000-000000000001','destination_invoice'=>'00000000-0000-0000-0000-000000000002',
    'source_enrollment_id'=>17,'destination_enrollment_id'=>42,'binding_hash'=>str_repeat('a',64)];
checkWallet($historical::validatedBinding($movement,$binding)===['source'=>$binding['source_invoice'],'destination'=>$binding['destination_invoice']]);
foreach ([array_replace($binding,['source_enrollment_id'=>42]),array_replace($binding,['destination_enrollment_id'=>17]),
    array_replace($binding,['binding_hash'=>'not-proof']),array_replace($binding,['source_invoice'=>null])] as $bad) {
    try {$historical::validatedBinding($movement,$bad);checkWallet(false);} catch (DomainException) {checkWallet(true);}
}
checkWallet(\Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot::currentInvoiceScope($movement)===null);
$commercial=\Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence::class;
$roots=['direct'=>['uuid_payment'=>'direct-receipt'],'compensation'=>['compensation_receipt_uuid'=>'credit-receipt']];
$owners=['direct'=>str_repeat('a',64),'compensation'=>str_repeat('b',64)];
checkWallet($commercial::reservationOwnerPartition($roots,$owners,null)===['compensation'=>$owners['compensation'],'direct'=>$owners['direct']]);
checkWallet($commercial::reservationOwnerPartition($roots,['compensation'=>$owners['compensation']],null)===null);
checkWallet($commercial::reservationOwnerPartition($roots,$owners,42)===null);
checkWallet($commercial::reservationOwnerPartition($roots,$owners+['foreign'=>str_repeat('c',64)],null)===null);
checkWallet($commercial::reservationOwnerPartition($roots,array_replace($owners,['direct'=>'invalid']),null)===null);
// Exact multi-receipt attribution is a read-only historical exception.
$snapshot=\Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot::class;
$a='00000000-0000-0000-0000-000000000011';
$b='00000000-0000-0000-0000-000000000012';
$ra=['root_movement_uuid'=>$a,'root_enrollment_id'=>17];
$rb=['root_movement_uuid'=>$b,'root_enrollment_id'=>17];
$edgeA=['cents'=>1200,'parent_cents'=>4000,'root'=>$ra];
$edgeB=['cents'=>800,'parent_cents'=>800,'root'=>$rb];
$partition=$snapshot::historicalReceiptPartition(2000,[$edgeA,$edgeB]);
checkWallet($partition===['historical_receipt_parts'=>[$a=>['root'=>$ra,'cents'=>1200],$b=>['root'=>$rb,'cents'=>800]]]);
checkWallet($snapshot::historicalReceiptPartition(2000,[$edgeB,$edgeA])===$partition);
checkWallet($snapshot::historicalReceiptPartition(2400,[$edgeA,$edgeA])===$ra);
checkWallet($snapshot::historicalReceiptPartition(2000,[['cents'=>2000,'parent_cents'=>2000,'root'=>$partition]])===$partition);
$joined=$snapshot::historicalReceiptPartition(3200,[['cents'=>2000,'parent_cents'=>2000,'root'=>$partition],$edgeA]);
checkWallet($joined['historical_receipt_parts'][$a]['cents']===2400&&$joined['historical_receipt_parts'][$b]['cents']===800);
foreach ([
    static fn()=>$snapshot::singleReceiptRoot(2000,[$edgeA,$edgeB]),
    static fn()=>$snapshot::historicalReceiptPartition(1900,[$edgeA,$edgeB]),
    static fn()=>$snapshot::historicalReceiptPartition(1600,[['cents'=>1600,'parent_cents'=>2000,'root'=>$partition]]),
    static fn()=>$snapshot::historicalReceiptPartition(1200,[array_replace($edgeA,['parent_cents'=>1100])]),
    static fn()=>$snapshot::historicalReceiptPartition(2400,[$edgeA,array_replace($edgeA,['root'=>array_replace($ra,['root_enrollment_id'=>99])])]),
    static fn()=>$snapshot::assertHistoricalWholeLot(1999,$partition['historical_receipt_parts']),
    static fn()=>$snapshot::assertHistoricalWholeLot(2000,array_replace($partition['historical_receipt_parts'],[$a=>['root'=>$rb,'cents'=>1200]])),
] as $reject) {
    try {$reject();checkWallet(false);} catch (DomainException) {checkWallet(true);}
}
$snapshot::assertHistoricalWholeLot(2000,$partition['historical_receipt_parts']);
checkWallet(true);
echo "Wallet: $n assertions PASS\n";
