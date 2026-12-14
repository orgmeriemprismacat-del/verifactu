<?php
declare(strict_types=1);
require __DIR__.'/../app/CourseClosingRead.php';
function check(bool $value):void { if(!$value) throw new RuntimeException('Assertion failed'); }
check(CourseClosingRead::allows(['2'],'1|2|'));
check(!CourseClosingRead::allows(['2'],'12|'));
check(!CourseClosingRead::allows(['2'],'2|bad'));
check(!CourseClosingRead::allows(['2'],''));
$q=['any'=>'2026','mes'=>'12','hores'=>'Tots','orderBy'=>'title','asc'=>'0'];
check(CourseClosingRead::filters($q,true)===['2026','12','Tots','title','0',1]);
foreach (['orderBy'=>'bad','asc'=>'2','any'=>['2026'],'page'=>'0','hores'=>'-1'] as $k=>$v) {
    try { CourseClosingRead::filters(array_replace($q,[$k=>$v]),true); throw new LogicException('Expected rejection'); }
    catch (RuntimeException $e) { check($e->getCode()===422); }
}
echo "COM007 10 checks OK\n";
