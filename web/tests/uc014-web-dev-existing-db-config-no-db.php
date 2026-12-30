<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/inc/WebRuntimeSecrets.php';
require dirname(__DIR__).'/app/inc/WebDatabaseConfig.php';
$root=sys_get_temp_dir().'/web-dev-existing-config-'.bin2hex(random_bytes(5));
mkdir($root.'/private/config',0700,true);mkdir($root.'/public',0700,true);
$config=$root.'/private/config/runtime-secrets.ini';
try {
    $_SERVER['HTTP_HOST']='web-dev.prisma.cat';
    foreach (['SIF_ENV=development','WEB_DB_NAME=','WEB_DB_HOST=','WEB_DB_USER=','WEB_DB_PORT=',
        'WEB_DB_PASSWORD','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0','SIF_DB_PASSWORD'] as $v) putenv($v);
    file_put_contents($config,"SIF_ENV=development\nWEB_DB_NAME=web_dev\nWEB_DB_HOST=localhost\nWEB_DB_USER=example\nWEB_DB_PORT=3307\nWEB_DB_PASSWORD=fixture-only\nSIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1\nSIF_DB_PASSWORD=not-to-import\n");
    if (!WebRuntimeSecrets::load($root)) throw new RuntimeException('INI not loaded');
    $db=WebDatabaseConfig::read();
    if ($db!==['host'=>'localhost','name'=>'web_dev','user'=>'example','password'=>'fixture-only','port'=>3307,'charset'=>'utf8mb4'])
        throw new RuntimeException('Existing WEB DEV config not recovered');
    if (getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='0'||getenv('SIF_DB_PASSWORD')!==false)
        throw new RuntimeException('Unexpected flag/secret import');
    putenv('WEB_DB_NAME=web_pre');
    try {WebDatabaseConfig::read();throw new LogicException('Wrong environment accepted');}
    catch (RuntimeException $error) {if($error->getMessage()!=='WEB_DATABASE_CONFIGURATION_INVALID'||$error->getCode()!==503)throw $error;}
    echo "PASS: blank WEB DEV connection placeholders, flags unchanged, wrong DB rejected\n";
} finally {
    unlink($config);rmdir($root.'/private/config');rmdir($root.'/private');rmdir($root.'/public');rmdir($root);
}
