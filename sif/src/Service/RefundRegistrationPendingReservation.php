<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** UC028 consumer of FAC044 reservations. Never creates, releases or transfers a reservation. */
final class RefundRegistrationPendingReservation
{
    private static function require(bool $valid): void
    {
        if (!$valid) throw SifException::conflict('Refund requires the exact authorized pending refund and reserved lots');
    }

    private static function integer(mixed $value): int
    {
        self::require((is_int($value) || is_string($value))
            && preg_match('/^(0|[1-9][0-9]{0,11})$/D', (string) $value) === 1);
        return (int) $value;
    }

    public static function lock(PDO $db, string $decision, string $actor, array $plan,array $evidence=[]): array
    {
        $scope=RefundRegistrationReservationScope::selectors($plan['parts']);
        if($scope['cases']===[])return self::lockSingle($db,$decision,$actor,$plan,false,$evidence);
        $anchor=RefundRegistrationReservationScope::anchor($decision);
        $ids=RefundRegistrationReservationScope::caseIds($decision,$plan['parts']);
        if(count($ids)>1)RefundRegistrationReservationScope::assertSchema($db);
        RefundRegistrationReservationScope::lockFlows($db,$ids,$actor);
        $cases=[];$summary=[];
        foreach($scope['cases'] as $id=>$selected){
            $parts=[];
            foreach($plan['parts'] as $part)if(isset($selected[$part['source_enrollment_id']]))$parts[]=$part;
            $n=RefundRegistrationReservationScope::cents($selected);
            $reservation=self::lockSingle($db,'FAC044:'.$id,$actor,['parts'=>$parts,'amount'=>RefundRegistrationSourceResolver::amount($n)],true,$evidence);
            self::assertCaps($reservation,$selected);
            $cases[$id]=['case_id'=>$id,'version'=>$reservation['version'],'selection'=>$selected];
            $row=$reservation['case'];
            $display=json_decode($row['display_json'],true,16,JSON_THROW_ON_ERROR);
            $summary[]=['case_id'=>$id,'version'=>$reservation['version'],'target'=>'Matrícules','reference'=>$display['reference'],
                'cents'=>$n,'remaining'=>(int)$row['authorized_cents']-(int)$row['confirmed_cents']-$n];
        }
        $merged=RefundRegistrationReservationScope::merge($scope['cases']);
        return ['case_id'=>$anchor,'version'=>$cases[$anchor]['version'],'caps'=>$merged,
            'cases'=>$cases,'part_caps'=>$scope['parts'],'summary'=>$summary];
    }

    private static function lockSingle(PDO $db, string $decision, string $actor, array $plan,bool $explicit=false,array $evidence=[]):array
    {
        if (!$db->inTransaction()) throw new \LogicException('Reservation verification requires a transaction');
        self::require(preg_match('/^FAC044:([0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12})$/D', $decision, $m) === 1);
        $id = $m[1];
        // Same lock order as PendingRefundCases: enrollment locks before case and lot locks.
        $rows = RefundRegistrationSql::rows($db, 'SELECT DISTINCT l.enrollment_id FROM pending_refund_lot l
            JOIN pending_refund_access a ON a.case_id=l.case_id
            WHERE l.case_id=? AND a.actor_id=? AND a.can_manage=1 ORDER BY l.enrollment_id', [$id, $actor]);
        $ids = array_map(static fn ($row) => self::integer($row['enrollment_id']), $rows);
        self::require($ids !== [] && !in_array(0, $ids, true));
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_NUMERIC);
        foreach ($plan['parts'] as $part) self::require(in_array($part['source_enrollment_id'], $ids, true));
        foreach ($ids as $enrollment) (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, $enrollment);
        $case = RefundRegistrationSql::one($db, 'SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a ON c.case_id=a.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE', [$id, $actor]);
        self::require($case !== null && in_array($case['state'], ['AUTHORIZED', 'IN_PROGRESS', 'PARTIAL'], true));
        EnrollmentCancellationReservation::assertAcademicReady($db,$case,$ids);
        try{Fac044OriginalTpvReturn::assertCase($case,$evidence);}
        catch(\DomainException $e){throw SifException::conflict('This reservation requires the exact directly allocated original receipt');}
        // A registered but not yet reconciled return still owns its reserve.
        // Do not allow another external receipt to spend that same authorization.
        $pending = new PendingRefundCases($db);
        try {
            self::require($pending->unlinkedRegistrationCandidates($id,$actor)===[]);
            $pending->assertPriorSettlementAcknowledged($id,$case);
        } catch (\DomainException $e) {
            throw SifException::conflict('Previous refund settlement is not verified');
        }
        $authorized = self::integer($case['authorized_cents']);
        $confirmed = self::integer($case['confirmed_cents']);
        $reserved = self::integer($case['reserved_cents']);
        self::require($authorized >= $confirmed && $authorized - $confirmed <= $reserved
            && RefundRegistrationSourceResolver::cents($plan['amount']) <= $authorized - $confirmed);
        $lots = RefundRegistrationSql::rows($db, 'SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY enrollment_id,lot_uuid FOR UPDATE', [$id]);
        $caps = []; $sum = 0; $lockedIds = [];
        foreach ($lots as $lot) {
            $enrollment = self::integer($lot['enrollment_id']);
            $uuid = $lot['lot_uuid'];
            $cents = self::integer($lot['reserved_cents']);
            self::require(in_array($enrollment, $ids, true) && is_string($uuid) && $uuid !== ''
                && !isset($caps[$enrollment][$uuid]));
            $lockedIds[$enrollment] = true;
            $caps[$enrollment][$uuid] = $cents;
            $sum += $cents;
        }
        self::require(count($lockedIds) === count($ids) && $sum === $reserved);
        try {
            $caps=PendingRefundCases::authorizedCaps($db,$case,$caps);
        } catch (\DomainException|\JsonException $e) {
            throw SifException::conflict('Refund requires the exact authorized pending refund and reserved lots');
        }
        return ['case_id' => $id, 'version' => self::integer($case['version']), 'caps' => $caps]+($explicit?['case'=>$case]:[]);
    }

    /** Verify the actual FIFO selection before the payment insert. */
    public static function assertSelection(array $reservation, array $plan, array $sources): array
    {
        $used = [];
        foreach ($plan['parts'] as $part) {
            $id = $part['source_enrollment_id'];
            $selection = $sources['lineage'][$part['uuid_factura'] . '|' . $id]['selection'] ?? null;
            self::require(is_array($selection) && $selection !== []);
            $sum = 0;$partUsed=[];
            foreach ($selection as $edge) {
                $cents = RefundRegistrationSourceResolver::cents($edge['amount']);
                self::add($used, $id, $edge['uuid_source_movement'], $cents);
                $partUsed[$edge['uuid_source_movement']]=($partUsed[$edge['uuid_source_movement']]??0)+$cents;
                $sum += $cents;
            }
            self::require($sum === RefundRegistrationSourceResolver::cents($part['amount']));
            if(isset($reservation['part_caps'])){ksort($partUsed,SORT_STRING);self::require($partUsed===($reservation['part_caps'][RefundRegistrationReservationScope::identity($part)]??null));}
        }
        self::assertCaps($reservation, $used);
        if(isset($reservation['cases']))self::require(RefundRegistrationReservationScope::sorted($used)===$reservation['caps']);
        return $used;
    }

    /** Verify what the existing writer actually persisted before allowing COMMIT. */
    public static function assertRecorded(array $reservation, array $expected, array $effects): void
    {
        $used = [];
        foreach ($effects['funds'] as $fund) {
            $id = self::integer($fund['ID_INSC_ORIGEN']);
            $uuid = $fund['UUID_MOVEMENT'];
            $edges = null;
            foreach ($effects['provenance'] as $proof) {
                if (isset($proof['provenance'][$uuid])) {
                    self::require($edges === null);
                    $edges = $proof['provenance'][$uuid];
                }
            }
            self::require(is_array($edges) && $edges !== []);
            $sum = 0;
            foreach ($edges as $edge) {
                $cents = RefundRegistrationSourceResolver::cents($edge['IMPORT']);
                self::add($used, $id, $edge['UUID_SOURCE_MOVEMENT'], $cents);
                $sum += $cents;
            }
            self::require($sum === RefundRegistrationSourceResolver::cents($fund['IMPORT']));
        }
        self::assertCaps($reservation, $used);
        ksort($used, SORT_NUMERIC);
        ksort($expected, SORT_NUMERIC);
        foreach ($used as &$lots) ksort($lots, SORT_STRING);
        unset($lots);
        foreach ($expected as &$lots) ksort($lots, SORT_STRING);
        unset($lots);
        self::require($used === $expected);
    }

    private static function add(array &$used, int $id, string $uuid, int $cents): void
    {
        self::require($id > 0 && $uuid !== '' && $cents > 0);
        $used[$id][$uuid] = ($used[$id][$uuid] ?? 0) + $cents;
    }

    private static function assertCaps(array $reservation, array $used): void
    {
        self::require($used !== []);
        foreach ($used as $id => $lots) {
            foreach ($lots as $uuid => $cents) self::require($cents <= ($reservation['caps'][$id][$uuid] ?? 0));
        }
    }
}
