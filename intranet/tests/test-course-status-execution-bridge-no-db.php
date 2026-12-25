<?php
declare(strict_types=1);
// Isolated fixture only: never load or change actual runtime secrets.
function expect(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$root=sys_get_temp_dir().'/cur010-gate-'.bin2hex(random_bytes(6));
mkdir($root.'/app',0700,true);mkdir($root.'/private/config',0700,true);mkdir($root.'/public',0700,true);
$factory=$root.'/private/config/course-status-runtime.php';
copy(__DIR__.'/../app/CourseStatusExecutionBridge.php',$root.'/app/CourseStatusExecutionBridge.php');
require $root.'/app/CourseStatusExecutionBridge.php';
$keys=['SIF_ENV','INTRA_COURSE_STATUS_EXECUTION_DEV','SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV','INTRA_COURSE_STATUS_FACTORY_SHA256',
    'SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED','SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'];
$old=[];foreach($keys as $k)$old[$k]=getenv($k);
$doc=$_SERVER['DOCUMENT_ROOT']??null;
try {
    $_SERVER['DOCUMENT_ROOT']=$root.'/public';
    foreach (['SIF_ENV=development','SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0',
        'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1','INTRA_COURSE_STATUS_EXECUTION_DEV=0',
        'SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED=1','SIF_REDSYS_COURSE_CUTOVER_ENABLED=1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1'] as $setting) putenv($setting);
    file_put_contents($factory,'<?php throw new RuntimeException("factory must not run during readiness");');
    putenv('INTRA_COURSE_STATUS_FACTORY_SHA256='.hash_file('sha256',$factory));
    expect(!CourseStatusExecutionBridge::configured(),'default OFF');
    putenv('INTRA_COURSE_STATUS_EXECUTION_DEV=1');
    expect(CourseStatusExecutionBridge::configured(),'exact pinned private factory; no inclusion');
    putenv('SIF_ENV=production');expect(!CourseStatusExecutionBridge::configured(),'PROD denied');
    putenv('SIF_ENV=development');
    foreach (['SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED'] as $flag) {
        putenv($flag.'=1');expect(!CourseStatusExecutionBridge::configured(),$flag.' denied');putenv($flag.'=0');
    }
    foreach (['SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV','SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED',
        'SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'] as $flag) {
        putenv($flag.'=0');expect(!CourseStatusExecutionBridge::configured(),'missing common prerequisite '.$flag);putenv($flag.'=1');
    }
    $_SERVER['DOCUMENT_ROOT']=$root;expect(!CourseStatusExecutionBridge::configured(),'public factory denied');
    $_SERVER['DOCUMENT_ROOT']=$root.'/public';
    file_put_contents($factory,'<?php return null;');expect(!CourseStatusExecutionBridge::configured(),'changed hash denied');
    unlink($factory);expect(!CourseStatusExecutionBridge::configured(),'missing file denied');
    $gateway=file_get_contents(__DIR__.'/../app/ajax/cursos/desarCanvisEstatEnviarMsg.php');
    $runtime=file_get_contents(__DIR__.'/../app/CourseStatusRuntime.php');
    $preview=file_get_contents(__DIR__.'/../app/CourseStatusPreviewBridge.php');
    expect(str_contains($gateway,'CourseStatusPreviewBridge::run')&&str_contains($gateway,'CourseStatusExecutionBridge::run'),'split route');
    expect(strpos($runtime,'IntranetCourseStateCommand::authorize',$start=strpos($runtime,'public static function dispatch'))<strpos($runtime,'$factory($user)',$start),'authorize before factory');
    expect(str_contains($preview,'COURSE_STATUS_EXECUTION_BLOCKED'),'preview cannot confirm');
    expect(str_contains($runtime,'[$this->sif,\'sif_dev\']')&&str_contains($runtime,'[$this->web,\'web_dev\']'),'exact environment');
    echo "CUR-010 guarded execution bridge PASS (no DB, no SMTP, no factory executed)\n";
} finally {
    foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);
    if($doc===null)unset($_SERVER['DOCUMENT_ROOT']);else $_SERVER['DOCUMENT_ROOT']=$doc;
    if(is_file($factory))unlink($factory);unlink($root.'/app/CourseStatusExecutionBridge.php');
    rmdir($root.'/private/config');rmdir($root.'/private');rmdir($root.'/app');rmdir($root.'/public');rmdir($root);
}
