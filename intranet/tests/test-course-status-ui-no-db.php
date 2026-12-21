<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/CourseStatusView.php';
function checkCourseStatusUi(bool $ok): void { if(!$ok) throw new RuntimeException('CUR-010 UI assertion failed'); }
$html=CourseStatusView::render(['anys'=>[2026,2027],'mesos'=>['01','12'],'proxima_edicio'=>['any'=>2026,'mes'=>'12']]);
checkCourseStatusUi(str_contains($html,'value="2026" selected'));
checkCourseStatusUi(str_contains($html,'value="12" selected'));
checkCourseStatusUi(str_contains($html,'id="resultats-cerca"'));
checkCourseStatusUi(str_contains($html,'id="guardar-canvis-envia" type="button" class="boto-blau" disabled'));
checkCourseStatusUi(!str_contains($html,'desarCanvisEstatEnviarMsg'));
checkCourseStatusUi(str_contains(CourseStatusView::placeholder(),'id="course-status-content"'));
$js=file_get_contents(dirname(__DIR__).'/public/js/cursos-previ-inici-cursos-estat-cursos.js');
checkCourseStatusUi(str_contains($js,'/ajax/mostrarMain.php') && str_contains($js,'/ajax/cursos/buscarCursos.php'));
checkCourseStatusUi(str_contains($js,'/ajax/cursos/desarCanvisEstatEnviarMsg.php') && !str_contains($js,'https://intranet.prisma.cat'));
checkCourseStatusUi(str_contains($html,'id="course-status-simulation"'));
checkCourseStatusUi(str_contains($html,'id="course-status-preview-rows"'));
checkCourseStatusUi(str_contains($js,"const cycle = ['1','P','0']"));
checkCourseStatusUi(str_contains($js,'const proposals = new Map()'));
checkCourseStatusUi(str_contains($js,'proposals.clear()'));
checkCourseStatusUi(substr_count($js,"method: 'POST'")===1);
checkCourseStatusUi(str_contains($js,"action:'preview_cancellation'"));
checkCourseStatusUi(!str_contains($js,"action:'confirm'"));
checkCourseStatusUi(!str_contains($html,'id="course-status-preview-csrf"'));
$ready=CourseStatusView::render(['anys'=>[2026],'mesos'=>['12']],str_repeat('a',64));
checkCourseStatusUi(str_contains($ready,'id="course-status-preview-csrf"'));
checkCourseStatusUi(str_contains($ready,'id="guardar-canvis-envia" type="button" class="boto-blau" disabled'));
checkCourseStatusUi(str_contains($js,'{1,50}$/.test(code)'));
checkCourseStatusUi(str_contains($js,'Reactivació acadèmica: execució bloquejada'));
echo "CUR-010 UI pure checks PASS\n";
