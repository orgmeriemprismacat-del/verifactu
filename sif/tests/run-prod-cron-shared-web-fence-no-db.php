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
    $off=RedsysProductionWriters::checks($config);
    check(RedsysProductionWriters::legacySummaryRequested(),'explicit OFF with qualified fence allowed');
    check(($off['shared_legacy_summary_mode']??false) && !isset($off['uc047_enabled']),'OFF not mistaken for failed admission');
    check($off['shared_fence_coherent'] && $off['shared_web_account'],'OFF retains all identity and fence checks');
    check(RedsysSharedWebSession::roleRequested('legacy_summary') && !RedsysSharedWebSession::roleRequested('summary'),'only legacy summary role admitted');
    $note="UPDATE regal SET OBSERVACIONS = CASE WHEN LOCATE(?, COALESCE(OBSERVACIONS, '')) > 0 THEN OBSERVACIONS ELSE CONCAT(COALESCE(OBSERVACIONS, ''), ?) END WHERE ID = ?";
    $journal="INSERT INTO sif_legacy_summary_history (UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    check(RedsysSharedWebSession::allows('legacy_summary',$note),'existing REGAL note allowed');
    check(!RedsysSharedWebSession::allows('legacy_summary',$journal),'journal writes forbidden in legacy lane');
    check(!RedsysSharedWebSession::allows('legacy_summary','UPDATE inscripcions SET PAGAMENT = ? WHERE ID = ? AND IDPAG = ?'),'balance writes forbidden in legacy summary lane');
    check(!RedsysSharedWebSession::allows('payment',$note),'summary writes forbidden on payment session');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=0');
    check(!RedsysProductionWriters::legacySummaryRequested() && !RedsysProductionWriters::checks($config)['shared_fence_coherent'],'half-qualified rejected in OFF mode');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED=0');
    check(!RedsysProductionWriters::legacySummaryRequested() && !RedsysProductionWriters::checks($config)['uc047_enabled'],'both fences OFF rejected');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED=1');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=1');
    putenv('SIF_REDSYS_SHARED_WEB_ACCOUNT_PROD_ENABLED=0');
    check(!RedsysProductionWriters::legacySummaryRequested() && !RedsysSharedWebSession::roleRequested('legacy_summary'),'dedicated mode cannot use legacy lane');
    putenv('SIF_REDSYS_SHARED_WEB_ACCOUNT_PROD_ENABLED=1');
    putenv('SIF_UC047_WEB_WRITE_ENABLED');
    check(!RedsysProductionWriters::legacySummaryRequested(),'unset flag not explicit OFF authorization');
    putenv('SIF_UC047_WEB_WRITE_ENABLED=0');
    putenv('SIF_FISCAL_QR_ENABLED=1');
    check(!RedsysProductionWriters::legacySummaryRequested(),'fiscal mode OFF lane rejected');
    putenv('SIF_FISCAL_QR_ENABLED=0');
    putenv('SIF_UC047_WEB_WRITE_ENABLED=1');
    check(!RedsysSharedWebSession::roleRequested('legacy_summary') && RedsysSharedWebSession::roleRequested('summary'),'ON keeps journal admission');
    check(!ConnectionFactory::cronWebReaderContext(),'unlisted caller denied');
    try { ConnectionFactory::makeCronWebReader($config); throw new LogicException('unexpected connection'); }
    catch (RuntimeException $e) {check($e->getMessage()==='CRON_WEB_READER_CONTEXT','unlisted caller blocked before DB');}
    check(!RedsysSharedWebSession::allows('payment','DELETE FROM inscripcions'),'arbitrary DML rejected');
    check(!RedsysSharedWebSession::allows('summary','UPDATE inscripcions SET PAGAMENT = ? WHERE ID = ?'),'cross-role DML rejected');
    check(!RedsysSharedWebSession::allows('payment','SELECT 1; UPDATE inscripcions SET PAGAMENT=0'),'multi-statement rejected');
    echo "PASS: four flags and negative security cases (27 checks)\n";
} finally { foreach($old as $k=>$v) $v===false?putenv($k):putenv($k.'='.$v); }
