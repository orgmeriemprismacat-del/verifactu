<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/CourseStatusView.php';
function checkCourseStatus(bool $ok): void { if(!$ok) throw new RuntimeException('CUR-010 assertion failed'); }
$f=CourseStatusReader::filters([],['2026'],['DES'],['year'=>'2026','month'=>'DES']);
checkCourseStatus($f===['year'=>'2026','month'=>'DES','sort'=>'codi','asc'=>'1']);
foreach([['any'=>[]],['orderBy'=>'DROP TABLE'],['asc'=>'2'],['any'=>'2027'],['mes'=>'']] as $bad) {
    $rejected=false;
    try { CourseStatusReader::filters($bad,['2026'],['DES'],['year'=>'2026','month'=>'DES']); }
    catch(RuntimeException $e) { $rejected=$e->getCode()===404; }
    checkCourseStatus($rejected);
}
$sql=CourseStatusReader::sql('estat','0');
checkCourseStatus(str_contains($sql,'ORDER BY c.ESTAT DESC'));
checkCourseStatus(str_contains($sql,'PAGAMENT>0 AND A_PAGAR>0'));
checkCourseStatus(substr_count($sql,'?')===4);
$html=CourseStatusView::render(['years'=>['2026'],'months'=>['DES'],'filters'=>$f,'searched'=>true,'rows'=>[
    ['code'=>'<script>','title'=>'A & B','state'=>'0','paid'=>2,'enrolled'=>3,'gifts'=>1,'entities'=>0]
]]);
checkCourseStatus(!str_contains($html,'<script>'));
checkCourseStatus(str_contains($html,'&lt;script&gt;'));
checkCourseStatus(str_contains($html,'ANUL·LAT'));
checkCourseStatus(str_contains($html,'type="button" class="boto-blau" disabled'));
checkCourseStatus(!str_contains($html,'desarCanvisEstatEnviarMsg'));
echo "CUR-010 pure checks PASS\n";
