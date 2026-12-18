<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeFunds as Funds;

// Joint-branch test: load the actual FAC044 policy, never a substitute.
require_once __DIR__.'/../src/Service/PendingRefundCourseChange.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeFunds.php';

$event='11111111-1111-4111-8111-111111111111';
$lot='22222222-2222-4222-8222-222222222222';
$lot2='33333333-3333-4333-8333-333333333333';
$root='44444444-4444-4444-8444-444444444444';
$root2='55555555-5555-4555-8555-555555555555';
$a=['event'=>$event,'actor'=>'secretaria','origin'=>11,'destination'=>12,'origin_kind'=>'COURSE_CHANGE',
    'approved'=>true,'fiscal_resolved'=>true,'requires_invoice_scope'=>false,
    'amounts'=>['price'=>5000,'fee'=>0,'paid'=>5000,'due'=>0,'refund'=>0,'treatment'=>''],
    'parts'=>[$lot=>3000,$lot2=>2000],'roots'=>[$lot=>$root,$lot2=>$root2],
    'baseline'=>[11=>['idpag'=>101,'before_cents'=>5000],12=>['idpag'=>102,'before_cents'=>0]],
    'operation_key'=>'existing-course-change-event','uuid_operation'=>$event];
$n=0;
$check=static function(bool $ok) use (&$n):void {
    if (!$ok) throw new RuntimeException('Assertion failed: '.($n+1));
    ++$n;
};
$run=static fn(array $p):array=>Funds::approvedTransfer($p,$event,'secretaria',11,12);
$reject=static function(array $p) use ($run,$check):void {
    try { $run($p); } catch (DomainException) { $check(true); return; }
    throw new RuntimeException('Unsafe handoff accepted');
};
$p=$run($a);
$check($p['input']['amount']==='50.00');
$check($p['input']['idempotency_key']===$a['operation_key']);
$check($p['input']['source_enrollment_id']===11 && $p['input']['target_enrollment_id']===12);
$check($p['parts']===$a['parts'] && $p['roots']===$a['roots']);
$check($p['baseline']===$a['baseline']);
$b=$a;$b['amounts']['price']=7000;$b['amounts']['due']=2000;
$check($run($b)['input']['amount']==='50.00');
$b=$a;$b['amounts']['price']=4000;$b['amounts']['due']=-1000;$b['amounts']['treatment']='reserva';$b['consent']=true;
$check($run($b)['input']['amount']==='50.00');
$expected=$run($b);
foreach ([false,null,'legacy',1,[]] as $legacyConsent) {
    $b['consent']=$legacyConsent;$check($run($b)===$expected);
}
unset($b['consent']);$check($run($b)===$expected);
$b['consent']=true;$b['amounts']['treatment']='decisio-pendent';$reject($b);
$b['amounts']['treatment']='devolucio-total';$b['amounts']['refund']=1000;$reject($b);
$b['amounts']['treatment']='devolucio-parcial';$b['amounts']['refund']=500;$reject($b);
foreach (['approved'=>false,'fiscal_resolved'=>false,'requires_invoice_scope'=>true,
    'origin_kind'=>'MASS_CANCELLATION','actor'=>'other','destination'=>13,
    'event'=>$root,'operation_key'=>'','uuid_operation'=>'invalid'] as $k=>$v) {
    $b=$a;$b[$k]=$v;$reject($b);
}
$b=$a;unset($b['roots'][$lot]);$reject($b);
$b=$a;$b['parts'][$lot]=2999;$reject($b);
$b=$a;$b['parts'][$lot]=3001;$reject($b);
$b=$a;$b['baseline'][12]['idpag']=101;$reject($b);
$b=$a;$b['baseline'][11]['before_cents']=4999;$reject($b);
$b=$a;$b['baseline'][12]['before_cents']=1;$reject($b);
$b=$a;$b['amounts']['fee']=100;$b['amounts']['due']=100;$reject($b);
$b=$a;$b['amounts']['paid']=0;$b['amounts']['due']=5000;$reject($b);
// Paid 50, new price 40. An undecided/total return leaves 10 at
// origin; a partial return leaves 5 and moves the agreed excess too.
$case='66666666-6666-4666-8666-666666666666';
$base=$a;
$base['case_id']=$case;$base['actor_name']='Secretaria';
$base['display']=[];$base['grants']=[['actor_id'=>'secretaria','manage'=>true,'decide'=>true]];
$base['amounts']['price']=4000;$base['amounts']['due']=-1000;
$base['amounts']['treatment']='decisio-pendent';
$base['parts']=[$lot=>3000,$lot2=>1000];
$base['reserve_parts']=[$lot2=>1000];
$partition=static fn(array $p):array=>Funds::approvedPartition($p,$event,'secretaria',11,12);
$rejectPartition=static function(array $p) use ($partition,$check):void {
    try { $partition($p); } catch (DomainException) { $check(true); return; }
    throw new RuntimeException('Unsafe partition accepted');
};
$p=$partition($base);
$check($p['input']['amount']==='40.00');
$check($p['reserve_parts']===[$lot2=>1000] && $p['decision']===true);
$b=$base;$b['amounts']['treatment']='devolucio-total';$b['amounts']['refund']=1000;
$check($partition($b)['decision']===false);
$b=$base;$b['amounts']['treatment']='devolucio-parcial';$b['amounts']['refund']=500;
$b['consent']=true;$b['parts'][$lot2]=1500;$b['reserve_parts'][$lot2]=500;
$check($partition($b)['input']['amount']==='45.00');
$expected=$partition($b);
$check($expected['reserve_parts']===[$lot2=>500]);
foreach ([false,null,'legacy',1,[]] as $legacyConsent) {
    $b['consent']=$legacyConsent;$check($partition($b)===$expected);
}
unset($b['consent']);$check($partition($b)===$expected);
$b=$base;$b['parts'][$lot2]=2000;$rejectPartition($b);
$b=$base;$b['reserve_parts']=[];$rejectPartition($b);
$b=$base;$b['reserve_parts'][$lot2]=999;$rejectPartition($b);
$b=$base;unset($b['case_id']);$rejectPartition($b);
$b=$base;$b['grants']=[];$rejectPartition($b);
$b=$base;$b['reserve_parts']=null;$rejectPartition($b);
$b=$base;$b['requires_invoice_scope']=true;$rejectPartition($b);
$reject($base); // the full transfer entry cannot bypass the reserve path

$source=['ledger_cents'=>5000,'web_cents'=>5000,
    'eligible_lots'=>[$lot=>3000,$lot2=>2000],
    'receipt_roots_by_lot'=>[$lot=>$root,$lot2=>$root2]];
$view=['status'=>'CALCULATED','reserved_cents'=>0,'available_cents'=>5000,
    'available_by_lot'=>[$lot=>3000,$lot2=>2000]];
Funds::assertSurplusPartition($p,$source,$view);$check(true);
$rejectLots=static function(array $p,array $s,array $v) use ($check):void {
    try { Funds::assertSurplusPartition($p,$s,$v); } catch (DomainException) { $check(true); return; }
    throw new RuntimeException('Unsafe lot partition accepted');
};
$b=$base;$b['reserve_parts']=[$lot=>1000];$rejectLots($partition($b),$source,$view);
$b=$source;$b['receipt_roots_by_lot'][$lot2]=$root;$rejectLots($p,$b,$view);
$b=$view;$b['reserved_cents']=100;$rejectLots($p,$source,$b);
$b=$view;$b['available_cents']=4900;$rejectLots($p,$source,$b);
$b=$view;$b['available_by_lot'][$lot2]=1999;$rejectLots($p,$source,$b);
$b=$source;$b['web_cents']=4999;$rejectLots($p,$b,$view);
$b=$source;$b['eligible_lots'][$case]=1;$rejectLots($p,$b,$view);
$b=$view;$b['status']='REVIEW';$rejectLots($p,$source,$b);
// Recovery binds the canonical shared projection to the original approved
// partition, not just its hash or the current WEB value.
require_once __DIR__.'/../src/Service/TransitionalEnrollmentPaymentProjection.php';
$projectionClass=\Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection::class;
$effect=[['movement_uuid'=>$event,'origin'=>11,'destination'=>12,'cents'=>4000]];
$plan=$projectionClass::plan('TRANSFER',$effect,$p['baseline']);
$check(Funds::assertRecoveryPlan($p,$plan)===$plan);
$rejectRecovery=static function(array $partition,array $projection) use ($check):void {
    try { Funds::assertRecoveryPlan($partition,$projection); }
    catch (DomainException) { $check(true); return; }
    throw new RuntimeException('Unsafe recovery accepted');
};
$wrong=$effect;$wrong[0]['cents']=5000;
$rejectRecovery($p,$projectionClass::plan('TRANSFER',$wrong,$p['baseline']));
$wrong=$effect;$wrong[0]['cents']=3999;
$rejectRecovery($p,$projectionClass::plan('TRANSFER',$wrong,$p['baseline']));
$wrongBase=$p['baseline'];$wrongBase[11]['idpag']=103;
$rejectRecovery($p,$projectionClass::plan('TRANSFER',$effect,$wrongBase));
$wrongBase=$p['baseline'];$wrongBase[12]['before_cents']=100;
$rejectRecovery($p,$projectionClass::plan('TRANSFER',$effect,$wrongBase));
$wrong=$plan;$wrong['sha256']=str_repeat('0',64);
$rejectRecovery($p,$wrong);
$wrong=$effect;$wrong[0]['destination']=13;
$wrongBase=[11=>$p['baseline'][11],13=>$p['baseline'][12]];
$rejectRecovery($p,$projectionClass::plan('TRANSFER',$wrong,$wrongBase));
$wrong=[['movement_uuid'=>$event,'origin'=>11,'destination'=>null,'cents'=>4000]];
$rejectRecovery($p,$projectionClass::plan('REFUND',$wrong,[11=>$p['baseline'][11]],str_repeat('a',64)));
$wrong=$effect;$wrong[0]['origin']=12;$wrong[0]['destination']=11;
$wrongBase=[11=>$p['baseline'][12],12=>$p['baseline'][11]];
$rejectRecovery($p,$projectionClass::plan('TRANSFER',$wrong,$wrongBase));
// Before WEB projection the original FAC044 reservation must still exist.
$check(Funds::assertRecoveryReservations(['reserve_parts'=>[]],null,null,[],[])===null);
$reserved=[$lot=>1000,$lot2=>500];
$rp=['reserve_parts'=>$reserved];
$proof=['case_id'=>$case,'version'=>1,'lots'=>$reserved,'reserved_cents'=>1500];
$check(Funds::assertRecoveryReservations($rp,$case,$proof,array_reverse($reserved,true),[])===$case);
$rejectReservations=static function(array $p,?string $id,?array $proof,array $from,array $to) use ($check):void {
    try { Funds::assertRecoveryReservations($p,$id,$proof,$from,$to); }
    catch (DomainException) { $check(true);return; }
    throw new RuntimeException('Unsafe recovery reservation accepted');
};
$rejectReservations([],null,null,[],[]);
$rejectReservations(['reserve_parts'=>[]],null,null,[$lot=>1],[]);
$rejectReservations(['reserve_parts'=>[]],null,null,[],[$lot=>1]);
$rejectReservations(['reserve_parts'=>[]],null,$proof,[],[]);
$rejectReservations($rp,$case,null,$reserved,[]);
$rejectReservations($rp,null,$proof,$reserved,[]);
$rejectReservations($rp,$case,$proof,[],[]);
$rejectReservations($rp,$case,$proof,[$lot=>500,$lot2=>1000],[]);
$rejectReservations($rp,$case,$proof,$reserved,[$lot2=>1]);
foreach (['case_id'=>$event,'version'=>2,'lots'=>[$lot=>1500],'reserved_cents'=>1499] as $field=>$value) {
    $changed=$proof;$changed[$field]=$value;
    $rejectReservations($rp,$case,$changed,$reserved,[]);
}
// Legacy consent metadata must not change the durable operation identity
// or the approved partition used to recover the existing projection.
foreach ([true,false,null] as $legacyConsent) {
    $retry=$base;$retry['consent']=$legacyConsent;
    $retryPartition=$partition($retry);
    $check($retryPartition===$p);
    $check($retryPartition['input']['idempotency_key']===$base['operation_key']);
    $check(Funds::assertRecoveryPlan($retryPartition,$plan)===$plan);
}
$retry=$base;unset($retry['consent']);
$check($partition($retry)===$p);
$check(Funds::assertRecoveryPlan($partition($retry),$plan)===$plan);
// Consent metadata cannot authorize a different receipt root or an
// unavailable lot, even when the approved partition itself is unchanged.
foreach ([true,false,null] as $legacyConsent) {
    $retry=$base;$retry['consent']=$legacyConsent;
    $retryPartition=$partition($retry);
    $wrongSource=$source;$wrongSource['receipt_roots_by_lot'][$lot2]=$root;
    $rejectLots($retryPartition,$wrongSource,$view);
    $wrongView=$view;$wrongView['available_by_lot'][$lot2]=1999;
    $rejectLots($retryPartition,$source,$wrongView);
    $wrongApproval=$retry;$wrongApproval['grants']=[];
    $rejectPartition($wrongApproval);
}
echo "PASS $n course-change handoff assertions\n";
