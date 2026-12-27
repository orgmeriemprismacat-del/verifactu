<?php
declare(strict_types=1);
// Isolated fixture: actual INTRA loader and bridge; no PAY PHP or MySQL.
function expect(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$root=sys_get_temp_dir().'/cur010-central-'.bin2hex(random_bytes(6));
foreach (['app','public','private/config','pay/htdocs/src/Service','pay/htdocs/src/Repository','pay/htdocs/public','pay/htdocs/private/config','pay/private/config'] as $directory) mkdir($root.'/'.$directory,0700,true);
foreach (['CourseStatusExecutionBridge.php','CourseStatusCentralConnection.php','IntranetDevOwnerConnection.php','IntranetRuntimeEnvironment.php'] as $name)
    copy(__DIR__.'/../app/'.$name,$root.'/app/'.$name);
$autoload=$root.'/pay/htdocs/src/autoload.php';
file_put_contents($autoload,'<?php throw new RuntimeException("PAY must not run during readiness");');
file_put_contents($root.'/pay/htdocs/src/Service/ManualLinkedRuntime.php','<?php');
file_put_contents($root.'/pay/htdocs/src/Repository/EditionCancellationManifestRepository.php','<?php');
file_put_contents($root.'/private/config/course-status-runtime.php','<?php throw new RuntimeException("old factory must never run");');
$settings=[
 'SIF_ENV'=>'development','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
 'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','INTRA_COURSE_STATUS_EXECUTION_DEV'=>'0',
 'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1',
 'SIF_LEGACY_DB_DSN'=>'mysql:host=localhost;dbname=web_dev;charset=utf8mb4',
 'SIF_LEGACY_DB_USER'=>'shared-dev','SIF_LEGACY_DB_PASSWORD'=>'shared-fixture',
 'SIF_ENROLLMENT_CANCELLATION_WEB_USER'=>'uc006','SIF_ENROLLMENT_CANCELLATION_WEB_PASSWORD'=>'uc006-only-fixture',
 'INTRA_COURSE_STATUS_SIF_ROOT'=>$root.'/pay/htdocs',
];
$keys=[...array_keys($settings),'INTRA_RUNTIME_SECRETS_FILE','INTRA_COURSE_STATUS_FACTORY_SHA256','SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED','SIF_DB_DSN','SIF_DB_USER','SIF_DB_PASSWORD','SIF_NOTIFICATION_SMTP_ENABLED','INTRA_COURSE_STATUS_WEB_USER','INTRA_COURSE_STATUS_WEB_PASSWORD','INTRA_COURSE_STATUS_SIF_DSN','INTRA_COURSE_STATUS_SIF_USER','INTRA_COURSE_STATUS_SIF_PASSWORD'];
$old=[];foreach($keys as $k){$old[$k]=getenv($k);putenv($k);}
$doc=$_SERVER['DOCUMENT_ROOT']??null;
try {
    $_SERVER['DOCUMENT_ROOT']=$root.'/public';
    $ini=$root.'/private/config/runtime-secrets.ini';
    file_put_contents($ini,implode("\n",array_map(static fn($k,$v)=>$k.'="'.$v.'"',array_keys($settings),array_values($settings)))."\n");
    putenv('INTRA_RUNTIME_SECRETS_FILE='.$ini);
    $payIni=$root.'/pay/htdocs/private/config/runtime-secrets.ini';
    $paySettings="SIF_ENV=development\nSIF_DB_DSN=\"mysql:host=localhost;dbname=sif_dev;charset=utf8mb4\"\nSIF_DB_USER=shared-dev\nSIF_DB_PASSWORD=shared-fixture\nSIF_AEAT_ENABLED=1\nSIF_NOTIFICATION_SMTP_ENABLED=1\n";
    file_put_contents($payIni,$paySettings);
    // A partial central process bundle must not acquire its missing members from INI.
    putenv('SIF_LEGACY_DB_USER=partial-process');
    require $root.'/app/CourseStatusExecutionBridge.php';
    IntranetRuntimeEnvironment::load();
    expect(getenv('SIF_LEGACY_DB_PASSWORD')===false,'partial override must not mix');
    expect(!CourseStatusExecutionBridge::configured(),'default OFF');
    expect(CourseStatusExecutionBridge::missingRequirements()===['INTRA_COURSE_STATUS_EXECUTION_DEV=1'],'exact missing flag diagnostic');
    putenv('INTRA_COURSE_STATUS_EXECUTION_DEV=1');
    expect(!CourseStatusExecutionBridge::configured(),'incomplete central WEB blocked');
    expect(str_contains(CourseStatusCentralConnection::configurationIssue(),'WEB DEV'),'specific WEB configuration diagnostic');
    foreach (['SIF_LEGACY_DB_DSN','SIF_LEGACY_DB_USER','SIF_LEGACY_DB_PASSWORD'] as $key) putenv($key.'='.$settings[$key]);
    expect(CourseStatusExecutionBridge::configured(),'same shared user/password from existing INIs');
    $resolved=(new ReflectionMethod(CourseStatusCentralConnection::class,'settings'))->invoke(null);
    expect($resolved['sif']['user']==='shared-dev' && $resolved['sif']['password']==='shared-fixture' && str_contains($resolved['sif']['dsn'],'dbname=sif_dev'),'canonical PAY bundle selected');
    expect($resolved['web']['user']==='shared-dev' && str_contains($resolved['web']['dsn'],'dbname=web_dev'),'canonical WEB bundle selected');
    expect(getenv('SIF_DB_PASSWORD')===false && getenv('SIF_DB_DSN')===false && getenv('SIF_DB_USER')===false,'PAY credentials never imported');
    expect(getenv('SIF_AEAT_ENABLED')==='0' && getenv('SIF_NOTIFICATION_SMTP_ENABLED')===false,'PAY flags never imported');
    foreach (['INTRA_COURSE_STATUS_SIF_DSN','INTRA_COURSE_STATUS_SIF_USER','INTRA_COURSE_STATUS_SIF_PASSWORD','INTRA_COURSE_STATUS_WEB_USER','INTRA_COURSE_STATUS_WEB_PASSWORD'] as $key) putenv($key.'=obsolete');
    expect(CourseStatusExecutionBridge::configured(),'obsolete dedicated variables ignored');
    unlink($root.'/private/config/course-status-runtime.php');
    expect(CourseStatusExecutionBridge::configured(),'no per-section file necessary');
    putenv('SIF_ENV=production');expect(!CourseStatusExecutionBridge::configured(),'PROD denied');putenv('SIF_ENV=development');
    foreach (['SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED'] as $flag) {
        putenv($flag.'=1');expect(!CourseStatusExecutionBridge::configured(),$flag.' denied');putenv($flag.'=0');
    }
    foreach (['SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV','SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'] as $flag) {
        putenv($flag.'=0');expect(!CourseStatusExecutionBridge::configured(),'missing common prerequisite '.$flag);putenv($flag.'=1');
    }
    putenv('SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED=0');
    expect(CourseStatusExecutionBridge::configured(),'no manual invoice master coupling');
    foreach([
        'SIF_LEGACY_DB_DSN'=>'mysql:host=localhost;dbname=gestio',
        'SIF_LEGACY_DB_USER'=>'',
        'SIF_LEGACY_DB_PASSWORD'=>'',
        'INTRA_COURSE_STATUS_SIF_ROOT'=>$root.'/missing',
    ] as $key=>$bad) {
        putenv($key.'='.$bad);expect(!CourseStatusExecutionBridge::configured(),'rejected '.$key);putenv($key.'='.$settings[$key]);
    }
    foreach ([
        str_replace('sif_dev','factures',$paySettings),
        str_replace('development','production',$paySettings),
        str_replace('SIF_DB_PASSWORD=shared-fixture','SIF_DB_PASSWORD=',$paySettings),
        $paySettings."SIF_DB_USER=duplicate\n",
    ] as $bad) {
        file_put_contents($payIni,$bad);
        expect(!CourseStatusExecutionBridge::configured(),'invalid PAY bundle rejected');
    }
    file_put_contents($payIni,$paySettings);
    $nested=$root.'/pay/private/config/runtime-secrets.ini';
    file_put_contents($nested,$paySettings);
    expect(!CourseStatusExecutionBridge::configured(),'ambiguous PAY source rejected');
    unlink($payIni);
    expect(CourseStatusExecutionBridge::configured(),'supported nested PAY runtime');
    unlink($nested);
    expect(!CourseStatusExecutionBridge::configured(),'missing PAY runtime denied, no obsolete fallback');
    expect(str_contains(CourseStatusCentralConnection::configurationIssue(),'runtime privat de PAY'),'specific PAY diagnostic');
    file_put_contents($payIni,$paySettings);
    $_SERVER['DOCUMENT_ROOT']=$root;expect(!CourseStatusExecutionBridge::configured(),'public source denied');$_SERVER['DOCUMENT_ROOT']=$root.'/public';
    unlink($autoload);expect(!CourseStatusExecutionBridge::configured(),'missing source denied');
    $gateway=file_get_contents(__DIR__.'/../app/ajax/cursos/desarCanvisEstatEnviarMsg.php');
    $runtime=file_get_contents(__DIR__.'/../app/CourseStatusRuntime.php');
    $preview=file_get_contents(__DIR__.'/../app/CourseStatusPreviewBridge.php');
    expect(str_contains($gateway,'CourseStatusPreviewBridge::run')&&str_contains($gateway,'CourseStatusExecutionBridge::run'),'split route');
    expect(strpos($runtime,'IntranetCourseStateCommand::authorize',$start=strpos($runtime,'public static function dispatch'))<strpos($runtime,'$factory($user)',$start),'authorize before factory');
    expect(str_contains($preview,'COURSE_STATUS_EXECUTION_BLOCKED'),'preview cannot confirm');
    expect(str_contains($runtime,"[\$this->sif,'sif_dev']")&&str_contains($runtime,"[\$this->web,'web_dev']"),'exact environment');
    echo "CUR010 centralized guarded execution bridge PASS (no DB, no SMTP, no factory or PAY PHP executed)\n";
} finally {
    foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);
    if($doc===null)unset($_SERVER['DOCUMENT_ROOT']);else $_SERVER['DOCUMENT_ROOT']=$doc;
    $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($files as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
    rmdir($root);
}
