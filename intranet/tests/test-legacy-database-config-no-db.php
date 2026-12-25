<?php
declare(strict_types=1);
// No database: isolated runtime and private config fixtures, no real secrets.
$root=sys_get_temp_dir().'/intra-legacy-db-'.bin2hex(random_bytes(8));
mkdir($root.'/app',0700,true); mkdir($root.'/private/config',0700,true);
foreach (['IntranetRuntimeEnvironment.php','IntranetLegacyDatabaseConfig.php'] as $name)
    copy(dirname(__DIR__).'/app/'.$name,$root.'/app/'.$name);
require $root.'/app/IntranetLegacyDatabaseConfig.php';
$env=['SIF_ENV','SIF_AEAT_ENABLED','SIF_LEGACY_DB_USER','SIF_LEGACY_DB_PASSWORD','INTRA_RUNTIME_SECRETS_FILE',
    'INTRA_MOODLE_CURRENT_DEV_DATABASE','INTRA_MOODLE_OLD_DEV_DATABASE'];
$prefixes=['INTRA_LEGACY_WEB_DB','INTRA_LEGACY_MOODLE_DB','INTRA_LEGACY_MOODLE_OLD_DB'];
foreach ($prefixes as $prefix) foreach (['HOST','NAME','USER','PASSWORD','PORT'] as $suffix) $env[]=$prefix.'_'.$suffix;
foreach (['SIF_LEGACY_INTRANET_DB','SIF_LEGACY_HISTORY_DB','SIF_DB','WEB_DB'] as $prefix)
    foreach (['USER','PASSWORD'] as $suffix) $env[]=$prefix.'_'.$suffix;
$old=[];foreach ($env as $key){$old[$key]=getenv($key);putenv($key);}
$doc=$_SERVER['DOCUMENT_ROOT']??null;unset($_SERVER['DOCUMENT_ROOT']);
$count=0;
$check=static function(bool $ok,string $label)use(&$count):void{if(!$ok)throw new LogicException($label);++$count;};
$reject=static function(string $profile,string $message)use($check):void{
    try{IntranetLegacyDatabaseConfig::read($profile);}catch(RuntimeException $e){$check($e->getMessage()===$message,$message);return;}
    throw new LogicException('Rejected configuration was accepted');
};
$bundle=static function(string $prefix,string $name,string $host='localhost'):void{
    foreach (['HOST'=>$host,'NAME'=>$name,'USER'=>'writer-'.$prefix,'PASSWORD'=>'synthetic-'.$prefix,'PORT'=>'3307'] as $k=>$v)putenv($prefix.'_'.$k.'='.$v);
};
$clear=static function(string $prefix):void{foreach(['HOST','NAME','USER','PASSWORD','PORT'] as $key)putenv($prefix.'_'.$key);};
try{
    $file=$root.'/private/config/runtime-secrets.ini';
    file_put_contents($file,"SIF_ENV=development\nSIF_AEAT_ENABLED=0\n"
        ."INTRA_LEGACY_WEB_DB_HOST=ini-host\nINTRA_LEGACY_WEB_DB_NAME=web_dev\nINTRA_LEGACY_WEB_DB_USER=ini-user\nINTRA_LEGACY_WEB_DB_PASSWORD=ini-secret\n"
        ."INTRA_LEGACY_MOODLE_DB_HOST=local-campus\nINTRA_LEGACY_MOODLE_DB_NAME=moodle_dev\nINTRA_LEGACY_MOODLE_DB_USER=campus-user\nINTRA_LEGACY_MOODLE_DB_PASSWORD=campus-secret\n"
        ."INTRA_MOODLE_CURRENT_DEV_DATABASE=moodle_dev\nINTRA_MOODLE_OLD_DEV_DATABASE=moodle_old_dev\n");
    putenv('INTRA_RUNTIME_SECRETS_FILE='.$file);
    putenv('INTRA_LEGACY_WEB_DB_HOST=process-host');
    $reject('WEB','INTRA_LEGACY_DB_INCOMPLETE');
    $check(getenv('INTRA_LEGACY_WEB_DB_PASSWORD')===false,'no mixing');
    $check(getenv('SIF_AEAT_ENABLED')==='0','flag preserved');
    $check(IntranetLegacyDatabaseConfig::read('MOODLE')['name']==='moodle_dev','complete INI group');
    $bundle($prefixes[0],'web_dev');
    $web=IntranetLegacyDatabaseConfig::read('WEB');
    $check($web['port']===3307 && $web['host']==='localhost','complete process group');
    putenv('INTRA_LEGACY_WEB_DB_NAME=gestio');
    $reject('WEB','INTRA_LEGACY_DB_ENVIRONMENT');
    $bundle($prefixes[0],'web_dev');
    putenv('SIF_LEGACY_DB_USER='.$web['user']);
    $reject('WEB','INTRA_LEGACY_DB_CREDENTIALS_NOT_SEPARATE');
    putenv('SIF_LEGACY_DB_USER');
    putenv('INTRA_LEGACY_WEB_DB_PORT=0');$reject('WEB','INTRA_LEGACY_DB_INVALID');
    $clear($prefixes[0]);
    file_put_contents($root.'/private/config/parametres-connexio-web.php','<?php $servidor="localhost"; $bbdd="web_dev"; $usuari="private-writer"; $pw="private-synthetic";');
    $check(IntranetLegacyDatabaseConfig::read('WEB')['user']==='private-writer','private fallback');
    putenv('INTRA_LEGACY_WEB_DB_USER=partial');$reject('WEB','INTRA_LEGACY_DB_INCOMPLETE');
    $clear($prefixes[0]);
    $bundle($prefixes[2],'moodle_old_dev');
    $check(IntranetLegacyDatabaseConfig::read('MOODLE_OLD')['name']==='moodle_old_dev','old campus');
    putenv('INTRA_LEGACY_MOODLE_OLD_DB_NAME=moodle_dev');$reject('MOODLE_OLD','INTRA_LEGACY_DB_ENVIRONMENT');
    putenv('INTRA_LEGACY_MOODLE_DB_NAME=moodle_prod');$reject('MOODLE','INTRA_LEGACY_DB_ENVIRONMENT');
    $check(getenv('SIF_AEAT_ENABLED')==='0','no activation');
}finally{
    foreach($old as $key=>$value)putenv($key.($value===false?'':'='.$value));
    if($doc!==null)$_SERVER['DOCUMENT_ROOT']=$doc;
    foreach (glob($root.'/private/config/*')?:[] as $path)unlink($path);
    foreach (glob($root.'/app/*')?:[] as $path)unlink($path);
    rmdir($root.'/private/config');rmdir($root.'/private');rmdir($root.'/app');rmdir($root);
}
echo "INTRA legacy database config: $count checks PASS (no DB)\n";
