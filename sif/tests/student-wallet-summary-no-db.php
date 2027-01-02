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
$withTransfers=$source;
$withTransfers['movement_diagnostic']+=['incoming_transfer_cents'=>1200,'outgoing_transfer_cents'=>1200];
$gross=Wallet::project(42,$withTransfers,$view,$cases);
checkWallet($gross['transfers']===['incoming_cents'=>1200,'outgoing_cents'=>1200]);
checkWallet(IntranetEnrollmentWalletReader::project($gross,42)===$gross);
checkWallet(!isset(Wallet::project(42,$withTransfers,$view,null)['transfers']));
foreach ([null,[],['incoming_cents'=>0,'outgoing_cents'=>-1],['incoming_cents'=>'0','outgoing_cents'=>0]] as $badFlow) {
    try {IntranetEnrollmentWalletReader::project(array_replace($gross,['transfers'=>$badFlow]),42);checkWallet(false);}
    catch (UnexpectedValueException) {checkWallet(true);}
}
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
// An indirect compensation is an atomic credited lot, not its first
// physical CHARGE. Its original fiscal pointer can be resolved without
// changing the raw row or treating a parent-edge amount as a movement.
$pay='00000000-0000-0000-0000-000000000021';
$credit='00000000-0000-0000-0000-000000000022';
$invoiceA='00000000-0000-0000-0000-000000000031';
$invoiceB='00000000-0000-0000-0000-000000000032';
$raw=['UUID_MOVEMENT'=>$a,'MOVEMENT_TYPE'=>'COMPENSATION_ALLOCATION','UUID_PAYMENT'=>$pay,
    'UUID_CREDIT'=>$credit,'ID_INSC_DESTI'=>17,'ID_INSC_ORIGEN'=>null,'CURRENCY'=>'EUR','IMPORT'=>'12.00',
    'UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null];
$ctx=array_replace($raw,['UUID_FACTURA'=>$invoiceA,'ID_FACTURA_LINIA'=>11]);
$snapshot::assertCompensationContext($raw+['CONSUMED_IMPORT'=>'5.00','ORIGINAL_UUID_MOVEMENT'=>$a],$raw,$ctx);
$snapshot::assertCompensationContext($ctx,$raw,$ctx);
checkWallet(true);
foreach([array_replace($raw,['UUID_CREDIT'=>$b]),array_replace($ctx,['UUID_FACTURA'=>$invoiceB]),
    $raw+['ORIGINAL_UUID_MOVEMENT'=>$b],$raw+['SOURCE_FISCAL_LINE_ID'=>12],
    array_replace($raw,['IMPORT'=>'13.00'])] as $bad){
    try{$snapshot::assertCompensationContext($bad,$raw,$ctx);checkWallet(false);}catch(DomainException){checkWallet(true);}
}
foreach(['INSCRIPCIO','ENROLLMENT'] as $alias)
    checkWallet($snapshot::compensationMemberLine(['UUID_FACTURA'=>$invoiceA,'SOURCE_TYPE'=>$alias,'SOURCE_ID'=>'17'],$invoiceA,17));
checkWallet(!$snapshot::compensationMemberLine(['UUID_FACTURA'=>$invoiceA,'SOURCE_TYPE'=>'ENROLLMENT','SOURCE_ID'=>'42'],$invoiceA,17));
checkWallet(!$snapshot::compensationMemberLine(['UUID_FACTURA'=>$invoiceA,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'17'],$invoiceA,17));
$comp=$ra+['compensation_receipt_uuid'=>$pay,'credit_owner_key'=>str_repeat('c',64),'physical_roots'=>[$b=>['uuid_payment'=>$pay]]];
$compEdge=['cents'=>1200,'parent_cents'=>1200,'root'=>$comp];
checkWallet($snapshot::historicalReceiptPartition(1200,[$compEdge])===$comp);
$compCash=$snapshot::historicalReceiptPartition(2000,[$compEdge,$edgeB]);
checkWallet($compCash['historical_receipt_parts'][$a]['root']===$comp&&$compCash['historical_receipt_parts'][$b]['root']===$rb);
try{$snapshot::assertHistoricalWholeLot(1900,$compCash['historical_receipt_parts']);checkWallet(false);}catch(DomainException){checkWallet(true);}

// Shared bank receipt: exact complete monetary/fiscal partition, separate
// member approvals, no owner inference from the common payment ID.
$accounting=\Prisma\Sif\Service\AccountingReceiptOwnership::class;
$bankPay=['UUID_PAYMENT'=>$pay,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','METODE'=>'TRANSFERENCIA',
    'SOURCE_CHANNEL'=>'MIGRACIO','DS_ORDER'=>null,'IDPAG'=>'700','IMPORT'=>'20.00','DATA_MOVIMENT'=>'2026-01-03 10:00:00',
    'BANK_NAME'=>'TEST','REFERENCIA_BANCARIA'=>'BANK-REF','PROVIDER_REF'=>null];
$lotA=['UUID_MOVEMENT'=>$a,'UUID_PAYMENT'=>$pay,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR',
    'ID_INSC_DESTI'=>'17','UUID_FACTURA'=>$invoiceA,'ID_FACTURA_LINIA'=>'11','IMPORT'=>'12.00'];
$lotB=['UUID_MOVEMENT'=>$b,'UUID_PAYMENT'=>$pay,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR',
    'ID_INSC_DESTI'=>'42','UUID_FACTURA'=>$invoiceB,'ID_FACTURA_LINIA'=>'12','IMPORT'=>'8.00'];
$allocA=['UUID_PAYMENT'=>$pay,'UUID_FACTURA'=>$invoiceA,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','IMPORT_ASSIGNAT'=>'12.00'];
$allocB=['UUID_PAYMENT'=>$pay,'UUID_FACTURA'=>$invoiceB,'TIPUS_ASSIGNACIO'=>'INSTALLMENT_PAYMENT','IMPORT_ASSIGNAT'=>'8.00'];
$familyScope=['owner'=>'PACK','members'=>[17=>'2026:01:TEST',42=>'2026:02:TEST',43=>'2026:03:TEST']];
$coverage=$accounting::sharedCoverage($bankPay,[$lotA,$lotB],[$allocA,$allocB],17,700,$familyScope);
checkWallet($coverage['members']===[17=>1200,42=>800]&&$coverage['gross']===2000);
checkWallet($accounting::sharedCoverage($bankPay,[$lotB,$lotA],[$allocB,$allocA],42,700,$familyScope)===$coverage);
checkWallet($accounting::sharedCoverage($bankPay,[$lotA,$lotB],[$allocA,$allocB],17,700,array_replace($familyScope,['owner'=>'GRUP']))['family']['owner']==='GRUP');
$now='2026-12-28 05:00:00.000000';
$leafA=['enrollment_id'=>17,'idpag'=>700,'status'=>'APPROVED','owner_key'=>str_repeat('a',64),'proof_sha256'=>str_repeat('b',64),
    'verified_by'=>'accounting-test','verified_at'=>'2026-12-27 00:00:00.000000','valid_until'=>'2027-01-01 00:00:00.000000'];
$leafB=array_replace($leafA,['enrollment_id'=>42,'owner_key'=>str_repeat('c',64),'proof_sha256'=>str_repeat('d',64)]);
$certificate=['schema'=>'ACCOUNTING_RECEIPT_V2','uuid_payment'=>$pay,'coverage_sha256'=>hash('sha256',json_encode($coverage,JSON_THROW_ON_ERROR)),
    'members'=>[17=>$leafA,42=>$leafB]];
$rootA=$ra+['uuid_payment'=>$pay,'uuid_factura'=>$invoiceA,'line_id'=>11,'remaining_cents'=>300];
$rootB=array_replace($rb,['root_enrollment_id'=>42])+['uuid_payment'=>$pay,'uuid_factura'=>$invoiceB,'line_id'=>12,'remaining_cents'=>800];
$srcA=['enrollment_id'=>17,'idpag'=>700];$srcB=['enrollment_id'=>42,'idpag'=>700];
$proofA=$accounting::attestShared($coverage,$certificate,$a,$rootA,$srcA,$now);
$proofB=$accounting::attestShared($coverage,$certificate,$b,$rootB,$srcB,$now);
checkWallet($commercial::verifiedOwner($a,$rootA,$srcA,null,$proofA)===$leafA['owner_key']);
checkWallet($commercial::verifiedOwner($b,$rootB,$srcB,null,$proofB)===$leafB['owner_key']);
checkWallet($commercial::verifiedOwner($a,$rootA,$srcA,$srcB,$proofA)===null);
checkWallet($proofA['_private_receipt']['certificate_fingerprint']!==$proofB['_private_receipt']['certificate_fingerprint']);
$onlyA=array_replace($certificate,['members'=>[17=>$leafA]]);
checkWallet($accounting::attestShared($coverage,$onlyA,$a,$rootA,$srcA,$now)===$proofA);
$revokedB=array_replace($certificate,['members'=>[17=>$leafA,42=>array_replace($leafB,['status'=>'REVOKED'])]]);
checkWallet($accounting::attestShared($coverage,$revokedB,$a,$rootA,$srcA,$now)===$proofA);
foreach([
    fn()=>$accounting::sharedCoverage($bankPay,[$lotA],[$allocA],17,700,$familyScope),
    fn()=>$accounting::sharedCoverage($bankPay,[$lotA,$lotA],[$allocA,$allocB],17,700,$familyScope),
    fn()=>$accounting::sharedCoverage($bankPay,[$lotA,array_replace($lotB,['ID_INSC_DESTI'=>'99'])],[$allocA,$allocB],17,700,$familyScope),
    fn()=>$accounting::sharedCoverage($bankPay,[$lotA,$lotB],[array_replace($allocA,['IMPORT_ASSIGNAT'=>'11.00']),array_replace($allocB,['IMPORT_ASSIGNAT'=>'9.00'])],17,700,$familyScope),
    fn()=>$accounting::sharedCoverage($bankPay,[$lotA,$lotB],[$allocA,$allocB],17,701,$familyScope),
    fn()=>$accounting::sharedCoverage(array_replace($bankPay,['DS_ORDER'=>'A123']),[$lotA,$lotB],[$allocA,$allocB],17,700,$familyScope),
    fn()=>$accounting::attestShared($coverage,$onlyA,$b,$rootB,$srcB,$now),
    fn()=>$accounting::attestShared($coverage,$revokedB,$b,$rootB,$srcB,$now),
    fn()=>$accounting::attestShared($coverage,$certificate,$a,$rootA,$srcB,$now),
    fn()=>$accounting::attestShared($coverage,$certificate,$a,array_replace($rootA,['remaining_cents'=>1201]),$srcA,$now),
    fn()=>$accounting::attestShared($coverage,$certificate,$a,$rootA+['incoming_transfer_uuid'=>$b],$srcA,$now),
    fn()=>$accounting::attestShared($coverage,$certificate,$a,$rootA,$srcA,'2027-01-01 00:00:00.000000'),
    fn()=>$accounting::attestShared($coverage,array_replace($certificate,['coverage_sha256'=>str_repeat('e',64)]),$a,$rootA,$srcA,$now),
    fn()=>$accounting::attestShared($coverage,array_replace($certificate,['members'=>[17=>$leafB]]),$a,$rootA,$srcA,$now),
    fn()=>$accounting::attestShared($coverage,array_replace($certificate,['members'=>[17=>$leafA,43=>array_replace($leafB,['enrollment_id'=>43])]]),$a,$rootA,$srcA,$now),
] as $reject){
    try{$reject();checkWallet(false);}catch(DomainException|\Prisma\Sif\Exception\SifException){checkWallet(true);}
}
// Existing V1 direct receipts are still bound to their original member.
$coverageV1=$accounting::coverage(array_replace($bankPay,['IMPORT'=>'12.00']),[$lotA],17,700);
checkWallet(array_keys($coverageV1)===['schema','uuid_payment','enrollment','idpag','method','channel','movement_date','reference_hash','gross','lots']);
$recordV1=['uuid_payment'=>$pay,'coverage_sha256'=>hash('sha256',json_encode($coverageV1,JSON_THROW_ON_ERROR))]
    +array_diff_key($leafA,array_flip(['enrollment_id','idpag']));
checkWallet(str_starts_with($accounting::attest($coverageV1,$recordV1,$a,$rootA,$srcA,$now)['evidence_ref'],'accounting-v1:'));
try{$accounting::coverage($bankPay,[$lotA,$lotB],17,700);checkWallet(false);}catch(DomainException){checkWallet(true);}
// A receipt covering multiple IDPAG never uses the header as the
// economic owner or assigns the unapproved sibling's cents to the selected one.
$cross=$accounting::crossCoverage($bankPay,[$lotA,$lotB],[$allocA,$allocB],17,[17=>700,42=>701]);
checkWallet($cross['schema']==='ACCOUNTING_RECEIPT_V3'&&$cross['header_idpag']===700
    &&$cross['member_idpags']===[17=>700,42=>701]&&$cross['members']===[17=>1200,42=>800]);
checkWallet($cross===$accounting::crossCoverage($bankPay,[$lotB,$lotA],[$allocB,$allocA],42,[42=>701,17=>700]));
checkWallet($accounting::crossCoverage(array_replace($bankPay,['IDPAG'=>null]),[$lotA,$lotB],[$allocA,$allocB],42,[42=>701,17=>700])['header_idpag']===null);
$crossCert=['schema'=>'ACCOUNTING_RECEIPT_V3','uuid_payment'=>$pay,'coverage_sha256'=>hash('sha256',json_encode($cross,JSON_THROW_ON_ERROR)),
    'members'=>[17=>$leafA,42=>array_replace($leafB,['idpag'=>701])]];
$crossB=$accounting::attestShared($cross,$crossCert,$b,$rootB,['enrollment_id'=>42,'idpag'=>701],$now);
checkWallet($crossB['current_idpag']===701&&$crossB['owner_key']===$leafB['owner_key']&&str_starts_with($crossB['evidence_ref'],'accounting-v3:'));
$crossA=$accounting::attestShared($cross,$crossCert,$a,$rootA,$srcA,$now);
checkWallet($commercial::verifiedOwner($a,$rootA,$srcA,null,$crossA)===$leafA['owner_key']);
checkWallet($commercial::verifiedOwner($a,$rootA,$srcA,$srcB,$crossA)===null);
$typed=new \Prisma\Sif\Service\StudentWalletHistoricalReadEvidence(static fn()=>[],[],[$pay=>[17,42]],[17=>700,42=>701]);
checkWallet($typed->crossMemberIdpags($pay,[42,17])===[17=>700,42=>701]);
checkWallet(\Prisma\Sif\Service\StudentWalletFamilyEvidence::accountingPlanIds([17,60],[$pay=>[17,42]])===[17,42,60]);
foreach([
    fn()=>$accounting::crossCoverage($bankPay,[$lotA,$lotB],[$allocA,$allocB],17,[17=>700,42=>700]),
    fn()=>$accounting::crossCoverage(array_replace($bankPay,['IDPAG'=>'999']),[$lotA,$lotB],[$allocA,$allocB],17,[17=>700,42=>701]),
    fn()=>$accounting::crossCoverage($bankPay,[$lotA,$lotB],[$allocA,$allocB],17,[17=>700,42=>701,99=>999]),
    fn()=>$accounting::crossCoverage($bankPay,[$lotA],[$allocA,$allocB],17,[17=>700,42=>701]),
    fn()=>$accounting::attestShared($cross,$crossCert,$b,$rootB,$srcB,$now),
    fn()=>$accounting::attestShared($cross,array_replace($crossCert,['members'=>[17=>$leafA]]),$b,$rootB,['enrollment_id'=>42,'idpag'=>701],$now),
    fn()=>$accounting::attestShared($cross,array_replace($crossCert,['members'=>[17=>$leafA,42=>$leafB]]),$a,$rootA,$srcA,$now),
    fn()=>$accounting::attestShared($cross,$certificate,$a,$rootA,$srcA,$now),
    fn()=>$typed->crossMemberIdpags($pay,[17,42,99]),
    fn()=>$typed->crossMemberIdpags($pay,[17]),
] as $reject){try{$reject();checkWallet(false);}catch(DomainException|\Prisma\Sif\Exception\SifException){checkWallet(true);}}

// Legacy accreditation binds a native credit and immutable monetary graph;
// changes to available balance do not invalidate the original ownership scope.
$legacy=\Prisma\Sif\Service\HistoricalCreditOwnership::class;
$credit=['UUID_CREDIT'=>$b,'HOLDER_TYPE'=>'BILLING_PARTY','HOLDER_NIF_CIF'=>'TEST','HOLDER_NOM_RAO'=>'TEST',
    'SOURCE_TYPE'=>'COURSE_CHANGE','SOURCE_ID'=>'17','UUID_FACTURA_ORIGEN'=>$invoiceA,'IMPORT_ORIGINAL'=>'12.00','IMPORT_DISPONIBLE'=>'4.00'];
$graph=['historical_only'=>true,'binding_hashes'=>['UC071|credit:'.$b=>str_repeat('e',64)],
    'credits'=>[$b=>['credit'=>$credit]],'payments'=>[$pay=>$bankPay],'movements'=>[$a=>$lotA],
    'provenance'=>[],'original_receipts'=>[$pay]];
$legacyCoverage=$legacy::coverage($credit,$graph);
checkWallet($legacyCoverage['uuid_credit']===$b&&$legacyCoverage['original_cents']===1200&&$legacyCoverage['original_receipts']===[$pay]);
$consumed=$graph;$consumed['credits'][$b]['credit']['IMPORT_DISPONIBLE']='1.00';
checkWallet($legacyCoverage===$legacy::coverage(array_replace($credit,['IMPORT_DISPONIBLE'=>'1.00']),$consumed));
$changed=$graph;$changed['movements'][$a]['IMPORT']='11.00';
checkWallet($legacyCoverage['graph_sha256']!==$legacy::coverage($credit,$changed)['graph_sha256']);
checkWallet(str_starts_with($legacy::signingMessage(['schema'=>$legacy::SCHEMA]),$legacy::DOMAIN));
foreach([
    fn()=>$legacy::coverage($credit,array_replace($graph,['binding_hashes'=>[]])),
    fn()=>$legacy::coverage(array_replace($credit,['SOURCE_TYPE'=>'PROMOTION']),$graph),
    fn()=>$legacy::coverage(array_replace($credit,['HOLDER_TYPE'=>'PERSON']),$graph),
    fn()=>$legacy::coverage($credit,array_replace($graph,['original_receipts'=>[$pay,$pay]])),
    fn()=>$legacy::attest($legacyCoverage,[],'source',$now,[]),
] as $reject){try{$reject();checkWallet(false);}catch(DomainException|\Prisma\Sif\Exception\SifException){checkWallet(true);}}

// A real signature test runs on PHP with Sodium. Restricted builds
// must reject even a structurally valid but unverified approval.
$sourceBytes='isolated test evidence';
$legacyRecord=['schema'=>$legacy::SCHEMA,'uuid_credit'=>$b,
    'coverage_sha256'=>hash('sha256',\Prisma\Sif\Service\RefundRegistrationEvidenceVerifier::canonicalJson($legacyCoverage)),
    'environment'=>'development','key_id'=>'test-key','provider'=>'TEST','method'=>'TRANSFERENCIA','status'=>'APPROVED',
    'owner_type'=>'PERSON','owner_ref'=>'TEST-OWNER','ownership_basis'=>'DIRECT','ownership_evidence_ref'=>'test-proof','consent_evidence_ref'=>null,
    'source_evidence_sha256'=>hash('sha256',$sourceBytes),'verified_by'=>'test-attestor','verified_at'=>'2026-12-27 00:00:00.000000',
    'valid_until'=>'2027-01-01 00:00:00.000000'];
$publicHex=str_repeat('a',64);
if(function_exists('sodium_crypto_sign_keypair')){
    $pair=sodium_crypto_sign_keypair();
    $publicHex=bin2hex(sodium_crypto_sign_publickey($pair));
    $legacyRecord['signature']=base64_encode(sodium_crypto_sign_detached($legacy::signingMessage($legacyRecord),sodium_crypto_sign_secretkey($pair)));
}else $legacyRecord['signature']=base64_encode(str_repeat('x',64));
$keyConfig=['env'=>'development','refund_registration'=>['evidence_keys'=>['test-key'=>['environment'=>'development',
    'public_key_hex'=>$publicHex,'methods'=>['TRANSFERENCIA'],'providers'=>['TEST']]]]];
if(function_exists('sodium_crypto_sign_verify_detached')){
    $approval=$legacy::attest($legacyCoverage,$legacyRecord,$sourceBytes,$now,$keyConfig);
    checkWallet($approval['owner_key']===hash('sha256','PERSON|TEST-OWNER')&&$approval['basis']==='DIRECT');
}else{
    try{$legacy::attest($legacyCoverage,$legacyRecord,$sourceBytes,$now,$keyConfig);checkWallet(false);}
    catch(DomainException|\Prisma\Sif\Exception\SifException){checkWallet(true);}
}
foreach([
    fn()=>$legacy::attest($legacyCoverage,array_replace($legacyRecord,['owner_ref'=>'OTHER']),$sourceBytes,$now,$keyConfig),
    fn()=>$legacy::attest($legacyCoverage,$legacyRecord,'changed',$now,$keyConfig),
    fn()=>$legacy::attest($legacyCoverage,$legacyRecord,$sourceBytes,'2027-01-01 00:00:00.000000',$keyConfig),
    fn()=>$legacy::attest($legacyCoverage,array_replace($legacyRecord,['ownership_basis'=>'ASSIGNMENT']),$sourceBytes,$now,$keyConfig),
    fn()=>$legacy::attest($legacyCoverage,array_replace($legacyRecord,['environment'=>'production']),$sourceBytes,$now,$keyConfig),
    fn()=>$legacy::attest($legacyCoverage,$legacyRecord,$sourceBytes,$now,[]),
] as $reject){try{$reject();checkWallet(false);}catch(DomainException|\Prisma\Sif\Exception\SifException){checkWallet(true);}}

echo "Wallet: $n assertions PASS\n";

$ordinary=\Prisma\Sif\Service\StudentWalletDirectTransfer::class;
$target=['state'=>'1','payment_cents'=>4000,'price_cents'=>10000];
checkWallet($ordinary::nativeTargetAfter($target,4000,6000)===10000);
checkWallet($ordinary::nativeTargetAfter($target,4000,1)===4001);
checkWallet($ordinary::nativeTargetAfter(['payment_cents'=>0]+$target,0,5000)===5000);
$lot='11111111-1111-4111-8111-111111111111';
checkWallet($ordinary::selectParts(['status'=>'CALCULATED','available_cents'=>8000,'available_by_lot'=>[$lot=>8000]],6000)===[$lot=>6000]);
foreach([[$target,4000,6001],[$target,3999,100],[$target,4000,0],[['state'=>'X']+$target,4000,10]] as $invalid){
    try{$ordinary::nativeTargetAfter(...$invalid);checkWallet(false);}catch(DomainException){checkWallet(true);}
}
$reader=new \Prisma\Sif\Service\StudentWalletHistoricalReadEvidence(static fn()=>[]);
$exhausted=clone $reader;$exhausted->restrict('LEGACY_SCOPE');
checkWallet(!$reader->restricted()&&$exhausted->restricted());
$reader->restrict('SHARED_RECEIPT');
$annotated=Wallet::project(42,$source+['wallet_transfer_restricted'=>true,'wallet_restriction_reasons'=>$reader->restrictions()],$view,$cases);
checkWallet(IntranetEnrollmentWalletReader::project($annotated,42)['restriction_reasons']===['SHARED_RECEIPT']);
echo "FAC044 partial target, remaining lots and historical restrictions PASS\n";
