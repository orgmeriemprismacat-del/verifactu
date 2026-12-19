<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeNoticeCompletion as Close;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeNoticeCompletion.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeAcademicClosure.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeEventBinding.php';
require_once dirname(__DIR__,2).'/intranet/app/IntranetCourseChangeNotice.php';

$event='11111111-1111-4111-8111-111111111111';
$a=str_repeat('a',64);$b=str_repeat('b',64);$c=str_repeat('c',64);
$scope=Close::scopeDigest($event,$a,$b,$c);
if ($scope!==IntranetCourseChangeNotice::scopeDigest($event,$a,$b,$c)) throw new RuntimeException('Scope differs');
$sets=[[],['tutor-origen','resguard-tutor'],['alumne','inscripcions','resguard-alumne'],
    ['tutor-origen','resguard-tutor','alumne','inscripcions','resguard-alumne']];
$n=0;
$reject=static function(callable $f)use(&$n):void{
    try{$f();}catch(DomainException|JsonException){++$n;return;}
    throw new RuntimeException('Unsafe terminal notice accepted');
};
foreach ($sets as $roles) {
    $progress=[];
    foreach ($roles as $role) $progress[$event.':'.$role]=hash('sha256',$role);
    $row=['event_id'=>$event,'scope_sha256'=>$scope,'manifest'=>$a,'revision'=>2*count($progress),
        'progress'=>json_encode($progress,JSON_THROW_ON_ERROR)];
    if (!Close::acceptedCandidate($event,$row)||Close::acceptedCandidate($event,null)
        ||Close::acceptedCandidate($event,['revision'=>-1]+$row)) throw new RuntimeException('Candidate routing differs');
    $skip=!in_array('alumne',$roles,true);
    Close::assertSelection($event,'1',$skip,$progress);++$n;
    $reject(fn()=>Close::assertSelection($event,'1',!$skip,$progress));
    if (in_array('tutor-origen',$roles,true)) $reject(fn()=>Close::assertSelection($event,'0',$skip,$progress));
    else Close::assertSelection($event,'0',$skip,$progress);
    $proof=Close::receipt($event,$scope,$row);
    if ($proof['count']!==count($roles)||$proof['transport_status']!==($roles?'TRANSPORT_ACCEPTED':'NO_NOTICES'))
        throw new RuntimeException('Unexpected receipt');
    $details=$proof+['academic_ack_sha256'=>$c];
    $phase=['PHASE'=>'COMMUNICATIONS','RESULT'=>'COMPLETED','ACTOR_ID'=>'secretaria',
        'DETAILS_JSON'=>json_encode(array_reverse($details,true),JSON_THROW_ON_ERROR)];
    Close::assertTerminal($phase,$details,'secretaria');++$n;
    foreach (['event_id'=>'different','scope_sha256'=>null,'manifest'=>'bad','revision'=>2*count($progress)+1,'progress'=>'{'] as $k=>$v)
        $reject(fn()=>Close::receipt($event,$scope,[$k=>$v]+$row));
    $reject(fn()=>Close::assertTerminal(['RESULT'=>'PENDING']+$phase,$details,'secretaria'));
    $reject(fn()=>Close::assertTerminal($phase,['academic_ack_sha256'=>$b]+$details,'secretaria'));
    if ($progress) {
        $k=array_key_first($progress);
        foreach (['IN_FLIGHT','PENDING','invalid'] as $state) {
            $patch=[$k=>$state]+$progress;
            $reject(fn()=>Close::receipt($event,$scope,['progress'=>json_encode($patch,JSON_THROW_ON_ERROR)]+$row));
        }
        $patch=[$event.':foreign'=>$progress[$k]]+array_diff_key($progress,[$k=>true]);
        $reject(fn()=>Close::receipt($event,$scope,['progress'=>json_encode($patch,JSON_THROW_ON_ERROR)]+$row));
    }
}
echo "PASS $n notice terminal scope/receipt checks\n";
