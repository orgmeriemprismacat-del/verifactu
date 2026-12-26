<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Proof of a RESERVED transfer, not transfer or refund authority.
 * Complete own-hold disposition; separate schemas for mass and ordinary withdrawal.
 * The consent-bound selection/partial disposition in #2210 is a separate
 * event contract (FAC044_RESERVED_TRANSFER_V1), never decoded here.
 * Reuses the existing exact movement provenance and canonical WEB journal.
 * No money or academic writes in this class.
 */
final class PendingRefundReservedTransferProof
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new \DomainException('REVIEW: FAC044 reserved transfer proof differs');
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::prepareRead($db,$sql);
        if (!$q instanceof \PDOStatement || !$q->execute($args))
            throw new \RuntimeException('FAC044 transfer proof unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function cents(mixed $v):int
    {
        self::check(is_string($v) && preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$v)===1);
        $n=TransitionalCourseTerms::cents($v);
        self::check($n>0);
        return $n;
    }

    public static function isCourseCancellation(array $proof):bool
    {
        return in_array($proof['schema']??null,['FAC044_COURSE_CANCELLATION_TRANSFER_V1',
            'FAC044_COURSE_CANCELLATION_SCOPED_TRANSFER_V1'],true);
    }

    /** An approved full own-hold disposition. No foreign reservation
     * becomes spendable, and no part of a prior REFUND enters this plan. */
    public static function allocation(string $caseId,int $version,int $origin,int $destination,
        string $uuidOperation,array $parts,array $roots,array $baseline,array $projection,bool $withdrawal=false,?array $approvalSeal=null,?array $reservation=null,?array $invoiceScope=null):array
    {
        self::check(CourseReceiptOwnershipJournal::uuid($caseId) && $version>0
            && $origin>0 && $destination>0 && $origin!==$destination
            && CourseReceiptOwnershipJournal::uuid($uuidOperation)
            && $parts!==[] && count($parts)<=100 && array_diff_key($parts,$roots)===[] && array_diff_key($roots,$parts)===[]);
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);$actualIds=array_keys($baseline);sort($actualIds,SORT_NUMERIC);
        self::check($actualIds===$ids && ($baseline[$destination]['before_cents']??null)===0);
        $sum=0;ksort($parts,SORT_STRING);ksort($roots,SORT_STRING);
        foreach ($parts as $lot=>$n) {
            self::check(CourseReceiptOwnershipJournal::uuid($lot) && CourseReceiptOwnershipJournal::uuid($roots[$lot])
                && is_int($n) && $n>0 && $n<=999999999999-$sum);
            $sum+=$n;
        }
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($projection);
        self::check($plan['kind']==='TRANSFER' && count($plan['rows'])===2);
        foreach ($plan['rows'] as $row) {
            $id=$row['enrollment_id'];$before=$baseline[$id]??null;
            self::check(is_array($before) && $row['idpag']===($before['idpag']??null)
                && $row['before_cents']===($before['before_cents']??null)
                && $row['after_cents']===$row['before_cents']+($id===$origin?-$sum:$sum));
        }
        ksort($baseline,SORT_NUMERIC);
        self::check(($withdrawal||$invoiceScope!==null) ? (is_array($approvalSeal) && count($approvalSeal)===($withdrawal?2:3)
            && CourseReceiptOwnershipJournal::sha($approvalSeal['scope_sha256']??null)
            && is_string($approvalSeal['approval_ref']??null) && trim($approvalSeal['approval_ref'])!==''
            && strlen($approvalSeal['approval_ref'])<=160
            && ($withdrawal||is_string($approvalSeal['operation_key']??null))) : $approvalSeal===null);
        if (!$withdrawal&&$invoiceScope!==null)
            TransitionalEnrollmentMultiInvoiceScopePlan::prefix($approvalSeal['operation_key']);
        $proof=['schema'=>$invoiceScope!==null?($withdrawal?'FAC044_WITHDRAWAL_SCOPED_TRANSFER_V1':'FAC044_COURSE_CANCELLATION_SCOPED_TRANSFER_V1'):($reservation!==null?'FAC044_WITHDRAWAL_PARTIAL_TRANSFER_V1':($withdrawal?'FAC044_WITHDRAWAL_TRANSFER_V1':'FAC044_COURSE_CANCELLATION_TRANSFER_V1')),'case_id'=>$caseId,'case_version'=>$version,
            'origin'=>$origin,'destination'=>$destination,'uuid_operation'=>$uuidOperation,
            'parts'=>$parts,'roots'=>$roots,'baseline'=>$baseline,'projection'=>$plan,'transferred_cents'=>$sum];
        if ($withdrawal||$invoiceScope!==null) $proof['approval']=$approvalSeal;
        if ($reservation!==null) {
            self::check($withdrawal && count($reservation)===3 && is_int($reservation['prior_transferred_cents']??null)
                && $reservation['prior_transferred_cents']>=0 && is_array($reservation['before']??null)
                && is_array($reservation['after']??null));
            $before=$reservation['before'];$after=$reservation['after'];
            foreach ($before as $lot=>$n) self::check(CourseReceiptOwnershipJournal::uuid($lot) && is_int($n) && $n>0);
            ksort($before,SORT_STRING);ksort($after,SORT_STRING);
            $partition=TransitionalMassCancellationFundPlan::reservationPartition($before,$before,$before,$parts,'TRANSFER',false);
            self::check($partition['pending_by_lot']===$after && array_sum($before)<=999999999999-$reservation['prior_transferred_cents']
                && ($after!==[] || $reservation['prior_transferred_cents']>0));
            $proof['reservation']=['prior_transferred_cents'=>$reservation['prior_transferred_cents'],'before'=>$before,'after'=>$after];
        }
        if ($invoiceScope!==null) {
            PendingRefundScopedTransfer::decode($proof,$invoiceScope);
            $proof['invoice_scope']=['manifest_json'=>$invoiceScope['manifest_json'],'decision_event_uuid'=>$invoiceScope['decision_event_uuid'],
                'decision_sha256'=>$invoiceScope['decision_sha256']];
        }
        return $proof;
    }

    /** Verify a stored event anchor without depending on JSON object ordering. */
    public static function decode(array $proof):array
    {
        self::check(in_array($proof['schema']??null,['FAC044_COURSE_CANCELLATION_TRANSFER_V1','FAC044_WITHDRAWAL_TRANSFER_V1','FAC044_WITHDRAWAL_PARTIAL_TRANSFER_V1','FAC044_WITHDRAWAL_SCOPED_TRANSFER_V1','FAC044_COURSE_CANCELLATION_SCOPED_TRANSFER_V1'],true)
            && is_string($proof['case_id']??null) && is_int($proof['case_version']??null)
            && is_int($proof['origin']??null) && is_int($proof['destination']??null)
            && is_string($proof['uuid_operation']??null) && is_array($proof['parts']??null)
            && is_array($proof['roots']??null) && is_array($proof['baseline']??null)
            && is_array($proof['projection']??null));
        $canonical=self::allocation($proof['case_id'],$proof['case_version'],$proof['origin'],$proof['destination'],
            $proof['uuid_operation'],$proof['parts'],$proof['roots'],$proof['baseline'],$proof['projection'],!self::isCourseCancellation($proof),$proof['approval']??null,$proof['reservation']??null,$proof['invoice_scope']??null);
        self::check(count($canonical)===count($proof) && array_diff_key($proof,$canonical)===[]
            && TransitionalCourseChangeEventBinding::digest($canonical)===TransitionalCourseChangeEventBinding::digest($proof));
        return $canonical;
    }

    /** Read actual internal movements and CONSUMES edges; a projection hash
     * alone is not proof of the reserved lots. Reversed rows fail closed. */
    public static function verify(PDO $sif,array $proof,bool $locked=true):string
    {
        if ($locked && !$sif->inTransaction()) throw new \LogicException('Locked FAC044 transfer proof required');
        $p=self::decode($proof);
        $lock=$locked?' FOR UPDATE':'';
        $actual=array_column(self::rows($sif,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement
            WHERE UUID_OPERATION=? ORDER BY UUID_MOVEMENT LIMIT 101'.$lock,[$p['uuid_operation']]),'UUID_MOVEMENT');
        self::check($actual===$p['projection']['movements']);
        $selected=[];$effects=[];
        $scoped=isset($p['invoice_scope']);
        $scopeChildren=[];
        if ($scoped) {
            [$original]=PendingRefundScopedTransfer::decode($p,$p['invoice_scope']);
            $scopeChildren=PendingRefundScopedTransfer::verify($sif,$p,$original,$locked);
        }
        foreach ($p['projection']['movements'] as $id) {
            $rows=self::rows($sif,"SELECT m.* FROM enrollment_fund_movement m WHERE m.UUID_MOVEMENT=?
                AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT)".$lock,[$id]);
            self::check(count($rows)===1);
            $m=$rows[0];
            self::check($m['UUID_MOVEMENT']===$id && $m['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'
                && $m['UUID_OPERATION']===$p['uuid_operation'] && $m['CURRENCY']==='EUR'
                && (string)$m['ID_INSC_ORIGEN']===(string)$p['origin']
                && (string)$m['ID_INSC_DESTI']===(string)$p['destination']
                && ($scoped?isset($scopeChildren[$id]):($m['SOURCE_UUID_FACTURA']===null && $m['DESTINATION_UUID_FACTURA']===null)));
            $n=self::cents($m['IMPORT']);$total=0;$root=null;$consumed=[];
            foreach (self::rows($sif,"SELECT UUID_SOURCE_MOVEMENT,IMPORT FROM enrollment_fund_movement_provenance
                WHERE UUID_MOVEMENT=? AND RELATION_TYPE='CONSUMES' ORDER BY ID".$lock,[$id]) as $edge) {
                $lot=$edge['UUID_SOURCE_MOVEMENT'];$amount=self::cents($edge['IMPORT']);
                self::check(isset($p['parts'][$lot]) && !isset($selected[$lot])
                    && $amount===$p['parts'][$lot] && ($root===null || $root===$p['roots'][$lot]));
                $root=$p['roots'][$lot];$selected[$lot]=$amount;$consumed[$lot]=$amount;$total+=$amount;
            }
            self::check($root!==null && $total===$n);
            if ($scoped) TransitionalEnrollmentInvoiceScopePlan::assertPersistedChild($scopeChildren[$id],$m,$consumed);
            $effects[]=['movement_uuid'=>$id,'origin'=>$p['origin'],'destination'=>$p['destination'],'cents'=>$n];
        }
        ksort($selected,SORT_STRING);
        self::check($selected===$p['parts']);
        $plan=TransitionalEnrollmentPaymentProjection::plan('TRANSFER',$effects,$p['baseline']);
        self::check($plan===$p['projection']);
        $journal=(new TransitionalEnrollmentPaymentProjection())->load($sif,$plan['operation'],$locked);
        self::check($journal!==null && $journal['plan']===$plan);
        return $journal['acknowledged']?'ACKNOWLEDGED':'PENDING';
    }
}
