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
    'approved'=>true,'fiscal_resolved'=>true,'requires_invoice_scope'=>false,'consent'=>false,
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
$b['consent']=false;$reject($b);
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
echo "PASS $n course-change handoff assertions\n";
