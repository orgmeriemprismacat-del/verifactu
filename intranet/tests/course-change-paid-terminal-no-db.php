<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseChangePaidTerminal.php';
require_once dirname(__DIR__,2).'/sif/src/Service/TransitionalCourseChangeNoticeCompletion.php';
require_once dirname(__DIR__,2).'/sif/src/Service/TransitionalCourseChangeAcademicClosure.php';
require_once dirname(__DIR__,2).'/sif/src/Service/TransitionalCourseChangeEventBinding.php';

use Prisma\Sif\Service\TransitionalCourseChangeNoticeCompletion as Close;
use Prisma\Sif\Service\TransitionalCourseChangeAcademicClosure as Academic;
use IntranetCourseChangePaidTerminal as Terminal;

$event='11111111-1111-4111-8111-111111111111';
$a=str_repeat('a',64);$b=str_repeat('b',64);$c=str_repeat('c',64);$d=str_repeat('d',64);
$request=['actor'=>'secretaria','operation_key'=>'cc2007:'.str_repeat('e',48),
    'input_hash'=>$d,'source_id'=>'11','source_idpag'=>'101'];
$closure=['event'=>$event,'origin'=>11,'destination'=>12,'request_hash'=>$d,
    'approval_sha256'=>$a,'checkpoint_sha256'=>$b,'moodle_plan_sha256'=>$c];
$moodle=['event'=>$event,'closure_sha256'=>Academic::digest($closure),'moodle_plan_sha256'=>$c,
    'receipt_sha256'=>$d,'rooms'=>0];
$job=['phase'=>'COMPLETE','actor'=>'secretaria','target_id'=>'12','old_idpag'=>'101','new_idpag'=>'102',
    'request_hash'=>$d,'paid_academic'=>json_encode($closure,JSON_THROW_ON_ERROR),
    'paid_moodle'=>json_encode($moodle,JSON_THROW_ON_ERROR)];
$academic=['target_enrollment_id'=>12,'approval_sha256'=>$a,'economic_checkpoint_sha256'=>$b,
    'web_closure_sha256'=>Academic::digest($closure),'moodle_ack_sha256'=>Academic::digest($moodle)];
$scope=Close::scopeDigest($event,$a,$b,$c);
$n=0;
foreach ([[],['tutor-origen','resguard-tutor'],['alumne','inscripcions','resguard-alumne'],
    ['tutor-origen','resguard-tutor','alumne','inscripcions','resguard-alumne']] as $roles) {
    $progress=[];
    foreach ($roles as $role) $progress[$event.':'.$role]=hash('sha256',$role);
    $row=['event_id'=>$event,'scope_sha256'=>$scope,'manifest'=>$a,'revision'=>2*count($progress),
        'progress'=>json_encode($progress,JSON_THROW_ON_ERROR)];
    $proof=Close::receipt($event,$scope,$row);
    if ($proof!==IntranetCourseChangeNotice::terminalReceipt($event,$scope,$row))
        throw new RuntimeException('Cross owner proof differs');
    $ack=['schema'=>'UC071_PAID_TERMINAL_WEB_V1','event'=>$event,'operation_key'=>$request['operation_key'],
        'actor'=>'secretaria','request_input_hash'=>$d,'origin'=>11,'destination'=>12,'origin_idpag'=>101,'destination_idpag'=>102,
        'projection_sha256'=>$b,'notice_data_sha256'=>$c,'proof'=>$proof+['academic_ack_sha256'=>Academic::digest($academic)]];
    $zeroJob=['paid_preparation'=>json_encode(['scope'=>['schema'=>'UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1']],JSON_THROW_ON_ERROR)]+$job;
    $zeroAck=['schema'=>'UC071_UNPAID_FISCAL_TERMINAL_WEB_V1']+$ack;
    if (!Terminal::verified($request,$zeroJob,$zeroAck,$row)) throw new RuntimeException('Zero fiscal terminal rejected');++$n;
    if (Terminal::verified($request,$zeroJob,$ack,$row)||Terminal::verified($request,$job,$zeroAck,$row))
        throw new RuntimeException('Wrong terminal subtype accepted');++$n;
    if (!Terminal::verified($request,$job,$ack,$row)) throw new RuntimeException('Terminal evidence rejected');++$n;
    foreach (['actor'=>'other','destination_idpag'=>101,'operation_key'=>'other','request_input_hash'=>$a,
        'notice_data_sha256'=>$a,'proof'=>[]] as $k=>$replacement) {
        if (Terminal::verified($request,$job,[$k=>$replacement]+$ack,$row)) throw new RuntimeException('Wrong terminal evidence accepted');++$n;
    }
    foreach (['phase'=>'PAID_MOODLE_ACKNOWLEDGED','paid_moodle'=>'{}','paid_academic'=>'{}'] as $k=>$replacement) {
        if (Terminal::verified($request,[$k=>$replacement]+$job,$ack,$row)) throw new RuntimeException('Wrong academic evidence accepted');++$n;
    }
    if (Terminal::verified($request,$job,$ack,['revision'=>1]+$row)) throw new RuntimeException('Incomplete receipt accepted');++$n;
}
echo "PASS $n paid terminal projection assertions\n";
