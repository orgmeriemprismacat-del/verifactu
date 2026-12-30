<?php
declare(strict_types=1);
// Pure contracts: no real database, payment, academic or mail effects.
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\CourseCancellationOrdinaryFac044 as Owner;
use Prisma\Sif\Service\Cur010NativeEconomics as Native;
use Prisma\Sif\Service\Cur010HmacEconomics as Hmac;
function check(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);echo "PASS $why\n";}
function reject(Closure $f,string $why):void {try {$f();} catch (DomainException) {check(true,$why);return;}throw new RuntimeException($why);}
$m=['edition_id'=>'2027:01:LOGO'];
$r=['ID'=>125,'IDPAG'=>20,'ANY'=>2027,'MES'=>'01','CURS'=>'LOGO','DNI'=>'TEST','state'=>'X','TIPUS_INSC'=>'I',
    'TIPUS_DESC'=>2,'USOC_PAYMENT_MODEL'=>null,'GENERAT'=>0,'OBSERVACIONS'=>'','FACTURA_RELACIONADA'=>'17','PAGAMENT'=>'172.00','gifts'=>0];
$previous=array_replace($r,['ID'=>100,'ANY'=>2026,'MES'=>'10','state'=>'C','PAGAMENT'=>'0.00']);
$one=Owner::scope($m,125,[$r]);
check($one['members']===[125=>['id'=>125,'edition'=>'2027:01:LOGO','idpag'=>20]],'single ordinary scope');
$family=Owner::scope($m,125,[$r,$previous]);
check(array_keys($family['members'])===[100,125]&&$family['editions']===['2026:10:LOGO','2027:01:LOGO'],'historical family sorted across editions');
foreach ([['state'=>'0'],['state'=>'D'],['DNI'=>'OTHER'],['FACTURA_RELACIONADA'=>'18'],['PAGAMENT'=>'1.00'],['TIPUS_INSC'=>'G']] as $change)
    reject(fn()=>Owner::scope($m,125,[$r,array_replace($previous,$change)]),'reject ambiguous predecessor '.json_encode($change));
foreach ([['state'=>'0'],['gifts'=>1],['TIPUS_INSC'=>'G'],['TIPUS_DESC'=>4],['MES'=>'13'],['MES'=>'1x']] as $change)
    reject(fn()=>Owner::scope($m,125,[array_replace($r,$change)]),'reject invalid target '.json_encode($change));
$b=['enrollment_id'=>125,'baixa_request'=>'test','owner'=>'GRUP'];
$a=['decision_hash'=>str_repeat('a',64),'approval_ref'=>'approval'];
$academic=['legacy_status'=>'CANCELLED','moodle_status'=>'REVOKED','recipient_hash'=>str_repeat('b',64)];
$metadata=$a+['binding'=>array_reverse($b,true),'academic'=>array_reverse($academic,true)];
check(Native::academicMetadata($metadata,$b,$a)===$academic,'JSON object key reorder restores canonical proof order');
foreach ([['binding'=>array_replace($b,['enrollment_id'=>'125'])],['binding'=>$b+['extra'=>1]],['approval_ref'=>'different'],
    ['academic'=>array_replace($academic,['recipient_hash'=>'bad'])],['academic'=>array_replace($academic,['legacy_status'=>'OTHER'])]] as $change)
    check(Native::academicMetadata(array_replace($metadata,$change),$b,$a)===null,'reject changed proof '.json_encode($change));
$binding=['baixa_request'=>'B'];
$draft=['course_cancellation'=>$binding,'reason'=>'CURS ANUL·LAT','skip'=>true,'notices'=>['tutor_hash'=>null],'paid'=>17200,'choice'=>'REVIEW'];
check(Hmac::ordinaryCommandBinding($binding,$draft,'fac044',['request_id'=>'B'],'COMPLETE','X'),'FAC044 only completed original child');
check(!Hmac::ordinaryCommandBinding($binding,$draft,'fac044',['request_id'=>'B'],'ACADEMIC','X'),'no FAC044 before complete');
check(!Hmac::ordinaryCommandBinding($binding,$draft,'fac044',['request_id'=>'B'],'COMPLETE','0'),'no FAC044 before WEB cancellation');
$owner=file_get_contents(__DIR__.'/../src/Service/CourseCancellationOrdinaryFac044.php');
check(!str_contains($owner,'SIF_PENDING_REFUNDS_RECONCILE_DEV')&&str_contains($owner,'executeCommittedChild('),'root uses canonical FAC044, no secondary reconciliation flag');

// Exercise the exact serialization emitted by the original native owner.
// MySQL JSON can reorder every object, but the original hash stays immutable.
$b=['operation_id'=>'op','event_uuid'=>'event','manifest_digest'=>'digest','edition_id'=>'2027:01:TEST',
    'actor'=>'developer','enrollment_id'=>125,'child_key'=>'child','baixa_request'=>'request','owner'=>'GRUP'];
$member=['id'=>125,'edition'=>$b['edition_id'],'idpag'=>20,'type'=>'G','discount'=>0,'usoc_model'=>'','price_cents'=>18000,'payment_cents'=>0];
$scope=['owner'=>'GRUP','enrollment_id'=>125,'idpag'=>20,'edition'=>$b['edition_id'],'editions'=>[$b['edition_id']],
    'members'=>[125=>$member,126=>array_replace($member,['id'=>126])],'gift_id'=>null,'gift_binding_hash'=>null];
$identity=['ID'=>125,'IDPAG'=>20,'DNI'=>'TEST','NOM'=>'Example','COGNOMS'=>'Student','CURS'=>'TEST','ANY'=>2027,
    'MES'=>'01','Grup'=>'A','usuari'=>'test','CORREU'=>'test@example.invalid','GENERAT'=>0];
$partition=['lots'=>[],'invoice_ids'=>[],'display'=>['student'=>'Example Student','dni'=>'TEST','course'=>'Example','course_code'=>'TEST','enrollment_ids'=>[125]],
    'grants'=>[['actor_id'=>'developer','manage'=>true,'decide'=>true]]];
$approval=['binding'=>$b,'scope'=>$scope,'approval_ref'=>'approval','identity'=>$identity,'perennial'=>'','notes_hash'=>str_repeat('a',64),
    'actor_name'=>'developer','policy'=>'PENDING_DECISION','protected_cents'=>0,'partitions'=>['UNPAID'=>$partition],'receipt_proofs'=>[]];
$reverse=function(mixed $v)use(&$reverse):mixed {
    if(!is_array($v))return $v;
    foreach($v as &$x)$x=$reverse($x);unset($x);
    return array_is_list($v)?$v:array_reverse($v,true);
};
$hash=Native::digest($approval);$reordered=$reverse($approval);
check(Native::digest($reordered)!==$hash,'database JSON order differs from serialized proof');
check(Native::restoreApproval($reordered,$b,'approval',$hash)===$approval,'restore specialist approval using original digest only');
check(Native::restoreApproval($approval,$b,'approval',$hash)===$approval,'native unchanged approval remains compatible');
foreach ([
    array_replace($reordered,['protected_cents'=>1]),
    array_replace($reordered,['protected_cents'=>'0']),
    array_replace($reordered,['scope'=>array_replace($scope,['members'=>[125=>$member]])]),
    array_replace($reordered,['scope'=>array_replace($scope,['members'=>[125=>array_replace($member,['payment_cents'=>1]),126=>$scope['members'][126]]])]),
    array_replace($reordered,['binding'=>array_replace($b,['enrollment_id'=>126])]),
    $reordered+['extra'=>true],
] as $tampered) check(Native::restoreApproval($tampered,$b,'approval',$hash)===null,'reject modified approval value/type/membership');
check(Native::restoreApproval($reordered,$b,'different',$hash)===null,'reject unrelated approval ref');
check(Native::restoreApproval($reordered,$b,'approval',str_repeat('e',64))===null,'reject unrelated proof hash');
$lot1='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';$lot2='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$role='OWNER-'.str_repeat('c',64);
$paidPart=array_replace($partition,['lots'=>[$lot1=>12000,$lot2=>6000],'invoice_ids'=>[$lot1,$lot2]]);
$paidApproval=array_replace($approval,['partitions'=>[$role=>$paidPart,'UNPAID'=>$partition],
    'receipt_proofs'=>[$lot1=>['owner_key'=>str_repeat('c',64),'certificate_fingerprint'=>str_repeat('d',64)],
        $lot2=>['owner_key'=>str_repeat('c',64),'certificate_fingerprint'=>str_repeat('e',64)]]]);
$paidHash=Native::digest($paidApproval);
check(Native::restoreApproval($reverse($paidApproval),$b,'approval',$paidHash)===$paidApproval,'paid specialist maps restore with exact lots and certificates');
$changed=$reverse($paidApproval);$changed['partitions'][$role]['invoice_ids']=[$lot2,$lot1];
check(Native::restoreApproval($changed,$b,'approval',$paidHash)===null,'invoice list ordering is not rewritten');
$changed=$reverse($paidApproval);$changed['receipt_proofs'][$lot2]['certificate_fingerprint']=str_repeat('f',64);
check(Native::restoreApproval($changed,$b,'approval',$paidHash)===null,'receipt certificate cannot be replaced');

// A commercial graph mismatch is child-local evidence, not a transport
// error. It may preserve siblings' readback but never authorize a mutation.
$lease=\Prisma\Sif\Service\CourseCancellationSpecialistLease::class;
$binding=['enrollment_id'=>125,'edition_id'=>'2027:01:TEST','owner'=>'GRUP'];
$row=['ID'=>125,'IDPAG'=>20,'ANY'=>2027,'MES'=>'01','CURS'=>'TEST','TIPUS_INSC'=>'G',
    'TIPUS_DESC'=>0,'USOC_PAYMENT_MODEL'=>null,'A_PAGAR'=>'180.00','PAGAMENT'=>'0.00'];
check($lease::scope($binding,[$row,array_replace($row,['ID'=>126])],[])['owner']==='GRUP','group native commercial membership');
foreach ([
    [$row,array_replace($row,['ID'=>126,'TIPUS_INSC'=>'I'])],
    [array_replace($row,['PAGAMENT'=>'invalid'])],
    [array_replace($row,['MES'=>'13'])],
    [array_replace($row,['ID'=>126])],
] as $family) {
    try {$lease::scope($binding,$family,[]);throw new LogicException('Expected child review');}
    catch (DomainException $e) {check($e->getCode()===409&&$e->getMessage()==='CUR010_NATIVE_SCOPE_REVIEW','typed local graph refusal');}
}
