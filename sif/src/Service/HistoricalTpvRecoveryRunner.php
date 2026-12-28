<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;

use PDO;
use RuntimeException;
use Throwable;

/** Shared private owner for the CLI and the one-shot HTTPS maintenance trigger. */
final class HistoricalTpvRecoveryRunner
{
    public static function run(?string $apply,int $batch,bool $list,callable $out,?HistoricalTpvRecoveryManifestStore $store=null,bool $rectified=false):int
    {
        if ($batch<1 || $batch>1519 || ($apply!==null && !preg_match('/^[a-f0-9]{64}$/D',$apply))) throw new RuntimeException('INVALID_RECOVERY_ARGUMENTS');
        $db=null; $history=null; $locked=false; $created=0; $amount=0; $current=null; $exit=0;
        try {
            $config=require dirname(__DIR__,2).'/config/sif.php';
            if (($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_ONLY');
            $db=ConnectionFactory::make($config);
            if ($db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') throw new RuntimeException('SIF_DEV_ONLY');
            $history=ConnectionFactory::makeLegacyHistory($config);
            // Connection-local only; never ALTER a historical or SIF table.
            $db->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
            $history->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
            if ($apply!==null) {
                $q=$db->query("SELECT GET_LOCK('prisma:sif_dev:historical-tpv-recovery-v1',0)");
                if ((string)$q->fetchColumn()!=='1') throw new RuntimeException('IMPORT_ALREADY_RUNNING');
                $locked=true;
                $db->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
            }
            // A missing snapshot from the old CLI/cron format needs one full
            // scan to bind the existing approved hash. A corrupt snapshot never
            // falls back to fresh candidates. All selected rows are still checked
            // in the native transaction below, even when the snapshot is cached.
            $m=$apply!==null&&$store!==null?$store->load($apply):null;
            $origin=$m!==null?'PRIVATE_MANIFEST':'DATABASE_BOOTSTRAP';
            if ($m===null) $m=HistoricalTpvRecoveryPlan::manifest(HistoricalTpvRecoveryPlan::candidates($db,$history,null,$rectified,$rectified&&$apply===null?$out:null),$rectified);
            if ($apply!==null&&!hash_equals($m['sha256'],$apply)) throw new RuntimeException('MANIFEST_CHANGED_PREVIEW_AGAIN');
            if ($store!==null) $store->save($m['items']);
            $out(['mode'=>$apply===null?'PREVIEW':'APPLY','candidate_count'=>$m['count'],
                 'amount_cents'=>$m['amount_cents'],'sha256'=>$m['sha256'],'batch'=>$batch,'manifest_origin'=>$origin,'scope'=>$rectified?'RECTIFIED_ORIGINAL_CHARGE_ONLY':'ORDINARY']);
            if ($list) {
                foreach ($m['items'] as $id=>$item) {
                    $p=$item['payload'];
                    $out(['legacy_id'=>$id,'ds_order'=>$p['ds_order'],'amount'=>$p['amount'],
                        'movement_date'=>$p['movement_date'],'uuid_factura'=>$p['allocations'][0]['uuid_factura']]+($rectified?['rectification'=>$item['rectification'],'refund'=>'NOT_INFERRED_REVIEW_SEPARATELY']:[]));
                }
            }
            if ($apply!==null) {
                if (!hash_equals($m['sha256'],$apply)) throw new RuntimeException('MANIFEST_CHANGED_PREVIEW_AGAIN');
                $tx=new TransactionRunner($db);
                $service=new PaymentService($tx,new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
                $gateway=new PaymentActionGateway($db,$tx,new PaymentActionEventRepository(new UuidGenerator()));
                $audit=new PaymentAuditContextFactory();
                foreach (array_slice($m['items'],0,$batch,true) as $id=>$item) {
                    $current=$id; $p=$item['payload']; $uuid=$p['allocations'][0]['uuid_factura'];
                    $ctx=$audit->build($config,['request_id'=>(new UuidGenerator())->generate(),'actor_id'=>'FAC001_HISTORICAL_MIGRATION','roles'=>['SYSTEM']],$p,'CREATE','MIGRATION','FAC001_HISTORICAL_TPV_RECOVERY');
                    $ctx['changeset']=['legacy_table'=>'gestio_dev.factures','legacy_id'=>$id,'invoice_uuid'=>$uuid,'manifest_sha256'=>$m['sha256']]+($rectified?['rectification'=>$item['rectification']]:[]);
                    $r=$gateway->run($ctx,function(PDO $db)use($service,$history,$id,$item,$p,$uuid,$rectified):array{
                        $q=$db->prepare('SELECT UUID_FACTURA FROM sif_dev.factura WHERE UUID_FACTURA=? FOR UPDATE');
                        $q->execute([$uuid]);
                        if ($q->fetchColumn()!==$uuid) throw new RuntimeException('INVOICE_CHANGED');
                        if ($rectified) {
                            $q=$db->prepare('SELECT UUID_FACTURA FROM sif_dev.factura WHERE UUID_FACTURA=? FOR UPDATE');
                            $q->execute([$item['rectification']['rectification_uuid']]);
                            if ($q->fetchColumn()!==$item['rectification']['rectification_uuid']) throw new RuntimeException('RECTIFICATION_CHANGED');
                            $q=$db->prepare('SELECT UUID_FACTURA_RECTIFICATIVA FROM sif_dev.factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE');
                            $q->execute([$uuid]);
                            if ($q->fetchAll(PDO::FETCH_COLUMN)!==[$item['rectification']['rectification_uuid']]) throw new RuntimeException('RECTIFICATION_CHANGED');
                        }
                        // Separate read-only GESTIO session, no cross-schema grants.
                        // Maintenance exclusion is mandatory; no distributed transaction.
                        $fresh=HistoricalTpvRecoveryPlan::manifest(HistoricalTpvRecoveryPlan::candidates($db,$history,$id,$rectified),$rectified);
                        if (($fresh['items'][$id]??null)!==$item) throw new RuntimeException('CANDIDATE_CHANGED');
                        $r=$service->registerPaymentInTransaction($db,$p);
                        if (($r['idempotency_reused']??true)!==false || !is_string($r['uuid_payment']??null))
                            throw new RuntimeException('EXISTING_PAYMENT_RECONCILE_FIRST');
                        $payment=$r['uuid_payment'];
                        $q=$db->prepare('SELECT SOURCE_CHANNEL,ESTAT,PAYLOAD_HASH,PAYLOAD_HASH_VERSION FROM payment_transaction WHERE UUID_PAYMENT=?');
                        $q->execute([$payment]);$saved=$q->fetch(PDO::FETCH_ASSOC);
                        $hash=(new PayloadIdempotencyValidator())->calculateHash($p);
                        if (!$saved||$saved['SOURCE_CHANNEL']!=='MIGRATION'||$saved['ESTAT']!=='CONFIRMED'
                            ||(int)$saved['PAYLOAD_HASH_VERSION']!==2||!hash_equals($hash,$saved['PAYLOAD_HASH']))
                            throw new RuntimeException('PAYMENT_POSTFLIGHT');
                        $q=$db->prepare('SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?');
                        $q->execute([$payment]);$a=$q->fetchAll(PDO::FETCH_ASSOC);
                        if (count($a)!==1||$a[0]['UUID_FACTURA']!==$uuid||(string)$a[0]['IMPORT_ASSIGNAT']!==$p['amount']
                            ||$a[0]['TIPUS_ASSIGNACIO']!=='INVOICE_PAYMENT') throw new RuntimeException('ALLOCATION_POSTFLIGHT');
                        $q=$db->prepare("SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY=? AND RECEIPT_TYPE='DS_ORDER' AND RECEIPT_VALUE=?");
                        $q->execute(['DS_ORDER|'.$p['ds_order'],$p['ds_order']]);
                        if ($q->fetchColumn()!==$payment) throw new RuntimeException('CLAIM_POSTFLIGHT');
                        $q=$db->prepare('SELECT ESTAT_FACTURA,ESTAT_AEAT,ESTAT_COBRAMENT,DATA_PAGAMENT FROM factura WHERE UUID_FACTURA=?');
                        $q->execute([$uuid]);$f=$q->fetch(PDO::FETCH_ASSOC);
                        if (!$f||$f['ESTAT_FACTURA']!=='HISTORICAL'||$f['ESTAT_AEAT']!=='NO_VERIFACTU'||$f['ESTAT_COBRAMENT']!=='PAID'
                            ||($item['original_payment_date']!==null&&$f['DATA_PAGAMENT']!==$item['original_payment_date']))
                            throw new RuntimeException('INVOICE_POSTFLIGHT');
                        HistoricalTpvRecoveryPlan::assertSourceUnchanged($history,$id,$p);
                        if ($rectified && HistoricalTpvRecoveryPlan::rectificationSource($history,$item['rectification']+['movement_date'=>$p['movement_date']])!==$item['rectification']['rectification_source_date'])
                            throw new RuntimeException('RECTIFICATION_SOURCE_CHANGED');
                        $r['payment_idempotency_key']=$p['idempotency_key'];
                        $r['payment_audit_after_hash']=$hash;
                        return $r;
                    });
                    $created++;$amount+=HistoricalTpvRecoveryPlan::cents($p['amount']);
                    $out(['legacy_id'=>$id,'status'=>'COMMITTED','uuid_payment'=>$r['uuid_payment']]);
                }
            }
            // Derive the continuation exclusively from the approved original manifest,
            // never from a fresh query that might include newly eligible records.
            $remaining=array_slice($m['items'],$created,null,true);
            $nextHash=hash('sha256',json_encode($remaining,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            // Persist precisely the unprocessed approved suffix before returning
            // success. If persistence fails, stop and reconcile; never queue a
            // continuation that can silently admit newly eligible records.
            if ($store!==null&&$remaining!==[]&&!hash_equals($nextHash,$store->save($remaining)))
                throw new RuntimeException('PRIVATE_MANIFEST_CONTINUATION_MISMATCH');
            $out(['ok'=>true,'next_sha256'=>$nextHash,'mode'=>$apply===null?'PREVIEW':'APPLY','committed'=>$created,'committed_cents'=>$amount,
                'remaining_in_manifest'=>$m['count']-$created]);
        } catch(Throwable $e) {
            // Don't report raw PDO statements/credentials. If a commit is uncertain,
            // a fresh preview and inspection of this legacy ID are required.
            $out(['ok'=>false,'committed_confirmed'=>$created,'committed_cents'=>$amount,'last_attempt_legacy_id'=>$current,
                 'error_class'=>$e::class,'code'=>$e->getCode(),
                 'mysql_driver_code'=>$e instanceof PDOException?($e->errorInfo[1]??null):null,
                 'message'=>$e instanceof PDOException?'DATABASE_ERROR_CHECK_PRIVATE_LOG':
                    ($e instanceof \Prisma\Sif\Exception\SifException?'CANONICAL_OWNER_REJECTED_REVIEW':$e->getMessage())]);
            $exit=1;
        } finally {
            if ($locked&&$db instanceof PDO) { try {$db->query("SELECT RELEASE_LOCK('prisma:sif_dev:historical-tpv-recovery-v1')");}catch(Throwable){} }
        }
        return $exit;
    }
}



