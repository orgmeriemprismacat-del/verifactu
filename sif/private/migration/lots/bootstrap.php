<?php
declare(strict_types=1);
if(!defined('PRISMA_BATCH_PRIVATE'))exit(1);
ini_set('display_errors','0');
umask(0077);
require_once __DIR__.'/control.php';
/**
 * PHP-FPM may deliver genuine HTTP Basic credentials as Authorization rather
 * than PHP_AUTH_USER/PW. Normalize before the private configuration is loaded.
 * Never accept credentials from query/form values or conflicting server fields.
 */
function lotNormalizeBasic(array $server):array{
    $nativeUser=$server['PHP_AUTH_USER']??null;
    $nativePassword=$server['PHP_AUTH_PW']??null;
    unset($server['PHP_AUTH_USER'],$server['PHP_AUTH_PW']);
    $server['PRISMA_MIGRATION_AUTH_INPUT']='MISSING';
    if(($server['HTTPS']??'')!=='on'||
        !in_array($server['HTTP_HOST']??'',['pay-dev.prisma.cat','pay.prisma.cat'],true)||
        !in_array($server['REQUEST_METHOD']??'',['GET','POST'],true)||
        !empty($server['QUERY_STRING']))return $server;
    $pairs=[];
    foreach(['HTTP_AUTHORIZATION','REDIRECT_HTTP_AUTHORIZATION'] as $name){
        $header=$server[$name]??null;
        if($header===null||$header==='')continue;
        if(!is_string($header)||strlen($header)>4096||
            !preg_match('/\ABasic[ \t]+([A-Za-z0-9+\/]+={0,2})\z/iD',$header,$m)){
            $server['PRISMA_MIGRATION_AUTH_INPUT']='MALFORMED';return $server;
        }
        $decoded=base64_decode($m[1],true);
        if($decoded===false||base64_encode($decoded)!==$m[1]||!str_contains($decoded,':')){
            $server['PRISMA_MIGRATION_AUTH_INPUT']='MALFORMED';return $server;
        }
        $pairs[]=explode(':',$decoded,2);
    }
    if($pairs){
        [$user,$password]=$pairs[0];
        foreach($pairs as $pair){
            if($pair!==[$user,$password]){
                $server['PRISMA_MIGRATION_AUTH_INPUT']='CONFLICT';return $server;
            }
        }
        if(($nativeUser!==null&&$nativeUser!==$user)||
            ($nativePassword!==null&&$nativePassword!==$password)){
            $server['PRISMA_MIGRATION_AUTH_INPUT']='CONFLICT';return $server;
        }
    }else{
        $user=$nativeUser;$password=$nativePassword;
    }
    if(!is_string($user)||!is_string($password)||$user===''||$password==='')return $server;
    if(strlen($user)>256||strlen($password)>3072||preg_match('/[\x00-\x1f\x7f]/',$user.$password)){
        $server['PRISMA_MIGRATION_AUTH_INPUT']='MALFORMED';return $server;
    }
    $server['PHP_AUTH_USER']=$user;$server['PHP_AUTH_PW']=$password;
    $server['PRISMA_MIGRATION_AUTH_INPUT']='RECEIVED';
    return $server;
}
function lotConfig():array{
    lotAssert(is_file(__DIR__.'/local.php'),'CONFIG');
    $cfg=require __DIR__.'/local.php';
    lotAssert(is_array($cfg),'CONFIG_LOCAL_RETURN');
    lotValidate($cfg);
    lotAssert(is_array($cfg['config']??null)&&is_string($cfg['config']['sif_root']??null),'SIF_ROOT');
    $root=realpath($cfg['config']['sif_root']);
    lotAssert($root&&$root===realpath(dirname(__DIR__,3)),'SIF_ROOT');
    try{require_once $root.'/config/load-runtime-secrets.php';}
    catch(Throwable $e){throw new DomainException('RUNTIME_SECRETS',0,$e);}
    lotAssert(getenv('SIF_ENV')===$cfg['environment'],'ENVIRONMENT');
    return $cfg;
}
function lotEngine(array $c):void{
    if($c['scope']==='DEV')require_once dirname(__DIR__).'/incremental-dev/panell/runner.php';
    else require_once dirname(__DIR__).'/produccio/engine.php';
}
function lotAccess(array $c,array $server,bool $cron):bool{
    $host=$c['environment']==='production'?'pay.prisma.cat':'pay-dev.prisma.cat';
    $user=$cron?'cron-migracio':$c['user'];
    $hash=$cron?($c['cron_hash']??''):$c['password_hash'];
    return ($server['HTTPS']??'')==='on'&&($server['HTTP_HOST']??'')===$host
        &&empty($server['QUERY_STRING'])&&$user!==''&&$hash!==''
        &&($server['PHP_AUTH_USER']??'')===$user&&strlen($server['PHP_AUTH_PW']??'')>=20
        &&password_verify($server['PHP_AUTH_PW'],$hash);
}


/** Fixed diagnostic codes for the private PHP log. No identifiers or credential material. */
function lotAuthFailure(array $c,array $server,bool $cron):string{
    $host=$c['environment']==='production'?'pay.prisma.cat':'pay-dev.prisma.cat';
    if(($server['HTTPS']??'')!=='on'||($server['HTTP_HOST']??'')!==$host||!empty($server['QUERY_STRING']))
        return 'ORIGIN_REJECTED';
    $input=$server['PRISMA_MIGRATION_AUTH_INPUT']??'MISSING';
    if(in_array($input,['MISSING','MALFORMED','CONFLICT'],true))return 'BASIC_'.$input;
    if(($server['PHP_AUTH_USER']??'')!==($cron?'cron-migracio':$c['user']))return 'USER_REJECTED';
    if(strlen($server['PHP_AUTH_PW']??'')<20)return 'PASSWORD_TOO_SHORT';
    return 'PASSWORD_OR_HASH_REJECTED';
}

/** Browser form diagnostics. Same origin, a persisted session token and the
 * explicit action allowlist remain mandatory; never log headers or tokens. */
function lotBrowserPostFailure(array $server,array $post,mixed $csrf,bool $cookiePresent):?string{
    if(!isset($server['HTTP_ORIGIN'])||$server['HTTP_ORIGIN']==='')return 'POST_ORIGIN_MISSING';
    if($server['HTTP_ORIGIN']!=='https://'.($server['HTTP_HOST']??''))return 'POST_ORIGIN_MISMATCH';
    if(!is_string($csrf)||!preg_match('/^[a-f0-9]{64}$/D',$csrf))
        return $cookiePresent?'POST_SESSION_TOKEN_MISSING':'POST_SESSION_COOKIE_MISSING';
    $token=$post['token']??null;
    if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token))return 'POST_TOKEN_MISSING_OR_FORMAT';
    if(!hash_equals($csrf,$token))return 'POST_TOKEN_MISMATCH';
    if(!in_array($post['action']??'',[
        'inventory','preview','sample','survey','arm','armCron','pause','next','recover'
    ],true))return 'POST_ACTION';
    return null;
}

/** Fixed, sanitized action diagnostics, including DB error numbers only. */
function lotPanelActionFailureCode(Throwable $e):string{
    if($e instanceof DomainException&&preg_match('/^[A-Z0-9_]{1,80}$/D',$e->getMessage()))return $e->getMessage();
    if($e instanceof PDOException){
        $info=$e->errorInfo??[];
        $state=$info[0]??null;$number=$info[1]??null;
        $code=is_string($state)&&preg_match('/^[A-Z0-9]{5}$/D',$state)?'DB_SQLSTATE_'.$state:'DB_ERROR';
        if(is_int($number)&&$number>0&&$number<=99999)$code.='_MYSQL_'.$number;
        return $code;
    }
    if($e instanceof RuntimeException&&$e->getMessage()==='RUNTIME')return 'PHP_RUNTIME_WARNING';
    if($e instanceof JsonException)return 'JSON_INVALID';
    return lotPanelFailureCode($e);
}

/** Sanitized fixed codes for the private PHP log. No paths, raw exceptions, account names or values. */
function lotPanelFailureCode(Throwable $e):string{
    if($e instanceof DomainException&&in_array($e->getMessage(),[
        'CONFIG','CONFIG_LOCAL_RETURN','CONFIG_ENVIRONMENT','CONFIG_SCOPE','CONFIG_RUN','CONFIG_SIZE',
        'CONFIG_INTERVAL','CONFIG_MARGIN','CONFIG_RESERVE','INITIAL_WEB_TABLES','SIF_ROOT','RUNTIME_SECRETS',
        'ENVIRONMENT','PRIVATE','LOCKED','METHOD','CRON','POST','STALE','VERSION','PAY_LAYOUT',
        'SESSION_NAME','SESSION_START','SESSION_CLOSE','POST_ORIGIN_MISSING','POST_ORIGIN_MISMATCH',
        'POST_SESSION_TOKEN_MISSING','POST_SESSION_COOKIE_MISSING','POST_TOKEN_MISSING_OR_FORMAT','POST_TOKEN_MISMATCH','POST_ACTION'
    ],true))return $e->getMessage();
    return match(true){
        $e instanceof ParseError=>'PHP_PARSE',
        $e instanceof TypeError=>'PHP_TYPE',
        $e instanceof Error=>'PHP_ERROR',
        default=>'BLOCKED'
    };
}
