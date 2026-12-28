<?php
declare(strict_types=1);
// Contract checks: no database, no execution of production controllers.
$root = dirname(__DIR__);
function cur010Check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function cur010File(string $path): string {
    global $root;
    $value = file_get_contents($root.'/'.$path);
    if ($value === false) throw new RuntimeException('Missing '.$path);
    return $value;
}
require_once $root.'/app/CourseStatusReader.php';
require_once $root.'/app/CourseStatusView.php';
$view = CourseStatusView::render(['anys'=>[2026],'mesos'=>['12'],'proxima_edicio'=>['any'=>2026,'mes'=>'12']]);
cur010Check(str_contains($view,'id="course-status-search"') && str_contains($view,'value="12" selected'),'Options/view contract');
cur010Check(str_contains($view,'id="guardar-canvis-envia" type="button" class="course-status-button" disabled'),'Mutation fence');
$js=cur010File('public/js/cursos-previ-inici-cursos-estat-cursos.js');
cur010Check(str_contains($js,'/ajax/mostrarMain.php') && str_contains($js,'/ajax/cursos/buscarCursos.php'),'Original AJAX circuit');
cur010Check(str_contains($js,'preview_cancellation') && str_contains($js,"action:'confirm'") && str_contains($js,'if (!canConfirm() || saving || reading || saveButton()?.disabled') && !str_contains($js,'https://intranet.prisma.cat'),'Guarded confirm only, no legacy mutation or production call');
$main=cur010File('app/ajax/mostrarMain.php');
cur010Check(str_contains($main,'CourseStatusView::render(CourseStatusReader::options($web),$previewCsrf,$confirmationAuthorized,null,') && str_contains($main,'LegacyInvoiceReadAuthorization::assertCanView'),'Allowlisted dispatcher');
cur010Check(str_contains($main,'X-Course-Status-Reference') && str_contains($main,'CourseStatusExecutionBridge::renderEditAuthorized()'),'Scoped view diagnostic and preview edit ACL');
cur010Check(str_contains($main,'Uc001ReadChannelGate::assertReady'),'UC-001 gate preserved');
$intranet=cur010File('app/Intranet.php');
cur010Check(str_contains($intranet,'CourseStatusReader::options($web)') && str_contains($intranet,'CourseStatusReader::read($web, $year, $month, $order, $direction)'),'Both original methods delegate to canonical reader');
$endpoint=cur010File('app/ajax/cursos/buscarCursos.php');
cur010Check(str_contains($endpoint,'CourseStatusReader::read') && str_contains($endpoint,'CourseStatusReader::render') && str_contains($endpoint,'LegacyInvoiceReadAuthorization::assertCanView'),'Read endpoint contract');
cur010Check(str_contains(CourseStatusReader::sql(),'FROM regal g'),'REGAL guard preserved');
cur010Check(is_file($root.'/public/ajax/cursos/buscarCursos.php'),'Public read gateway');
// Direct historic adapter remains fail-closed before touching any credentials/SQL.
cur010Check(preg_match('/function desarCanvisEstatEnviarMsg_PreviIniciCursos\([^)]*\)\s*\{\s*[^\n]*\n\s*throw new RuntimeException\(\x27COURSE_STATUS_EXECUTION_BLOCKED\x27, 503\);/', $intranet) === 1,'Legacy mutation hard fence');
cur010Check(str_contains($endpoint, 'ORIGIN_NOT_ALLOWED'),'Cross-site read rejected');
$boundary=cur010File('app/IntranetPublicBoundary.php');
cur010Check(str_contains($boundary, '/cursos/previ-inici-cursos/estat-cursos/') && str_contains($boundary, '/curs/mostrar-curs/'),'Both exact page routes');
// Exercise the actual public boundary, without bootstrapping controllers or a database.
require_once $root.'/app/IntranetPublicBoundary.php';
foreach ([
    'cursos-previ-inici-cursos-estat-cursos.php'=>'/cursos/previ-inici-cursos/estat-cursos/',
    'curs-mostrar-curs.php'=>'/curs/mostrar-curs/',
    'ajax/cursos/buscarCursos.php'=>'/ajax/cursos/buscarCursos.php',
    'ajax/cursos/mostrarInfoEdicioCurs.php'=>'/ajax/cursos/mostrarInfoEdicioCurs.php',
    'ajax/cursos/desarCanvisEstatEnviarMsg.php'=>'/ajax/cursos/desarCanvisEstatEnviarMsg.php',
] as $file=>$route) {
    $gateway=$root.'/public/'.$file;
    $request=['SCRIPT_FILENAME'=>$gateway,'DOCUMENT_ROOT'=>$root.'/public',
        'HTTP_HOST'=>'intranet-dev.prisma.cat','REQUEST_URI'=>$route,'HTTPS'=>'on'];
    cur010Check(IntranetPublicBoundary::inspect($request,$gateway)===null,'Exact DEV boundary '.$route);
    cur010Check(IntranetPublicBoundary::inspect(array_replace($request,['HTTP_HOST'=>'intranet.prisma.cat']),$gateway)==='HOST_ONLY','PROD rejected');
    cur010Check(IntranetPublicBoundary::inspect(array_replace($request,['REQUEST_URI'=>'/arbitrary/']),$gateway)==='PATH_ONLY','Arbitrary route rejected');
    cur010Check(IntranetPublicBoundary::inspect(array_replace($request,['HTTPS'=>'off']),$gateway)==='HTTPS_REQUIRED','HTTPS required');
    cur010Check(IntranetPublicBoundary::inspect(array_replace($request,['DOCUMENT_ROOT'=>$root]),$gateway)==='PRIVATE_DOCUMENT_ROOT','Private root rejected');
}
echo "CUR-010 integrated contract checks PASS\n";
