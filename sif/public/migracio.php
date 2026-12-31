<?php
declare(strict_types=1);
// PAY public/ és el DocumentRoot. La configuració i els motors viuen a private/.
ini_set('display_errors','0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
$nonce=bin2hex(random_bytes(16));
header("Content-Security-Policy: default-src 'none'; script-src 'nonce-$nonce'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; style-src 'unsafe-inline'");
define('PRISMA_BATCH_PRIVATE',true);
$root=dirname(__DIR__).'/private/migration/lots';
$stage='BOOTSTRAP';
try{
    if(!is_file($root.'/bootstrap.php')||!is_file($root.'/local.php')){
        http_response_code(404);exit;
    }
    require $root.'/bootstrap.php';
    // Normalize before local.php derives or loads the existing operator hash.
    $_SERVER=lotNormalizeBasic($_SERVER);
    $stage='CONFIG';
    $c=lotConfig();
    $stage='AUTH';
    // Independent read-only DEV operator form. No fallthrough into batch actions.
    if(($c['form_readonly']??false)===true){
        $stage='DEV_FORM';
        require $root.'/form-readonly.php';
        lotDevFormRoute($c);
        exit;
    }
    $cron=($_SERVER['PHP_AUTH_USER']??'')==='cron-migracio';
    if(!lotAccess($c,$_SERVER,$cron)){
        error_log('MIGRATION_PANEL_AUTH_REJECTED code='.lotAuthFailure($c,$_SERVER,$cron));
        if(($_SERVER['HTTPS']??'')==='on')header('WWW-Authenticate: Basic realm="Migracio privada"');
        http_response_code(401);exit;
    }
    $method=$_SERVER['REQUEST_METHOD'];
    if($cron){
        $stage='CRON';
        lotAssert($method==='POST'&&!$_POST&&!isset($_SERVER['HTTP_ORIGIN'])&&!isset($_SERVER['HTTP_SEC_FETCH_SITE']),'CRON');
        lotEngine($c);lotControl($c,'cron');echo 'OK';exit;
    }
    lotAssert($c['user']!=='cron-migracio'&&in_array($method,['GET','POST'],true),'METHOD');
    $stage='SESSION';
    session_name('__Host-PrismaLots');
    session_start(['use_strict_mode'=>1,'use_only_cookies'=>1,'cookie_secure'=>1,'cookie_httponly'=>1,'cookie_samesite'=>'Strict','cookie_path'=>'/','cookie_domain'=>'']);
    $csrf=$_SESSION['token']??=bin2hex(random_bytes(32));
    $message=$_SESSION['message']??'';unset($_SESSION['message']);
    if($method==='POST'){
        $stage='POST';
        lotAssert(($_SERVER['HTTP_ORIGIN']??'')==='https://'.$_SERVER['HTTP_HOST']
            &&hash_equals($csrf,$_POST['token']??'')&&in_array($_POST['action']??'',[
                'inventory','preview','sample','survey','arm','armCron','pause','next','recover'],true),'POST');
        session_write_close();
        try{
            lotEngine($c);
            lotControl($c,$_POST['action'],$_POST['ticket']??'',$_POST['confirm']??'');
        }catch(Throwable $e){
            session_start();
            $_SESSION['message']=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'BLOCKED';
            session_write_close();
        }
        header('Location: ./migracio.php',true,303);exit;
    }
    session_write_close();
    $stage='STATUS';
    $s=lotControl($c,'status');
    $stage='VIEW';
    require $root.'/view.php';
}catch(Throwable $e){
    $code=function_exists('lotPanelFailureCode')?lotPanelFailureCode($e):'BOOTSTRAP_FAILED';
    error_log('MIGRATION_PANEL_UNAVAILABLE stage='.$stage.' code='.$code);
    http_response_code(503);echo 'Accés o configuració no disponible.';
}



