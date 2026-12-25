<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/CourseStatusView.php';
function checkCourseStatusUi(bool $ok): void { if(!$ok) throw new RuntimeException('CUR-010 UI assertion failed'); }
$html=CourseStatusView::render(['anys'=>[2026,2027],'mesos'=>['01','12'],'proxima_edicio'=>['any'=>2026,'mes'=>'12']]);
checkCourseStatusUi(str_contains($html,'value="2026" selected'));
checkCourseStatusUi(str_contains($html,'value="12" selected'));
checkCourseStatusUi(str_contains($html,'id="resultats-cerca"'));
checkCourseStatusUi(str_contains($html,'class="form-select course-status-select"'));
checkCourseStatusUi(str_contains($html,'id="course-status-results"') && str_contains($html,'aria-label="Resultats de la cerca" hidden'));
checkCourseStatusUi(strpos($html,'id="course-status-results"') < strpos($html,'id="guardar-canvis-envia"'));
checkCourseStatusUi(str_contains($html,'aria-hidden="true">save</i>') && str_contains($html,'aria-hidden="true">search</i>'));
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
checkCourseStatusUi(str_contains($js,"link.className='course-status-info'") && str_contains($js,"link.target='_blank'"));
checkCourseStatusUi(str_contains($js,'if (panel) panel.hidden = false'));
checkCourseStatusUi(str_contains($js,'proposals.clear()'));
checkCourseStatusUi(preg_match_all("/method:\s*'POST'/",$js)===3);
checkCourseStatusUi(str_contains($js,"action:'preview_cancellation'"));
checkCourseStatusUi(str_contains($js,"action:'resume_cancellation',fingerprint:null")
    && str_contains($js,'uncertain.get(key)!==original.request_id')
    && str_contains($js,'if (retry && canConfirm())'));
checkCourseStatusUi(str_contains($js,"action:'confirm'") && str_contains($js,'if (!canConfirm() || saving || saveButton()?.disabled'));
checkCourseStatusUi(!str_contains($html,'data-course-status-confirm-ready="1"'));
checkCourseStatusUi(!str_contains($html,'id="course-status-preview-csrf"'));
$ready=CourseStatusView::render(['anys'=>[2026],'mesos'=>['12']],str_repeat('a',64));
checkCourseStatusUi(str_contains($ready,'id="course-status-preview-csrf"'));
checkCourseStatusUi(str_contains($ready,'id="guardar-canvis-envia" type="button" class="boto-blau" disabled'));
checkCourseStatusUi(str_contains($js,'{1,50}$/.test(code)'));
checkCourseStatusUi(str_contains($js,'Reactivació acadèmica: execució bloquejada'));
checkCourseStatusUi(!str_contains($ready,'data-course-status-confirm-ready="1"'));
checkCourseStatusUi(!str_contains($ready,'id="course-status-recover"'));
putenv('SIF_ENV=development');
$future=CourseStatusView::render(['anys'=>[2026],'mesos'=>['12']],str_repeat('a',64),true);
checkCourseStatusUi(str_contains($future,'id="course-status-recover"'));
checkCourseStatusUi(str_contains($future,'disabled data-course-status-confirm-ready="1"'));
putenv('SIF_ENV=production');
checkCourseStatusUi(!str_contains(CourseStatusView::render(['anys'=>[2026],'mesos'=>['12']],str_repeat('a',64),true),'data-course-status-confirm-ready="1"'));
checkCourseStatusUi(str_contains($js,'uncertain.set(key,requestId)') && str_contains($js,'result.request_id === requestId'));
checkCourseStatusUi(str_contains($js,'await search()') && str_contains($future,'course-status-operation-results'));
echo "CUR-010 UI pure checks PASS (public readiness remains absent)\n";
