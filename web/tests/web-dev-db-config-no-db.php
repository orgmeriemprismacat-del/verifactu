<?php
declare(strict_types=1);

require_once __DIR__.'/../app/inc/WebRuntimeSecrets.php';
require_once __DIR__.'/../app/inc/WebDatabaseConfig.php';
require_once __DIR__.'/../app/inc/CourseRegistrationDevActivation.php';

$root = sys_get_temp_dir().'/web-dev-db-config-'.bin2hex(random_bytes(6));
mkdir($root.'/public',0700,true);
mkdir($root.'/private/config',0700,true);
$ini = $root.'/private/config/runtime-secrets.ini';
$log = $root.'/private/test.log';
ini_set('log_errors','1');
ini_set('error_log',$log);
$keys = ['SIF_ENV','WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER','WEB_DB_PASSWORD','WEB_DB_PORT',
    'WEB_RUNTIME_SECRETS_LOADED','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV','SIF_DB_PASSWORD','SIF_DB_USER',
    'SIF_LEGACY_DB_USER','SIF_UC002_WEB_WRITER_USER','SIF_CLAIM_WEB_WRITER_USER','SIF_REDSYS_WEB_WRITER_USER',
    'SIF_UC047_WEB_WRITE_USER'];
$original = [];
foreach ($keys as $k) $original[$k]=getenv($k);
$originalHost = $_SERVER['HTTP_HOST'] ?? null;
$fixture = [
    'SIF_ENV'=>'development', 'WEB_DB_NAME'=>'web_dev',
    'WEB_DB_HOST'=>'fixture-host','WEB_DB_USER'=>'fixture-user',
    'WEB_DB_PASSWORD'=>'fixture-password','WEB_DB_PORT'=>'3307',
];
$attempted = new ReflectionProperty(WebRuntimeSecrets::class,'attempted');
$attempted->setAccessible(true);
$check = static function(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    echo "PASS ".$label."\n";
};
$setup = static function(?array $file,array $process=[],string $host='web-dev.prisma.cat') use ($keys,$ini,$log,$attempted): void {
    foreach ($keys as $k) putenv($k);
    foreach ($process as $k=>$v) putenv($k.'='.$v);
    $_SERVER['HTTP_HOST']=$host;
    if (is_file($ini)) unlink($ini);
    if (is_file($log)) unlink($log);
    if ($file !== null) {
        $contents = '';
        foreach ($file as $k=>$v) $contents .= $k.'="'.addcslashes($v,'"\\').'"'."\n";
        file_put_contents($ini,$contents);
    }
    $attempted->setValue(null,false);
};
$reject = static function(callable $fn,string $message) use ($check): void {
    try { $fn(); } catch (RuntimeException $e) { $check($e->getMessage()===$message,$message); return; }
    throw new RuntimeException('FAIL expected rejection '.$message);
};
$diagnostic = static function(string $needle) use ($log,$check): void {
    $text = (string) @file_get_contents($log);
    $check(str_contains($text,$needle),'diagnostic '.$needle);
    foreach (['fixture-password','fixture-user','fixture-host','private-sif-password','other-user'] as $secret) {
        if (str_contains($text,$secret)) throw new RuntimeException('FAIL diagnostic leaks value');
    }
};
try {
    $setup($fixture+['SIF_DB_PASSWORD'=>'private-sif-password']);
    $check(WebRuntimeSecrets::load($root),'load absent environment');
    $cfg=WebDatabaseConfig::read();
    $check($cfg['name']==='web_dev' && $cfg['port']===3307 && getenv('SIF_DB_PASSWORD')===false,'existing WEB only');
    $blankProcess=array_fill_keys(array_keys($fixture),''); unset($blankProcess['WEB_DB_PASSWORD']);
    $setup($fixture,$blankProcess+['SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'0']);
    WebRuntimeSecrets::load($root);
    $cfg=WebDatabaseConfig::read();
    $check($cfg['user']===$fixture['WEB_DB_USER'] && $cfg['password']===$fixture['WEB_DB_PASSWORD'] && $cfg['port']===3307,'DEV blanks filled');
    $check(getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='0','flag unchanged');
    $diagnostic('result=PRIVATE_BUNDLE_SELECTED');
    $setup($fixture,['WEB_DB_USER'=>'','WEB_DB_PASSWORD'=>'fixture-password','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1'],'web-dev.prisma.cat:443');
    WebRuntimeSecrets::load($root);
    $check(WebDatabaseConfig::read()['name']==='web_dev','matching partial process config');
    $check(getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1','existing active fence unchanged');
    putenv('SIF_DB_USER=fixture-user');
    try { WebDatabaseConfig::read(); throw new LogicException('guard did not reject'); }
    catch (RuntimeException $e) { $check($e->getCode()===409,'legacy guard still active'); }
    $setup($fixture,['WEB_DB_NAME'=>'','WEB_DB_HOST'=>'','WEB_DB_USER'=>'','WEB_DB_PASSWORD'=>'']);
    WebRuntimeSecrets::load($root);
    $check(WebDatabaseConfig::read()['password']===$fixture['WEB_DB_PASSWORD'],'entire missing WEB account recovered atomically');
    // Simulate SAPI masking a successful putenv(): all raw values disappear
    // after the private bundle is admitted. Every consumer still uses it.
    foreach (['WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER','WEB_DB_PASSWORD','WEB_DB_PORT'] as $name) putenv($name.'=');
    $check(WebDatabaseConfig::read()===['host'=>'fixture-host','name'=>'web_dev','user'=>'fixture-user',
        'password'=>'fixture-password','port'=>3307,'charset'=>'utf8mb4'],'SAPI-shadowed raw environment uses private bundle');
    $check(WebRuntimeSecrets::databaseValue('WEB_DB_NAME')==='web_dev','shared gate reads same DB name');
    $beforePricing=getenv('WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED');
    putenv('WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=0');
    $check(!CourseRegistrationDevActivation::pricingFromEnvironment(),'explicit pricing flag off remains off');
    putenv('WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=1');
    $check(CourseRegistrationDevActivation::pricingFromEnvironment(),'existing pricing flag reads canonical schema under shadowing');
    putenv($beforePricing===false?'WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED':'WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED='.$beforePricing);
    putenv('WEB_DB_NAME=web_pre');
    $reject(fn()=>WebDatabaseConfig::read(),'WEB_DATABASE_CONFIGURATION_INVALID');
    $diagnostic('result=PRIVATE_BUNDLE_CHANGED field=WEB_DB_NAME');
    $setup($fixture,['WEB_DB_NAME'=>'web_dev','WEB_DB_HOST'=>'fixture-host','WEB_DB_USER'=>'fixture-user','WEB_DB_PASSWORD'=>'']);
    $reject(fn()=>WebRuntimeSecrets::load($root),'Conflicting WEB private database configuration.');
    $check(getenv('WEB_DB_PASSWORD')==='', 'explicit blank password on partial account preserved');
    $diagnostic('result=PRIVATE_BUNDLE_CONFLICT field=WEB_DB_PASSWORD');
    $setup($fixture,['WEB_DB_USER'=>'other-user','WEB_DB_HOST'=>'']);
    $reject(fn()=>WebRuntimeSecrets::load($root),'Conflicting WEB private database configuration.');
    $check(getenv('WEB_DB_HOST')==='' && getenv('WEB_DB_USER')==='other-user','no credential overwritten on conflict');
    $diagnostic('result=PRIVATE_BUNDLE_CONFLICT field=WEB_DB_USER');
    $incomplete=$fixture; unset($incomplete['WEB_DB_PASSWORD']);
    $setup($incomplete,['WEB_DB_USER'=>'','WEB_DB_PASSWORD'=>'']);
    WebRuntimeSecrets::load($root);
    $reject(fn()=>WebDatabaseConfig::read(),'WEB_DATABASE_CONFIGURATION_INVALID');
    $diagnostic('result=PRIVATE_BUNDLE_INCOMPLETE');
    $diagnostic('WEB_DB_USER_MISSING,WEB_DB_PASSWORD_MISSING');
    $diagnostic('ini_loaded=1');
    $setup(null,['WEB_RUNTIME_SECRETS_LOADED'=>'1']);
    $check(!WebRuntimeSecrets::load($root) && !WebRuntimeSecrets::loaded(),'missing file cannot inherit a loaded marker');
    $reject(fn()=>WebDatabaseConfig::read(),'WEB_DATABASE_CONFIGURATION_INVALID');
    $diagnostic('ini_loaded=0');
    $setup($fixture,array_replace($fixture,['WEB_DB_PORT'=>'invalid']));
    WebRuntimeSecrets::load($root);
    $reject(fn()=>WebDatabaseConfig::read(),'WEB_DATABASE_CONFIGURATION_INVALID');
    $diagnostic('fields=WEB_DB_PORT_INVALID');
    $pre=array_replace($fixture,['SIF_ENV'=>'preproduction','WEB_DB_NAME'=>'web_pre']);
    $setup($pre,['WEB_DB_USER'=>''],'web-pre.prisma.cat');
    WebRuntimeSecrets::load($root);
    $reject(fn()=>WebDatabaseConfig::read(),'WEB_DATABASE_CONFIGURATION_INVALID');
    $check(getenv('WEB_DB_USER')==='','PRE blank not overridden');
    $setup($fixture,['SIF_ENV'=>'production']);
    $reject(fn()=>WebRuntimeSecrets::load($root),'Conflicting WEB environment configuration.');
    $setup($fixture,array_replace($fixture,['WEB_DB_USER'=>'other-user']));
    WebRuntimeSecrets::load($root);
    $check(WebDatabaseConfig::read()['user']==='other-user','complete process config retains precedence');
    $defaultPort=$fixture; unset($defaultPort['WEB_DB_PORT']);
    $setup($defaultPort,['WEB_DB_USER'=>'']);
    WebRuntimeSecrets::load($root);
    $check(WebDatabaseConfig::read()['port']===3306,'default port preserved');
    // The true SAPI and local process views differ on CGI/FastCGI; test the
    // exact admission function with both views (no DB or synthetic enrollment).
    $select=new ReflectionMethod(WebRuntimeSecrets::class,'selectDevDatabaseBundle');
    $select->setAccessible(true);
    $raw=array_fill_keys(['WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER','WEB_DB_PASSWORD','WEB_DB_PORT'],'');
    $local=array_intersect_key($fixture,$raw);
    $check($select->invoke(null,$fixture,$raw,$local)===$local,'shadowed SAPI with matching local view admits full bundle');
    $local['WEB_DB_USER']='other-user';
    $reject(fn()=>$select->invoke(null,$fixture,$raw,$local),'Conflicting WEB private database configuration.');
    echo "WEB DEV DB CONFIG PASS\n";
} finally {
    foreach ($original as $k=>$v) putenv($v===false?$k:$k.'='.$v);
    if ($originalHost===null) unset($_SERVER['HTTP_HOST']); else $_SERVER['HTTP_HOST']=$originalHost;
    foreach ([$ini,$log] as $file) if (is_file($file)) unlink($file);
    rmdir($root.'/private/config'); rmdir($root.'/private'); rmdir($root.'/public'); rmdir($root);
}
