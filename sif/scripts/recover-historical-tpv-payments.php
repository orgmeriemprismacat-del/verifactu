<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\HistoricalTpvRecoveryPlan;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/src/autoload.php';

function out(array $data):void {
    echo json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),PHP_EOL;
}

$apply=null; $maintenance=false; $batch=1519; $list=false;
foreach (array_slice($argv,1) as $arg) {
    if (preg_match('/^--apply=([a-f0-9]{64})$/D',$arg,$m)&&$apply===null) $apply=$m[1];
    elseif ($arg==='--list'&&!$list) $list=true;
    elseif ($arg==='--maintenance-confirmed'&&!$maintenance) $maintenance=true;
    elseif (preg_match('/^--batch=([1-9][0-9]{0,3})$/D',$arg,$m)&&(int)$m[1]<=1519) $batch=(int)$m[1];
    else { fwrite(STDERR,"Unknown/invalid argument. Preview: [--list]. Apply: --apply=SHA256 --maintenance-confirmed [--batch=100]\n");exit(2); }
}
if ($apply!==null&&($list||!$maintenance)) {fwrite(STDERR,"Apply requires a DEV maintenance window.\n");exit(2);}
$db=null; $locked=false; $created=0; $amount=0; $current=null; $exit=0;
try {
    $config=require dirname(__DIR__).'/config/sif.php';
    if (($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_ONLY');
    $db=ConnectionFactory::make($config);
    if ($db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') throw new RuntimeException('SIF_DEV_ONLY');
    if ($apply!==null) {
        $q=$db->query("SELECT GET_LOCK('prisma:sif_dev:historical-tpv-recovery-v1',0)");
        if ((string)$q->fetchColumn()!=='1') throw new RuntimeException('IMPORT_ALREADY_RUNNING');
        $locked=true;
        $db->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }
    $m=HistoricalTpvRecoveryPlan::manifest(HistoricalTpvRecoveryPlan::candidates($db));
    out(['mode'=>$apply===null?'PREVIEW':'APPLY','candidate_count'=>$m['count'],
         'amount_cents'=>$m['amount_cents'],'sha256'=>$m['sha256'],'batch'=>$batch]);
    if ($list) {
        foreach ($m['items'] as $id=>$item) {
            $p=$item['payload'];
            out(['legacy_id'=>$id,'ds_order'=>$p['ds_order'],'amount'=>$p['amount'],
                'movement_date'=>$p['movement_date'],'uuid_factura'=>$p['allocations'][0]['uuid_factura']]);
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
            $ctx['changeset']=['legacy_table'=>'gestio_dev.factures','legacy_id'=>$id,'invoice_uuid'=>$uuid,'manifest_sha256'=>$m['sha256']];
            $r=$gateway->run($ctx,function(PDO $db)use($service,$id,$item,$p,$uuid):array{
                $q=$db->prepare('SELECT UUID_FACTURA FROM sif_dev.factura WHERE UUID_FACTURA=? FOR UPDATE');
                $q->execute([$uuid]);
                if ($q->fetchColumn()!==$uuid) throw new RuntimeException('INVOICE_CHANGED');
                // Source may be MyISAM; the required maintenance window remains
                // essential. The per-row recheck is not a substitute for it.
                $q=$db->prepare('SELECT id FROM gestio_dev.factures WHERE id=? FOR UPDATE');
                $q->execute([$id]); if ((int)$q->fetchColumn()!==$id) throw new RuntimeException('LEGACY_CHANGED');
                $fresh=HistoricalTpvRecoveryPlan::manifest(HistoricalTpvRecoveryPlan::candidates($db,$id));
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
                $r['payment_idempotency_key']=$p['idempotency_key'];
                $r['payment_audit_after_hash']=$hash;
                return $r;
            });
            $created++;$amount+=HistoricalTpvRecoveryPlan::cents($p['amount']);
            out(['legacy_id'=>$id,'status'=>'COMMITTED','uuid_payment'=>$r['uuid_payment']]);
        }
    }
    out(['ok'=>true,'mode'=>$apply===null?'PREVIEW':'APPLY','committed'=>$created,'committed_cents'=>$amount,
        'remaining_in_manifest'=>$m['count']-$created]);
} catch(Throwable $e) {
    // Don't report raw PDO statements/credentials. If a commit is uncertain,
    // a fresh preview and inspection of this legacy ID are required.
    out(['ok'=>false,'committed_confirmed'=>$created,'committed_cents'=>$amount,'last_attempt_legacy_id'=>$current,
         'error_class'=>$e::class,'code'=>$e->getCode(),
         'message'=>$e instanceof PDOException?'DATABASE_ERROR_CHECK_PRIVATE_LOG':
            ($e instanceof \Prisma\Sif\Exception\SifException?'CANONICAL_OWNER_REJECTED_REVIEW':$e->getMessage())]);
    $exit=1;
} finally {
    if ($locked&&$db instanceof PDO) { try {$db->query("SELECT RELEASE_LOCK('prisma:sif_dev:historical-tpv-recovery-v1')");}catch(Throwable){} }
}
exit($exit);
