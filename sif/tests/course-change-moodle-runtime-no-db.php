<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/TransitionalCourseChangeMoodleCheckpoint.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeMoodleRuntime.php';

use Prisma\Sif\Service\TransitionalCourseChangeMoodleRuntime as Runtime;
$old=getenv('SIF_ENV');putenv('SIF_ENV=development');
try {
    $expected=['membership'=>11,'assignment'=>12,'student'=>13,'course'=>14,
        'enrol'=>'manual','shortname'=>'student','component'=>'','deleted'=>0];
    $actual=array_map('strval',$expected);
    if (!Runtime::sameMembership('CURRENT','ROOM',$actual,$expected))
        throw new RuntimeException('Numeric PDO/mysqli representation mismatch');
    foreach (['membership'=>'19','assignment'=>'42','student'=>'99','course'=>'15','component'=>'other',
        'enrol'=>'self','shortname'=>'teacher','deleted'=>'1'] as $k=>$v) {
        if (Runtime::sameMembership('CURRENT','ROOM',[$k=>$v]+$actual,$expected))
            throw new RuntimeException('Changed Moodle identity accepted');
    }
    if (Runtime::finish([],'',false)!==[]||Runtime::finish([],'',true)!==[])
        throw new RuntimeException('Empty plan should not connect or write');
    putenv('SIF_ENV=production');$blocked=false;
    try{Runtime::finish([],'',true);}catch(DomainException){$blocked=true;}
    if (!$blocked)throw new RuntimeException('Production accepted');
} finally {putenv($old===false?'SIF_ENV':'SIF_ENV='.$old);}
echo "PASS Moodle runtime exact-plan/no-access contract\n";
