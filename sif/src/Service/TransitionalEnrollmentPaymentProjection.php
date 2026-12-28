<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Internal candidate, no route or activation. Baselines come from the trusted
 * producer before the economic effect, under the established WEB/SIF locks.
 * Reuses audit events; no second ledger, no invoice, no payment registration. */
final class TransitionalEnrollmentPaymentProjection
{
    private const RESOURCE='TRANSITIONAL_FUND_PROJECTION';
    private const PREPARE='FUND_PROJECTION_PREPARED';
    private const ACK='FUND_PROJECTION_ACK';
    private const FAMILY_RESOURCE='FAC044_SHARED_PROJECTION';
    private const FAMILY_ACTION='FAMILY_PROJECTION_DEPENDENCY';

    public static function plan(string $kind,array $effects,array $baseline,?string $refundCaseId=null):array
    {
        if (!in_array($kind,['TRANSFER','REFUND','CUSTODY_CHARGE','EXTERNAL_TPV_CHARGE'],true)||$effects===[]||count($effects)>256
            ||$baseline===[]||count($baseline)>200) throw new \DomainException('REVIEW: invalid projection scope');
        if (($kind==='REFUND'&&(!is_string($refundCaseId)||preg_match('/^[a-f0-9]{64}$/D',$refundCaseId)!==1))
            ||($kind==='TRANSFER'&&$refundCaseId!==null)
            ||(in_array($kind,['CUSTODY_CHARGE','EXTERNAL_TPV_CHARGE'],true)&&(!self::uuid($refundCaseId)||count($effects)!==1||count($baseline)!==1))) throw new \DomainException('REVIEW: missing refund registration identity');
        $seen=[];$deltas=[];
        foreach ($effects as $e) {
            $uuid=$e['movement_uuid']??null;$o=$e['origin']??null;
            $d=$e['destination']??null;$n=$e['cents']??null;
            if (!self::uuid($uuid)||isset($seen[$uuid])||(in_array($kind,['CUSTODY_CHARGE','EXTERNAL_TPV_CHARGE'],true)?$o!==null:!self::id($o))||!is_int($n)
                ||$n<=0||$n>999999999999
                ||($kind==='TRANSFER'&&(!self::id($d)||$o===$d))
                ||($kind==='REFUND'&&$d!==null)||(in_array($kind,['CUSTODY_CHARGE','EXTERNAL_TPV_CHARGE'],true)&&!self::id($d))) throw new \DomainException('REVIEW: invalid projection movement');
            $seen[$uuid]=true;
            if ($o!==null) $deltas[$o]=($deltas[$o]??0)-$n;
            if ($d!==null) $deltas[$d]=($deltas[$d]??0)+$n;
        }
        if (array_diff_key($baseline,$deltas)!==[]||array_diff_key($deltas,$baseline)!==[])
            throw new \DomainException('REVIEW: baseline scope differs');
        ksort($deltas,SORT_NUMERIC);$rows=[];
        foreach ($deltas as $id=>$delta) {
            $before=$baseline[$id]['before_cents']??null;$idpag=$baseline[$id]['idpag']??null;
            if (!self::moneyInt($before)||!self::id($idpag)
                ||$delta===0||!self::moneyInt($before+$delta))
                throw new \DomainException('REVIEW: invalid or shared WEB baseline');
            $rows[]=['enrollment_id'=>$id,'idpag'=>$idpag,'before_cents'=>$before,'after_cents'=>$before+$delta];
            if(isset($baseline[$id]['shared_family'])){
                if(!in_array($kind,['REFUND','TRANSFER'],true))throw new \DomainException('REVIEW: unsupported shared projection');
                $rows[array_key_last($rows)]['shared_family']=RefundRegistrationSharedFamily::normalize($baseline[$id]['shared_family'],$id);
            }
        }
        self::assertFamilyRows($rows,in_array($kind,['TRANSFER','REFUND'],true));
        $moves=array_keys($seen);sort($moves,SORT_STRING);
        return self::canonical($kind,$moves,$rows,$refundCaseId);
    }

    /** Duplicate IDPAG is permitted only for independently selected debit
     * members of one exact PACK/GRUP family. A credit endpoint cannot share
     * that family; unrelated or partially declared membership always fails.
     * Baseline callers opt in only at the multi-origin owner. */
    public static function assertFamilyRows(array $rows,bool $allowSharedOrigins):void
    {
        $byPayment=[];$memberOwners=[];
        foreach ($rows as $row) {
            $id=$row['enrollment_id'];$pay=$row['idpag'];
            $family=isset($row['shared_family'])?RefundRegistrationSharedFamily::normalize($row['shared_family'],$id):null;
            $members=$family===null?[$id]:array_keys($family['members']);
            $origin=!isset($row['after_cents'])||$row['after_cents']<$row['before_cents'];
            if (isset($byPayment[$pay])) {
                $prior=$byPayment[$pay];
                if (!$allowSharedOrigins||!$origin||!$prior['origin']||$family===null
                    ||!in_array($family['owner'],['PACK','GRUP'],true)||$prior['family']!==$family)
                    throw new \DomainException('REVIEW: shared WEB payment identity');
            } else $byPayment[$pay]=['family'=>$family,'origin'=>$origin];
            foreach ($members as $member) {
                if (isset($memberOwners[$member])&&$memberOwners[$member]!==$pay)
                    throw new \DomainException('REVIEW: overlapping transfer families');
                $memberOwners[$member]=$pay;
            }
        }
        if (count($memberOwners)>200) throw new \DomainException('REVIEW: oversized transfer family');
    }

    private static function canonical(string $kind,array $moves,array $rows,?string $refundCaseId):array
    {
        $body=['schema'=>'FUND1986_WEB_V1','kind'=>$kind,
            'operation'=>hash('sha256',json_encode([$kind,$moves],JSON_THROW_ON_ERROR)),
            'movements'=>$moves,'rows'=>$rows,'refund_case_id'=>in_array($kind,['CUSTODY_CHARGE','EXTERNAL_TPV_CHARGE'],true)?null:$refundCaseId];
        if($kind==='CUSTODY_CHARGE')$body['custody_case_id']=$refundCaseId;
        if($kind==='EXTERNAL_TPV_CHARGE')$body['external_tpv_id']=$refundCaseId;
        return $body+['sha256'=>hash('sha256',json_encode($body,JSON_THROW_ON_ERROR))];
    }

    /** Rebuild canonical key order after MySQL JSON storage. */
    public static function normalizeStored(array $p):array
    {
        $kind=$p['kind']??null;$moves=$p['movements']??null;$rows=$p['rows']??null;
        if (($p['schema']??null)!=='FUND1986_WEB_V1'||!in_array($kind,['TRANSFER','REFUND','CUSTODY_CHARGE','EXTERNAL_TPV_CHARGE'],true)
            ||!is_array($moves)||!array_is_list($moves)||$moves===[]||count($moves)>256
            ||!is_array($rows)||!array_is_list($rows)||$rows===[]||count($rows)>200)
            throw new \DomainException('REVIEW: malformed projection journal');
        foreach ($moves as $m) if (!self::uuid($m)) throw new \DomainException('REVIEW: invalid movement');
        $sorted=$moves;sort($sorted,SORT_STRING);
        if ($sorted!==$moves||count(array_unique($moves))!==count($moves))
            throw new \DomainException('REVIEW: invalid movement set');
        $last=0;$net=0;$normalized=[];
        foreach ($rows as $row) {
            $id=$row['enrollment_id']??null;$idpag=$row['idpag']??null;
            $before=$row['before_cents']??null;$after=$row['after_cents']??null;
            if (!self::id($id)||$id<=$last||!self::id($idpag)
                ||!self::moneyInt($before)||!self::moneyInt($after)||$before===$after
                ||($kind==='REFUND'&&$after>$before)||(in_array($kind,['CUSTODY_CHARGE','EXTERNAL_TPV_CHARGE'],true)&&$after<=$before)) throw new \DomainException('REVIEW: invalid journal row');
            $last=$id;$net+=$after-$before;
            $normalized[]=['enrollment_id'=>$id,'idpag'=>$idpag,'before_cents'=>$before,'after_cents'=>$after];
            if(isset($row['shared_family'])){
                if(!in_array($kind,['REFUND','TRANSFER'],true))throw new \DomainException('REVIEW: unsupported shared projection');
                $normalized[array_key_last($normalized)]['shared_family']=RefundRegistrationSharedFamily::normalize($row['shared_family'],$id);
            }
        }
        if (($kind==='TRANSFER'&&$net!==0)||($kind==='REFUND'&&$net>=0)||(in_array($kind,['CUSTODY_CHARGE','EXTERNAL_TPV_CHARGE'],true)&&($net<=0||count($rows)!==1||count($moves)!==1)))
            throw new \DomainException('REVIEW: journal conservation failed');
        $refundCaseId=$p['refund_case_id']??null;
        if (in_array($kind,['CUSTODY_CHARGE','EXTERNAL_TPV_CHARGE'],true)) {
            $key=$kind==='CUSTODY_CHARGE'?'custody_case_id':'external_tpv_id';
            $other=$kind==='CUSTODY_CHARGE'?'external_tpv_id':'custody_case_id';
            if ($refundCaseId!==null||!self::uuid($p[$key]??null)||array_key_exists($other,$p))
                throw new \DomainException('REVIEW: invalid charge proof identity');
            $refundCaseId=$p[$key];
        } elseif(array_key_exists('custody_case_id',$p)||array_key_exists('external_tpv_id',$p))
            throw new \DomainException('REVIEW: unexpected charge identity');
        if (($kind==='REFUND'&&(!is_string($refundCaseId)||preg_match('/^[a-f0-9]{64}$/D',$refundCaseId)!==1))
            ||($kind==='TRANSFER'&&$refundCaseId!==null)) throw new \DomainException('REVIEW: invalid refund registration identity');
        self::assertFamilyRows($normalized,in_array($kind,['TRANSFER','REFUND'],true));
        $expected=self::canonical($kind,$moves,$normalized,$refundCaseId);
        if (($p['operation']??null)!==$expected['operation']||($p['sha256']??null)!==$expected['sha256'])
            throw new \DomainException('REVIEW: journal digest changed');
        return $expected;
    }

    /** Absolute targets, never reapply a delta to a live value. */
    public static function disposition(int $current,int $before,int $after):string
    {
        if (!self::moneyInt($current)||!self::moneyInt($before)||!self::moneyInt($after)||$before===$after)
            throw new \DomainException('REVIEW: invalid WEB amount');
        return $current===$after?'ALREADY_APPLIED':($current===$before?'APPLY':'REVIEW');
    }

    /** Decide the whole WEB commit, never a partial recovery of one row. */
    public static function recoveryDisposition(array $plan,array $currentCents):string
    {
        $p=self::normalizeStored($plan);
        $ids=array_column($p['rows'],'enrollment_id');
        if (count($currentCents)!==count($ids)
            || array_diff_key($currentCents,array_fill_keys($ids,true))!==[])
            throw new \DomainException('REVIEW: recovery scope differs');
        $actions=[];
        foreach ($p['rows'] as $row) {
            $current=$currentCents[$row['enrollment_id']]??null;
            if (!self::moneyInt($current)) throw new \DomainException('REVIEW: invalid current WEB amount');
            $action=self::disposition($current,$row['before_cents'],$row['after_cents']);
            if ($action==='REVIEW') throw new \DomainException('REVIEW: unexpected WEB amount');
            $actions[$action]=true;
        }
        if (count($actions)!==1) throw new \DomainException('REVIEW: mixed projection state');
        return (string)array_key_first($actions);
    }

    /** Same ordered enrollment locks as transfer/reservation. No runtime wiring yet. */
    public function assertNoPending(PDO $db,array $ids):void
    {
        $this->assertNoPendingExceptVerifiedRefund($db,$ids,null);
    }

    private function assertNoPendingExceptVerifiedRefund(PDO $db,array $ids,?array $currentRefund):void
    {
        self::transaction($db);
        foreach ($ids as $id) if (!self::id($id)) throw new \DomainException('Invalid enrollment');
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
        $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
        // Discover every local event, not only unmatched PREPARE. A local
        // ACK can conceal an incomplete or invalid multi-enrollment journal.
        // Locking reads avoid a stale transaction snapshot. NOWAIT prevents
        // waiting for an already locked journal row while retaining local rows.
        // Do not acquire additional FLOW locks here. Lock conflicts/deadlocks
        // propagate to the owning transaction, which must roll back; no retry.
        $discovered=[];$familyDiscovered=[];
        foreach ($ids as $id) {
            $rows=self::rows($db,'SELECT UUID_EVENT,RESOURCE_ID,CORRELATION_ID
                FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=?
                ORDER BY ID LIMIT 1001 FOR UPDATE NOWAIT',[self::RESOURCE,(string)$id]);
            if (count($rows)>1000)
                throw new \DomainException('REVIEW: projection history exceeds bounded fence');
            foreach ($rows as $row) {
                if ((string)($row['RESOURCE_ID']??'')!==(string)$id
                    ||!self::uuid($row['UUID_EVENT']??null)
                    ||!is_string($row['CORRELATION_ID']??null)
                    ||preg_match('/^[a-f0-9]{64}$/D',$row['CORRELATION_ID'])!==1)
                    throw new \DomainException('REVIEW: invalid projection history identity');
                $discovered[$row['CORRELATION_ID']][$id][]=$row['UUID_EVENT'];
            }
            // Indexed immutable dependency for a sibling whose balance
            // does not change. No broad JSON scan or extra FLOW acquisitions.
            $familyRows=self::rows($db,'SELECT CORRELATION_ID,UUID_EVENT FROM sif_audit_event
                WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? ORDER BY ID LIMIT 1001 FOR UPDATE NOWAIT',
                [self::FAMILY_RESOURCE,(string)$id]);
            if (count($familyRows)>1000) throw new \DomainException('REVIEW: excessive family projection history');
            foreach ($familyRows as $r) {
                $op=$r['CORRELATION_ID']??null;
                if (!is_string($op)||preg_match('/^[a-f0-9]{64}$/D',$op)!==1
                    ||!self::uuid($r['UUID_EVENT']??null)||isset($familyDiscovered[$op][$id]))
                    throw new \DomainException('REVIEW: invalid family projection identity');
                $familyDiscovered[$op][$id]=$r['UUID_EVENT'];
            }
            if (count($discovered)+count($familyDiscovered)>1000)
                throw new \DomainException('REVIEW: excessive distinct projection operations');
        }
        ksort($discovered,SORT_STRING);
        foreach ($discovered as $operation=>$members) {
            $this->assertCompleteAcknowledgedHistory($db,(string)$operation,$members);
        }
        foreach ($familyDiscovered as $operation=>$siblings) {
            $state=$this->load($db,(string)$operation,true,true);
            self::assertAcknowledgedFamilyHistory($state,array_keys($siblings));
        }
        foreach ($ids as $id) $this->assertNoUnprojectedRegisteredRefund($db,$id,$currentRefund);
    }

    public static function assertAcknowledgedFamilyHistory(?array $state,array $siblings):void
    {
        if ($state===null||($state['acknowledged']??null)!==true||$siblings===[])
            throw new \DomainException('REVIEW: earlier family WEB projection pending or invalid');
        $scope=array_keys(self::familyDependencies($state['plan']));
        if (array_diff($siblings,$scope)!==[]) throw new \DomainException('REVIEW: family projection membership differs');
    }

    private function assertCompleteAcknowledgedHistory(PDO $db,string $operation,array $members):void
    {
        $state=$this->load($db,$operation,true,true);
        self::assertAcknowledgedHistoryMembers($state,$operation,$members);
    }

    /** The full decoder proves the causal ACK set. Bind discovery back to
     * that exact decoded operation, including every local event identity.
     * This is a local fence, not authority to expand the locked FLOW scope.
     */
    public static function assertAcknowledgedHistoryMembers(?array $state,string $operation,array $members):void
    {
        if ($state===null||($state['acknowledged']??null)!==true
            ||($state['plan']['operation']??null)!==$operation||$members===[]
            ||!is_array($state['events']??null)||!is_array($state['ack_events']??null))
            throw new \DomainException('REVIEW: earlier WEB projection pending or invalid');
        foreach ($members as $id=>$events) {
            if (!self::id($id)||!is_array($events)||!array_is_list($events)||count($events)!==2
                ||!self::uuid($state['events'][$id]??null)||!self::uuid($state['ack_events'][$id]??null))
                throw new \DomainException('REVIEW: incomplete local projection history');
            $expected=[$state['events'][$id],$state['ack_events'][$id]];
            sort($expected,SORT_STRING);sort($events,SORT_STRING);
            if ($events!==$expected)
                throw new \DomainException('REVIEW: projection history identities changed');
        }
    }

    /**
     * Local candidate fence for the UC028 commit -> FAC044 settlement ->
     * projection intent/ACK gap. Reuses the existing UC028 journal and
     * movement identity; never records a refund or creates a second ledger.
     * Caller already holds FLOW for the enrollment. This is not a global fence.
     */
    private function assertNoUnprojectedRegisteredRefund(PDO $db,int $id,?array $currentRefund=null):void
    {
        $rows=self::rows($db,"SELECT m.UUID_MOVEMENT,m.UUID_PAYMENT,m.CORRELATION_ID,
                m.IDEMPOTENCY_KEY,p.IDEMPOTENCY_KEY AS PAYMENT_KEY,p.ESTAT,p.TIPUS_MOVIMENT
            FROM enrollment_fund_movement m LEFT JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE m.ID_INSC_ORIGEN=? AND m.MOVEMENT_TYPE='REFUND_EXIT'
                AND (m.IDEMPOTENCY_KEY LIKE 'UC028|REFUND_EXIT|%' OR p.IDEMPOTENCY_KEY LIKE 'UC028|REFUND|%')
            ORDER BY m.ID LIMIT 1001 FOR UPDATE",[$id]);
        if (count($rows)>1000) throw new \DomainException('REVIEW: refund history exceeds bounded fence');
        foreach ($rows as $row) {
            $caseId=self::registeredRefundIdentity($row);
            if (!class_exists(RefundRegistrationJournal::class))
                throw new \LogicException('Missing UC028 journal dependency');
            $case=(new RefundRegistrationJournal())->load($db,$caseId);
            if ($case===null||($case['state']??null)!=='COMPLETED'
                ||($case['result']['uuid_payment']??null)!==$row['UUID_PAYMENT']
                ||!is_string($case['input']['decision_ref']??null))
                throw new \DomainException('REVIEW: registered refund journal unavailable');
            // Historical non-FAC044 registrations do not use this handoff.
            if (!str_starts_with($case['input']['decision_ref'],'FAC044:')) continue;
            $movement=$row['UUID_MOVEMENT'];
            if (self::isCurrentVerifiedRefund($currentRefund,$caseId,$id,$movement,$row['UUID_PAYMENT'])) continue;
            $records=self::rows($db,"SELECT CORRELATION_ID FROM sif_audit_event
                WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=?
                    AND JSON_CONTAINS(CHANGESET_JSON,JSON_QUOTE(?),'$.movements')
                ORDER BY ID LIMIT 2 FOR UPDATE NOWAIT",[self::RESOURCE,(string)$id,self::PREPARE,$movement]);
            if (count($records)!==1)
                throw new \DomainException('REVIEW: registered refund awaits unique WEB projection');
            $state=$this->load($db,(string)$records[0]['CORRELATION_ID'],true,true);
            if ($state===null||!$state['acknowledged']||$state['plan']['kind']!=='REFUND'
                ||$state['plan']['refund_case_id']!==$caseId
                ||!in_array($movement,$state['plan']['movements'],true)
                ||!in_array($id,array_column($state['plan']['rows'],'enrollment_id'),true))
                throw new \DomainException('REVIEW: registered refund awaits verified WEB ACK');
        }
    }

    /** Only canonical identities; reused/legacy exits that disagree stay REVIEW. */
    public static function registeredRefundIdentity(array $row):string
    {
        $case=$row['CORRELATION_ID']??null;
        $paymentKey=$row['PAYMENT_KEY']??null;
        $movementKey=$row['IDEMPOTENCY_KEY']??null;
        if (!is_string($case)||preg_match('/^[a-f0-9]{64}$/D',$case)!==1
            ||$paymentKey!=='UC028|REFUND|'.$case
            ||!is_string($movementKey)||preg_match('/^UC028\|REFUND_EXIT\|[a-f0-9]{64}$/D',$movementKey)!==1
            ||!self::uuid($row['UUID_MOVEMENT']??null)||!self::uuid($row['UUID_PAYMENT']??null)
            ||($row['ESTAT']??null)!=='CONFIRMED'||($row['TIPUS_MOVIMENT']??null)!=='REFUND')
            throw new \DomainException('REVIEW: ambiguous registered refund identity');
        return $case;
    }

    /** Only a refund already verified by UC028 may pass its own pre-intent gap.
     * Private caller supplies the settled proof, never browser data or a case ID alone.
     */
    public static function isCurrentVerifiedRefund(?array $proof,string $case,int $id,string $movement,string $payment):bool
    {
        if ($proof===null||($proof['case_id']??null)!==$case
            ||($proof['uuid_payment']??null)!==$payment||!is_array($proof['enrollments']??null)) return false;
        foreach ($proof['enrollments'] as $entry) {
            if (($entry['enrollment_id']??null)===$id&&is_array($entry['movement_uuids']??null)
                &&in_array($movement,$entry['movement_uuids'],true)) return true;
        }
        return false;
    }

    public function prepareTransfer(PDO $db,array $movementIds,array $baseline,array $audit,bool $replay=false):array
    {
        return $this->prepare($db,'TRANSFER',$movementIds,$baseline,$audit,null,$replay);
    }

    /** Only FAC044's owning transaction, after the signed approval and
     * sealed scoped writes. No generic transfer gets scoped authorization. */
    public function prepareReservedScopedTransfer(PDO $db,array $proof,array $audit):array
    {
        $p=PendingRefundReservedTransferProof::decode($proof);
        if (!isset($p['invoice_scope'])) throw new \DomainException('REVIEW: missing FAC044 fiscal scope');
        return $this->prepare($db,'TRANSFER',$p['projection']['movements'],$p['baseline'],$audit,null,false,$p);
    }

    public function prepareExternalTpvCharge(PDO $db,string $id):array
    {
        $proof=ManualExternalTpvReceipt::projectionProof($db,$id);
        $a=$proof['baseline'];$r=$proof['row'];
        return $this->prepare($db,'EXTERNAL_TPV_CHARGE',[$r['UUID_MOVEMENT']],
            [$a['id']=>['idpag'=>$a['idpag'],'before_cents'=>$a['paid_cents']]],
            ManualExternalTpvReceipt::audit($r),$proof+['case_id'=>$id],false);
    }

    public function prepareCustodyCharge(PDO $db,string $case):array
    {
        $proof=RedsysCustodyEnrollmentAssignment::projectionProof($db,$case);
        $e=$proof['event'];$a=$e['account'];
        return $this->prepare($db,'CUSTODY_CHARGE',[$e['root_uuid']],
            [$a['id']=>['idpag'=>$a['idpag'],'before_cents'=>RedsysCustodyEnrollmentAssignment::paidBefore($a)]],
            RedsysCustodyEnrollmentAssignment::audit($e['ds_order']),$proof,false);
    }

    /** #2180/#2181 handoff. Require the exact completed, settled return.
     * Baseline is a durable pre-return proof, never inferred from current WEB.
     * Trusted producer must explicitly attest this exact owning PDO. */
    public function prepareRefund(PDO $db,RefundRegistrationWorkflow $workflow,string $caseId,
        array $baseline,array $audit):array
    {
        self::transaction($db);
        if (!method_exists($workflow,'verifiedSettledTransitionalProjectionPlan')
            ||!method_exists($workflow,'verifiedSettledTransitionalProjectionBaseline'))
            throw new \LogicException('Missing #2180 durable settled projection dependency');
        self::assertRefundPreparationConnection($db,$workflow);
        $ids=RefundRegistrationSharedFamily::lockIds($baseline);
        foreach ($ids as $id) if (!self::id($id)) throw new \DomainException('Invalid baseline enrollment');
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
        $baseline=self::requireOriginalRefundBaseline($baseline,
            $workflow->verifiedSettledTransitionalProjectionBaseline($caseId));
        $proof=$workflow->verifiedSettledTransitionalProjectionPlan($caseId);
        if (($proof['case_id']??null)!==$caseId) throw new \DomainException('REVIEW: refund registration identity changed');
        self::assertRefundPreparationConnection($db,$workflow);
        $ids=[];
        foreach ($proof['enrollments'] as $entry) foreach ($entry['movement_uuids'] as $id) $ids[]=$id;
        return $this->prepare($db,'REFUND',$ids,$baseline,$audit,$proof,false);
    }

    /** The #2180 producer owns the private PDO. Require a public, strict
     * boolean attestation of object identity and active transitional
     * transaction; no reflection into private state or substitute reader.
     * Until #2180 implements it, preparation is deliberately unavailable.
     */
    private static function assertRefundPreparationConnection(PDO $db,RefundRegistrationWorkflow $workflow):void
    {
        self::transaction($db);
        if (!is_callable([$workflow,'usesTransitionalProjectionConnection']))
            throw new \LogicException('Missing #2180 owning refund connection contract');
        if ($workflow->usesTransitionalProjectionConnection($db)!==true)
            throw new \LogicException('Refund verifier must use the owning transitional SIF transaction');
        self::transaction($db);
    }

    /** Compare a proposed baseline to the original UC028 committed proof.
     * Ordering is irrelevant; enrollment, IDPAG and cents must match exactly.
     * Never reconstruct the pre-return amount from present WEB or the debit.
     */
    public static function requireOriginalRefundBaseline(array $proposed,array $original):array
    {
        $normalize=static function(array $rows):array {
            if ($rows===[]||count($rows)>50)
                throw new \DomainException('REVIEW: missing refund baseline');
            $out=[];$identityRows=[];
            foreach ($rows as $id=>$row) {
                if (!self::id($id)||!is_array($row)||count($row)!==(isset($row['shared_family'])?3:2)
                    ||!self::id($row['idpag']??null)||!self::moneyInt($row['before_cents']??null))
                    throw new \DomainException('REVIEW: invalid refund baseline identity');
                $out[$id]=['idpag'=>$row['idpag'],'before_cents'=>$row['before_cents']];
                if(isset($row['shared_family']))$out[$id]['shared_family']=RefundRegistrationSharedFamily::normalize($row['shared_family'],$id);
                $identityRows[]=['enrollment_id'=>$id]+$out[$id];
            }
            self::assertFamilyRows($identityRows,true);
            ksort($out,SORT_NUMERIC);
            return $out;
        };
        $actual=$normalize($proposed);$expected=$normalize($original);
        if ($actual!==$expected)
            throw new \DomainException('REVIEW: refund baseline differs from committed UC028 proof');
        return $expected;
    }

    private function prepare(PDO $db,string $kind,array $moves,array $baseline,array $audit,?array $refund,bool $replay,?array $scoped=null):array
    {
        self::transaction($db);
        $ids=RefundRegistrationSharedFamily::lockIds($baseline);
        foreach ($ids as $id) if (!self::id($id)) throw new \DomainException('Invalid baseline enrollment');
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
        $plan=self::plan($kind,$this->effects($db,$kind,$moves,$refund,$scoped),$baseline,$refund['case_id']??null);
        if ($kind==='TRANSFER') StudentWalletDirectTransfer::assertSharedProjection($db,$plan);
        $existing=$this->load($db,$plan['operation']);
        if ($existing!==null) {
            if ($existing['plan']!==$plan) throw new \DomainException('REVIEW: changed projection intent');
            return $plan;
        }
        if ($replay) throw new \DomainException('REVIEW: prior transfer has no durable projection intent');
        $this->assertNoPendingExceptVerifiedRefund($db,$ids,$kind==='REFUND'?$refund:null);
        // An ACK on an earlier manifest does not authorize projecting any
        // of its movement UUIDs again as part of a different manifest.
        foreach (array_keys($baseline) as $id) {
            foreach ($plan['movements'] as $movement) {
                if (self::rows($db,"SELECT UUID_EVENT FROM sif_audit_event
                    WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=?
                    AND JSON_CONTAINS(CHANGESET_JSON,JSON_QUOTE(?),'$.movements')
                    LIMIT 1 FOR UPDATE",[self::RESOURCE,(string)$id,self::PREPARE,$movement])!==[])
                    throw new \DomainException('REVIEW: movement already belongs to a projection');
            }
        }
        $this->assertLedger($db,$plan);
        $this->persistPreparedIntent($db,$plan,$audit);
        return $plan;
    }

    private function persistPreparedIntent(PDO $db,array $plan,array $audit):void
    {
        self::transaction($db);
        $sp='fund1986_intent_'.bin2hex(random_bytes(8));
        if ($db->exec('SAVEPOINT '.$sp)===false) throw new \RuntimeException('Intent savepoint unavailable');
        try {
            $prepareEvents=[];
            foreach ($plan['rows'] as $row) {
                $prepareEvents[$row['enrollment_id']]=$this->append($db,$audit,$plan,$row,self::PREPARE,'PENDING',null);
            }
            foreach (self::familyDependencies($plan) as $id=>$affected) {
                $body=['member_id'=>$id,'affected_id'=>$affected,'projection_sha256'=>$plan['sha256']];
                (new SifAuditEventRepository())->append($db,array_replace($audit,[
                    'correlation_id'=>$plan['operation'],'causation_id'=>$prepareEvents[$affected],
                    'resource_type'=>self::FAMILY_RESOURCE,'resource_id'=>(string)$id,
                    'action'=>self::FAMILY_ACTION,'result'=>'PENDING','before_hash'=>null,
                    'after_hash'=>TransitionalCourseChangeEventBinding::digest($body),'changeset'=>$body]));
            }
            // Verify the exact newly persisted PREPARE set inside its savepoint.
            $persisted=$this->load($db,$plan['operation']);
            if ($persisted===null||$persisted['acknowledged']||$persisted['plan']!==$plan
                ||$persisted['events']!==$prepareEvents||$persisted['ack_events']!==[])
                throw new \DomainException('REVIEW: persisted projection PREPARE differs');
            self::transaction($db);
            if ($db->exec('RELEASE SAVEPOINT '.$sp)===false) throw new \RuntimeException('Intent savepoint release failed');
        } catch (\Throwable $e) {
            try {
                if (!$db->inTransaction()
                    ||$db->exec('ROLLBACK TO SAVEPOINT '.$sp)===false
                    ||$db->exec('RELEASE SAVEPOINT '.$sp)===false
                    ||!$db->inTransaction())
                    throw new \RuntimeException('Intent savepoint cleanup uncertain');
            } catch (\Throwable $cleanup) {
                throw new \RuntimeException('Intent rollback failed; rollback owning transaction',0,$e);
            }
            throw $e;
        }
    }

    private function effects(PDO $db,string $kind,array $moves,?array $refund,?array $scoped=null,bool $recoverScope=false):array
    {
        if ($moves===[]||count($moves)>256) throw new \DomainException('REVIEW: invalid movement set');
        $out=[];$scopeChildren=null;$scopedCount=0;$uc071Scope=null;$uc071Checked=false;
        foreach ($moves as $uuid) {
            if (!self::uuid($uuid)) throw new \DomainException('REVIEW: invalid movement UUID');
            $rows=self::rows($db,"SELECT m.* FROM enrollment_fund_movement m WHERE m.UUID_MOVEMENT=?
                AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT) FOR UPDATE",[$uuid]);
            if (count($rows)!==1) throw new \DomainException('REVIEW: missing or reversed movement');
            $m=$rows[0];$o=(int)$m['ID_INSC_ORIGEN'];$n=self::cents($m['IMPORT']);
            if($kind==='EXTERNAL_TPV_CHARGE'){
                $a=$refund['baseline']??null;$r=$refund['row']??null;$proof=$refund['proof']??null;
                if(count($moves)!==1||!is_array($a)||!is_array($r)||!is_array($proof)||$r['UUID_MOVEMENT']!==$uuid
                    ||$m['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$m['ID_INSC_ORIGEN']!==null||$m['UUID_CREDIT']!==null
                    ||$m['UUID_FACTURA']!==null||$m['ID_FACTURA_LINIA']!==null||$m['CURRENCY']!=='EUR'
                    ||$m['UUID_PAYMENT']!==$r['UUID_PAYMENT']||(int)$m['ID_INSC_DESTI']!==$a['id']||$n!==self::cents($proof['amount']))
                    throw new \DomainException('REVIEW: external TPV root differs');
                $out[]=['movement_uuid'=>$uuid,'origin'=>null,'destination'=>$a['id'],'cents'=>$n];
                continue;
            }
            if($kind==='CUSTODY_CHARGE'){
                $e=$refund['event']??null;$a=$e['account']??null;
                if(count($moves)!==1||!is_array($a)||($e['root_uuid']??null)!==$uuid
                    ||$m['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$m['ID_INSC_ORIGEN']!==null
                    ||$m['UUID_CREDIT']!==null||$m['CURRENCY']!=='EUR'||$m['UUID_PAYMENT']!==$a['payment_uuid']
                    ||$m['UUID_FACTURA']!==$a['invoice_uuid']||(int)$m['ID_FACTURA_LINIA']!==$a['line_id']
                    ||(int)$m['ID_INSC_DESTI']!==$a['id']||$n!==$a['amount_cents']
                    ||($a['web']['paid_cents']??null)!==RedsysCustodyEnrollmentAssignment::paidBefore($a))
                    throw new \DomainException('REVIEW: custody root differs');
                RedsysCustodyEnrollmentAssignment::assertPrior($db,$a,$uuid);
                $out[]=['movement_uuid'=>$uuid,'origin'=>null,'destination'=>$a['id'],'cents'=>$n];
                continue;
            }

            if ($m['CURRENCY']!=='EUR'||($m['UUID_CREDIT']??null)!==null
                ||$m['MOVEMENT_TYPE']!==($kind==='TRANSFER'?'INTERNAL_TRANSFER':'REFUND_EXIT')
                ||($kind==='TRANSFER'&&(!array_key_exists('SOURCE_UUID_FACTURA',$m)||!array_key_exists('DESTINATION_UUID_FACTURA',$m)
                    ))
                ||($kind==='REFUND'&&($m['UUID_PAYMENT']!==($refund['uuid_payment']??null)||$m['ID_INSC_DESTI']!==null)))
                throw new \DomainException('REVIEW: incompatible projection movement');
            if ($kind==='TRANSFER' && ($m['SOURCE_UUID_FACTURA']!==null || $m['DESTINATION_UUID_FACTURA']!==null
                || str_starts_with((string)($m['IDEMPOTENCY_KEY']??''),'UC006|MULTISCOPE|'))) {
                if ($scopeChildren===null && $scoped===null) {
                    $scopeChildren=TransitionalCourseChangeScopedTransfer::children($db,$m['UUID_OPERATION'],$moves);
                    if ($scopeChildren===null) $scopeChildren=StudentWalletDirectTransfer::children($db,$m['UUID_OPERATION'],$moves);
                }
                if ($scoped===null&&!$uc071Checked&&$scopeChildren===null) {
                    $uc071Checked=true;
                    $uc071Scope=TransitionalCourseChangeFunds::verifiedProjectionScope($db,$moves);
                }
                if ($uc071Scope!==null) {
                    if ($m['SOURCE_UUID_FACTURA']===null||$m['DESTINATION_UUID_FACTURA']===null
                        ||!in_array($uuid,$uc071Scope,true))
                        throw new \DomainException('REVIEW: mixed UC071 projection');
                    ++$scopedCount;
                    $out[]=['movement_uuid'=>$uuid,'origin'=>$o,'destination'=>(int)$m['ID_INSC_DESTI'],'cents'=>$n];
                    continue;
                }
                if ($scopeChildren===null) {
                    if ($scoped===null && $recoverScope) {
                        $rows=self::rows($db,"SELECT case_id,version,allocation_json FROM pending_refund_event
                            WHERE action_name='transfer_pending'
                            AND JSON_UNQUOTE(JSON_EXTRACT(allocation_json,'$.uuid_operation'))=? LIMIT 2 FOR UPDATE",[$m['UUID_OPERATION']]);
                        if (count($rows)!==1) throw new \DomainException('REVIEW: missing original FAC044 scoped transfer');
                        $scoped=PendingRefundReservedTransferProof::decode(json_decode($rows[0]['allocation_json'],true,16,JSON_THROW_ON_ERROR));
                        if ($scoped['case_id']!==$rows[0]['case_id']||$scoped['case_version']+1!==(int)$rows[0]['version'])
                            throw new \DomainException('REVIEW: mismatched FAC044 scoped transfer');
                    }
                    if ($scoped===null||!isset($scoped['invoice_scope'])||$scoped['projection']['movements']!==$moves)
                        throw new \DomainException('REVIEW: incompatible scoped projection movement');
                    [$original]=PendingRefundScopedTransfer::decode($scoped,$scoped['invoice_scope']);
                    $scopeChildren=PendingRefundScopedTransfer::verify($db,$scoped,$original,true);
                }
                $child=$scopeChildren[$uuid]??null;
                if ($child===null) throw new \DomainException('REVIEW: missing scoped movement');
                $edges=self::rows($db,"SELECT UUID_SOURCE_MOVEMENT,IMPORT FROM enrollment_fund_movement_provenance
                    WHERE UUID_MOVEMENT=? AND RELATION_TYPE='CONSUMES' ORDER BY ID LIMIT 257 FOR UPDATE",[$uuid]);
                $consumed=[];
                foreach ($edges as $edge) {
                    $lot=$edge['UUID_SOURCE_MOVEMENT'];
                    if (isset($consumed[$lot])) throw new \DomainException('REVIEW: duplicate scoped consumption');
                    $consumed[$lot]=self::cents($edge['IMPORT']);
                }
                TransitionalEnrollmentInvoiceScopePlan::assertPersistedChild($child,$m,$consumed);++$scopedCount;
            } elseif ($kind==='TRANSFER' && ($scoped!==null||$scopeChildren!==null||$uc071Scope!==null)) {
                throw new \DomainException('REVIEW: mixed scoped and unscoped projection');
            }
            $out[]=['movement_uuid'=>$uuid,'origin'=>$o,'destination'=>$kind==='TRANSFER'?(int)$m['ID_INSC_DESTI']:null,'cents'=>$n];
        }
        if ($scopeChildren!==null && (count($scopeChildren)!==count($out)||$scopedCount!==count($out))) throw new \DomainException('REVIEW: incomplete scoped projection');
        if ($uc071Scope!==null&&(count($uc071Scope)!==count($out)||$scopedCount!==count($out)))
            throw new \DomainException('REVIEW: incomplete UC071 scoped projection');
        if ($kind==='REFUND') self::assertRefundEffectScope($refund??[],$out);
        return $out;
    }

    /** Verify exact per-enrollment movement membership, not only amounts.
     * The proof must already have been obtained from the settled UC028
     * workflow; this check does not authorize or certify an external refund.
     */
    public static function assertRefundEffectScope(array $proof,array $effects):void
    {
        if (!is_string($proof['case_id']??null)||preg_match('/^[a-f0-9]{64}$/D',$proof['case_id'])!==1
            ||!self::uuid($proof['uuid_payment']??null)||!self::uuid($proof['pending_case_id']??null)
            ||($proof['currency']??null)!=='EUR'||!self::moneyInt($proof['refund_cents']??null)
            ||$proof['refund_cents']<=0||!is_array($proof['enrollments']??null)
            ||!array_is_list($proof['enrollments'])||$proof['enrollments']===[]||count($proof['enrollments'])>50
            ||!array_is_list($effects)||$effects===[]||count($effects)>256)
            throw new \DomainException('REVIEW: invalid settled refund scope');
        $expected=[];$seen=[];$total=0;
        foreach ($proof['enrollments'] as $entry) {
            $id=$entry['enrollment_id']??null;$n=$entry['refund_cents']??null;$moves=$entry['movement_uuids']??null;
            if (!self::id($id)||isset($expected[$id])||!self::moneyInt($n)||$n<=0
                ||!is_array($moves)||!array_is_list($moves)||$moves===[]||count($moves)>256)
                throw new \DomainException('REVIEW: invalid settled enrollment scope');
            foreach ($moves as $move) {
                if (!self::uuid($move)||isset($seen[$move])||count($seen)>=256)
                    throw new \DomainException('REVIEW: repeated or invalid settled movement');
                $seen[$move]=$id;
            }
            sort($moves,SORT_STRING);
            $expected[$id]=['cents'=>$n,'movements'=>$moves];
            $total+=$n;
            if ($total>$proof['refund_cents'])
                throw new \DomainException('REVIEW: settled refund total exceeded');
        }
        if ($total!==$proof['refund_cents'])
            throw new \DomainException('REVIEW: incomplete settled refund total');
        $actual=[];$used=[];
        foreach ($effects as $effect) {
            $id=$effect['origin']??null;$move=$effect['movement_uuid']??null;$n=$effect['cents']??null;
            if (!self::id($id)||!self::uuid($move)||!isset($seen[$move])||$seen[$move]!==$id
                ||isset($used[$move])||!self::moneyInt($n)||$n<=0
                ||!array_key_exists('destination',$effect)||$effect['destination']!==null)
                throw new \DomainException('REVIEW: refund movement differs from settled enrollment');
            $used[$move]=true;
            $actual[$id]??=['cents'=>0,'movements'=>[]];
            $actual[$id]['cents']+=$n;$actual[$id]['movements'][]=$move;
            if ($actual[$id]['cents']>$expected[$id]['cents'])
                throw new \DomainException('REVIEW: settled enrollment amount exceeded');
        }
        foreach ($actual as &$entry) sort($entry['movements'],SORT_STRING);
        unset($entry);
        ksort($expected,SORT_NUMERIC);ksort($actual,SORT_NUMERIC);
        if ($expected!==$actual)
            throw new \DomainException('REVIEW: refund settlement effect scope mismatch');
    }

    /** Read-only operation state. Re-acquire FLOW locks before using for mutation. */
    public function load(PDO $db,string $operation,bool $locked=true,bool $noWait=false):?array
    {
        if ($noWait&&!$locked) throw new \LogicException('NOWAIT requires a locked projection read');
        if ($locked) self::transaction($db);
        if (preg_match('/^[a-f0-9]{64}$/D',$operation)!==1) throw new \DomainException('Invalid projection key');
        $records=self::rows($db,'SELECT UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,CORRELATION_ID,ACTION,RESULT,
            CAUSATION_ID,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND CORRELATION_ID=? ORDER BY ID LIMIT 401'
            .($locked?($noWait?' FOR UPDATE NOWAIT':' FOR UPDATE'):''),[self::RESOURCE,$operation]);
        $state=self::decodeJournal($operation,$records);
        if ($state!==null&&$state['plan']['kind']==='TRANSFER') {
            $expected=self::familyDependencies($state['plan']);
            // An ordinary transfer does not need a second journal lookup.
            if ($expected!==[]) {
                $deps=self::rows($db,'SELECT UUID_EVENT,RESOURCE_ID,CORRELATION_ID,ACTION,RESULT,CAUSATION_ID,
                    BEFORE_HASH,AFTER_HASH,CHANGESET_JSON FROM sif_audit_event
                    WHERE RESOURCE_TYPE=? AND CORRELATION_ID=? ORDER BY ID LIMIT 201'
                    .($locked?($noWait?' FOR UPDATE NOWAIT':' FOR UPDATE'):''),[self::FAMILY_RESOURCE,$operation]);
                self::verifyFamilyDependencies($state,$deps);
            }
        }
        return $state;
    }

    /** Only unaffected siblings need a dependency: the selected row
     * already has its own indexed canonical PREPARE/ACK records. */
    public static function familyDependencies(array $plan):array
    {
        if ($plan['kind']!=='TRANSFER') return [];
        $out=[];$selected=array_fill_keys(array_column($plan['rows'],'enrollment_id'),true);
        foreach ($plan['rows'] as $row) {
            $id=$row['enrollment_id'];
            foreach (array_keys($row['shared_family']['members']??[]) as $member)
                if (!isset($selected[$member])) $out[$member]=min($id,$out[$member]??$id);
        }
        ksort($out,SORT_NUMERIC);return $out;
    }

    public static function verifyFamilyDependencies(array $state,array $records):void
    {
        $p=$state['plan'];$expected=self::familyDependencies($p);$seen=[];
        foreach ($records as $r) {
            $id=(int)($r['RESOURCE_ID']??0);$affected=$expected[$id]??null;
            $body=['member_id'=>$id,'affected_id'=>$affected,'projection_sha256'=>$p['sha256']];
            $actual=json_decode($r['CHANGESET_JSON']??'',true,8,JSON_THROW_ON_ERROR);
            if ($affected===null||isset($seen[$id])||(string)$id!==(string)$r['RESOURCE_ID']
                ||!self::uuid($r['UUID_EVENT']??null)||($r['CORRELATION_ID']??null)!==$p['operation']
                ||($r['ACTION']??null)!==self::FAMILY_ACTION||($r['RESULT']??null)!=='PENDING'
                ||($r['CAUSATION_ID']??null)!==$state['events'][$affected]||$r['BEFORE_HASH']!==null
                ||!is_array($actual)||TransitionalCourseChangeEventBinding::digest($actual)!==TransitionalCourseChangeEventBinding::digest($body)
                ||$r['AFTER_HASH']!==TransitionalCourseChangeEventBinding::digest($body))
                throw new \DomainException('REVIEW: shared projection dependency differs');
            $seen[$id]=true;
        }
        if (count($seen)!==count($expected)) throw new \DomainException('REVIEW: missing shared projection dependency');
    }

    /** Verify full audit envelope and causal ACK chain, not only JSON. */
    public static function decodeJournal(string $operation,array $records):?array
    {
        if (preg_match('/^[a-f0-9]{64}$/D',$operation)!==1||!array_is_list($records)||count($records)>400)
            throw new \DomainException('REVIEW: invalid projection journal scope');
        if ($records===[]) return null;
        $plan=null;$events=[];$acks=[];$seen=[];
        foreach ($records as $record) {
            $uuid=$record['UUID_EVENT']??null;
            if (!self::uuid($uuid)||isset($seen[$uuid])
                ||($record['RESOURCE_TYPE']??null)!==self::RESOURCE
                ||($record['CORRELATION_ID']??null)!==$operation
                ||!array_key_exists('CAUSATION_ID',$record)
                ||!array_key_exists('BEFORE_HASH',$record)||$record['BEFORE_HASH']!==null
                ||!is_string($record['CHANGESET_JSON']??null))
                throw new \DomainException('REVIEW: invalid projection audit envelope');
            $seen[$uuid]=true;
            $decoded=json_decode($record['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) throw new \DomainException('REVIEW: malformed projection audit JSON');
            $p=self::normalizeStored($decoded);
            if ($p['operation']!==$operation||($plan!==null&&$plan!==$p)
                ||($record['AFTER_HASH']??null)!==$p['sha256'])
                throw new \DomainException('REVIEW: inconsistent journal');
            $plan=$p;$raw=$record['RESOURCE_ID']??null;
            if ((!is_string($raw)&&!is_int($raw))||!ctype_digit((string)$raw))
                throw new \DomainException('REVIEW: invalid journal enrollment');
            $id=(int)$raw;
            if ((string)$id!==(string)$raw||!in_array($id,array_column($p['rows'],'enrollment_id'),true))
                throw new \DomainException('REVIEW: unexpected journal enrollment');
            if (($record['ACTION']??null)===self::PREPARE&&($record['RESULT']??null)==='PENDING'
                &&$record['CAUSATION_ID']===null&&!isset($events[$id])&&$acks===[]) {
                $events[$id]=$uuid;
            } elseif (($record['ACTION']??null)===self::ACK&&($record['RESULT']??null)==='APPLIED'
                &&count($events)===count($p['rows'])&&isset($events[$id])
                &&$record['CAUSATION_ID']===$events[$id]&&!isset($acks[$id])) {
                $acks[$id]=$uuid;
            } else throw new \DomainException('REVIEW: duplicate or unexpected event');
        }
        if (count($events)!==count($plan['rows'])||($acks!==[]&&count($acks)!==count($events)))
            throw new \DomainException('REVIEW: incomplete journal');
        ksort($events,SORT_NUMERIC);ksort($acks,SORT_NUMERIC);
        return ['plan'=>$plan,'events'=>$events,'acknowledged'=>$acks!==[],'ack_events'=>$acks];
    }

    /**
     * Candidate WEB writer, NOT wired. Requires a server-owned all-channel
     * fence and revalidation of fiscal and monetary provenance. Until every
     * writer honors pending intents, the callback must not return true.
     */
    public function recover(PDO $sif,PDO $web,string $operation,array $audit,callable $allChannelFence,
        ?array $refundConfig=null,?callable $assertFenceHeld=null):array
    {
        if ($sif===$web||$sif->inTransaction()||$web->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Separate fresh projection connections required');
        self::assertDisposableConnection($sif);
        self::assertDisposableConnection($web);
        $sessions=['sif'=>self::sessionIdentity($sif),'web'=>self::sessionIdentity($web)];
        $initial=$this->load($sif,$operation,false);
        if ($initial===null) throw new \DomainException('REVIEW: missing intent');
        $p=$initial['plan'];$ids=array_column($p['rows'],'enrollment_id');
        if(array_filter($p['rows'],static fn(array $r):bool=>isset($r['shared_family'])))$ids=RefundRegistrationSharedFamily::lockIds($p['rows'],true);
        $locks=[];
        $phase='BEFORE_WEB_COMMIT';$primary=null;$uncertainLock=null;
        try {
            foreach ($ids as $id) {
                $name='SIF.CURS.'.substr(hash('sha256',(string)$id),0,40);
                self::acquireRecoveryLock($sif,$name,$locks,$uncertainLock);
            }
            self::assertRecoverySessions($sif,$web,$sessions,$locks);
            if (!$sif->beginTransaction()) throw new \RuntimeException('SIF transaction unavailable');
            SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$ids);
            $state=$this->load($sif,$operation);
            if ($state===null||$state['plan']!==$p) throw new \DomainException('REVIEW: journal changed');
            if ($state['acknowledged']) {
                self::assertRecoverySessions($sif,$web,$sessions,$locks);
                $phase='ACK_READ_COMMIT';
                if (!$sif->commit()) throw new \RuntimeException('ACK read uncertain');
                $phase='ACK_CONFIRMED';
                return ['status'=>'ACKNOWLEDGED','operation'=>$operation,'reused'=>true];
            }
            // The common production-shaped DEV gate requires an explicit,
            // non-acquiring held checkpoint. Old draft owners cannot silently
            // substitute a one-shot approval for continuous exclusion.
            if (SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()
                && $assertFenceHeld===null)
                throw new \DomainException('REVIEW: continuous projection owner required');
            $engines=self::rows($web,"SELECT ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'",[]);
            if (count($engines)!==1||strtoupper((string)$engines[0]['ENGINE'])!=='INNODB'||!$web->beginTransaction())
                throw new \RuntimeException('Transactional WEB required');
            $current=[];
            foreach ($p['rows'] as $row) $current[$row['enrollment_id']]=$this->webRow($web,$row);
            if ($allChannelFence($sif,$web,$p)!==true||!$sif->inTransaction()||!$web->inTransaction())
                throw new \DomainException('REVIEW: all-channel fence unavailable');
            if(array_filter($p['rows'],static fn(array $r):bool=>isset($r['shared_family'])))
                RefundRegistrationSharedFamily::assertLocks($sif,$web,$p['rows']);
            foreach ($p['rows'] as $row) {
                $id=$row['enrollment_id'];
                if ($this->webRow($web,$row)!==$current[$id])
                    throw new \DomainException('REVIEW: WEB baseline changed during fence');
            }
            // Revalidate the exact immutable effects at recovery, not just
            // the ledger total. Construct the existing UC028 workflow on this
            // exact SIF PDO; never accept an externally bound workflow here.
            $base=[];
            foreach ($p['rows'] as $row) {
                $base[$row['enrollment_id']]=['idpag'=>$row['idpag'],'before_cents'=>$row['before_cents']];
                if(isset($row['shared_family']))$base[$row['enrollment_id']]['shared_family']=$row['shared_family'];
            }
            $proof=null;
            if ($p['kind']==='REFUND') {
                if (!method_exists(RefundRegistrationWorkflow::class,'verifiedSettledTransitionalProjectionPlan')
                    ||!method_exists(RefundRegistrationWorkflow::class,'verifiedSettledTransitionalProjectionBaseline'))
                    throw new \LogicException('Missing #2180 durable settled refund dependency');
                $refundWorkflow=self::refundWorkflowOnRecoveryConnection($sif,$refundConfig);
                $base=self::requireOriginalRefundBaseline($base,
                    $refundWorkflow->verifiedSettledTransitionalProjectionBaseline($p['refund_case_id']));
                $proof=$refundWorkflow->verifiedSettledTransitionalProjectionPlan($p['refund_case_id']);
                if (($proof['case_id']??null)!==$p['refund_case_id'])
                    throw new \DomainException('REVIEW: refund registration changed');
                $verifiedIds=[];
                foreach ($proof['enrollments'] as $entry) foreach ($entry['movement_uuids'] as $uuid) $verifiedIds[]=$uuid;
                sort($verifiedIds,SORT_STRING);
                if ($verifiedIds!==$p['movements'])
                    throw new \DomainException('REVIEW: settled movement set changed');
            }
            if($p['kind']==='EXTERNAL_TPV_CHARGE'){
                $proof=ManualExternalTpvReceipt::projectionProof($sif,$p['external_tpv_id']);
                $a=$proof['baseline'];
                if($p['movements']!==[$proof['row']['UUID_MOVEMENT']]||$base!==[$a['id']=>['idpag'=>$a['idpag'],'before_cents'=>$a['paid_cents']]])
                    throw new \DomainException('REVIEW: original external TPV projection scope differs');
                ManualExternalTpvReceipt::assertRecoveryWeb($web,$proof);
            }
            if($p['kind']==='CUSTODY_CHARGE'){
                $proof=RedsysCustodyEnrollmentAssignment::projectionProof($sif,$p['custody_case_id']);
                $event=$proof['event'];$a=$event['account'];
                if($p['movements']!==[$event['root_uuid']]||$base!==[$a['id']=>['idpag'=>$a['idpag'],'before_cents'=>RedsysCustodyEnrollmentAssignment::paidBefore($a)]])
                    throw new \DomainException('REVIEW: original custody projection scope differs');
                RedsysCustodyEnrollmentAssignment::assertRecoveryWeb($web,$proof,$p);
            }
            if (self::plan($p['kind'],$this->effects($sif,$p['kind'],$p['movements'],$proof,null,true),
                $base,$p['external_tpv_id']??$p['custody_case_id']??$p['refund_case_id'])!==$p)
                throw new \DomainException('REVIEW: persisted monetary effect changed');
            if ($p['kind']==='TRANSFER') StudentWalletDirectTransfer::assertSharedProjection($sif,$p);
            $this->assertLedger($sif,$p);
            if (!$sif->inTransaction()||!$web->inTransaction()
                ||$this->load($sif,$operation)!==$state)
                throw new \DomainException('REVIEW: transaction or journal changed during revalidation');
            $currentCents=[];
            foreach ($p['rows'] as $row) {
                $id=$row['enrollment_id'];
                if ($this->webRow($web,$row)!==$current[$id])
                    throw new \DomainException('REVIEW: WEB baseline changed during effect revalidation');
                $currentCents[$id]=self::cents($current[$id]['PAGAMENT']);
            }
            $action=self::recoveryDisposition($p,$currentCents);
            self::assertRecoverySessions($sif,$web,$sessions,$locks);
            self::assertContinuousFence($sif,$web,$p,$assertFenceHeld,$sessions,$locks,true,true);
            if(array_filter($p['rows'],static fn(array $r):bool=>isset($r['shared_family'])))
                RefundRegistrationSharedFamily::assertLocks($sif,$web,$p['rows']);
            foreach ($p['rows'] as $row) {
                $id=$row['enrollment_id'];
                if ($action==='APPLY') {
                    if($p['kind']==='EXTERNAL_TPV_CHARGE'){
                        $full=$proof['baseline']['contract_cents']===$row['after_cents'];
                        $q=$web->prepare("UPDATE inscripcions SET PAGAMENT=?,`DATA PAG`=CASE WHEN ?=1 AND (`DATA PAG` IS NULL OR `DATA PAG`='') THEN ? ELSE `DATA PAG` END,
                            `INSC CURS`=CASE WHEN ?=1 AND `INSC CURS`='M' THEN '1' ELSE `INSC CURS` END WHERE ID=? AND IDPAG=? AND PAGAMENT=?");
                        $args=[self::money($row['after_cents']),$full?1:0,$proof['proof']['movement_date'],$full?1:0,$id,$row['idpag'],self::money($row['before_cents'])];
                    }elseif($p['kind']==='CUSTODY_CHARGE'){
                        $full=$proof['event']['account']['contract_cents']===$row['after_cents'];
                        $q=$web->prepare("UPDATE inscripcions SET PAGAMENT=?,`DATA PAG`=CASE WHEN ?=1 THEN ? ELSE `DATA PAG` END,
                            `INSC CURS`=CASE WHEN ?=1 AND `INSC CURS`='M' THEN '1' ELSE `INSC CURS` END
                            WHERE ID=? AND IDPAG=? AND PAGAMENT=?");
                        $args=[self::money($row['after_cents']),$full?1:0,$proof['event']['previous']['capture_date'],$full?1:0,
                            $id,$row['idpag'],self::money($row['before_cents'])];
                    }else{
                        $q=$web->prepare('UPDATE inscripcions SET PAGAMENT=? WHERE ID=? AND IDPAG=? AND PAGAMENT=?');
                        $args=[self::money($row['after_cents']),$id,$row['idpag'],self::money($row['before_cents'])];
                    }
                    if (!$q->execute($args)||$q->rowCount()!==1) throw new \DomainException('REVIEW: WEB CAS failed');
                }
            }
            // Validate the entire target after every CAS, not one row at a
            // time: a later write can invalidate an earlier postcondition.
            foreach ($p['rows'] as $row) {
                $id=$row['enrollment_id'];
                $actual=$this->webRow($web,$row);
                if($p['kind']==='CUSTODY_CHARGE')RedsysCustodyEnrollmentAssignment::assertRecoveryWeb($web,$proof,$p);
                if($p['kind']==='EXTERNAL_TPV_CHARGE')ManualExternalTpvReceipt::assertRecoveryWeb($web,$proof);
                if (self::cents($actual['PAGAMENT'])!==$row['after_cents']
                    ||(!in_array($p['kind'],['CUSTODY_CHARGE','EXTERNAL_TPV_CHARGE'],true)&&($actual['INSC CURS']!==$current[$id]['INSC CURS']
                    ||$actual['DATA PAG']!==$current[$id]['DATA PAG']))
                    ||$actual['A_PAGAR']!==$current[$id]['A_PAGAR']
                    ||$actual['TIPUS_INSC']!==$current[$id]['TIPUS_INSC'])
                    throw new \DomainException('REVIEW: WEB postcondition failed');
            }
            self::assertRecoverySessions($sif,$web,$sessions,$locks);
            self::transaction($sif);
            self::transaction($web);
            self::assertContinuousFence($sif,$web,$p,$assertFenceHeld,$sessions,$locks,true,true);
            $phase='WEB_COMMIT_UNCERTAIN';
            if (!$web->commit()) throw new \RuntimeException('WEB commit uncertain; recover same intent');
            $phase='WEB_COMMITTED';
            self::assertRecoverySessions($sif,$web,$sessions,$locks);
            self::assertContinuousFence($sif,$web,$p,$assertFenceHeld,$sessions,$locks,true,false);
            $ackEvents=[];
            foreach ($p['rows'] as $row) {
                $id=$row['enrollment_id'];
                $ackEvents[$id]=$this->append($sif,$audit,$p,$row,self::ACK,'APPLIED',$state['events'][$id]);
            }
            // Validate the entire causal journal in the owning transaction.
            // An acknowledged INSERT alone is not the final postcondition.
            $confirmed=$this->load($sif,$operation);
            if ($confirmed===null||!$confirmed['acknowledged']||$confirmed['plan']!==$p
                ||$confirmed['events']!==$state['events']||$confirmed['ack_events']!==$ackEvents)
                throw new \DomainException('REVIEW: persisted projection ACK differs');
            self::assertRecoverySessions($sif,$web,$sessions,$locks);
            self::transaction($sif);
            self::assertContinuousFence($sif,$web,$p,$assertFenceHeld,$sessions,$locks,true,false);
            $phase='ACK_COMMIT_UNCERTAIN';
            if (!$sif->commit()) throw new \RuntimeException('SIF ACK uncertain; recover same intent');
            $phase='ACK_CONFIRMED';
            self::assertContinuousFence($sif,$web,$p,$assertFenceHeld,$sessions,$locks,false,false);
            return ['status'=>'ACKNOWLEDGED','operation'=>$operation,'reused'=>$action==='ALREADY_APPLIED'];
        } catch (\Throwable $e) {
            $primary=self::recoveryFailure($phase,$e);
            throw $primary;
        } finally {
            self::finishRecovery($sif,$web,$locks,$primary,$uncertainLock);
        }
    }

    /** The held callback is a read/check only. It must not acquire, release,
     * commit or replace either session. Check before/after each durable edge. */
    private static function assertContinuousFence(PDO $sif,PDO $web,array $plan,?callable $held,
        array $sessions,array $locks,bool $sifTransaction,bool $webTransaction):void
    {
        if ($held===null) return; // compatibility only with the common gate OFF
        self::assertRecoverySessions($sif,$web,$sessions,$locks);
        if ($sif->inTransaction()!==$sifTransaction || $web->inTransaction()!==$webTransaction
            || $held($sif,$web,$plan)!==true
            || $sif->inTransaction()!==$sifTransaction || $web->inTransaction()!==$webTransaction)
            throw new \DomainException('REVIEW: continuous projection lease lost');
        self::assertRecoverySessions($sif,$web,$sessions,$locks);
    }

    /** Server-owned configuration only. No constructor/factory callback
     * from the caller: that could return a workflow bound to another PDO.
     * The existing workflow reads the committed proof; never call run().
     */
    private static function refundWorkflowOnRecoveryConnection(PDO $sif,?array $config):RefundRegistrationWorkflow
    {
        self::transaction($sif);
        if (!is_array($config['refund_registration']??null)
            ||($config['refund_registration']['transitional_only']??null)!==true)
            throw new \LogicException('Server transitional refund configuration required');
        return new RefundRegistrationWorkflow($sif,$config);
    }

    /** Read actual server session identity, never an object hash.
     * A changed identity invalidates transaction and lock assumptions.
     */
    private static function sessionIdentity(PDO $db):string
    {
        $q=$db->prepare('SELECT CONNECTION_ID()');
        if (!$q||!$q->execute())
            throw new \RuntimeException('Projection session identity unavailable; discard connections');
        $id=$q->fetchColumn();
        if ((!is_int($id)&&!is_string($id))||preg_match('/^[1-9][0-9]{0,19}$/D',(string)$id)!==1)
            throw new \RuntimeException('Projection session identity invalid; discard connections');
        return (string)$id;
    }

    /** These probes are a fail-closed diagnostic, not protection against
     * transparent reconnect between SQL statements. The owner must use
     * dedicated non-reconnecting sessions and discard both on failure.
     */
    private static function assertRecoverySessions(PDO $sif,PDO $web,array $sessions,array $locks):void
    {
        if (self::sessionIdentity($sif)!==($sessions['sif']??null)
            ||self::sessionIdentity($web)!==($sessions['web']??null))
            throw new \RuntimeException('Projection session changed; discard connections and reread same intent');
        foreach ($locks as $name) {
            $q=$sif->prepare('SELECT IS_USED_LOCK(?)');
            if (!$q||!$q->execute([$name]))
                throw new \RuntimeException('Projection lock ownership unavailable; discard connections');
            $owner=$q->fetchColumn();
            if ((!is_int($owner)&&!is_string($owner))||(string)$owner!==$sessions['sif'])
                throw new \RuntimeException('Projection lock ownership changed; discard connections and reread same intent');
        }
    }

    /** Recovery connections must be dedicated and disposable. A persistent
     * session may retain a lock after an uncertain transport failure.
     * The owner must also avoid any external pooling/reuse on failure.
     */
    private static function assertDisposableConnection(PDO $db):void
    {
        if (!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true))
            throw new \LogicException('Nonpersistent projection connection required');
    }

    /** Never reacquire a lock already held by this session (GET_LOCK is
     * reference counted). Mark the request before execute, not after fetch.
     * The owner must discard the connection if the response is ambiguous.
     */
    private static function acquireRecoveryLock(PDO $sif,string $name,array &$locks,?string &$uncertainLock):void
    {
        if ($uncertainLock!==null||in_array($name,$locks,true))
            throw new \LogicException('Invalid projection lock acquisition state');
        $q=$sif->prepare('SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)');
        if (!$q||!$q->execute([$name]))
            throw new \RuntimeException('Projection lock ownership unavailable');
        $owned=$q->fetchColumn();
        if (!in_array($owned,[0,'0'],true))
            throw new \RuntimeException('Projection session already owns lock or ownership is uncertain; discard connection');
        $q=$sif->prepare('SELECT GET_LOCK(?, 10)');
        if (!$q) throw new \RuntimeException('Projection lock request unavailable');
        $uncertainLock=$name;
        if (!$q->execute([$name])) throw new \RuntimeException('Projection lock acquisition uncertain');
        $result=$q->fetchColumn();
        if (in_array($result,[1,'1'],true)) {
            $locks[]=$name;
            $uncertainLock=null;
            return;
        }
        if (in_array($result,[0,'0'],true)) {
            $uncertainLock=null;
            throw new \RuntimeException('CURS lock unavailable');
        }
        throw new \RuntimeException('Projection lock acquisition uncertain');
    }

    /** Do not let a commit/ACK failure be mistaken for a safe writer retry. */
    private static function recoveryFailure(string $phase,\Throwable $failure):\Throwable
    {
        if (in_array($phase,['WEB_COMMIT_UNCERTAIN','WEB_COMMITTED','ACK_COMMIT_UNCERTAIN','ACK_READ_COMMIT','ACK_CONFIRMED'],true))
            return new \RuntimeException('Projection outcome requires reconciliation; recover same durable intent',0,$failure);
        return $failure;
    }

    /** Both connections are owned by recover. Always attempt independent
     * cleanup, even if the first rollback fails. Never run the writer again.
     * A failed rollback/release makes the connections unsafe to reuse.
     */
    private static function finishRecovery(PDO $sif,PDO $web,array $locks,?\Throwable $primary,?string $uncertainLock=null):void
    {
        // A lost GET_LOCK reply is never proof of a clean session, even if
        // a best-effort release subsequently returns success.
        $cleanup=$uncertainLock===null?null:new \RuntimeException('Projection lock acquisition uncertain');
        if ($uncertainLock!==null) $locks[]=$uncertainLock;
        foreach ([$web,$sif] as $db) {
            try {
                if ($db->inTransaction()) {
                    if (!$db->rollBack()||$db->inTransaction())
                        throw new \RuntimeException('Projection rollback uncertain');
                    if ($primary===null)
                        throw new \RuntimeException('Projection returned with an open transaction');
                }
            } catch (\Throwable $e) {
                $cleanup??=$e;
            }
        }
        foreach (array_reverse($locks) as $name) {
            try {
                $q=$sif->prepare('SELECT RELEASE_LOCK(?)');
                if (!$q||!$q->execute([$name])||(string)$q->fetchColumn()!=='1')
                    throw new \RuntimeException('Projection lock release uncertain');
            } catch (\Throwable $e) {
                $cleanup??=$e;
            }
        }
        if ($cleanup!==null)
            throw new \RuntimeException('Projection cleanup uncertain; discard connections and reread same intent',
                0,$primary??$cleanup);
    }

    private function webRow(PDO $db,array $row):array
    {
        $rows=self::rows($db,'SELECT ID,IDPAG,TIPUS_INSC,PAGAMENT,A_PAGAR,`INSC CURS`,`DATA PAG`
            FROM inscripcions WHERE ID=? FOR UPDATE',[$row['enrollment_id']]);
        if (count($rows)!==1||(string)$rows[0]['ID']!==(string)$row['enrollment_id']
            ||(string)$rows[0]['IDPAG']!==(string)$row['idpag']
            ||(!isset($row['shared_family'])&&!TransitionalEnrollmentCommercialEvidence::isIndividualMarker($rows[0]['TIPUS_INSC']))
            ||!in_array((string)$rows[0]['INSC CURS'],['0','1','M','X','C'],true))
            throw new \DomainException('REVIEW: changed or unsupported WEB enrollment');
        if(isset($row['shared_family'])){
            RefundRegistrationSharedFamily::web($db,$row['enrollment_id'],$row['idpag'],$row['shared_family']);
            return $rows[0];
        }
        $members=self::rows($db,'SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2 FOR UPDATE',[$row['idpag']]);
        if (count($members)!==1||(string)$members[0]['ID']!==(string)$row['enrollment_id'])
            throw new \DomainException('REVIEW: shared or changed IDPAG');
        return $rows[0];
    }
    /**
     * Capture actual pre-effect WEB values under the caller's existing CURS
     * advisory locks and both owning transactions, not from an HTTP baseline.
     * This is a read/validation helper, not a durable refund intent or fence
     * for writers that have not adopted the shared locks.
     */
    public function capturePreEffectBaseline(PDO $sif,PDO $web,array $ids,array $families=[],bool $allowSharedOrigins=false):array
    {
        self::transaction($sif);
        self::transaction($web);
        if ($sif===$web||$ids===[]||!array_is_list($ids)||count($ids)>200)
            throw new \LogicException('Separate locked baseline connections required');
        foreach ($ids as $id) if (!self::id($id)) throw new \DomainException('Invalid baseline enrollment');
        if (count(array_unique($ids))!==count($ids))
            throw new \DomainException('REVIEW: duplicate baseline enrollment');
        sort($ids,SORT_NUMERIC);
        $engines=self::rows($web,"SELECT ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'",[]);
        if (count($engines)!==1||strtoupper((string)$engines[0]['ENGINE'])!=='INNODB')
            throw new \RuntimeException('Transactional WEB required for baseline');
        if(array_diff_key($families,array_fill_keys($ids,true))!==[])throw new \DomainException('REVIEW: unexpected family scope');
        $this->assertNoPending($sif,$ids);
        $baseline=[];$identityRows=[];
        foreach ($ids as $id) {
            if(isset($families[$id])){
                $r=self::rows($web,'SELECT IDPAG FROM inscripcions WHERE ID=? FOR UPDATE',[$id]);
                if(count($r)!==1)throw new \DomainException('REVIEW: shared enrollment unavailable');
                $scope=RefundRegistrationSharedFamily::web($web,$id,(int)$r[0]['IDPAG'],$families[$id]);
                CourseCancellationSpecialistLease::assertIdlePay($sif,$scope);
                $this->assertNoPending($sif,array_keys($scope['members']));
                $row=['idpag'=>$scope['idpag'],'payment_cents'=>$scope['members'][$id]['payment_cents']];
            }else $row=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
            $baseline[$id]=['idpag'=>$row['idpag'],'before_cents'=>$row['payment_cents']];
            if(isset($families[$id]))$baseline[$id]['shared_family']=RefundRegistrationSharedFamily::normalize($families[$id],$id);
            $identityRows[]=['enrollment_id'=>$id]+$baseline[$id];
        }
        self::assertFamilyRows($identityRows,$allowSharedOrigins);
        $this->assertBaselineLedger($sif,$baseline);
        return $baseline;
    }

    /** Compare both locked pre-mutation ledger amounts with the trusted WEB baseline. */
    public function assertBaselineLedger(PDO $db,array $baseline):void
    {
        self::transaction($db);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        foreach ($baseline as $id=>$row) {
            $before=$row['before_cents']??null;
            if (!self::id($id)||!self::moneyInt($before)||!self::id($row['idpag']??null)
                ||self::cents($repo->availableAmountForInscription($db,$id,true))!==$before)
                throw new \DomainException('REVIEW: pre-transfer ledger differs from WEB baseline');
        }
    }

    private function assertLedger(PDO $db,array $p):void
    {
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        foreach ($p['rows'] as $row) {
            if (self::cents($repo->availableAmountForInscription($db,$row['enrollment_id'],true))!==$row['after_cents'])
                throw new \DomainException('REVIEW: ledger differs from absolute target');
        }
    }
    private function append(PDO $db,array $audit,array $p,array $row,string $action,string $result,?string $cause):string
    {
        return (new SifAuditEventRepository())->append($db,array_replace($audit,[
            'correlation_id'=>$p['operation'],'causation_id'=>$cause,'action'=>$action,'result'=>$result,
            'resource_type'=>self::RESOURCE,'resource_id'=>(string)$row['enrollment_id'],
            'changeset'=>$p,'before_hash'=>null,'after_hash'=>$p['sha256'],
        ]));
    }
    private static function transaction(PDO $db):void
    {
        if (!$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning SIF transaction required');
    }
    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q||!$q->execute($args)) throw new \RuntimeException('Projection query unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    private static function id(mixed $v):bool {return is_int($v)&&$v>0&&$v<=2147483647;}
    private static function moneyInt(mixed $v):bool {return is_int($v)&&$v>=0&&$v<=999999999999;}
    private static function uuid(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }
    private static function cents(mixed $v):int
    {
        if ((!is_string($v)&&!is_int($v))||preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)!==1)
            throw new \DomainException('REVIEW: invalid amount');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }
    private static function money(int $v):string {return intdiv($v,100).'.'.str_pad((string)($v%100),2,'0',STR_PAD_LEFT);}
}
