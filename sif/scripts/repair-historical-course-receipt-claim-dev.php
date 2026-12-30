<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\HistoricalClosedCourseCoverage as Coverage;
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
$args=[];$maintenance=false;$apply=null;$db=null;$locked=false;$exit=0;
try {
    foreach(array_slice($argv,1) as $arg) {
        if(preg_match('/^--(enrollment|idpag|legacy)=([1-9][0-9]{0,9})$/D',$arg,$m)&&!isset($args[$m[1]])) $args[$m[1]]=(int)$m[2];
        elseif(preg_match('/^--apply=([a-f0-9]{64})$/D',$arg,$m)&&$apply===null) $apply=$m[1];
        elseif($arg==='--maintenance-confirmed'&&!$maintenance) $maintenance=true;
        else throw new RuntimeException('INVALID_ARGUMENT');
    }
    if(count($args)!==3 || ($apply!==null&&!$maintenance)) throw new RuntimeException('EXACT_SCOPE_AND_MAINTENANCE_REQUIRED');
    $config=require dirname(__DIR__).'/config/sif.php';
    if(($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_ONLY');
    $db=ConnectionFactory::make($config);
    if($db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') throw new RuntimeException('SIF_DEV_ONLY');
    $history=ConnectionFactory::makeLegacyHistory($config);
    if($apply!==null) {
        if((string)$db->query("SELECT GET_LOCK('prisma:sif_dev:historical-tpv-recovery-v1',0)")->fetchColumn()!=='1')
            throw new RuntimeException('HISTORICAL_MAINTENANCE_BUSY');
        $locked=true;
    }
    $uuid=invoiceFor($db,$args['legacy'],$args['enrollment'],$args['idpag']);
    $plan=Coverage::previewMissingRedsysClaim($db,$history,$uuid,$args['enrollment'],$args['idpag']);
    if($plan===null) {
        out(['ok'=>true,'status'=>'ALREADY_VERIFIED_NO_WRITE']);
    } elseif($plan['legacy_id']!==$args['legacy']) {
        throw new RuntimeException('LEGACY_SCOPE_MISMATCH');
    } elseif($apply===null) {
        out(['ok'=>true,'status'=>'PREVIEW_ONLY','enrollment'=>$args['enrollment'],'idpag'=>$args['idpag'],
             'legacy_id'=>$args['legacy'],'amount_cents'=>$plan['amount_cents'],'sha256'=>$plan['sha256']]);
    } else {
        if(!hash_equals($plan['sha256'],$apply)) throw new RuntimeException('PREVIEW_CHANGED');
        $generator=new UuidGenerator();
        $gateway=new PaymentActionGateway($db,new TransactionRunner($db),new PaymentActionEventRepository($generator));
        $context=(new PaymentAuditContextFactory())->forCli($config,'HISTORICAL_RECEIPT_CLAIM_REPAIR','RECONCILE','HISTORICAL_REDSYS_CLAIM_REPAIR');
        $context['uuid_payment']=$plan['uuid_payment'];
        $context['payment_idempotency_key']=$plan['payment_key'];
        $context['before_hash']=$plan['payment_hash'];
        $context['changeset']=['index_only'=>'DS_ORDER_CLAIM','legacy_id'=>$args['legacy'],
            'enrollment'=>$args['enrollment'],'idpag'=>$args['idpag'],'manifest_sha256'=>$apply];
        $gateway->run($context,static function(PDO $db)use($plan,$uuid,$args,$history,$generator):array {
            $fresh=Coverage::previewMissingRedsysClaim($db,$history,$uuid,$args['enrollment'],$args['idpag']);
            if($fresh!==$plan) throw new RuntimeException('PREVIEW_CHANGED_UNDER_LOCK');
            // The canonical claim writer is deliberately called directly:
            // registerPayment() could create a new CHARGE. This repair cannot.
            $repo=new PaymentRepository($generator,new PaymentStatusCalculator());
            $repo->claimVerifiedExternalReceipts($db,['ds_order'=>$plan['ds_order']],$plan['uuid_payment']);
            HistoricalTpvRecoveryPlan::assertSourceUnchanged($history,$args['legacy'],$plan['source']);
            $verified=Coverage::read($db,$uuid,$args['enrollment'],$args['idpag']);
            if($verified['receipts']!==[$plan['uuid_payment']=>$plan['amount_cents']])
                throw new RuntimeException('CLAIM_POSTFLIGHT');
            return ['uuid_payment'=>$plan['uuid_payment'],'payment_idempotency_key'=>$plan['payment_key'],
                'payment_audit_before_hash'=>$plan['payment_hash'],'payment_audit_after_hash'=>$plan['payment_hash']];
        });
        out(['ok'=>true,'status'=>'CLAIM_REPAIRED','enrollment'=>$args['enrollment'],'legacy_id'=>$args['legacy']]);
    }
} catch(Throwable $e) {
    // No original order, UUID, credentials, or raw query errors in CLI output.
    out(['ok'=>false,'status'=>'REVIEW_REQUIRED','error_class'=>$e::class]);$exit=1;
} finally {
    if($locked&&$db instanceof PDO) {try {$db->query("SELECT RELEASE_LOCK('prisma:sif_dev:historical-tpv-recovery-v1')");}catch(Throwable){}}
}
exit($exit);
