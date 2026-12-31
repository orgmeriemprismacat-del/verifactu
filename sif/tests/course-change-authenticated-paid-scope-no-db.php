<?php
declare(strict_types=1);
// Pure scope validation, no DB, key, credential or effect.
require_once dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\TransitionalCourseChangeApprovedRuntime as Runtime;
$key='cc2007:'.str_repeat('a',48);$hash=str_repeat('b',64);
$request=['origin'=>71,'operation_key'=>$key,'input_hash'=>$hash];
$actor=['actor_id'=>'fixture','roles'=>['SECRETARIA']];
$approval=['origin'=>71,'operation_key'=>$key,'request_input_hash'=>$hash,'actor'=>'fixture',
    'actor_role'=>'SECRETARIA','amounts'=>['paid'=>1000]];
Runtime::assertAuthenticatedPaidScope($approval,$request,$actor);
$refuse=static function(array $a,array $r,array $u):void {
    try { Runtime::assertAuthenticatedPaidScope($a,$r,$u); }
    catch (DomainException) { return; }
    throw new RuntimeException('Scope mismatch accepted');
};
foreach (['origin'=>72,'request_input_hash'=>str_repeat('c',64),'actor'=>'other',
    'actor_role'=>'PAYMENT_CHANNEL','operation_key'=>'cc2007:'.str_repeat('d',48),'amounts'=>['paid'=>0]] as $field=>$value) {
    $refuse(array_replace($approval,[$field=>$value]),$request,$actor);
}
$refuse($approval+['fiscal_issue_plan'=>[]],$request,$actor);
$refuse($approval,$request,['actor_id'=>'fixture','roles'=>['PAYMENT_CHANNEL']]);
echo "PASS authenticated paid scope rejection (no DB)\n";
