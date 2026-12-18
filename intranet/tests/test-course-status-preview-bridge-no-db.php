<?php
declare(strict_types=1);
// Static composition tests plus pure command parser when its owner is present.
$root=dirname(__DIR__);
function checkPreviewBridge(bool $ok): void {if(!$ok) throw new RuntimeException('CUR-010 preview bridge assertion failed');}
require_once $root.'/app/CourseStatusPreviewBridge.php';
$bridge=file_get_contents($root.'/app/CourseStatusPreviewBridge.php');
$gateway=file_get_contents($root.'/app/ajax/cursos/desarCanvisEstatEnviarMsg.php');
checkPreviewBridge(str_contains($bridge,'IntranetCourseStateCommand::authorize($server)'));
checkPreviewBridge(str_contains($bridge,"if (\$input['action']==='confirm')"));
checkPreviewBridge(str_contains($bridge,'$manager->confirm('));
checkPreviewBridge(str_contains($bridge,"if (\$input['to']==='ANUL·LAT')"));
checkPreviewBridge(str_contains($bridge,'CourseStatusRuntime::configured()'));
require_once $root.'/app/CourseStatusRuntime.php';
putenv('INTRA_COURSE_STATE_WRITE_ENABLED=0');
checkPreviewBridge(!CourseStatusRuntime::configured());
checkPreviewBridge(str_contains($bridge,'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY'));
checkPreviewBridge(str_contains($bridge,'CourseCancellationPreview::build($source)'));
checkPreviewBridge(str_contains($bridge,'renderCourseCancellationPreview($plan)'));
checkPreviewBridge(str_contains($bridge,'$this->web->rollBack()'));
checkPreviewBridge(str_contains($gateway,"header('Allow: POST')"));
if(CourseStatusPreviewBridge::available()) {
    require_once $root.'/app/IntranetCourseStateCommand.php';
    $body=json_encode(['action'=>'preview_cancellation','edition'=>['any'=>'2026','mes'=>'12','curs'=>'C-001'],'from'=>'ACTIU'],JSON_THROW_ON_ERROR);
    $parsed=IntranetCourseStateCommand::parse($body);
    checkPreviewBridge($parsed['action']==='preview_cancellation' && $parsed['edition']['curs']==='C-001');
}
echo "CUR-010 preview composition checks PASS\n";
