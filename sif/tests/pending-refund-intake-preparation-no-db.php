<?php
declare(strict_types=1);
use Prisma\Sif\Service\PendingRefundIntakePreparation as Producer;
use Prisma\Sif\Service\PendingRefundApprovedIntake;
use Prisma\Sif\Service\PendingRefundIntakeSourceIssuer as Issuer;
use Prisma\Sif\Service\PendingRefundPriceReductionSource as Reduction;
use Prisma\Sif\Service\PendingRefundDirectRequest;
require dirname(__DIR__).'/src/autoload.php';
function check(bool $ok):void { if (!$ok) throw new RuntimeException('Unexpected unsigned draft'); }
function reject(callable $fn):void { try {$fn();} catch (DomainException $e) {return;} throw new RuntimeException('Unsafe draft accepted'); }
$p='11111111-1111-4111-8111-111111111111';$q='22222222-2222-4222-8222-222222222222';
$l='33333333-3333-4333-8333-333333333333';$m='44444444-4444-4444-8444-444444444444';
$i='55555555-5555-4555-8555-555555555555';$r='66666666-6666-4666-8666-666666666666';$c='77777777-7777-4777-8777-777777777777';
$row=['enrollment_id'=>17,'idpag'=>30,'state'=>'1','payment_cents'=>20000,'price_cents'=>10000];
$protection=['enrollment_id'=>17,'idpag'=>30,'state'=>'1','protected_cents'=>10000,'approved'=>true,
    'basis'=>'VERIFIED_ACTIVE_OBLIGATION','evidence_ref'=>'independent-fixture'];
$root=fn($lot,$pay)=>['uuid_payment'=>$pay,'uuid_factura'=>$i,'current_invoice_uuid'=>$i,'line_id'=>21,
    'root_movement_uuid'=>$lot,'root_enrollment_id'=>17,'remaining_cents'=>10000,'original_cents'=>10000];
$roots=[$l=>$root($l,$p),$m=>$root($m,$q)];
$proof=fn($lot,$pay)=>['verified'=>true,'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>'fixture-receipt-'.$pay,
    'owner_key'=>str_repeat('a',64),'lot_uuid'=>$lot,'root_movement_uuid'=>$lot,'uuid_payment'=>$pay,
    'uuid_factura'=>$i,'line_id'=>21,'root_enrollment_id'=>17,'current_enrollment_id'=>17,'current_idpag'=>30,'remaining_cents'=>10000];
$scopes=[$l=>$proof($l,$p),$m=>$proof($m,$q)];
$source=['ledger_cents'=>20000,'web_cents'=>20000,'protected_cents'=>10000,'receipts_verified'=>true,'owner_verified'=>true,
    'eligible_lots'=>[$l=>10000,$m=>10000],'receipt_attributions_by_lot'=>$roots];
$inv=[['uuid_factura'=>$i,'status'=>'ATTRIBUTED_CHARGE','receipt_roots'=>array_values($roots)]];
$decision=['request_id'=>$r,'case_id'=>$c,'kind'=>'DUPLICATE','intent'=>'RETURN_REQUESTED','enrollment_id'=>17,
    'uuid_payment'=>$p,'duplicate_of'=>$q,'lots'=>[$l=>3500],
    'display'=>['reference'=>'fixture','student'=>'Fixture','dni'=>'fixture','course'=>'Course','course_code'=>'TEST',
        'reason'=>'Independent confirmation required','invoices'=>[],
        'charges'=>[['reference'=>'fixture','owner'=>'fixture','method'=>'fixture','cents'=>10000]]],
    'grants'=>[['actor_id'=>'editor','manage'=>true,'decide'=>false]]];
$now=time();
$build=fn($d=null,$held=[]) => Producer::documents($d??$decision,$row,$protection,$source,$held,$inv,$scopes,$now);
$draft=$build($decision,[$l=>6500]);
check($draft['status']==='UNSIGNED_FOR_INDEPENDENT_REVIEW' && $draft['request_id']===$r);
$pair=$draft['pair'];$a=json_decode($pair['request'],true);$o=json_decode($pair['ownership'],true);
check($a['approval']['requested_cents']===3500 && $a['approval']['eligible_cents']===3500
    && $a['approval']['uuid_factura']===$i && $a['approval']['line_id']===21 && !isset($a['approval']['actor_id']));
check($o['request_sha256']===hash('sha256',$pair['request']) && $pair['request_signature']===null && $pair['ownership_signature']===null);
putenv('SIF_ENV=development');reject(fn()=>PendingRefundApprovedIntake::forPublication($pair,$r,null));
reject(fn()=>$build(array_replace($decision,['lots'=>[$l=>3501]]),[$l=>6500]));
reject(fn()=>$build($decision,[$l=>10000]));
reject(fn()=>$build(array_replace($decision,['duplicate_of'=>$p])));
reject(fn()=>$build(array_replace($decision,['lots'=>[$m=>3500]])));
reject(fn()=>$build(array_replace($decision,['grants'=>[]])));
reject(fn()=>$build(array_replace($decision,['display'=>['reason'=>'Incomplete','charges'=>[['reference'=>'fixture']]]])));
reject(fn()=>Producer::documents($decision,$row,$protection,array_replace($source,['owner_verified'=>false]),[], $inv,$scopes,$now));
reject(fn()=>Producer::documents($decision,$row,$protection,$source,[], $inv,[$l=>$scopes[$l]],$now));
reject(fn()=>Producer::documents($decision,$row,$protection,$source,[], [],$scopes,$now));
reject(fn()=>Producer::documents($decision,$row,array_replace($protection,['protected_cents'=>0]),$source,[], $inv,$scopes,$now));
$excess=$decision;$excess['kind']='EXCESS';$excess['duplicate_of']=null;
$a=json_decode($build($excess)['pair']['request'],true);
check($a['approval']['kind']==='EXCESS' && $a['approval']['eligible_cents']===10000);
// Legitimate split with no paid excess remains blocked.
$splitRow=array_replace($row,['price_cents'=>20000]);$splitProtection=array_replace($protection,['protected_cents'=>20000]);
$splitSource=array_replace($source,['protected_cents'=>20000]);
reject(fn()=>Producer::documents($decision,$splitRow,$splitProtection,$splitSource,[], $inv,$scopes,$now));
// Production signer logic, using ephemeral fixture keys and the exact
// pure draft reproduced from the canonical fixture (no live MySQL).
$keys=[];
foreach (['REQUEST','OWNERSHIP'] as $purpose) {
    $options=['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA];
    if (getenv('FAC044_TEST_OPENSSL_CONFIG')) $options['config']=getenv('FAC044_TEST_OPENSSL_CONFIG');
    $keys[$purpose]=openssl_pkey_new($options);check($keys[$purpose]!==false);
    putenv('SIF_FAC044_DIRECT_'.$purpose.'_PUBLIC_KEY_B64='.base64_encode(openssl_pkey_get_details($keys[$purpose])['key']));
}
[$input,$inputProof,$issued]=Issuer::inputs($pair);
check($input===$decision && $inputProof===$protection && $issued===$now);
$fresh=$build($input,[$l=>6500]);
$requestSha=hash('sha256',$pair['request']);$ownershipSha=hash('sha256',$pair['ownership']);
reject(fn()=>Issuer::signReviewed($pair,$fresh,'REQUEST',$ownershipSha,$keys['REQUEST']));
reject(fn()=>Issuer::signReviewed($pair,$fresh,'REQUEST',$requestSha,$keys['OWNERSHIP']));
reject(fn()=>Issuer::signReviewed($pair,$build($input,[]),'REQUEST',$requestSha,$keys['REQUEST']));
$pair=Issuer::signReviewed($pair,$fresh,'REQUEST',$requestSha,$keys['REQUEST']);
check(is_string($pair['request_signature']) && $pair['ownership_signature']===null);
reject(fn()=>PendingRefundApprovedIntake::forPublication($pair,$r,null));
check(Issuer::signReviewed($pair,$fresh,'REQUEST',$requestSha,$keys['REQUEST'])===$pair);
$bad=$pair;$bad['request_signature']='invalid';
reject(fn()=>Issuer::signReviewed($bad,$fresh,'OWNERSHIP',$ownershipSha,$keys['OWNERSHIP']));
$pair=Issuer::signReviewed($pair,$fresh,'OWNERSHIP',$ownershipSha,$keys['OWNERSHIP']);
$approved=PendingRefundApprovedIntake::fromPair($pair,$r,'editor');
check($approved->request()['requested_cents']===3500 && $approved->request()['duplicate_of']===$q);
$bad=$pair;$bad['request'].=' ';reject(fn()=>PendingRefundApprovedIntake::fromPair($bad,$r,'editor'));
reject(fn()=>PendingRefundApprovedIntake::fromPair($pair,$r,'foreign'));

// Actual single-line UC090 committed new price, independently signed
// request, cap lower than overall apparent availability.
$ref=['intake_request_id'=>$r,'approval_id'=>'UC090-approval','source_ref'=>'UC090-source'];
$grant=['status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW','approval_id'=>$ref['approval_id'],
    'source_ref'=>$ref['source_ref'],'id_insc'=>17,'idpag'=>30,'uuid_payment'=>$p,
    'line_ref'=>'UC090.LINIA.21','before_net_cents'=>13500,'after_net_cents'=>10000,
    'candidate_reduction_cents'=>3500,'snapshot_fingerprint'=>str_repeat('c',64),
    'sif_coverage'=>['approval_id'=>$ref['approval_id'],'current_matches_recorded'=>true,
        'invoice_uuids'=>[$i],'payment_uuids'=>[$p,$q],'coverage_fingerprint'=>str_repeat('d',64)],
    'intake_binding'=>['status'=>'BOUND_PENDING_FISCAL','approval_id'=>$ref['approval_id'],
        'intake_request_id'=>$r,'intake_source_hash'=>str_repeat('e',64)]];
$reduced=Reduction::protection($row,$p,$ref,$grant);
$reduction=$excess;$reduction['kind']='PRICE_REDUCTION';
$buildReduction=fn($d,$p)=>Producer::documents($d,$row,$p,$source,[],$inv,$scopes,$now);
$draft=$buildReduction($reduction,$reduced);
$pair=$draft['pair'];$a=json_decode($pair['request'],true);
check($a['approval']['eligible_cents']===3500 && $a['approval']['requested_cents']===3500);
[$input,$inputProof,$issued]=Issuer::inputs($pair);check($input===$reduction && $inputProof===$ref);
foreach ($keys as $purpose=>$key) {
    $pair=Issuer::signReviewed($pair,$draft,$purpose,hash('sha256',$pair[strtolower($purpose)]),$key);
}
$approval=PendingRefundApprovedIntake::fromPair($pair,$r,'editor')->request();
$normalized=PendingRefundDirectRequest::normalize($approval,17,$p,'editor');
check($normalized['display']['origin']==='Reducció de preu' && $normalized['evidence']['reduction_ref']===$reduced['evidence_ref']);
check($normalized['origin_key']===PendingRefundDirectRequest::originKey(17,$p));
reject(fn()=>$buildReduction(array_replace($reduction,['lots'=>[$l=>3501]]),$reduced));
reject(fn()=>$buildReduction($reduction,$protection));
reject(fn()=>Reduction::protection(array_replace($row,['price_cents'=>13500]),$p,$ref,$grant)); // quote only
reject(fn()=>Reduction::protection($row,$p,$ref,array_replace($grant,['idpag'=>31])));
reject(fn()=>Reduction::protection($row,$p,$ref,array_replace($grant,['sif_coverage'=>array_replace($grant['sif_coverage'],['current_matches_recorded'=>false])])));
reject(fn()=>$buildReduction($reduction,Reduction::protection($row,$p,$ref,array_replace($grant,['line_ref'=>'UC090.LINIA.22']))));
reject(fn()=>Reduction::protection($row,$p,$ref,array_replace($grant,['line_ref'=>'UC090.FAMILY.21'])));
echo "PASS FAC044 independent source issuer, exact original receipt and UC090 committed reduction cap\n";
