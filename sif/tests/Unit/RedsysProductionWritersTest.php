<?php
declare(strict_types=1);
// No database, transport, live configuration or queue.
use Prisma\Sif\Database\RedsysProductionWriters as Writers;
use Prisma\Sif\Database\Uc047LegacyWebWriterConnection as Summary;
use Prisma\Sif\Database\TransitionalWebGrantBoundary as Grants;
require dirname(__DIR__,2).'/src/autoload.php';
putenv('SIF_REDSYS_SHARED_WEB_ACCOUNT_PROD_ENABLED=0');
$n=0;
function verifyWriters(bool $ok):void {
    global $n;
    if (!$ok) throw new LogicException('Failed writer check '.($n+1));
    ++$n;
}
$dsn='mysql:host=fixture.invalid;dbname=web';
$config=['env'=>'production','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false],
    'db'=>['user'=>'ledger','password'=>'fixture-db'],
    'legacy_db'=>['dsn'=>$dsn,'user'=>'reader','password'=>'fixture-reader']];
$flags=['SIF_ENV'=>'production','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_UC047_WEB_WRITE_ENABLED'=>'1','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED'=>'1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED'=>'1',
    'SIF_REDSYS_WEB_WRITER_USER'=>'payment','SIF_REDSYS_WEB_WRITER_PASSWORD'=>'fixture-payment',
    'SIF_UC047_WEB_WRITE_USER'=>'summary','SIF_UC047_WEB_WRITE_PASSWORD'=>'fixture-summary'];
foreach ($flags as $key=>$value) putenv($key.'='.$value);
foreach (['SIF_UC047_WEB_WRITE_DSN','SIF_REDSYS_WEB_WRITER_DSN'] as $name) putenv($name);
verifyWriters(Writers::requested($config));
verifyWriters(!Writers::requested(['env'=>'preproduction']));
verifyWriters(!in_array(false,Writers::checks($config),true));
$summary=Writers::settings($config,'SIF_UC047_WEB_WRITE');
verifyWriters($summary['dsn']===$dsn && $summary['user']==='summary');
verifyWriters(Summary::preflight($config,['enabled'=>'1']+$summary)['database']==='web');
foreach ($flags as $key=>$value) {
    putenv($key);
    verifyWriters(in_array(false,Writers::checks($config),true));
    putenv($key.'='.$value);
}
foreach (['SIF_UC047_WEB_WRITE_USER'=>'payment','SIF_UC047_WEB_WRITE_PASSWORD'=>'fixture-payment',
          'SIF_REDSYS_WEB_WRITER_USER'=>'reader','SIF_REDSYS_WEB_WRITER_PASSWORD'=>'fixture-db',
          'SIF_UC047_WEB_WRITE_DSN'=>'mysql:dbname=web_dev','SIF_REDSYS_WEB_WRITER_DSN'=>'mysql:dbname=other'] as $key=>$value) {
    putenv($key.'='.$value);
    verifyWriters(in_array(false,Writers::checks($config),true));
    putenv(isset($flags[$key])?$key.'='.$flags[$key]:$key);
}
$read=['GRANT SELECT ON `web`.* TO fixture'];
$payment=[...$read,'GRANT UPDATE (PAGAMENT, `DATA PAG`, `INSC CURS`, OBSERVACIONS) ON `web`.`inscripcions` TO fixture'];
$cols='uuid_factura,source_type,source_id,version_no,num_visible,estat_cobrament,snapshot_hash,projection_key';
$invoice=[...$read,'GRANT UPDATE (FACTURA_RELACIONADA,OBSERVACIONS) ON `web`.`inscripcions` TO fixture',
    'GRANT UPDATE (OBSERVACIONS) ON `web`.`regal` TO fixture',
    "GRANT INSERT ($cols), UPDATE (version_no,num_visible,estat_cobrament,snapshot_hash,projection_key,updated_at) ON `web`.`sif_legacy_summary_state` TO fixture",
    "GRANT INSERT ($cols) ON `web`.`sif_legacy_summary_history` TO fixture"];
foreach (['reader'=>$read,'redsys_projection'=>$payment,'invoice_summary'=>$invoice] as $profile=>$grants) {
    Grants::assertGrants($grants,'web',$profile);
    foreach ([$read,$payment,$invoice,[...$grants,'GRANT UPDATE ON `web`.* TO fixture']] as $wrong) {
        if ($wrong===$grants) continue;
        try {Grants::assertGrants($wrong,'web',$profile);verifyWriters(false);}
        catch (DomainException) {verifyWriters(true);}
    }
}
echo "PASS $n PROD writer checks\n";
