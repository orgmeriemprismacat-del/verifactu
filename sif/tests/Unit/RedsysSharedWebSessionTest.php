<?php
declare(strict_types=1);

use Prisma\Sif\Database\RedsysProductionWriters as Writers;
use Prisma\Sif\Database\RedsysSharedWebSession as Session;
$root=dirname(__DIR__,2);
require $root.'/src/autoload.php';
$n=0;
function checkShared(bool $ok):void {
    global $n;
    ++$n;
    if (!$ok) throw new LogicException("Shared writer assertion $n");
}
$config=['env'=>'production','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false],
    'db'=>['dsn'=>'mysql:host=fixture.invalid;dbname=factures','user'=>'ledger','password'=>'fixture-db'],
    'legacy_db'=>['dsn'=>'mysql:host=fixture.invalid;dbname=web','user'=>'web','password'=>'fixture-web']];
foreach ($config['legacy_db'] as $name=>$value) putenv('SIF_LEGACY_DB_'.strtoupper($name).'='.$value);
foreach (['SIF_UC047_WEB_WRITE','SIF_REDSYS_WEB_WRITER'] as $prefix)
    foreach (['_DSN','_USER','_PASSWORD'] as $suffix) putenv($prefix.$suffix);
$flags=['SIF_ENV'=>'production','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_UC047_WEB_WRITE_ENABLED'=>'1','SIF_REDSYS_SHARED_WEB_ACCOUNT_PROD_ENABLED'=>'1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED'=>'0',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED'=>'0'];
foreach ($flags as $name=>$v) putenv($name.'='.$v);
checkShared(!in_array(false,Writers::checks($config),true));
foreach ($flags as $name=>$v) {
    putenv($name.'='.($v==='0'?'1':'0'));
    checkShared(in_array(false,Writers::checks($config),true));
    putenv($name.'='.$v);
}
foreach (['SIF_UC047_WEB_WRITE_USER','SIF_REDSYS_WEB_WRITER_USER'] as $key) {
    putenv($key.'=mixed');
    checkShared(!Writers::checks($config)['shared_mode_exclusive']);
    putenv($key);
}
$bad=$config;
$bad['legacy_db']['dsn']='mysql:dbname=web_dev';
checkShared(!Writers::checks($bad)['shared_web_account']);
foreach (['DELETE FROM inscripcions','UPDATE inscripcions SET PAGAMENT = ?',
    'UPDATE inscripcions SET A_PAGAR=? WHERE ID=?','SELECT 1; DELETE FROM regal',
    'SELECT * INTO OUTFILE ? FROM regal','INSERT INTO regal VALUES (?)'] as $sql) {
    foreach (['summary','payment'] as $role) checkShared(!Session::allows($role,$sql));
}
// Check the actual parameterized SQL in the production services without running it.
$found=0;
foreach (['Repository/LegacySyncRepository','Repository/VersionedLegacySummaryRepository',
    'Service/CourseLegacyPaymentSyncService','Service/SharedReceiptLegacyProjectionService',
    'Service/WithdrawnDebtLegacyPaymentSyncService','Service/UsocStudentLegacyPaymentSyncService'] as $path) {
    foreach (token_get_all(file_get_contents($root.'/src/'.$path.'.php')) as $token) {
        if (!is_array($token) || $token[0]!==T_CONSTANT_ENCAPSED_STRING) continue;
        $sql=str_replace(["\\'","\\n"],["'","\n"],substr($token[1],1,-1));
        if (!preg_match('/^(UPDATE |INSERT INTO )/i',$sql) || str_contains($sql,'SET A_PAGAR')) continue;
        $summary=str_contains($sql,'FACTURA_RELACIONADA') || str_starts_with($sql,'UPDATE regal')
            || str_contains($sql,'sif_legacy_summary_');
        checkShared(Session::allows($summary?'summary':'payment',$sql));
        checkShared(!Session::allows($summary?'payment':'summary',$sql));
        if (str_contains($sql,'WHERE IDPAG = ?')) {
            checkShared(Session::allows('payment',$sql.' AND ID IN (?,?)'));
            checkShared(!Session::allows('payment',$sql.' AND ID IN (?) OR 1=1'));
        }
        ++$found;
    }
}
checkShared($found===12);
echo "PASS $n shared WEB checks\n";
