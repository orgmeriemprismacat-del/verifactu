<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Service/TransitionalCourseChangeNoticeCompletion.php';
require_once dirname(__DIR__,2).'/intranet/app/IntranetCourseChangeNotice.php';

use Prisma\Sif\Service\TransitionalCourseChangeNoticeCompletion as Terminal;

$event='11111111-1111-4111-8111-111111111111';
$a=str_repeat('a',64);$b=str_repeat('b',64);$c=str_repeat('c',64);
$scope=Terminal::scopeDigest($event,$a,$b,$c);
if ($scope!==IntranetCourseChangeNotice::scopeDigest($event,$a,$b,$c))
    throw new RuntimeException('Scope differs from writer');
$deny=static function(Closure $f):void {
    try {$f();} catch (DomainException) {return;}
    throw new RuntimeException('Expected REVIEW');
};
$tutor=['tutor-origen','resguard-tutor'];$student=['alumne','inscripcions','resguard-alumne'];
foreach ([[],$tutor,$student,[...$tutor,...$student]] as $roles) {
    $progress=[];
    foreach ($roles as $role) $progress[$event.':'.$role]=hash('sha256',$role);
    $row=['event_id'=>$event,'scope_sha256'=>$scope,'manifest'=>$a,'revision'=>count($roles)*2,
        'progress'=>json_encode($progress,JSON_THROW_ON_ERROR)];
    $proof=Terminal::receipt($event,$scope,$row);
    if ($proof['count']!==count($roles)||Terminal::receipt($event,$scope,$row)!==$proof)
        throw new RuntimeException('Terminal receipt replay differs');
    foreach ([
        ['scope_sha256'=>null],['event_id'=>'other'],['revision'=>count($roles)*2+1],
        ['manifest'=>'not-a-digest'],
    ] as $patch) $deny(fn()=>Terminal::receipt($event,$scope,$patch+$row));
    if ($progress) {
        $key=array_key_first($progress);
        foreach (['PENDING','IN_FLIGHT'] as $state)
            $deny(fn()=>Terminal::receipt($event,$scope,['progress'=>json_encode([$key=>$state]+$progress)]+$row));
        $bad=$progress;unset($bad[$key]);$bad[$event.':unexpected']=$a;
        $deny(fn()=>Terminal::receipt($event,$scope,['progress'=>json_encode($bad)]+$row));
    }
}
$deny(fn()=>Terminal::scopeDigest($event,$a,$b,null));
echo "PASS terminal notice receipt candidates\n";
