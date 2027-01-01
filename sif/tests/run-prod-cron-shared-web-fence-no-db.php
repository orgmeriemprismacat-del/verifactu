<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\RedsysProductionWriters;
use Prisma\Sif\Database\RedsysSharedWebSession;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\ManualLinkedRuntime;

function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
$dsn='mysql:host=fixture.invalid;dbname=web;charset=utf8mb4';
$config=['env'=>'production','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false],
    'db'=>['dsn'=>'mysql:host=fixture.invalid;dbname=factures','user'=>'dummy_sif','password'=>'dummy_sif_password'],
    'legacy_db'=>['dsn'=>$dsn,'user'=>'dummy_web','password'=>'dummy_web_password']];
$vars=['SIF_ENV'=>'production','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_REDSYS_SHARED_WEB_ACCOUNT_PROD_ENABLED'=>'1','SIF_UC047_WEB_WRITE_ENABLED'=>'1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED'=>'1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED'=>'1',
    'SIF_LEGACY_DB_DSN'=>$dsn,'SIF_LEGACY_DB_USER'=>'dummy_web','SIF_LEGACY_DB_PASSWORD'=>'dummy_web_password'];
foreach (['SIF_REDSYS_WEB_WRITER','SIF_UC047_WEB_WRITE'] as $p)
    foreach (['_DSN','_USER','_PASSWORD'] as $suffix) $vars[$p.$suffix]='';
$old=[];foreach($vars as $k=>$v){$old[$k]=getenv($k);putenv($k.'='.$v);}
try {
    $checks=RedsysProductionWriters::checks($config);
    check(ManualLinkedRuntime::fenceRequested() && ManualLinkedRuntime::fenceEnabled(),'fence preserved');
    check($checks['shared_fence_coherent'] && $checks['shared_mode_exclusive'] && $checks['shared_web_account'],'authorized four flags coexist');
    check($checks['shared_cli_only']===(PHP_SAPI==='cli'),'CLI gate retained');
    check($checks['uc047_enabled'] && $checks['production_transitional'],'business gates retained');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=0');
    check(!RedsysProductionWriters::checks($config)['shared_fence_coherent'],'half-qualified fence denied');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=1');
    putenv('SIF_REDSYS_WEB_WRITER_USER=other');
    check(!RedsysProductionWriters::checks($config)['shared_mode_exclusive'],'dedicated credentials cannot mix');
    putenv('SIF_REDSYS_WEB_WRITER_USER=');
    putenv('SIF_LEGACY_DB_USER=wrong');
    check(!RedsysProductionWriters::checks($config)['shared_web_account'],'changed credential denied');
    putenv('SIF_LEGACY_DB_USER=dummy_web');
    putenv('SIF_AEAT_ENABLED=1');
    check(!RedsysProductionWriters::checks($config)['production_transitional'],'AEAT active denied');
    putenv('SIF_AEAT_ENABLED=0');
    putenv('SIF_UC047_WEB_WRITE_ENABLED=0');
    check(!RedsysProductionWriters::checks($config)['uc047_enabled'],'UC047 off denied');
    putenv('SIF_UC047_WEB_WRITE_ENABLED=1');
    check(!ConnectionFactory::cronWebReaderContext(),'unlisted caller denied');
    try { ConnectionFactory::makeCronWebReader($config); throw new LogicException('unexpected connection'); }
    catch (RuntimeException $e) {check($e->getMessage()==='CRON_WEB_READER_CONTEXT','unlisted caller blocked before DB');}
    check(!RedsysSharedWebSession::allows('payment','DELETE FROM inscripcions'),'arbitrary DML rejected');
    check(!RedsysSharedWebSession::allows('summary','UPDATE inscripcions SET PAGAMENT = ? WHERE ID = ?'),'cross-role DML rejected');
    check(!RedsysSharedWebSession::allows('payment','SELECT 1; UPDATE inscripcions SET PAGAMENT=0'),'multi-statement rejected');
    echo "PASS: four flags and negative security cases (14 checks)\n";
} finally { foreach($old as $k=>$v) $v===false?putenv($k):putenv($k.'='.$v); }
