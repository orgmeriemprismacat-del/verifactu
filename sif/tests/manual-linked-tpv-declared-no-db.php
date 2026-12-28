<?php
declare(strict_types=1);
require __DIR__.'/../src/Service/ManualLinkedSettlementPolicy.php';
require __DIR__.'/../src/Service/ManualWorkspaceTpvRecovery.php';
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as Policy;
use Prisma\Sif\Service\ManualWorkspaceTpvRecovery as Recovery;
function check(bool $valid):void { if(!$valid)throw new RuntimeException('Assertion failed'); }
$base=['mode'=>'TPV','reference'=>'1234ABCD'];
check(Policy::request($base)===$base);
$request=Policy::request($base+['date'=>'2020-12-28','amount'=>'60']);
check($request['amount']==='60.00');
foreach([['date'=>'2020-12-28'],['amount'=>'60'],['date'=>null,'amount'=>'60'],['date'=>'2020-02-31','amount'=>'60'],['date'=>'2020-12-28','amount'=>'0'],['date'=>'2020-12-28','amount'=>'60.001']] as $bad){
    $rejected=false;try{Policy::request($base+$bad);}catch(DomainException){$rejected=true;}check($rejected);
}
check(Recovery::matchesDeclaredAmount($request,['amount'=>'60.00']));
check(!Recovery::matchesDeclaredAmount($request,['amount'=>'61.00']));
check(!Recovery::matchesDeclaredAmount($request,[]));
check(Recovery::matchesDeclaredAmount($base,[]));
echo "PASS declared TPV validation and confirmed amount gate\n";
