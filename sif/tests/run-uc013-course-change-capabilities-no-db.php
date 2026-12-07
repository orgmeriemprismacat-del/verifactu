<?php
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\UsocCourseChangeCapabilities;
$actor=['actor_id'=>'operator','roles'=>['ADMIN']];
$config=['usoc'=>['course_change_execution_enabled'=>true,'course_change_write_roles'=>['ADMIN'],'aeat_exemption_reason'=>'E1'],
    'rectification'=>['enabled'=>true,'write_roles'=>['ADMIN']],'fiscal_correction'=>['policy_version'=>'synthetic-policy']];
$ready=['state'=>'REQUESTED','phase'=>'LEGACY_COMPLETED']; $passed=0;
$check=static function(bool $value)use(&$passed):void{if(!$value)throw new RuntimeException('Capability contract failed');++$passed;};
$result=UsocCourseChangeCapabilities::forActor($actor,$config,$ready);$check($result['submit_fiscal_execution']===true);
foreach ([['REQUESTED','REQUESTED'],['REQUESTED','DESTINATION_RESERVED'],['REQUESTED','FISCAL_EXECUTING'],['REVIEW_REQUIRED','LEGACY_COMPLETED'],['COMPLETED','COMPLETED']] as [$state,$phase]) {
 $r=UsocCourseChangeCapabilities::forActor($actor,$config,['state'=>$state,'phase'=>$phase]);$check($r===['fiscal_proposal'=>false,'approve_fiscal'=>false,'submit_fiscal_execution'=>false]);
}
foreach (['usoc_off','usoc_role','uc005_off','uc005_role','policy','qualification','actor'] as $case) {
 $c=$config;$a=$actor;
 switch($case){case 'usoc_off':$c['usoc']['course_change_execution_enabled']=false;break;case 'usoc_role':$c['usoc']['course_change_write_roles']=['OTHER'];break;
 case 'uc005_off':$c['rectification']['enabled']=false;break;case 'uc005_role':$c['rectification']['write_roles']=['OTHER'];break;
 case 'policy':$c['fiscal_correction']['policy_version']='';break;case 'qualification':$c['usoc']['aeat_exemption_reason']='';break;case 'actor':$a['actor_id']='';break;}
 $r=UsocCourseChangeCapabilities::forActor($a,$c,$ready);$check($r['submit_fiscal_execution']===false && $r['fiscal_proposal']===true);
}
echo "UC013 fiscal capabilities: $passed PASS / 0 FAIL; no database or fiscal approval\n";
