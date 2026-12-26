<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** FAC044-only fiscal scope execution: the independent signed decision selects
 * each destination invoice. No fiscal document, payment or receipt is created
 * or rewritten here. The caller owns the case and all-channel transaction. */
final class PendingRefundScopedTransfer
{
    private static function check(bool $valid):void
    { if (!$valid) throw new \DomainException('REVIEW: FAC044 fiscal scope differs'); }

    public static function prepare(PDO $db,array $payload,array $parts,array $source,array $approval):array
    {
        if (!$db->inTransaction()) throw new \LogicException('Scoped transfer requires owning transaction');
        self::check(($approval['requires_invoice_scope']??null)===true);
        $plan=TransitionalEnrollmentMultiInvoiceScopePlan::prepare($payload,$parts,
            $approval['destinations'],$source['receipt_attributions_by_lot']);
        self::assertPlanApproval($plan,$approval);
        self::assertDestinationCoverage($db,$plan);
        return $plan;
    }

    /** Shared existing-document coverage for independently authorized owners. */
    public static function assertDestinationCoverage(PDO $db,array $plan):void
    {
        if (!$db->inTransaction()) throw new \LogicException('Scoped coverage requires owning transaction');
        TransitionalEnrollmentMultiInvoiceScopePlan::contracts($plan);
        $payload=$plan['manifest']['payload'];
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        $targetTotals=[];
        foreach ($plan['manifest']['groups'] as $group) {
            $m=$group['proposal']['manifest'];
            $target=$m['destination_invoice'];
            $targetTotals[$target]=($targetTotals[$target]??0)+$m['amount_cents'];
        }
        ksort($targetTotals,SORT_STRING);
        foreach ($targetTotals as $invoice=>$cents) {
            // A destination invoice must actually exist, remain issued and
            // have explicit enrollment-line coverage. No fallback to IDPAG.
            $q=$db->prepare('SELECT UUID_FACTURA,ESTAT_FACTURA,SOURCE_CHANNEL FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
            self::check($q!==false && $q->execute([$invoice]));
            $row=$q->fetch(PDO::FETCH_ASSOC);
            self::check(is_array($row) && $row['UUID_FACTURA']===$invoice && $row['ESTAT_FACTURA']==='ISSUED'
                && $row['SOURCE_CHANNEL']!=='MIGRACIO');
            $line=$repo->findNetInvoiceLineForInscription($db,$invoice,$payload['id_insc_destination']);
            $diagnostic=TransitionalEnrollmentFundSnapshot::documentLineDiagnostic($line,$payload['id_insc_destination']);
            self::check($diagnostic['document_line_status']==='DIRECT_DOCUMENT_NET'
                && $diagnostic['document_line_net_cents']>=$cents);
        }
    }

    public static function assertPlanApproval(array $plan,array $approval):void
    {
        $scope=$approval['scope'];
        PendingRefundCases::assertReservedTransferApproval($scope,$approval);
        self::check($approval['requires_invoice_scope']===true);
        TransitionalEnrollmentMultiInvoiceScopePlan::contracts($plan);
        $p=$plan['manifest']['payload'];$parts=[];$roots=[];$destinations=[];
        foreach ($plan['manifest']['groups'] as $g) {
            $m=$g['proposal']['manifest'];
            foreach ($m['lots'] as $lot=>$a) {
                $parts[$lot]=$a['transfer_cents'];$roots[$lot]=$a['root_movement_uuid'];$destinations[$lot]=$m['destination_invoice'];
            }
        }
        foreach ([$parts,$roots,$destinations] as $v) self::check($v!==[]);
        ksort($parts,SORT_STRING);ksort($roots,SORT_STRING);ksort($destinations,SORT_STRING);
        self::check($parts===$scope['parts'] && $roots===$scope['roots'] && $destinations===$approval['destinations']
            && $p['idempotency_key']===$scope['operation_key'] && $p['uuid_operation']===$scope['context']['uuid_operation']
            && $p['id_insc_origin']===$scope['origin'] && $p['id_insc_destination']===$scope['destination']);
    }

    /** Must be called under the case owner's savepoint after the same
     * independent approval, ownership, balance and reservation rereads. */
    public static function write(PDO $db,array $plan,array $approval,EnrollmentFundTransferService $writer,
        TransitionalEnrollmentFundSnapshot $snapshot,array $audit):array
    {
        if (!$db->inTransaction()) throw new \LogicException('Scoped transfer requires owning transaction');
        self::assertPlanApproval($plan,$approval);
        $journal=new SifAuditEventRepository();
        $guard=new TransitionalEnrollmentFundTransferGuard($writer,$snapshot);
        $key=$plan['manifest']['payload']['idempotency_key'];
        $decisionBody=['scope_sha256'=>TransitionalCourseChangeEventBinding::digest($approval['scope']),
            'approval_ref'=>$approval['approval_ref'],'decision_sha256'=>$approval['decision_sha256'],
            'manifest_sha256'=>$plan['sha256']];
        $decision=$journal->append($db,['resource_type'=>'FAC044_FISCAL_SCOPE','resource_id'=>$approval['scope']['case_id'],
            'correlation_id'=>TransitionalEnrollmentInvoiceScopeJournal::correlation($key),
            'action'=>'FAC044_SCOPED_APPROVAL_VERIFIED','result'=>'SUCCESS','before_hash'=>null,
            'after_hash'=>TransitionalCourseChangeEventBinding::digest($decisionBody),'changeset'=>$decisionBody]+$audit);
        return self::writeSealed($db,$plan,$guard,$decision,$approval['decision_sha256'],$audit);
    }

    /** Internal shared writer. The owning transaction must establish the
     * independent authorization, FLOW, exact availability and savepoint first. */
    public static function writeSealed(PDO $db,array $plan,TransitionalEnrollmentFundTransferGuard $guard,
        string $decision,string $decisionSha,array $audit):array
    {
        if (!$db->inTransaction()) throw new \LogicException('Scoped transfer requires owning transaction');
        $contracts=TransitionalEnrollmentMultiInvoiceScopePlan::contracts($plan);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        $journal=new SifAuditEventRepository();
        $moves=[];$dest=[];$roots=[];
        foreach ($contracts as $groupKey=>$contract) {
            foreach ($contract['children'] as $childKey=>$child) {
                self::check($repo->findByIdempotencyKey($db,$childKey,true)===null);
                $i=$child['input'];
                $result=$repo->insertOrReuseInternalTransfer($db,[
                    'idempotency_key'=>$childKey,'order'=>$i['order'],'id_insc_origin'=>$i['source_enrollment_id'],
                    'id_insc_destination'=>$i['target_enrollment_id'],'amount'=>$i['amount'],'currency'=>'EUR',
                    'uuid_operation'=>$i['uuid_operation'],'correlation_id'=>$i['correlation_id'],'notes'=>$i['notes'],
                    'source_invoice'=>$i['source_invoice'],'destination_invoice'=>$i['destination_invoice']],$child['parts']);
                $row=$repo->findByIdempotencyKey($db,$childKey,true);
                self::check($row!==null);
                TransitionalEnrollmentFundTransferGuard::assertSingleTransferIdentity($row,$result,false);
                $uuid=$result['uuid_movement'];$moves[]=$uuid;$dest[$uuid]=array_sum($child['parts']);$roots[$uuid]=$child['root'];
            }
            $g=$plan['manifest']['groups'][$groupKey];
            $verified=$guard->verifyScopedBatchInTransaction($db,$g['proposal'],$g['payload']);
            $journal->append($db,TransitionalEnrollmentInvoiceScopeJournal::auditCandidate($g['proposal'],$g['payload'],
                $verified,$decision,$decisionSha)+$audit);
        }
        $verified=$guard->verifyDurableMultiScopeInTransaction($db,$plan);
        self::check($verified['movement_uuids']===$moves && $verified['decision_event_uuid']===$decision
            && $verified['decision_sha256']===$decisionSha);
        return [$moves,$dest,$roots,['manifest_json'=>json_encode($plan,JSON_THROW_ON_ERROR),
            'decision_event_uuid'=>$decision,'decision_sha256'=>$decisionSha]];
    }

    /** Validate exact immutable manifest and lot partition, independent of JSON
     * key order in the outer FAC044 event. */
    public static function decode(array $proof,array $seal):array
    {
        self::check(count($seal)===3 && is_string($seal['manifest_json']??null)
            && strlen($seal['manifest_json'])<=524288
            && CourseReceiptOwnershipJournal::uuid($seal['decision_event_uuid']??null)
            && CourseReceiptOwnershipJournal::sha($seal['decision_sha256']??null));
        $plan=json_decode($seal['manifest_json'],true,32,JSON_THROW_ON_ERROR);
        self::check(is_array($plan) && json_encode($plan,JSON_THROW_ON_ERROR)===$seal['manifest_json']);
        $contracts=TransitionalEnrollmentMultiInvoiceScopePlan::contracts($plan);
        $payload=$plan['manifest']['payload'];
        $key=PendingRefundReservedTransferProof::isCourseCancellation($proof)
            ?($proof['approval']['operation_key']??null):'FAC044|DIRECT|'.$proof['case_id'].'|'.$proof['case_version'];
        self::check(is_string($key)&&$payload['idempotency_key']===$key
            && $payload['uuid_operation']===$proof['uuid_operation']
            && $payload['id_insc_origin']===$proof['origin'] && $payload['id_insc_destination']===$proof['destination']);
        $parts=[];$roots=[];$children=[];
        foreach ($contracts as $contract) foreach ($contract['children'] as $key=>$child) {
            self::check(!isset($children[$key]));
            $children[$key]=$child;
            foreach ($child['parts'] as $lot=>$n) {
                self::check(!isset($parts[$lot]));
                $parts[$lot]=$n;$roots[$lot]=$child['root'];
            }
        }
        ksort($parts,SORT_STRING);ksort($roots,SORT_STRING);
        self::check($parts===$proof['parts'] && $roots===$proof['roots']
            && count($children)===count($proof['projection']['movements']));
        return [$plan,$children];
    }

    /** Additional immutable evidence. GET reads are diagnostic only. */
    public static function verify(PDO $db,array $proof,array $plan,bool $locked):array
    {
        $seal=$proof['invoice_scope'];
        $lock=$locked?' FOR UPDATE':'';
        $q=$db->prepare('SELECT RESOURCE_TYPE,RESOURCE_ID,ACTION,RESULT,CORRELATION_ID,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE UUID_EVENT=?'.$lock);
        self::check($q!==false && $q->execute([$seal['decision_event_uuid']]));
        $row=$q->fetch(PDO::FETCH_ASSOC);
        $decision=['scope_sha256'=>$proof['approval']['scope_sha256'],'approval_ref'=>$proof['approval']['approval_ref'],
            'decision_sha256'=>$seal['decision_sha256'],'manifest_sha256'=>$plan['sha256']];
        self::check(is_array($row) && $row['RESOURCE_TYPE']==='FAC044_FISCAL_SCOPE' && $row['RESOURCE_ID']===$proof['case_id']
            && $row['ACTION']==='FAC044_SCOPED_APPROVAL_VERIFIED' && $row['RESULT']==='SUCCESS'
            && $row['CORRELATION_ID']===TransitionalEnrollmentInvoiceScopeJournal::correlation($plan['manifest']['payload']['idempotency_key'])
            && $row['BEFORE_HASH']===null && $row['AFTER_HASH']===TransitionalCourseChangeEventBinding::digest($decision)
            && TransitionalCourseChangeEventBinding::digest(json_decode($row['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR))
                ===TransitionalCourseChangeEventBinding::digest($decision));
        $seals=[];
        foreach ($plan['manifest']['groups'] as $key=>$g) {
            $q=$db->prepare('SELECT UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,CORRELATION_ID,CAUSATION_ID,ACTION,RESULT,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON
                FROM sif_audit_event WHERE RESOURCE_TYPE=? AND CORRELATION_ID=? ORDER BY ID LIMIT 2'.$lock);
            self::check($q!==false && $q->execute(['TRANSITIONAL_FUND_SCOPE',TransitionalEnrollmentInvoiceScopeJournal::correlation($key)]));
            $rows=$q->fetchAll(PDO::FETCH_ASSOC);
            self::check(count($rows)===1);
            $seals[$key]=TransitionalEnrollmentInvoiceScopeJournal::decodeEvent($rows[0],$key);
        }
        $verified=TransitionalEnrollmentMultiInvoiceScopePlan::verifySeals($plan,$seals);
        $actual=$verified['movement_uuids'];sort($actual,SORT_STRING);
        self::check($actual===$proof['projection']['movements'] && $verified['decision_event_uuid']===$seal['decision_event_uuid']
            && $verified['decision_sha256']===$seal['decision_sha256']);
        $keys=array_keys($plan['manifest']['groups']);sort($keys,SORT_STRING);
        $q=$db->prepare('SELECT IDEMPOTENCY_KEY FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY LIKE ? ORDER BY IDEMPOTENCY_KEY LIMIT 101'.$lock);
        self::check($q!==false && $q->execute([TransitionalEnrollmentMultiInvoiceScopePlan::prefix($plan['manifest']['payload']['idempotency_key']).'%']));
        $actualKeys=$q->fetchAll(PDO::FETCH_COLUMN);sort($actualKeys,SORT_STRING);
        self::check($actualKeys===$keys);
        $byMove=[];
        foreach (TransitionalEnrollmentMultiInvoiceScopePlan::contracts($plan) as $key=>$contract) {
            $prefix='FUND|1986|BATCH|'.hash('sha256',strtolower($key)).'|';
            $q=$db->prepare('SELECT IDEMPOTENCY_KEY FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY LIKE ? ORDER BY IDEMPOTENCY_KEY LIMIT 101'.$lock);
            self::check($q!==false && $q->execute([$prefix.'%']));
            $actualKeys=$q->fetchAll(PDO::FETCH_COLUMN);sort($actualKeys,SORT_STRING);
            $expected=array_keys($contract['children']);$expected=array_values(array_diff($expected,[$key]));sort($expected,SORT_STRING);
            self::check($actualKeys===$expected);
            $ids=$seals[$key]['manifest']['movement_uuids'];$i=0;
            foreach ($contract['children'] as $child) $byMove[$ids[$i++]]=$child;
        }
        return $byMove;
    }
}
