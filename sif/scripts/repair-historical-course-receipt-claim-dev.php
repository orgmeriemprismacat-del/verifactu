<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\HistoricalClosedCourseCoverage as Coverage;
use Prisma\Sif\Service\HistoricalFractionDiagnostic;
use Prisma\Sif\Service\HistoricalTpvRecoveryPlan;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;

// Explicit single-document repair, not a payment or migration endpoint.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/src/autoload.php';

function out(array $row):void {echo json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;}
function invoiceFor(PDO $db,int $legacy,int $enrollment,int $idpag):string {
    $q=$db->prepare("SELECT h.UUID_FACTURA FROM fact_rels h JOIN fact_rels o ON o.UUID_FACTURA=h.UUID_FACTURA
        WHERE h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND h.RELATION_TYPE='HISTORIC_LINK' AND h.SOURCE_ID=?
        AND o.SOURCE_TYPE='INSCRIPCIO' AND o.RELATION_TYPE='ORIGIN' AND o.SOURCE_ID=? AND o.IDPAG=? LIMIT 2");
    $q->execute([(string)$legacy,(string)$enrollment,$idpag]);
    $rows=$q->fetchAll(PDO::FETCH_COLUMN);
    if(count($rows)!==1 || !is_string($rows[0])) throw new RuntimeException('HISTORIC_ORIGIN_NOT_UNIQUE');
    return $rows[0];
}
/**
 * Comvive's "Ejecutar un archivo PHP" does not support CLI arguments.
 * Zero arguments are restricted to the one already identified DEV case.
 * Absent an exact, expiring private approval file, this is a SELECT preview.
 */
function claimCronOptions(array $job,int $now):array {
    $keys=array_keys($job);sort($keys);
    if($keys!==['expires_at','job_id','maintenance_confirmed','manifest_sha256','scope']
        || ($job['scope']??null)!=='HISTORICAL_REDSYS_CLAIM_101448'
        || !is_string($job['job_id']) || !preg_match('/^[a-z0-9][a-z0-9-]{7,47}$/D',$job['job_id'])
        || $job['maintenance_confirmed']!==true
        || !is_string($job['manifest_sha256']) || !preg_match('/^[a-f0-9]{64}$/D',$job['manifest_sha256'])
        || !is_string($job['expires_at'])) throw new RuntimeException('INVALID_PRIVATE_APPROVAL');
    $expiry=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$job['expires_at'],new DateTimeZone('UTC'));
    if(!$expiry || $expiry->format('Y-m-d\TH:i:s\Z')!==$job['expires_at']
        || $expiry->getTimestamp()<=$now || $expiry->getTimestamp()>$now+3600)
        throw new RuntimeException('PRIVATE_APPROVAL_EXPIRED_OR_INVALID');
    return ['id'=>$job['job_id'],'apply'=>$job['manifest_sha256']];
}

function claimCronReport(string $path,array $row):void {
    $dir=dirname($path);
    if(is_link($path)||(file_exists($path)&&!is_file($path))||realpath($dir)!==$dir)
        throw new RuntimeException('PRIVATE_REPORT_PATH_INVALID');
    $tmp=@tempnam($dir,'.claim-repair-');
    if($tmp===false) throw new RuntimeException('PRIVATE_REPORT_CREATE_FAILED');
    if(dirname($tmp)!==$dir) {@unlink($tmp);throw new RuntimeException('PRIVATE_REPORT_CREATE_FAILED');}
    try {
        $json=json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT)."\n";
        if(!chmod($tmp,0600)||file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)||!rename($tmp,$path))
            throw new RuntimeException('PRIVATE_REPORT_WRITE_FAILED');
    } finally {if(is_file($tmp)) @unlink($tmp);}
}

/** Call only after the actual runtime identity has been confirmed as DEV. */
function claimCronPrepare(string $private,int $now,mixed &$lock,?string &$report):array {
    $config=$private.'/config';$logs=$private.'/logs';
    foreach([$private,$config,$logs] as $dir) {
        if(!is_dir($dir)||is_link($dir)||realpath($dir)!==$dir) throw new RuntimeException('PRIVATE_CRON_DIRECTORY_INVALID');
    }
    $lockPath=$logs.'/historical-course-claim-101448.lock';
    if(is_link($lockPath)||(file_exists($lockPath)&&!is_file($lockPath))) throw new RuntimeException('PRIVATE_CRON_LOCK_INVALID');
    $lock=fopen($lockPath,'c');
    if(!is_resource($lock)||!flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('PRIVATE_CRON_BUSY');
    $report=$logs.'/historical-course-claim-101448-preview-last.json';
    $request=$config.'/repair-historical-course-claim-101448.apply.json';
    if(is_link($request)) throw new RuntimeException('PRIVATE_APPROVAL_PATH_INVALID');
    if(!file_exists($request)) return ['id'=>null,'apply'=>null];
    if(!is_file($request)) throw new RuntimeException('PRIVATE_APPROVAL_PATH_INVALID');
    $raw=@file_get_contents($request,false,null,0,4097);
    if(!is_string($raw)||strlen($raw)>4096) throw new RuntimeException('INVALID_PRIVATE_APPROVAL');
    $job=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if(!is_array($job)) throw new RuntimeException('INVALID_PRIVATE_APPROVAL');
    $options=claimCronOptions($job,$now);
    $claimed=$config.'/repair-historical-course-claim-101448.'.$options['id'].'.claimed.json';
    $applyReport=$logs.'/historical-course-claim-101448-apply-'.$options['id'].'.json';
    if(file_exists($claimed)||is_link($claimed)||file_exists($applyReport)||is_link($applyReport))
        throw new RuntimeException('PRIVATE_APPROVAL_ALREADY_CONSUMED');
    // Atomically consume the single-use FTP approval before any SIF work.
    // A crash cannot auto-retry a potentially committed repair.
    if(!chmod($request,0600)) throw new RuntimeException('PRIVATE_APPROVAL_PERMISSION_FAILED');
    if(!rename($request,$claimed)) throw new RuntimeException('PRIVATE_APPROVAL_CONSUME_FAILED');
    $report=$applyReport;
    return $options;
}

/** Fresh WEB/SIF read-back; does not create even a test intent or a lock row. */
function claimCourseReadback(PDO $db,array $config,int $idInsc,int $idpag):array {
    $web=null;$ownedSif=false;$ownedWeb=false;
    $result=['status'=>'READBACK_UNAVAILABLE','checkout_verified'=>false];
    try {
        if($db->inTransaction()) return $result;
        $web=ConnectionFactory::makeLegacy($config);
        if($web->inTransaction()||$db->exec('SET TRANSACTION READ ONLY')===false||!$db->beginTransaction()) return $result;
        $ownedSif=true;
        if($web->exec('SET TRANSACTION READ ONLY')===false||!$web->beginTransaction()) return $result;
        $ownedWeb=true;
        $report=HistoricalFractionDiagnostic::read($db,$web,$idpag);
        $members=$report['members']??[];
        if(count($members)!==1||($members[0]['id_insc']??null)!==$idInsc||($members[0]['kind']??null)!=='CURS')
            return ['status'=>'READBACK_SCOPE_REVIEW','checkout_verified'=>false];
        $contract=$report['web_contract_cents'];$paid=$report['web_paid_cents'];
        $result=['status'=>$report['status'],'checkout_verified'=>false,
            'contract_cents'=>$contract,'web_paid_cents'=>$paid,
            'sif_confirmed_cents'=>$report['direct_confirmed_member_funds_cents']??null,
            'web_pending_cents'=>$contract-$paid,'fraction_marker'=>$members[0]['fraction_marker'],
            'bank_intent_count'=>count($report['bank_intents']??[]),'reasons'=>$report['reasons']??[]];
    } catch(Throwable) {
        // The atomic claim result remains distinct from this secondary read.
    } finally {
        foreach([[$web,$ownedWeb],[$db,$ownedSif]] as [$connection,$owned]) {
            if($owned) {
                try {if(!$connection->rollBack())throw new RuntimeException('Read rollback failed');}
                catch(Throwable) {$result=['status'=>'READBACK_TRANSACTION_CLOSE_FAILED','checkout_verified'=>false];}
            }
        }
    }
    return $result;
}

// Loading helper functions in a CLI regression test does not run maintenance.
if(realpath((string)($_SERVER['SCRIPT_FILENAME']??''))!==__FILE__) return;
$args=[];$maintenance=false;$apply=null;$db=null;$locked=false;$exit=0;
$report=null;$cronLock=null;$jobId=null;$stage='ARGUMENTS';$answer=null;
$cronMode=count($argv)===1;
$build='HISTORICAL-CLAIM-101448-R7';$proofStage=null;$proofFacts=[];
$trace=static function(string $stage,array $facts=[])use(&$proofStage,&$proofFacts):void {
    $proofStage=$stage;$proofFacts=$facts;
};
try {
    foreach(array_slice($argv,1) as $arg) {
        if(preg_match('/^--(enrollment|idpag|legacy)=([1-9][0-9]{0,9})$/D',$arg,$m)&&!isset($args[$m[1]])) $args[$m[1]]=(int)$m[2];
        elseif(preg_match('/^--apply=([a-f0-9]{64})$/D',$arg,$m)&&$apply===null) $apply=$m[1];
        elseif($arg==='--maintenance-confirmed'&&!$maintenance) $maintenance=true;
        else throw new RuntimeException('INVALID_ARGUMENT');
    }
    if(!$cronMode&&(count($args)!==3 || ($apply!==null&&!$maintenance))) throw new RuntimeException('EXACT_SCOPE_AND_MAINTENANCE_REQUIRED');
    $stage='CONFIG';
    $config=require dirname(__DIR__).'/config/sif.php';
    if(($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_ONLY');
    if($cronMode) {
        $stage='PRIVATE_REQUEST';
        $options=claimCronPrepare(dirname(__DIR__).'/private',time(),$cronLock,$report);
        $args=['enrollment'=>101448,'idpag'=>18301,'legacy'=>45321];
        $apply=$options['apply'];$jobId=$options['id'];
        claimCronReport($report,['ok'=>false,'status'=>'STARTED','mode'=>$apply===null?'PREVIEW':'APPLY',
            'build'=>$build,'job_id'=>$jobId,'enrollment'=>101448,'idpag'=>18301,'legacy_id'=>45321,'at'=>gmdate('c')]);
    }
    $stage='SIF_CONNECT';
    $db=ConnectionFactory::make($config);
    if($db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') throw new RuntimeException('SIF_DEV_ONLY');
    $stage='GESTIO_CONNECT';
    $history=ConnectionFactory::makeLegacyHistory($config);
    if($apply!==null) {
        $stage='MAINTENANCE_LOCK';
        if((string)$db->query("SELECT GET_LOCK('prisma:sif_dev:historical-tpv-recovery-v1',0)")->fetchColumn()!=='1')
            throw new RuntimeException('HISTORICAL_MAINTENANCE_BUSY');
        $locked=true;
    }
    $stage='ORIGIN';
    $uuid=invoiceFor($db,$args['legacy'],$args['enrollment'],$args['idpag']);
    $stage='PROOF';
    $plan=Coverage::previewMissingRedsysClaim($db,$history,$uuid,$args['enrollment'],$args['idpag'],$trace);
    if($plan===null) {
        $answer=['ok'=>true,'status'=>'ALREADY_VERIFIED_NO_WRITE','enrollment'=>$args['enrollment'],'idpag'=>$args['idpag'],'legacy_id'=>$args['legacy']];
    } elseif($plan['legacy_id']!==$args['legacy']) {
        throw new RuntimeException('LEGACY_SCOPE_MISMATCH');
    } elseif($apply===null) {
        $answer=['ok'=>true,'status'=>'PREVIEW_ONLY','enrollment'=>$args['enrollment'],'idpag'=>$args['idpag'],
             'legacy_id'=>$args['legacy'],'amount_cents'=>$plan['amount_cents'],'sha256'=>$plan['sha256']];
    } else {
        $stage='APPROVED_HASH';
        if(!hash_equals($plan['sha256'],$apply)) throw new RuntimeException('PREVIEW_CHANGED');
        $generator=new UuidGenerator();
        $gateway=new PaymentActionGateway($db,new TransactionRunner($db),new PaymentActionEventRepository($generator));
        $context=(new PaymentAuditContextFactory())->forCli($config,'HISTORICAL_RECEIPT_CLAIM_REPAIR','RECONCILE','HISTORICAL_REDSYS_CLAIM_REPAIR');
        $context['uuid_payment']=$plan['uuid_payment'];
        $context['payment_idempotency_key']=$plan['payment_key'];
        $context['before_hash']=$plan['payment_hash'];
        $context['changeset']=['index_only'=>'DS_ORDER_CLAIM','legacy_id'=>$args['legacy'],
            'enrollment'=>$args['enrollment'],'idpag'=>$args['idpag'],'manifest_sha256'=>$apply];
        $stage='ATOMIC_REPAIR';
        $gateway->run($context,static function(PDO $db)use($plan,$uuid,$args,$history,$generator,$trace):array {
            $fresh=Coverage::previewMissingRedsysClaim($db,$history,$uuid,$args['enrollment'],$args['idpag'],$trace);
            if($fresh!==$plan) throw new RuntimeException('PREVIEW_CHANGED_UNDER_LOCK');
            // The canonical claim writer is deliberately called directly:
            // registerPayment() could create a new CHARGE. This repair cannot.
            $repo=new PaymentRepository($generator,new PaymentStatusCalculator());
            $repo->claimVerifiedExternalReceipts($db,['ds_order'=>$plan['ds_order']],$plan['uuid_payment']);
            HistoricalTpvRecoveryPlan::assertSourceUnchanged($history,$args['legacy'],$plan['source']);
            $trace('CLAIM_POSTFLIGHT');
            $verified=Coverage::read($db,$uuid,$args['enrollment'],$args['idpag']);
            if($verified['receipts']!==[$plan['uuid_payment']=>$plan['amount_cents']])
                throw new RuntimeException('CLAIM_POSTFLIGHT');
            return ['uuid_payment'=>$plan['uuid_payment'],'payment_idempotency_key'=>$plan['payment_key'],
                'payment_audit_before_hash'=>$plan['payment_hash'],'payment_audit_after_hash'=>$plan['payment_hash']];
        });
        $answer=['ok'=>true,'status'=>'CLAIM_REPAIRED','enrollment'=>$args['enrollment'],'idpag'=>$args['idpag'],'legacy_id'=>$args['legacy'],'amount_cents'=>$plan['amount_cents'],'sha256'=>$apply];
    }
    $answer['fraction_readback']=claimCourseReadback($db,$config,$args['enrollment'],$args['idpag']);
} catch(Throwable $e) {
    // No original order, UUID, credentials, or raw query errors in CLI output.
    $safeReasons=['INVALID_ARGUMENT','EXACT_SCOPE_AND_MAINTENANCE_REQUIRED','DEV_ONLY','SIF_DEV_ONLY',
        'INVALID_PRIVATE_APPROVAL','PRIVATE_APPROVAL_EXPIRED_OR_INVALID','PRIVATE_APPROVAL_ALREADY_CONSUMED',
        'PRIVATE_APPROVAL_PATH_INVALID','PRIVATE_APPROVAL_CONSUME_FAILED','PRIVATE_APPROVAL_PERMISSION_FAILED',
        'PRIVATE_CRON_DIRECTORY_INVALID','PRIVATE_CRON_LOCK_INVALID','PRIVATE_CRON_BUSY','PRIVATE_REPORT_PATH_INVALID',
        'PRIVATE_REPORT_CREATE_FAILED','PRIVATE_REPORT_WRITE_FAILED','HISTORICAL_MAINTENANCE_BUSY',
        'HISTORIC_ORIGIN_NOT_UNIQUE','LEGACY_SCOPE_MISMATCH','PREVIEW_CHANGED','PREVIEW_CHANGED_UNDER_LOCK','CLAIM_POSTFLIGHT'];
    $answer=['ok'=>false,'status'=>'REVIEW_REQUIRED','stage'=>$stage,'error_class'=>$e::class,
        'reason'=>in_array($e->getMessage(),$safeReasons,true)?$e->getMessage():'CHECK_PRIVATE_RUNTIME_OR_PROOF'];
    if(in_array($stage,['PROOF','ATOMIC_REPAIR'],true)&&$proofStage!==null) {
        $answer['proof_check']=$proofStage;
        $answer['proof_facts']=$proofFacts;
    }
    $exit=1;
} finally {
    $answer=$answer+['build'=>$build];
    if($locked&&$db instanceof PDO) {try {$db->query("SELECT RELEASE_LOCK('prisma:sif_dev:historical-tpv-recovery-v1')");}catch(Throwable){}}
    if($report!==null) {
        $answer=$answer+['mode'=>$apply===null?'PREVIEW':'APPLY','job_id'=>$jobId,'at'=>gmdate('c')];
        try {claimCronReport($report,$answer);}
        catch(Throwable) {
            // A committed claim is not retried just because the JSON failed.
            $answer=['ok'=>false,'status'=>'REPORT_WRITE_FAILED_RECONCILE_BEFORE_RETRY','operation_result'=>$answer['status']??null];$exit=1;
        }
    }
    if(is_resource($cronLock)){flock($cronLock,LOCK_UN);fclose($cronLock);}
}
out($answer);
exit($exit);
