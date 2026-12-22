<?php
declare(strict_types=1);

require_once __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\TransitionalCourseChangePaidRenewal as Renewal;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
use Prisma\Sif\Service\TransitionalCourseChangeEvidenceContext as Context;

$n=0;
$check=static function(bool $v)use(&$n):void {
    if (!$v) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
$reject=static function(Closure $f)use($check):void {
    try {$f();} catch (DomainException|JsonException) {$check(true);return;}
    throw new RuntimeException('Unsafe renewal accepted');
};
$key='cc2007:'.str_repeat('a',48);$actor='secretaria';$event='11111111-1111-4111-8111-111111111111';
$lot='22222222-2222-4222-8222-222222222222';$root='33333333-3333-4333-8333-333333333333';
$pairs=[
    'ECONOMIC_PENDING'=>['PAID_DESTINATION_STAGED'],
    'ACADEMIC_PENDING'=>['PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED'],
    'COMMUNICATION_PENDING'=>['PAID_MOODLE_ACKNOWLEDGED'],
    'COMPLETED'=>['PAID_MOODLE_ACKNOWLEDGED'],
    'FAILED'=>[],
];
$phases=['PAID_PREPARED','PAID_PAY_BLOCKED','PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','COMPLETE'];
foreach ($pairs as $status=>$allowed) foreach ($phases as $phase) {
    if (in_array($phase,$allowed,true)) {Renewal::assertPhasePair($status,$phase);$check(true);}
    else $reject(fn()=>Renewal::assertPhasePair($status,$phase));
}
// Candidate-only fixtures. Production capture independently verifies all
// durable records and does not infer a signature from this fixture.
foreach ([false,true] as $scoped) foreach ([0,600] as $surplus) {
    $a=['approved'=>true,'origin_kind'=>'COURSE_CHANGE','actor'=>$actor,'operation_key'=>$key,
        'origin'=>10,'destination'=>20,'amounts'=>['paid'=>3000,'price'=>2400,'fee'=>0],
        'baseline'=>[10=>['idpag'=>101,'before_cents'=>3000],20=>['idpag'=>202,'before_cents'=>0]],
        'parts'=>[$lot=>3000-$surplus],'roots'=>[$lot=>$root],
        'reserve_parts'=>$surplus?[$lot=>$surplus]:[],'requires_invoice_scope'=>$scoped];
    if ($scoped) $a['invoice_scope_proposal']=['manifest_sha256'=>str_repeat('b',64)];
    $unsigned=$a;unset($unsigned['approved']);
    $digest=Binding::digest($a);
    foreach ($pairs as $status=>$allowed) foreach ($allowed as $phase) {
        $packet=['schema'=>'UC071_PAID_RENEWAL_V1','status'=>'INDEPENDENT_RENEWAL_REQUIRED',
            'operation_key'=>$key,'actor'=>$actor,'event'=>$event,'sif_status'=>$status,'preparation_phase'=>$phase,
            'original_approval_sha256'=>$digest,'event_approval_sha256'=>$digest,'paid_renewal_candidate'=>$unsigned];
        Renewal::assertRenewalCandidate($packet,$a);$check(true);
        foreach ([
            ['actor'=>'another'],['operation_key'=>'cc2007:'.str_repeat('c',48)],['approved'=>false],
            ['event'=>$event],['origin'=>11],['destination'=>21],['parts'=>[$lot=>1]],['reserve_parts'=>[$lot=>999]],
            ['roots'=>[$lot=>$event]],['baseline'=>[10=>['idpag'=>999,'before_cents'=>3000]]],
            ['amounts'=>['paid'=>0]],['requires_invoice_scope'=>!$scoped],
        ] as $mutation) $reject(fn()=>Renewal::assertRenewalCandidate($packet,array_replace($a,$mutation)));
        foreach ([
            ['schema'=>'UC071_EVIDENCE_CONTEXT_V1'],['status'=>'REVIEW'],['event'=>null],
            ['event_approval_sha256'=>str_repeat('c',64)],['paid_renewal_candidate'=>[]],
            ['preparation_phase'=>'COMPLETE'],
        ] as $mutation) $reject(fn()=>Renewal::assertRenewalCandidate(array_replace($packet,$mutation),$a));
    }
}

// Marked attempts may be inspected only in explicit paid renewal mode;
// an unmarked or malformed attempt cannot enter that renewal route.
$target=['year'=>2026,'month'=>'12','course'=>'TEST'];
$draft=['expected'=>[3500,0,3000],'fee'=>0,'paid'=>3000,'price'=>3500];
ksort($draft,SORT_STRING);
$input=['target'=>$target,'draft'=>$draft];
$amounts=['price'=>3500,'fee'=>0,'paid'=>3000,'destination_paid'=>3000,'reserved_at_origin'=>0,
    'refund'=>0,'pending'=>500,'excess'=>0,'due'=>500];
$hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$actor,10,101,$input],
    JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
$r=['source_id'=>10,'source_idpag'=>101,'actor'=>$actor,'operation_key'=>$key,'input_hash'=>$hash,
    'reviewed_input'=>json_encode($input,JSON_THROW_ON_ERROR),'reviewed_amounts'=>json_encode($amounts,JSON_THROW_ON_ERROR),
    'sif_attempted_at'=>'2026-12-22 09:00:00'];
$check(Context::intent($r,10,$key,$actor,true)===['input'=>$input,'amounts'=>$amounts]);
$reject(fn()=>Context::intent($r,10,$key,$actor));
foreach ([null,'',false,123] as $invalid)
    $reject(fn()=>Context::intent(array_replace($r,['sif_attempted_at'=>$invalid]),10,$key,$actor,true));
echo "PASS $n UC071 paid-renewal assertions\n";
