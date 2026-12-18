<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeAcademicClosure as Closure;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
use Prisma\Sif\Service\TransitionalCourseChangeMoodleCheckpoint as Moodle;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeEventBinding.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeAcademicClosure.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeMoodleCheckpoint.php';
$membership=['membership'=>1,'assignment'=>'2','student'=>'3','course'=>'4',
    'enrol'=>'manual','shortname'=>'student','component'=>'','deleted'=>'0'];
$plan=[['CURRENT','2026A12B',$membership],['OLD','A',array_replace($membership,['membership'=>5,'assignment'=>6,'course'=>7])]];
$source=['ANY'=>'2026','CURS'=>'A','MES'=>'12','Grup'=>'B','usuari'=>'fixture'];
$a=['event'=>'11111111-1111-4111-8111-111111111111','origin'=>11,'destination'=>12,'academic'=>[
    'source_state'=>'1','source_perenne'=>'1','moodle_plan_sha256'=>Closure::digest($plan)]];
$closure=['event'=>$a['event'],'origin'=>11,'destination'=>12,'approval_sha256'=>Binding::digest($a),
    'moodle_plan_sha256'=>Closure::digest($plan)];
$n=0;
$check=static function(bool $ok=true)use(&$n):void{if(!$ok)throw new RuntimeException('Assertion '.($n+1));++$n;};
$reject=static function(callable $fn)use($check):void{try{$fn();}catch(DomainException|JsonException){$check();return;}throw new RuntimeException('Unsafe Moodle proof accepted');};
$receipt=Moodle::receipt($plan);
$check($receipt[0]===['campus'=>'CURRENT','room'=>'2026A12B','membership'=>'1','assignment'=>'2','student'=>'3','course'=>'4']);
Moodle::assertRoomScope($a,$source,$receipt);$check();
$proof=Moodle::checkpoint($a,$closure,$plan,$receipt);$check($proof['rooms']===2);
$job=['phase'=>'PAID_MOODLE_ACKNOWLEDGED','paid_moodle'=>json_encode(array_reverse($proof,true),JSON_THROW_ON_ERROR)];
Moodle::assertStored($job,$proof);$check();
$reject(fn()=>Moodle::receipt([$plan[0],$plan[0]]));
$reject(fn()=>Moodle::receipt([$plan[0],$plan[1],$plan[0]]));
foreach (['membership'=>0,'assignment'=>'01','student'=>1.2,'course'=>'bad','enrol'=>'self','shortname'=>'teacher','component'=>'x','deleted'=>'1'] as $k=>$v){
    $b=$plan;$b[0][2][$k]=$v;$reject(fn()=>Moodle::receipt($b));
}
$b=$plan;$b[0][0]='OTHER';$reject(fn()=>Moodle::receipt($b));
$b=$plan;$b[0][1]='';$reject(fn()=>Moodle::receipt($b));
foreach (['Grup'=>'C','usuari'=>'','CURS'=>'B','MES'=>'11'] as $k=>$v){$b=$source;$b[$k]=$v;$reject(fn()=>Moodle::assertRoomScope($a,$b,$receipt));}
$reject(fn()=>Moodle::assertRoomScope($a,$source,array_reverse($receipt)));
$b=$a;$b['academic']['source_perenne']='0';$reject(fn()=>Moodle::assertRoomScope($b,$source,$receipt));
Moodle::assertRoomScope($b,$source,[$receipt[0]]);$check();
$b=$a;$b['academic']['source_state']='0';$reject(fn()=>Moodle::assertRoomScope($b,$source,[]));
$b['academic']['source_perenne']='0';Moodle::assertRoomScope($b,$source,[]);$check();
foreach (['event'=>'other','origin'=>13,'destination'=>14,'approval_sha256'=>str_repeat('a',64),'moodle_plan_sha256'=>str_repeat('b',64)] as $k=>$v){
    $b=$closure;$b[$k]=$v;$reject(fn()=>Moodle::checkpoint($a,$b,$plan,$receipt));
}
$reject(fn()=>Moodle::checkpoint($a,$closure,$plan,[$receipt[0]]));
$b=$receipt;$b[0]['membership']='9';$reject(fn()=>Moodle::checkpoint($a,$closure,$plan,$b));
$b=$job;$b['phase']='PAID_MOODLE_PENDING';$reject(fn()=>Moodle::assertStored($b,$proof));
$b=$job;$b['paid_moodle']='{}';$reject(fn()=>Moodle::assertStored($b,$proof));
$b=$proof;$b['rooms']=1;$reject(fn()=>Moodle::assertStored($job,$b));
echo "PASS $n Moodle checkpoint assertions\n";
