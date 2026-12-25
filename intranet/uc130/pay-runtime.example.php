<?php
declare(strict_types=1);
/** Private PAY runtime template. Copy OUTSIDE the PAY DocumentRoot and select
 * with SIF_UC130_RUNTIME_FILE only after owner/operator review. No flags, bank
 * credentials, bank requests or email. Native SIF config owns its own PDO.
 * DEV and PRE use the same browser return contract with independent data.
 * TEST still has no accepted native return contract.
 */
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){http_response_code(404);return;}
$public=realpath((string)(getenv('SIF_UC130_PAY_DOCUMENT_ROOT')?:($_SERVER['DOCUMENT_ROOT']??'')));
$secret=getenv('SIF_UC130_GRANT_SECRET');
$dsn=getenv('SIF_UC130_COMMERCIAL_DB_DSN');$user=getenv('SIF_UC130_COMMERCIAL_DB_USER');$password=getenv('SIF_UC130_COMMERCIAL_DB_PASSWORD');
if(!in_array(getenv('SIF_ENV'),['development','preproduction'],true)||!$public||!is_dir($public)
    ||str_starts_with((string)realpath(__FILE__),rtrim($public,'/').'/')
    ||!is_string($secret)||strlen($secret)<32||!is_string($dsn)||!str_starts_with($dsn,'mysql:')
    ||!is_string($user)||$user===''||!is_string($password)||$password==='')throw new RuntimeException('UC130_PAY_PRIVATE_RUNTIME_UNAVAILABLE',503);
$commercial=new PDO($dsn,$user,$password,[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,
]);
if($commercial->query('SELECT DATABASE()')->fetchColumn()!==
    (getenv('SIF_ENV')==='preproduction'?'intra_pre':'intra_dev'))
    throw new RuntimeException('UC130_PAY_COMMERCIAL_DATABASE_BOUNDARY',503);
// SELECT + LOCK TABLES on the required commercial tables, no commercial DML.
// The same separately provisioned secret binds Intranet grants and PAY launch.
return ['commercial_db'=>$commercial,'grant_secret'=>$secret];
