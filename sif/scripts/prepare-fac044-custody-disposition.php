<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\RedsysUnallocatedReceiptOwner as Gate;
use Prisma\Sif\Service\RedsysQuarantinedReceiptOwner as Quarantine;
use Prisma\Sif\Service\RedsysReceiptDisposition as Disposition;
use Prisma\Sif\Service\RedsysOrderCriticalSection;

if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require dirname(__DIR__).'/src/autoload.php';
try {
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    if (!Gate::enabled()) {echo "DISABLED\n";exit(0);}
    if ($argc!==2) throw new RuntimeException('Invalid invocation');
    $order=$argv[1];Gate::identity($order);
    $db=ConnectionFactory::make(require dirname(__DIR__).'/config/sif.php');
    $lock=RedsysOrderCriticalSection::acquire($db,$order);
    try {
        if (!$db->beginTransaction()) throw new RuntimeException('Context transaction unavailable');
        try {
            $q=$db->prepare("SELECT COUNT(*) FROM redsys_signed_callback_evidence WHERE DS_ORDER=? AND STATUS='REVIEW_REQUIRED'");
            $q->execute([$order]);
            $quarantined=(int)$q->fetchColumn()>0;
            $balance=\Prisma\Sif\Service\RedsysCustodyBalance::existingContext($db,$order);
            if ($balance!==null) {
                $fingerprint=$balance['fingerprint'];$evidence=$balance['proof']['evidence'];
            } elseif ($quarantined) {
                $proof=Quarantine::lockedProof($db,$order);
                $fingerprint=Quarantine::display($proof)['quarantine_fingerprint'];
                $evidence=$proof['evidence'];
            } else {
                $q=$db->prepare("SELECT q.ID,q.STATUS FROM redsys_callback_queue q JOIN redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT
                    WHERE BINARY i.DS_ORDER=BINARY ? AND q.STATUS IN ('INCIDENT','PROCESSED') LIMIT 2 FOR UPDATE");
                $q->execute([$order]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
                if (count($rows)!==1) throw new DomainException('No canonical assigned receipt');
                if ($rows[0]['STATUS']==='INCIDENT') {
                    $context=\Prisma\Sif\Service\RedsysUnallocatedReturn::context($db,$order,(int)$rows[0]['ID']);
                    $fingerprint=$context['fingerprint'];$evidence=$context['proof']['evidence'];
                } else {
                $proof=Gate::lockedAssignedProof($db,(int)$rows[0]['ID'],$order);
                $fingerprint=hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR));
                $evidence=[['sha256'=>$proof['original']['receipt_sha256'],'reported_cents'=>$proof['original']['bank_cents'],'response'=>'0000','status'=>'CAPTURED']];
                }
            }
            $assignments=[];$handoffs=[];
            foreach ($evidence as $item) {
                if ((int)$item['response']>99) continue;
                try {$assignments[]=Disposition::assignment($db,$order,$item['sha256']);}
                catch (DomainException) {/* Missing canonical assignment is not positive proof. */}
                try {$handoffs[]=Disposition::specialistHandoff($db,$order,$item['sha256']);}
                catch (DomainException) {/* No independently attributable active monetary case. */}
            }
            $giftAccount=null;
            if ($balance!==null) {
                try {$giftAccount=\Prisma\Sif\Service\RedsysCustodyGiftAssignment::preview($db,$order);}
                catch (DomainException|\Prisma\Sif\Exception\SifException) {/* No eligible fiscal account. */}
            }
            $canCheckNoCapture=false;
            try {Disposition::assertNoCapture($db,$order);$canCheckNoCapture=true;}
            catch (DomainException) {}
            $result=['ds_order'=>$order,'custody_fingerprint'=>$fingerprint,'evidence'=>$evidence,
                'canonical_assignments'=>$assignments,'specialist_handoffs'=>$handoffs,'no_capture_db_precondition'=>$canCheckNoCapture,
                'custody_gift_account'=>$giftAccount,'bank_verified'=>false,'commercial_approved'=>false,'previous_custody_balance'=>$balance['previous']??null];
        } finally {if (!$db->inTransaction()||!$db->rollBack()) throw new RuntimeException('Context cleanup uncertain');}
    } finally {RedsysOrderCriticalSection::release($db,$lock);}
    echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
} catch (Throwable) {fwrite(STDERR,"FAC044_DISPOSITION_CONTEXT_REVIEW_REQUIRED\n");exit(1);}
