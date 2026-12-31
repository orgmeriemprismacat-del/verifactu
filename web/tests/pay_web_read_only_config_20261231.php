<?php
declare(strict_types=1);
// Configuration and SQL-only regression. No DB socket, real data or payment.
require_once dirname(__DIR__).'/app/inc/WebDatabaseConfig.php';
require_once dirname(__DIR__).'/app/inc/WebReadOnlySession.php';
require_once dirname(__DIR__).'/app/ConnexioBBDD_PreparedStatment.php';
$env = ['SIF_ENV'=>'development','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1',
    'WEB_DB_HOST'=>'localhost','WEB_DB_NAME'=>'web_dev','WEB_DB_PORT'=>'3306',
    'WEB_DB_USER'=>'synthetic_web_reader','WEB_DB_PASSWORD'=>'synthetic-not-a-credential',
    'SIF_LEGACY_DB_USER'=>'synthetic_web_reader'];
foreach ($env as $key=>$value) putenv($key.'='.$value);
$n=0;
function check(bool $ok):void {global $n; if (!$ok) throw new RuntimeException('check failed #'.($n+1)); ++$n;}
function deny(callable $fn,int $code):void {try {$fn();} catch (RuntimeException $e) {check($e->getCode()===$code);return;} throw new RuntimeException('expected denial');}
// Reproduce the exact log exception with an overlapping synthetic WEB/legacy reader identity.
deny(fn()=>WebDatabaseConfig::read(),409);
// Explicit read-only profile must succeed without invoking any writer assertion.
$reader = new ConnexioBBDDSTMT('READ_ONLY');
check($reader->nomBD==='web_dev');
check($reader->nomUsuari==='synthetic_web_reader');
check(WebDatabaseConfig::readOnly()['name']==='web_dev');
deny(fn()=>new ConnexioBBDDSTMT(),409);
deny(fn()=>WebDatabaseConfig::readDedicated('ENROLLMENT'),409);
// Even the permitted reader config is limited to the configured WEB environment.
putenv('WEB_DB_NAME=gestio'); deny(fn()=>WebDatabaseConfig::readOnly(),503);
putenv('WEB_DB_NAME=web_dev'); putenv('WEB_DB_HOST=p:localhost'); deny(fn()=>WebDatabaseConfig::readOnly(),503);
putenv('WEB_DB_HOST=localhost'); putenv('WEB_DB_PORT=0'); deny(fn()=>WebDatabaseConfig::readOnly(),503);
putenv('WEB_DB_PORT=3306');
WebReadOnlySession::assertSelect('SELECT IDPAG FROM inscripcions WHERE ID=? LIMIT 2');
WebReadOnlySession::assertSelect('SELECT ID, TIPUS_INSC FROM inscripcions WHERE IDPAG=? AND NOT EXISTS (SELECT 1 FROM inscripcions other WHERE other.IDPAG=inscripcions.IDPAG AND other.ID<>inscripcions.ID) LIMIT 2');
foreach (['UPDATE inscripcions SET PAGAMENT=1','SELECT * FROM inscripcions FOR UPDATE','SELECT * FROM gestio.inscripcions','SELECT GET_LOCK(?, 10)','SELECT 1; DELETE FROM inscripcions'] as $sql) deny(fn()=>WebReadOnlySession::assertSelect($sql),409);
// Unrelated legitimate writer configuration is still validated by the original guard.
putenv('WEB_DB_USER=synthetic_dedicated_shared');
check(WebDatabaseConfig::read()['user']==='synthetic_dedicated_shared');
echo 'PASS '.$n.' assertions'.PHP_EOL;
