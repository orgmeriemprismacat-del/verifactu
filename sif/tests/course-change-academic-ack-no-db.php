<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeAcademicAck as Ack;
use Prisma\Sif\Service\TransitionalCourseChangeAcademicClosure as Closure;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeEventBinding.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeAcademicClosure.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeAcademicAck.php';
$a=['event'=>'11111111-1111-4111-8111-111111111111','actor'=>'secretaria','origin'=>11,'destination'=>12,
    'academic'=>['moodle_plan_sha256'=>str_repeat('a',64)]];
$economic=['projection_operation'=>str_repeat('b',64)];
$closure=['event'=>$a['event'],'origin'=>11,'destination'=>12,'approval_sha256'=>Binding::digest($a),
    'checkpoint_sha256'=>Closure::digest($economic)];
$moodle=['event'=>$a['event'],'closure_sha256'=>Closure::digest($closure),'moodle_plan_sha256'=>$a['academic']['moodle_plan_sha256'],'rooms'=>2];
$v=['status'=>'PAID_MOODLE_ACKNOWLEDGED','academic_handoff_reused'=>true,'web_close_reused'=>true,
    'moodle_ack_reused'=>true,'moodle_checkpoint'=>$moodle,'academic_checkpoint'=>$economic];
$n=0;
$check=static function(bool $ok=true)use(&$n):void{if(!$ok)throw new RuntimeException('Assertion '.($n+1));++$n;};
$reject=static function(callable $fn)use($check):void{try{$fn();}catch(DomainException|JsonException){$check();return;}throw new RuntimeException('Unsafe academic ACK accepted');};
$d=Ack::details($a,$v,$closure,$moodle);
$check($d['target_enrollment_id']===12&&$d['economic_checkpoint_sha256']===Closure::digest($economic));
$check($d['web_closure_sha256']===Closure::digest($closure)&&$d['moodle_ack_sha256']===Closure::digest($moodle));
$phase=['PHASE'=>'ACADEMIC','RESULT'=>'COMPLETED','ACTOR_ID'=>'secretaria','DETAILS_JSON'=>json_encode(array_reverse($d,true),JSON_THROW_ON_ERROR)];
Ack::assertPhase($phase,$d,'secretaria');$check();
foreach (['status'=>'PAID_MOODLE_PENDING','academic_handoff_reused'=>false,'web_close_reused'=>false,
    'moodle_ack_reused'=>false,'moodle_checkpoint'=>[],'academic_checkpoint'=>[]] as $k=>$value){
    $b=$v;$b[$k]=$value;$reject(fn()=>Ack::details($a,$b,$closure,$moodle));
}
foreach (['event'=>'other','origin'=>13,'destination'=>14,'approval_sha256'=>str_repeat('c',64),'checkpoint_sha256'=>str_repeat('d',64)] as $k=>$value){
    $b=$closure;$b[$k]=$value;$m=$moodle;$m['closure_sha256']=Closure::digest($b);$w=$v;$w['moodle_checkpoint']=$m;
    $reject(fn()=>Ack::details($a,$w,$b,$m));
}
foreach (['event'=>'other','closure_sha256'=>str_repeat('e',64),'moodle_plan_sha256'=>str_repeat('f',64),'rooms'=>-1] as $k=>$value){
    $b=$moodle;$b[$k]=$value;$w=$v;$w['moodle_checkpoint']=$b;$reject(fn()=>Ack::details($a,$w,$closure,$b));
}
$b=$moodle;$b['rooms']=3;$w=$v;$w['moodle_checkpoint']=$b;$reject(fn()=>Ack::details($a,$w,$closure,$b));
foreach (['PHASE'=>'ECONOMIC','RESULT'=>'PENDING','ACTOR_ID'=>'other','DETAILS_JSON'=>'{'] as $k=>$value){
    $b=$phase;$b[$k]=$value;$reject(fn()=>Ack::assertPhase($b,$d,'secretaria'));
}
foreach (array_keys($d) as $k){$b=$d;$b[$k]='changed';$reject(fn()=>Ack::assertPhase($phase,$b,'secretaria'));}
echo "PASS $n academic ACK assertions\n";
