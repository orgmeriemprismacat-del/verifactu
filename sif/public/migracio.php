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
// Optional master dashboard and private queue run only after existing access checks.
// Do not deploy a new front controller while a lot is active: lotVersion pins it.
function lotMasterPage(string $html,array $c,array $s=[],string $csrf='',bool $readonly=false):string{
    $file=dirname(__DIR__).'/private/migration-master/panel.php';
    if(!is_file($file))return $html;
    try{
        require_once $file;
        $private=dirname(__DIR__).'/private';
        $panel=MigrationMasterPanel::render($private,$c,$s);
        if(is_file($private.'/migration-master/workflow.php')){
            require_once $private.'/migration-master/workflow.php';
            $panel.=MigrationMasterWorkflow::render($private,$c,$csrf,$readonly);
        }
        return MigrationMasterPanel::insert($html,$panel);
    }catch(Throwable){return $html;}
}
// Hold the coordinator lock across each original action, including legacy cron.
function lotMasterLegacy(array $c,callable $action):mixed{
    $private=dirname(__DIR__).'/private';$file=$private.'/migration-master/workflow.php';
    if(!is_file($file))return $action();
    require_once $file;$lock=MigrationMasterWorkflow::lock($private);
    try{lotAssert(!MigrationMasterWorkflow::blocked(MigrationMasterWorkflow::state($private)),'MASTER_ACTIVE');return $action();}
    finally{fclose($lock);}
}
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
        if(($_SERVER['REQUEST_METHOD']??'')==='GET'){
            ob_start();
            try{lotDevFormRoute($c);$page=ob_get_clean();}
            catch(Throwable $e){ob_end_clean();throw $e;}
            // The diagnostic form's own session/origin check is the authority.
            echo lotDevFormAuthorized($c,$_SERVER,$_SESSION??[],time())?lotMasterPage($page,$c,[],'',true):$page;
        }else lotDevFormRoute($c);
        exit;
    }
    $cron=($_SERVER['PHP_AUTH_USER']??'')==='cron-migracio';
    $method=$_SERVER['REQUEST_METHOD']??'';
    $prodFormToken=null;
    // Keep the existing dedicated Basic endpoint for the legacy non-browser cron
    // and the existing DEV paths. PROD browser operators never get a Basic challenge.
    if($cron||$c['environment']!=='production'){
        if(!lotAccess($c,$_SERVER,$cron)){
            error_log('MIGRATION_PANEL_AUTH_REJECTED code='.lotAuthFailure($c,$_SERVER,$cron));
            if(($_SERVER['HTTPS']??'')==='on')header('WWW-Authenticate: Basic realm="Migracio privada"');
            http_response_code(401);exit;
        }
        if($cron){
            $stage='CRON';
            lotAssert($method==='POST'&&!$_POST&&!isset($_SERVER['HTTP_ORIGIN'])&&!isset($_SERVER['HTTP_SEC_FETCH_SITE']),'CRON');
            lotMasterLegacy($c,static function()use($c){lotEngine($c);lotControl($c,'cron');});echo 'OK';exit;
        }
        lotAssert($c['user']!=='cron-migracio'&&in_array($method,['GET','POST'],true),'METHOD');
        $stage='SESSION';
        lotAssert(session_name('__Host-PrismaLots')!==false&&session_name()==='__Host-PrismaLots','SESSION_NAME');
        $cookiePresent=isset($_COOKIE[session_name()]);
        lotAssert(session_start(['use_strict_mode'=>1,'use_only_cookies'=>1,'cookie_secure'=>1,'cookie_httponly'=>1,'cookie_samesite'=>'Strict','cookie_path'=>'/','cookie_domain'=>'']),'SESSION_START');
    }else{
        $stage='PROD_FORM';
        $private=dirname(__DIR__).'/private';
        require_once $private.'/migration-master/form-operator.php';
        $operator=MigrationProdOperatorForm::route($c,$_SERVER,$_POST,$private);
        if($operator===null)exit;
        $cookiePresent=$operator['cookie_present'];
        $prodFormToken=$operator['form_token'];
        // Authenticated session continues through the ORIGINAL POST origin,
        // session-token, action allowlist and owner/lot authorization gates below.
    }
    $csrf=$_SESSION['token']??null;
    $message=$_SESSION['message']??'';unset($_SESSION['message']);
    if($method==='POST'){
        // Keep this HTTP boundary self-contained during staged FTP deployment.
        // Old bootstrap.php versions need not define new diagnostic helpers.
        $stage='POST_ORIGIN';
        lotAssert(isset($_SERVER['HTTP_ORIGIN'])&&$_SERVER['HTTP_ORIGIN']!=='','POST_ORIGIN_MISSING');
        lotAssert($_SERVER['HTTP_ORIGIN']==='https://'.$_SERVER['HTTP_HOST'],'POST_ORIGIN_MISMATCH');
        $stage='POST_SESSION';
        lotAssert(is_string($csrf)&&preg_match('/^[a-f0-9]{64}$/D',$csrf),
            $cookiePresent?'POST_SESSION_TOKEN_MISSING':'POST_SESSION_COOKIE_MISSING');
        $stage='POST_TOKEN';
        $token=$_POST['token']??null;
        lotAssert(is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token),'POST_TOKEN_MISSING_OR_FORMAT');
        lotAssert(hash_equals($csrf,$token),'POST_TOKEN_MISMATCH');
        $stage='POST_ACTION';
        lotAssert(in_array($_POST['action']??'',[
            'inventory','preview','sample','survey','arm','armCron','pause','next','recover',
            'master_enqueue','master_pause','master_review'
        ],true),'POST_ACTION');
        lotAssert(session_write_close(),'SESSION_CLOSE');
        $stage='POST_ENGINE_LOAD';
        $actionStage='ENGINE_LOAD';
        try{
            if(in_array($_POST['action'],['master_enqueue','master_pause','master_review'],true)){
                $stage='POST_MASTER';$actionStage='MASTER';
                $private=dirname(__DIR__).'/private';
                lotAssert(is_file($private.'/migration-master/workflow.php'),'MASTER_NOT_INSTALLED');
                require_once $private.'/migration-master/workflow.php';
                MigrationMasterWorkflow::post($private,$c,$_POST);
            }else{
                lotMasterLegacy($c,static function()use($c){
                    lotEngine($c);lotControl($c,$_POST['action'],$_POST['ticket']??'',$_POST['confirm']??'');
                });
            }
        }catch(Throwable $e){
            $stage='POST_ACTION_REPORT';
            $actionCode=function_exists('lotPanelActionFailureCode')?lotPanelActionFailureCode($e):
                ($e instanceof DomainException&&preg_match('/^[A-Z0-9_]{1,80}$/D',$e->getMessage())
                    ?$e->getMessage():lotPanelFailureCode($e));
            error_log('MIGRATION_PANEL_ACTION_REJECTED stage='.$actionStage.' action='.$_POST['action'].' code='.$actionCode);
            lotAssert(session_start(),'SESSION_START');
            $_SESSION['message']=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'BLOCKED';
            session_write_close();
        }
        header('Location: ./migracio.php',true,303);exit;
    }
    // Only GET creates a new CSRF token. A POST without the original session
    // is rejected rather than silently creating a different session token.
    if(!is_string($csrf)||!preg_match('/^[a-f0-9]{64}$/D',$csrf))$csrf=$_SESSION['token']=bin2hex(random_bytes(32));
    lotAssert(session_write_close(),'SESSION_CLOSE');
    $stage='STATUS';
    $s=lotControl($c,'status');
    $stage='VIEW';
    ob_start();
    try{require $root.'/view.php';$page=ob_get_clean();}
    catch(Throwable $e){ob_end_clean();throw $e;}
    $page=lotMasterPage($page,$c,$s,$csrf);
    if($prodFormToken!==null)$page=MigrationProdOperatorForm::logoutForm($page,$prodFormToken);
    echo $page;
}catch(Throwable $e){
    $code=function_exists('lotPanelFailureCode')?lotPanelFailureCode($e):'BOOTSTRAP_FAILED';
    // Older bootstrap code has a smaller diagnostic allowlist. These are
    // fixed local codes; never log raw exception text or submitted values.
    if($e instanceof DomainException&&in_array($e->getMessage(),[
        'SESSION_NAME','SESSION_START','SESSION_CLOSE','POST_ORIGIN_MISSING','POST_ORIGIN_MISMATCH',
        'POST_SESSION_TOKEN_MISSING','POST_SESSION_COOKIE_MISSING','POST_TOKEN_MISSING_OR_FORMAT',
        'POST_TOKEN_MISMATCH','POST_ACTION','PROD_FORM_ORIGIN','PROD_FORM_SESSION',
        'PROD_FORM_RATE','PROD_FORM_RATE_DIR','PROD_FORM_RATE_LOCK','PROD_FORM_RATE_FILE','PROD_FORM_PEER'
    ],true))$code=$e->getMessage();
    $file=$e->getFile();
    $location=$file===__FILE__?'migracio.php':(str_starts_with($file,$root.'/')?basename($file):'OTHER');
    if(!preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$location))$location='OTHER';
    $reason=$e instanceof Error&&str_starts_with($e->getMessage(),'Call to undefined function ')?'UNDEFINED_FUNCTION':'NONE';
    error_log('MIGRATION_PANEL_UNAVAILABLE build=PROD_OPERATOR_FORM_1 stage='.$stage.' code='.$code
        .' location='.$location.':'.$e->getLine().' detail='.$reason);
    http_response_code(503);echo 'Accés o configuració no disponible.';
}





