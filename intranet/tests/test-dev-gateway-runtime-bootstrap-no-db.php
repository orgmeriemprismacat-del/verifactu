<?php
declare(strict_types=1);
/** Real gateway/runtime classes, synthetic INI and filesystem, no HTTP/DB. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = sys_get_temp_dir() . '/intra-gateway-' . bin2hex(random_bytes(6));
$cwd = getcwd();
foreach (['app','public','private/config'] as $directory) mkdir($root.'/'.$directory,0700,true);
foreach (['IntranetPublicBoundary.php','IntranetRuntimeEnvironment.php','IntranetSectionLoadDiagnostic.php'] as $file)
    copy(dirname(__DIR__).'/app/'.$file,$root.'/app/'.$file);
file_put_contents($root.'/public/fixture.php',"<?php\n");
file_put_contents($root.'/public/exposed.ini',"SIF_ENV=development\n");
file_put_contents($root.'/private/config/runtime-secrets.ini',
    "SIF_ENV=development\nSIF_UC007_QUERY_ENABLED=1\nSIF_UC080_DOCUMENT_ENABLED=1\nINTRA_UNKNOWN_TEST_FLAG=1\n");
$checks=0;
$check=static function(bool $value,string $label) use (&$checks): void {
    if (!$value) throw new RuntimeException($label);
    ++$checks;
};
try {
    foreach (['SIF_ENV','SIF_UC007_QUERY_ENABLED','INTRA_UNKNOWN_TEST_FLAG','INTRA_PENDING_REFUNDS_DEV',
        'INTRA_RUNTIME_SECRETS_FILE'] as $key) putenv($key);
    putenv('SIF_UC080_DOCUMENT_ENABLED=0');
    $_SERVER['HTTP_HOST']='intranet-dev.prisma.cat';
    $_SERVER['HTTPS']='on';
    $_SERVER['SCRIPT_FILENAME']=$root.'/public/fixture.php';
    $_SERVER['REQUEST_URI']='/fixture.php';
    $_SERVER['DOCUMENT_ROOT']=$root.'/public';
    chdir($root.'/public');
    require $root.'/app/IntranetPublicBoundary.php';
    require $root.'/app/IntranetSectionLoadDiagnostic.php';
    $prepare=new ReflectionMethod(IntranetPublicBoundary::class,'prepareRuntime');
    $check(IntranetPublicBoundary::inspect($_SERVER,$_SERVER['SCRIPT_FILENAME'])===null,'valid boundary');
    $bad=$_SERVER; $bad['HTTP_HOST']='unapproved.example';
    $check(IntranetPublicBoundary::inspect($bad,$_SERVER['SCRIPT_FILENAME'])==='HOST_ONLY','host gate retained');
    $check(getenv('SIF_UC007_QUERY_ENABLED')===false,'boundary inspection does not activate a flag');
    $file=$root.'/app/IntranetPublicBoundary.php';
    $code=file_get_contents($file);
    $check(strpos($code,'$rejection = self::inspect(')<strpos($code,'self::prepareRuntime();'),'runtime follows boundary');
    unset($_SERVER['DOCUMENT_ROOT']);
    putenv('INTRA_RUNTIME_SECRETS_FILE=exposed.ini');
    try {
        $prepare->invoke(null);
        $check(false,'public file must not load');
    } catch (RuntimeException $denied) {
        $check($denied->getMessage()==='INTRA_RUNTIME_FILE_MUST_BE_PRIVATE','public path denied without DOCUMENT_ROOT');
    }
    $_SERVER['DOCUMENT_ROOT']=$root.'/public';
    putenv('INTRA_RUNTIME_SECRETS_FILE=../private/config/runtime-secrets.ini');
    $prepare->invoke(null);
    $check(getenv('SIF_UC007_QUERY_ENABLED')==='1','operator configured gate visible before controller');
    $check(getenv('SIF_UC080_DOCUMENT_ENABLED')==='0','process OFF takes precedence');
    $check(getenv('INTRA_UNKNOWN_TEST_FLAG')===false && getenv('INTRA_PENDING_REFUNDS_DEV')===false,'no unknown or default activation');
    $check(session_status()===PHP_SESSION_NONE,'runtime load does not authenticate');
    chdir($root);
    $prepare->invoke(null);
    $check(getenv('SIF_UC007_QUERY_ENABLED')==='1','same runtime when gateway changes cwd');
    $log=$root.'/diagnostic.log'; ini_set('error_log',$log);
    $dbError=new RuntimeException('DO_NOT_DISCLOSE_TEST_SQL_AND_PASSWORD');
    $result=IntranetSectionLoadDiagnostic::describe('/private/page.php','SESSION',new RuntimeException('AUTH',401),
        503,'SESSION_WEB_CONNECTION',$dbError);
    $check($result['status']===503 && $result['stage']==='SESSION_WEB_CONNECTION','DB failure not misreported as 401');
    $check(preg_match('/^[a-f0-9]{16}$/D',$result['reference'])===1,'safe reference');
    $denied=IntranetSectionLoadDiagnostic::describe('page.php','ACL',new RuntimeException('DO_NOT_DISCLOSE_TEST_ROLE',403));
    $check($denied['status']===403,'ACL denial unchanged');
    $text=file_get_contents($log);
    $check(str_contains($text,$result['reference']) && !str_contains($text,'DO_NOT_DISCLOSE') &&
        !str_contains($text,'/private/page.php'),'log contains reference, not error message or private path');
    echo "PASS gateway runtime bootstrap and diagnostics: $checks checks (fixture only)\n";
} finally {
    chdir($cwd);
    $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); }
    rmdir($root);
}
