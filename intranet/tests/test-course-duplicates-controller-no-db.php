<?php
declare(strict_types=1);
// Exercise the actual page/error renderer with isolated runtime/session doubles.
// No actual authentication, database, network, browser or hosting is involved.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root=dirname(__DIR__);
$tmp=sys_get_temp_dir().'/cur011-'.bin2hex(random_bytes(8));
mkdir($tmp.'/app/pages',0700,true);
mkdir($tmp.'/app/inc',0700,true);
$page=$tmp.'/app/pages/cursos-previ-inici-cursos-duplicats.php';
copy($root.'/app/pages/cursos-previ-inici-cursos-duplicats.php',$page);
copy($root.'/app/IntranetErrorPage.php',$tmp.'/app/IntranetErrorPage.php');
file_put_contents($tmp.'/app/IntranetRuntimeEnvironment.php','<?php final class IntranetRuntimeEnvironment { public static function load(): void {} }');
file_put_contents($tmp.'/app/inc/comprovarSessio.php', <<<'BOOT'
<?php
$configOk=false;
$intraSessionStage=$GLOBALS['fixture_session_status']===401 ? 'SESSION_PRINCIPAL' : 'SESSION_WEB_CONNECTION';
$intraSessionFailureStatus=$GLOBALS['fixture_session_status'];
$intraSessionError=new RuntimeException('DO_NOT_DISCLOSE');
BOOT);
function runDuplicatePage(string $file,string $method,string $env,int $sessionStatus): array {
    $GLOBALS['fixture_session_status']=$sessionStatus;
    $_SERVER['REQUEST_METHOD']=$method;
    putenv('SIF_ENV='.$env);
    ob_start();
    require $file;
    $body=ob_get_clean();
    return [http_response_code(),$body];
}
function checkController(bool $condition,string $description): void {
    if (!$condition) throw new RuntimeException($description);
    $GLOBALS['checks'][]=$description;
}
$checks=[];
$oldEnv=getenv('SIF_ENV');
try {
    foreach ([
        ['POST','development',401,405],
        ['GET','production',401,503],
        ['GET','development',401,401],
        ['GET','development',503,503],
    ] as [$method,$env,$session,$expected]) {
        [$status,$body]=runDuplicatePage($page,$method,$env,$session);
        checkController($status===$expected && str_contains($body,'Error '.$expected),
            $method.' '.$env.' session '.$session.' => '.$expected);
        checkController(preg_match('/Referència: [a-f0-9]{16}/',$body)===1
            && !str_contains($body,'DO_NOT_DISCLOSE') && !str_contains($body,'duplicate-courses'),
            'safe correlated error, no results');
    }
} finally {
    putenv($oldEnv===false?'SIF_ENV':'SIF_ENV='.$oldEnv);
    unlink($page);
    unlink($tmp.'/app/IntranetErrorPage.php');
    unlink($tmp.'/app/IntranetRuntimeEnvironment.php');
    unlink($tmp.'/app/inc/comprovarSessio.php');
    rmdir($tmp.'/app/pages'); rmdir($tmp.'/app/inc'); rmdir($tmp.'/app'); rmdir($tmp);
}
foreach($checks as $check) echo 'PASS '.$check."\n";
echo "NOT VERIFIED: real session, ACL, MySQL, HTTP and deployment\n";
