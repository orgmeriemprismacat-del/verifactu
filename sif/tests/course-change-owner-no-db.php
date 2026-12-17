<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeOwner as Owner;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeOwner.php';
$n=0;
$check=static function(bool $ok) use (&$n):void {
    if (!$ok) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
foreach (['NEW','RECOVER','ACADEMIC','CLOSE_WEB','FINISH_MOODLE','ACK_ACADEMIC','OTHER'] as $mode) {
    foreach ([false,true] as $event) foreach ([false,true] as $anchor) {
        $expected=($mode==='NEW'&&!$event&&!$anchor)||(in_array($mode,['RECOVER','ACADEMIC','CLOSE_WEB','FINISH_MOODLE','ACK_ACADEMIC'],true)&&$event&&$anchor);
        try { Owner::assertDisposition($mode,$event,$anchor);$accepted=true; }
        catch (DomainException) { $accepted=false; }
        $check($accepted===$expected);
    }
}
$plan=Owner::lockPlan(12,11);
$check($plan===Owner::lockPlan(11,12));
$check(count($plan)===6);
$check($plan[0]===['sif','SIF.CURS.'.substr(hash('sha256','11'),0,40)]);
$check($plan[1]===['sif','SIF.CURS.'.substr(hash('sha256','12'),0,40)]);
$check($plan[2]===['sif','sif:uc014:course:11']);
$check($plan[3]===['sif','sif:uc014:course:12']);
$check($plan[4]===['web','intra-cancel-2008:11']);
$check($plan[5]===['web','intra-cancel-2008:12']);
foreach ([[0,12],[11,-1],[11,11],[11,2147483648]] as [$o,$d]) {
    try { Owner::lockPlan($o,$d);$accepted=true; } catch (DomainException) { $accepted=false; }
    $check(!$accepted);
}
echo "PASS $n course-change owner assertions\n";
