<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/CourseDetailReader.php';
require_once dirname(__DIR__).'/app/CourseDetailView.php';
function detailCheck(bool $ok):void {if(!$ok)throw new RuntimeException('CUR-002 assertion failed');}
detailCheck(CourseDetailReader::identity(['idCurs'=>'2026C-00112'])===['2026','12','C-001']);
detailCheck(CourseDetailReader::identity(['any'=>'2026','mes'=>'12','curs'=>'C_001'])===['2026','12','C_001']);
foreach([['idCurs'=>['x']],['idCurs'=>'2026%12'],['any'=>'2026','mes'=>'13','curs'=>'C1'],['any'=>'2026','mes'=>'12','curs'=>'C1','extra'=>'x']] as $bad){
    try{CourseDetailReader::identity($bad);throw new LogicException('Expected invalid identity');}
    catch(RuntimeException $e){detailCheck($e->getCode()===422);}
}
$html=CourseDetailView::render(['identity'=>['2026','12','C1'],'edition'=>['NOM_CURS'=>'<script>x</script>','ESTAT'=>'1','PUBLIC'=>'1'],'legacy'=>null,'rooms'=>[],'legacy_rooms'=>[]]);
detailCheck(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'));
detailCheck(str_contains($html,'ACTIU')&&str_contains($html,'Una de les fonts'));
$js=file_get_contents(dirname(__DIR__).'/public/js/curs-mostrar-curs.js');
detailCheck(str_contains($js,'/ajax/mostrarMain.php')&&str_contains($js,'/ajax/cursos/mostrarInfoEdicioCurs.php')&&!str_contains($js,"method:'POST'"));
echo "CUR-002 exact detail checks PASS\n";
