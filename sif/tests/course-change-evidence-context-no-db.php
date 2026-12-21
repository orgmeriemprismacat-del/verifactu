<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeEvidenceContext as Context;

require_once __DIR__.'/../src/Service/TransitionalCourseChangeEvidenceContext.php';
$n=0;
$check=static function(bool $ok)use(&$n):void{
    if (!$ok) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
$reject=static function(Closure $f)use($check):void{
    try {$f();} catch (DomainException|JsonException) {$check(true);return;}
    throw new RuntimeException('Unsafe candidate accepted');
};
$key='cc2007:'.str_repeat('a',48);$actor='secretaria';$id=10;$idpag=101;
$target=['year'=>2026,'month'=>'12','course'=>'TEST'];
foreach ([0,3500,7000] as $paid) foreach ([3000,6000,8000] as $price) {
    $fee=500;$due=$price+$fee-$paid;$reserve=max(0,-$due);
    $draft=['version'=>str_repeat('b',64),'kind'=>4,'reason'=>'Fixture','notes'=>'','skip'=>true,'price'=>$price,
        'fee'=>$fee,'why'=>'Fixture','choice'=>$reserve>0?'DECIDE_LATER':'NONE','partial'=>0,'expected'=>[$price,500,7000],'paid'=>$paid];
    ksort($draft,SORT_STRING);
    $input=['target'=>$target,'draft'=>$draft];
    $amounts=['price'=>$price,'fee'=>$fee,'paid'=>$paid,'due'=>$due,'refund'=>0,
        'treatment'=>$reserve>0?'decisio-pendent':'','destination_paid'=>$paid-$reserve,'reserved_at_origin'=>$reserve,
        'pending'=>max(0,$due),'excess'=>$reserve];
    $hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$actor,$id,$idpag,$input],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    $r=['source_id'=>$id,'source_idpag'=>$idpag,'actor'=>$actor,'operation_key'=>$key,'input_hash'=>$hash,
        'reviewed_input'=>json_encode($input,JSON_THROW_ON_ERROR),'reviewed_amounts'=>json_encode($amounts,JSON_THROW_ON_ERROR),
        'sif_attempted_at'=>null];
    $check(Context::intent($r,$id,$key,$actor)===['input'=>$input,'amounts'=>$amounts]);
    $reject(fn()=>Context::intent(array_replace($r,['sif_attempted_at'=>'2026-12-21']),$id,$key,$actor));
    $reject(fn()=>Context::intent(array_replace($r,['source_idpag'=>102]),$id,$key,$actor));
    $bad=$amounts;$bad['destination_paid']++;
    $reject(fn()=>Context::intent(array_replace($r,['reviewed_amounts'=>json_encode($bad)]),$id,$key,$actor));
    $reject(fn()=>Context::intent($r,$id,$key,'another'));
}
// Scheduler accepts only complete original journal identities.
$check(Context::workIdentity($id,$key,$actor));
foreach ([
    [0,$key,$actor], [2147483648,$key,$actor], [$id,'new-key',$actor], [$id,$key,''],
    [$id,$key,' '.$actor], [$id,$key,"secretaria\n"], [$id,$key,str_repeat('x',121)],
    [$id,null,$actor], [$id,$key,42]
] as [$badId,$badKey,$badActor]) $check(!Context::workIdentity($badId,$badKey,$badActor));
$reject(fn()=>Context::assertSignedCandidate(['schema'=>'UC071_EVIDENCE_CONTEXT_V1','status'=>'REVIEW'],[]));
echo "PASS $n UC071 evidence context assertions\n";
