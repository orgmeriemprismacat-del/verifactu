<?php
declare(strict_types=1);
require_once __DIR__.'/../app/PendingRefundCourseLabels.php';
$n=0;
function check(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('Assertion '.($n+1));++$n;}
$case=['course'=>'2027IA01','course_code'=>'2027IA01','enrollment_ids'=>[1],'manage'=>false,'origin'=>'Prova DEV'];
check(PendingRefundCourseLabels::lookupCode($case)==='2027IA01');
check(PendingRefundCourseLabels::lookupCode(array_replace($case,['course'=>'Nom desat']))===null);
check(PendingRefundCourseLabels::lookupCode(array_replace($case,['cancelled_edition'=>'2027:02:IA']))===null);
check(PendingRefundCourseLabels::lookupCode(array_replace($case,['cancelled_edition'=>'2027:01:IA']))==='2027IA01');
check(PendingRefundCourseLabels::lookupCode(array_replace($case,['course_code'=>'UNALLOCATED']))===null);
check(PendingRefundCourseLabels::lookupCode($case+['unallocated_receipt'=>true])===null);
$calls=0;
$res=PendingRefundCourseLabels::titles([$case,$case],function($ids,$legacy)use(&$calls){
    ++$calls;check(!$legacy&&$ids===['2027IA01']);
    return [['ID_CURS'=>'2027IA01','NOM_CURS'=>'Nom de la mateixa edició']];
});
check($calls===1);
check($res[0]['course_display_name']==='Nom de la mateixa edició'&&$res[1]['course_display_name']==='Nom de la mateixa edició');
check($res[0]['course']===$case['course']&&$res[0]['manage']===false);
$res=PendingRefundCourseLabels::titles([$case],fn($ids,$legacy)=>$legacy?
    [['ID_CURS'=>'2027IA01A','NOM_CURS'=>'Nom històric']]:[]);
check($res[0]['course_display_name']==='Nom històric');
$res=PendingRefundCourseLabels::titles([$case],fn($ids,$legacy)=>$legacy?[]:[
    ['ID_CURS'=>'2027IA01','NOM_CURS'=>'A'],['ID_CURS'=>'2027IA01','NOM_CURS'=>'B']]);
check($res===[$case]);
$res=PendingRefundCourseLabels::titles([$case],fn($ids,$legacy)=>[['ID_CURS'=>'2027IA02','NOM_CURS'=>'Altra edició']]);
check($res===[$case]);
echo "PASS $n course-label assertions\n";
