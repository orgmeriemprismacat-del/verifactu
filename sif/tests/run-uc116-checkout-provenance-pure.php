<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
require dirname(__DIR__) . '/src/Service/DiscountEvidenceCheckoutProvenancePolicy.php';
require dirname(__DIR__) . '/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php';
require dirname(__DIR__) . '/src/Service/DocumentaryPrismaStudentDecisionPolicy.php';
use Prisma\Sif\Service\DiscountEvidenceCheckoutProvenancePolicy as G;
use Prisma\Sif\Exception\SifException;

$passed=0;
function pass(bool $ok, string $reason): void {global $passed; if(!$ok) throw new RuntimeException('FAIL: '.$reason); $passed++;}
function reject(array $fixture,string $reason): void {
    try { G::assertEligible(...$fixture); }
    catch(SifException $e) {pass($e->getCode()===409,$reason);return;}
    throw new RuntimeException('ACCEPTED INVALID: '.$reason);
}
function sample(string $decision='APPROVED'):array {
    $subject='legacy-dni-sha256:'.hash('sha256','AB1234');
    $uuid='aaaa0000-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $evidence='bbbb0000-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    $review='UC116:REVIEW:12345';
    $enrollment=['ID'=>42,'IDPAG'=>713,'DNI'=>'AB-1234',
        'TIPUS_DESC'=>$decision==='APPROVED'?5:1,'VALID_DESC'=>1,
        'A_PAGAR'=>$decision==='APPROVED'?'64.00':'82.00','PAGAMENT'=>'0.00'];
    $op=['UUID_OPERATION'=>'cccc0000-cccc-4ccc-8ccc-cccccccccccc',
        'SOURCE_TYPE'=>'UC116_DOC','SOURCE_ID'=>'42','CLASSIFICATION'=>'NON_BILLABLE',
        'UUID_FACTURA'=>null,'UUID_INTENT'=>null];
    $validation=['UUID_VALIDATION'=>$uuid,'UUID_OPERATION'=>$op['UUID_OPERATION'],
        'DISCOUNT_TYPE'=>'5','SUBJECT_PARTY_KEY'=>$subject,'STATUS'=>$decision,
        'VALIDATED_BY'=>'secretary','VALIDATED_AT'=>'2026-10-17 02:00:00'];
    $work=['UUID_VALIDATION'=>$uuid,'UUID_EVIDENCE'=>$evidence,'WORK_KIND'=>'REVIEW',
        'ACTOR_ID'=>'secretary','REQUEST_ID'=>$review,
        'STATUS'=>$decision==='APPROVED'?'PROJECTED':'AWAITING_RECONFIRMATION'];
    $proof=['UUID_EVIDENCE'=>$evidence,'UUID_VALIDATION'=>$uuid,'EVIDENCE_TYPE'=>'SOCIAL_DISCOUNT_PROOF',
        'ACCESS_CLASSIFICATION'=>'RESTRICTED','PURPOSE_CODE'=>'DISCOUNT_VALIDATION',
        'CONTENT_HASH'=>str_repeat('a',64),'STORAGE_STATUS'=>'READY','DELETED_AT'=>null];
    $projection=['ID_INSC'=>42,'IDPAG'=>713,'REQUEST_ID'=>$review,
        'UUID_VALIDATION'=>$uuid,'ORIGINAL_TYPE'=>5,'DECISION'=>$decision,
        'TARGET_TYPE'=>$decision==='APPROVED'?5:1,'ORIGINAL_AMOUNT'=>'64.00','BASE_AMOUNT'=>'100.00',
        'TARGET_AMOUNT'=>$decision==='APPROVED'?'64.00':'82.00',
        'STATE'=>$decision==='APPROVED'?'APPLIED':'AWAITING_RECONFIRMATION'];
    $acceptance=$decision==='APPROVED'?null:[
        'ID_INSC'=>42,'IDPAG'=>713,'ORIGINAL_TYPE'=>5,'TARGET_TYPE'=>1,
        'REVIEW_REQUEST_ID'=>$review,'UUID_VALIDATION'=>$uuid,
        'RECEIPT_REQUEST_HASH'=>str_repeat('f',64), 'CAPABILITY_KIND'=>'UC107_REQUEST',
        'REQUEST_ID'=>'UC116:ACCEPT:12345','TARGET_AMOUNT'=>'82.00','ORIGINAL_AMOUNT'=>'64.00'
    ];
    return [$enrollment,$op,$validation,$work,$proof,$projection,$acceptance];
}
function erased(array $case):array {
    $evidence=(string)$case[4]['UUID_EVIDENCE'];
    $validation=(string)$case[2]['UUID_VALIDATION'];
    $at='2027-01-17 02:00:00';
    $request='uc116-erase:'.$evidence;
    $bindingHash=str_repeat('c',64);
    $case[4]['STORAGE_STATUS']='DELETED';
    $case[4]['DELETED_AT']=$at;
    $case[4]['DELETION_PROOF_HASH']=hash('sha256',json_encode([
        'request'=>$request,'binding_hash'=>$bindingHash,'absent_at'=>$at,
    ],JSON_THROW_ON_ERROR));
    $case[7]=['REQUEST_ID'=>$request,'WORK_KIND'=>'ERASURE',
        'UUID_VALIDATION'=>$validation,'UUID_EVIDENCE'=>$evidence,
        'STATUS'=>'DONE','PAYLOAD_HASH'=>$bindingHash,'COMPLETED_AT'=>$at];
    return $case;
}
$valid=sample();
$res=G::assertEligible(...$valid);
pass($res['decision']==='APPROVED','approved requires full documentary lineage');
pass($res['gross_amount']==='100.00'&&$res['discount_amount']==='36.00'&&strlen($res['approved_price_sha256'])===64,'approved frozen gross and public discount proof');
$bad=sample();$bad[5]['BASE_AMOUNT']='63.00';
pass(!isset(G::assertEligible(...$bad)['approved_price_sha256']),'legacy approval alone cannot authorize an invalid manual split');
pass($res['payable_amount']==='64.00','approved amount exact');
$denied=sample('REJECTED');
$res=G::assertEligible(...$denied);
pass($res['decision']==='REJECTED'&&$res['payable_amount']==='82.00','denied acceptance full lineage');
$f=$denied;$f[6]['CAPABILITY_KIND']='AUDITED_REISSUE';
pass(G::assertEligible(...$f)['provenance']==='UC116_VERIFIED','audited reissue accepted with checkpoint');
$f=$denied;$f[0]['TIPUS_DESC']=0;$f[5]['TARGET_TYPE']=0;$f[6]['TARGET_TYPE']=0;
pass(G::assertEligible(...$f)['decision']==='REJECTED','ordinary replacement type0');
$f=$denied;$f[0]['PAGAMENT']='42.00';
pass(G::assertEligible(...$f)['payable_amount']==='82.00','valid partial payment retains original checks');
$f=erased($valid);
pass(G::assertEligible(...$f)['decision']==='APPROVED','legal retention erasure preserves past approved decision');
$f=erased($denied);
pass(G::assertEligible(...$f)['decision']==='REJECTED','erased proof still allows accepted replacement when tombstoned');
$cases=[
[0,'ID',43],[0,'IDPAG',9],[0,'DNI','OTHER'],[0,'TIPUS_DESC',0],
[0,'VALID_DESC',0],[0,'PAGAMENT','82.01'],[0,'A_PAGAR','81.00'],
[1,'SOURCE_TYPE','CURS'],[1,'SOURCE_ID','99'],[1,'CLASSIFICATION','BILLABLE'],
[1,'UUID_FACTURA','invoice'],[1,'UUID_INTENT','intent'],[1,'UUID_OPERATION',''],
[2,'UUID_OPERATION','else'],[2,'STATUS','PENDING'],[2,'VALIDATED_BY',''],
[2,'VALIDATED_AT',null],[2,'SUBJECT_PARTY_KEY','other'],[2,'DISCOUNT_TYPE','4'],
[3,'UUID_VALIDATION','other'],[3,'WORK_KIND','ERASURE'],[3,'ACTOR_ID','other'],
[3,'UUID_EVIDENCE','other'],[3,'REQUEST_ID','OTHER'],[3,'STATUS','PENDING_PROJECTION'],
[4,'UUID_EVIDENCE','other'],[4,'UUID_VALIDATION','other'],[4,'EVIDENCE_TYPE','AEAT'],
[4,'ACCESS_CLASSIFICATION','PUBLIC'],[4,'PURPOSE_CODE','WRONG'],[4,'CONTENT_HASH','0'],
[4,'STORAGE_STATUS','FAILED'],[4,'DELETED_AT','2026-10-17'],
[5,'ID_INSC',6],[5,'IDPAG',6],[5,'REQUEST_ID','OTHER'],[5,'UUID_VALIDATION','other'],
[5,'ORIGINAL_TYPE',6],[5,'DECISION','REJECTED'],[5,'STATE','AWAITING_RECONFIRMATION'],
[5,'TARGET_TYPE',1],[5,'TARGET_AMOUNT','63.00'],[5,'ORIGINAL_AMOUNT','notmoney'],
];
foreach($cases as [$index,$field,$value]){
 $f=$valid;$f[$index][$field]=$value;
 reject($f,"approved changes $index:$field");
}
$rejectCases=[
[0,'TIPUS_DESC',5],[0,'VALID_DESC',0],
[3,'STATUS','PROJECTED'],[5,'STATE','APPLIED'],[5,'TARGET_TYPE',0],
[6,'ID_INSC',99],[6,'IDPAG',99],[6,'ORIGINAL_TYPE',6],
[6,'TARGET_TYPE',0],[6,'REVIEW_REQUEST_ID','else'],[6,'UUID_VALIDATION','else'],
[6,'RECEIPT_REQUEST_HASH','bad'],[6,'CAPABILITY_KIND','NONE'],
[6,'REQUEST_ID',''],[6,'TARGET_AMOUNT','100.00'],[6,'ORIGINAL_AMOUNT','notmoney'],
];
foreach($rejectCases as [$index,$field,$value]){
 $f=$denied;$f[$index][$field]=$value;
 reject($f,"rejected changes $index:$field");
}
$f=$denied;$f[6]=null;reject($f,'missing acceptance');
$f=$valid;$f[6]=$denied[6];reject($f,'approved cannot invent acceptance');
$f=$valid;$f[4]['STORAGE_STATUS']='DELETED';$f[4]['DELETED_AT']=null;
reject($f,'no deletion date');
$f=$valid;$f[4]['STORAGE_STATUS']='DELETED';$f[4]['DELETED_AT']='2027-01-17';$f[4]['DELETION_PROOF_HASH']='';
reject($f,'no deletion proof');
$f=erased($valid);$f[7]=null;reject($f,'erasure journal absent');
foreach([
    ['STATUS','PREPARED'],['REQUEST_ID','uc116-erase:other'],['WORK_KIND','REVIEW'],
    ['UUID_EVIDENCE','other'],['UUID_VALIDATION','other'],
    ['COMPLETED_AT','2027-01-17 02:01:00'],
    ['PAYLOAD_HASH',str_repeat('d',64)],
] as [$field,$value]) {
    $f=erased($valid);$f[7][$field]=$value;
    reject($f,'erasure journal mismatch '.$field);
}
$f=erased($valid);$f[4]['DELETION_PROOF_HASH']=str_repeat('e',64);
reject($f,'erasure proof hash is not bound to its journal');
$f=$denied;$f[0]['PAGAMENT']='83.00';reject($f,'overpayment');
$f=$denied;$f[0]['A_PAGAR']='1e3';reject($f,'scientific money');

$manual=sample('REJECTED');$manual[3]['STATUS']='PROJECTED';$manual[5]['STATE']='APPLIED';$manual[6]=null;
pass(G::assertEligible(...$manual)['decision']==='REJECTED','current denial needs only completed administrative projection');
$f=$manual;$f[0]['VALID_DESC']=0;reject($f,'current denial blocks unfinished WEB state');
$f=$manual;$f[3]['STATUS']='PENDING_PROJECTION';reject($f,'current denial blocks unfinished review');
pass(G::assertEligible(...erased($manual))['decision']==='REJECTED','mandatory erasure preserves resolved administrative decision');
$manualPrice=G::assertEligible(...$manual);
pass($manualPrice['gross_amount']==='100.00'&&$manualPrice['discount_amount']==='18.00','current denial freezes the reviewed AP price');
$db=new class extends PDO{public function __construct(){}};
$snapshot=(new \Prisma\Sif\Service\LegacyPrismaStudentPriceSnapshotResolver())->resolve($db,[
    'inscription'=>$manual[0]+['CURS'=>'SYNTHETIC','MES'=>'10'],
    'course'=>['ID_PREU'=>1,'HORES'=>'30','NOM_CURS'=>'Synthetic'], 'documentary_price_projection'=>$manualPrice]);
pass($snapshot['net_amount']==='82.00'&&$snapshot['price_rule_version']==='UC116_DOCUMENTARY_REVIEW_V2','UC116 AP resolver uses administrative projection without enrollment-date repricing');
pass(\Prisma\Sif\Service\DocumentaryPrismaStudentDecisionPolicy::fromProof($manualPrice,$snapshot,$manual[0])['eligible']===true,'verified UC116 lineage qualifies reviewed AP without historical eligibility recomputation');
$f=$manual;$f[5]['BASE_AMOUNT']='81.00';reject($f,'current reviewed AP price cannot exceed its immutable base');
echo "UC116 checkout provenance pure: {$passed} PASS / 0 FAIL\n";
