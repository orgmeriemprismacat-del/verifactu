<?php
declare(strict_types=1);
// Uses existing DEV token gate or CLI; no tables, approvals or flags changed.
if (PHP_SAPI!=='cli'&&!defined('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED')) {
    http_response_code(404);exit(2);
}
require_once dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\Cur010PhpAdmissionReadiness as Readiness;
use Prisma\Sif\Service\Cur010ProjectionScope;
use Prisma\Sif\Service\PendingRefundRuntimeOwner;
use Prisma\Sif\Service\StudentWalletSummary;
use Prisma\Sif\Service\Fac044DevPreflightDiagnostics as Diagnostics;
use Prisma\Sif\Service\IndividualSpecialistCancellationReadiness as WithdrawalReadiness;

$out=['diagnostic_only'=>true,'actual_writer_cases'=>'NOT_TESTED_BY_THIS_DIAGNOSTIC',
    'receipt_ownership'=>'NOT_TESTED_BY_THIS_DIAGNOSTIC','qualification'=>'NOT_CHECKED'];
$sif=$web=null;$name=null;$stage='CONFIG';
$lock=static function(PDO $db,string $sql,string $name):string {
    $q=$db->prepare($sql);
    if (!$q||!$q->execute([$name])) throw new RuntimeException('LOCK_QUERY');
    return (string)$q->fetchColumn();
};
try {
    $sifSharedDevOwner='FAC044';
    $config=require dirname(__DIR__).'/config/sif.php';
    if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_ONLY');
    $stage='OWNER';
    $out['custody']=Diagnostics::custody(dirname(__DIR__));
    try {
        $owner=PendingRefundRuntimeOwner::load($config);
        $out['owner']=$owner===null?'NOT_ENABLED':'LOADED';
    } catch (Throwable $e) {
        $out['owner']=StudentWalletSummary::ownerConfigurationReview($e)??'OWNER_UNAVAILABLE';
    }
    $stage='CONNECT';
    $sif=ConnectionFactory::make($config);$web=ConnectionFactory::makeLegacy($config);
    $pair=Cur010ProjectionScope::pair($sif,$web);
    $out['physical_scope']='VERIFIED_DEV_PAIR';
    $out['server_uuid']=$pair[1];
    $out['sessions']=$pair[0];
    $out['runtime_schema']=Readiness::runtimeStatus($web);
    $out['pay_release_sha256']=Readiness::releaseDigest();
    $stage='STRICT_SCHEMA';
    $strict=Readiness::strictSchemaDiagnostic($web);
    $out['strict_schema_status']=$strict['status'];
    $out['strict_schema_sha256']=$strict['sha256'];
    $fac044=Readiness::fac044SchemaDiagnostic($web);
    $out['fac044_schema_status']=$fac044['status'];
    $out['schema_profile']=Readiness::FAC044_SCHEMA_PROFILE;
    $out['schema_sha256']=$fac044['sha256'];
    $out['qualification']=Readiness::diagnostic($web,false,true);
    $out['individual_withdrawal_schema']=WithdrawalReadiness::diagnostic($sif,$web);
    $stage='ISOLATED_LOCK';
    // Random non-business mutex, no actual enrollment IDs or writes.
    $name='fac044:probe:'.bin2hex(random_bytes(16));
    if ($lock($sif,'SELECT GET_LOCK(?,0)',$name)!=='1') throw new RuntimeException('LOCK_ACQUIRE');
    $out['contender_blocked']=$lock($web,'SELECT GET_LOCK(?,0)',$name)==='0';
    if ($lock($sif,'SELECT RELEASE_LOCK(?)',$name)!=='1') throw new RuntimeException('LOCK_RELEASE');
    $out['contender_after_release']=$lock($web,'SELECT GET_LOCK(?,0)',$name)==='1';
    $out['isolated_lock_probe']=$out['contender_blocked']&&$out['contender_after_release'];
    $out['probe_ok']=$out['isolated_lock_probe'];
    $out['writer_prerequisites_ready']=$out['probe_ok']&&$out['owner']==='LOADED'&&$out['qualification']==='QUALIFIED'&&$out['fac044_schema_status']==='FAC044_SCHEMA_READY';
    $out['individual_withdrawal_pay_prerequisites_ready']=$out['writer_prerequisites_ready']
        && $out['individual_withdrawal_schema']['ready']===true;
    $out['ok']=$out['writer_prerequisites_ready'];
} catch (Throwable $e) {
    $out['ok']=false;$out['unavailable_stage']=$stage;
} finally {
    if ($name!==null) foreach ([$sif,$web] as $db) if ($db instanceof PDO) {
        try {$lock($db,'SELECT RELEASE_LOCK(?)',$name);}catch(Throwable){$out['ok']=false;$out['writer_prerequisites_ready']=false;$out['individual_withdrawal_pay_prerequisites_ready']=false;$out['cleanup']='UNCONFIRMED';}
    }
}
echo json_encode($out,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";

