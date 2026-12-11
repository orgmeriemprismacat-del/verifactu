<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use DomainException;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/**
 * Candidate private transaction participant. No public endpoint or event
 * producer is enabled here. An authoritative family command must first
 * reconcile coverage, holder, original commercial snapshot/version, payment
 * fence/intent drainage and WEB destination reservation.
 *
 * This first executable boundary deliberately accepts ONLY verified no-invoice
 * coverage, no fees/excess. Transitional execution is supported only with
 * zero confirmed funds (no monetary movement). Paid transitional and
 * invoice-scoped changes remain owned by their reconciliation flows.
 */
final class PackCourseChangeFundsExecutor
{
    public function __construct(private CourseChangeRepository $events,
        private EnrollmentFundMovementRepository $funds) {}

    /** Caller owns the SIF transaction, and must roll it back on any throw. */
    public function executeInTransaction(PDO $db, string $uuidEvent): array
    {
        if (!$db->inTransaction()) throw new \LogicException('PACK execution requires transaction');
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$uuidEvent)!==1) {
            throw new DomainException('PACK_EXECUTION_EVENT_INVALID');
        }
        $event = $this->events->findByUuid($db,$uuidEvent);
        if ($event === null) throw new DomainException('PACK_EXECUTION_EVENT_MISSING');
        $frozen = self::frozen($event);
        $ids = array_map(static fn(array $line): int => (int)$line['enrollment_id'],$frozen['plan']['before']);
        $ids[] = $frozen['plan']['target_enrollment_id'];
        // FLOW locks, then the event; same stable order as existing fund writer.
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
        $locked = $this->events->findByUuid($db,$uuidEvent,true);
        if ($locked === null || !self::same(self::frozen($locked), $frozen)) {
            throw new DomainException('PACK_EXECUTION_EVENT_CHANGED');
        }
        if (($locked['FISCAL_ACTION'] ?? null) !== 'NONE'
            || (int)($locked['SOURCE_ENROLLMENT_ID'] ?? 0) !== $frozen['plan']['source_enrollment_id']
            || (int)($locked['TARGET_ENROLLMENT_ID'] ?? 0) !== $frozen['plan']['target_enrollment_id']
            || $this->events->fiscalEffect($db,$uuidEvent) !== null) {
            throw new DomainException('PACK_EXECUTION_PHASE_OR_FISCAL_REVIEW');
        }
        if (($locked['STATUS'] ?? null)==='ACADEMIC_PENDING') {
            return $this->replay($db,$uuidEvent,$frozen['plan']);
        }
        if (($locked['STATUS'] ?? null)!=='ECONOMIC_PENDING') {
            throw new DomainException('PACK_EXECUTION_PHASE_OR_FISCAL_REVIEW');
        }
        // Defensive checks for discoverable fiscal relations, including old
        // source types. NOT a replacement for full legacy reconciliation.
        $this->assertNoDirectInvoiceCoverage($db,$ids,$frozen['plan']['idpag']);
        $ledger = $frozen['ledger'];
        foreach ($ids as $id) {
            $ledger[$id]['available'] = $this->funds->availableAmountForInscription($db,$id,true);
        }
        $plan = PackCourseChangeFundsPlan::build($frozen['preview'],
            $frozen['plan']['source_enrollment_id'],$frozen['plan']['target_enrollment_id'],$ledger,$frozen['plan']['mode']);
        if (!self::same($plan, $frozen['plan']) || $plan['status'] !== 'FUNDS_PLAN_READY') {
            throw new DomainException('PACK_EXECUTION_FROZEN_PLAN_CHANGED');
        }
        // No unrelated or partly executed economic movements may be consumed.
        if ($this->events->movements($db,$uuidEvent) !== []) {
            throw new DomainException('PACK_EXECUTION_EXISTING_MOVEMENTS_REVIEW');
        }
        $receipts = [];
        foreach ($plan['transfers'] as $transfer) {
            $key = 'UC071|PACK|' . $uuidEvent . '|' . $transfer['order'];
            $planned = $this->events->appendEconomicMovement($db,$uuidEvent,$key,[
                'type'=>'REALLOCATE_COLLECTED_FUNDS','amount'=>$transfer['amount'],
                'status'=>'PLANNED','transfer'=>$transfer,
            ]);
            $receipt = $this->funds->insertOrReuseInternalTransfer($db,[
                'idempotency_key'=>$key, 'order'=>$transfer['order'],
                'id_insc_origin'=>$transfer['source_enrollment_id'],
                'id_insc_destination'=>$transfer['target_enrollment_id'],
                'amount'=>$transfer['amount'], 'correlation_id'=>$locked['CORRELATION_ID'],
                'currency'=>'EUR','notes'=>'UC071 PACK family course change',
            ]);
            $this->events->markEconomicMovementCommitted($db,$planned['uuid_movement'],$receipt);
            $receipts[] = $receipt;
        }
        foreach ($plan['after'] as $line) {
            if (PackCourseChangeFundsPlan::cents($this->funds->availableAmountForInscription($db,$line['enrollment_id'],true))
                !== PackCourseChangeFundsPlan::cents($line['pagament_after'])) {
                throw new DomainException('PACK_EXECUTION_FINAL_FUNDS_MISMATCH');
            }
        }
        if (PackCourseChangeFundsPlan::cents($this->funds->availableAmountForInscription($db,$plan['source_enrollment_id'],true))!==0
            || $this->events->hasPendingEconomicMovements($db,$uuidEvent)) {
            throw new DomainException('PACK_EXECUTION_SOURCE_NOT_CLEARED');
        }
        $this->events->appendPhase($db,$uuidEvent,'ECONOMIC','COMPLETED',[
            'schema'=>'UC071_PACK_FUNDS_RECEIPT_V1','plan'=>$plan,'receipts'=>$receipts,
        ],(string)$locked['ACTOR_ID']);
        $this->events->transition($db,$uuidEvent,['ECONOMIC_PENDING'],'ACADEMIC_PENDING',$plan['target_enrollment_id']);
        return ['status'=>'ACADEMIC_PENDING','uuid_event'=>$uuidEvent,'plan'=>$plan,'receipts'=>$receipts];
    }

    private function replay(PDO $db,string $uuidEvent,array $plan): array
    {
        $phases=array_values(array_filter($this->events->phases($db,$uuidEvent),
            static fn(array $p):bool=>($p['PHASE']??null)==='ECONOMIC'&&($p['RESULT']??null)==='COMPLETED'));
        if (count($phases)!==1) throw new DomainException('PACK_EXECUTION_REPLAY_REVIEW');
        $proof=json_decode((string)($phases[0]['DETAILS_JSON']??''),true,64,JSON_THROW_ON_ERROR);
        if (!is_array($proof)||($proof['schema']??null)!=='UC071_PACK_FUNDS_RECEIPT_V1'
            ||!is_array($proof['plan']??null)||!self::same($proof['plan'],$plan)
            ||!is_array($proof['receipts']??null)||count($proof['receipts'])!==count($plan['transfers'])) {
            throw new DomainException('PACK_EXECUTION_REPLAY_REVIEW');
        }
        $rows=$this->events->movements($db,$uuidEvent);$keys=[];
        foreach ($rows as $r) {
            if (($r['STATUS']??null)!=='COMMITTED'||($r['MOVEMENT_TYPE']??null)!=='REALLOCATE_COLLECTED_FUNDS') {
                throw new DomainException('PACK_EXECUTION_REPLAY_REVIEW');
            }
            $keys[(string)$r['IDEMPOTENCY_KEY']]=$r;
        }
        if (count($keys)!==count($plan['transfers'])) throw new DomainException('PACK_EXECUTION_REPLAY_REVIEW');
        foreach ($plan['transfers'] as $transfer) {
            $r=$keys['UC071|PACK|'.$uuidEvent.'|'.$transfer['order']]??null;
            $details=is_array($r)?json_decode((string)$r['DETAILS_JSON'],true,64,JSON_THROW_ON_ERROR):null;
            if (!is_array($details)||!is_array($details['transfer']??null)
                ||!self::same($details['transfer'],$transfer)
                ||PackCourseChangeFundsPlan::cents($r['AMOUNT'])!==PackCourseChangeFundsPlan::cents($transfer['amount'])) {
                throw new DomainException('PACK_EXECUTION_REPLAY_REVIEW');
            }
        }
        return ['status'=>'ACADEMIC_PENDING','uuid_event'=>$uuidEvent,'plan'=>$plan,
            'receipts'=>$proof['receipts'],'idempotency_reused'=>true];
    }

    // MySQL JSON objects may be returned in a different key order. Preserve
    // list ordering but canonicalize associative maps for exact comparison.
    private static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        foreach ($value as &$item) $item=self::canonical($item);
        unset($item);
        return $value;
    }

    private static function same(array $a,array $b): bool
    {
        return self::canonical($a)===self::canonical($b);
    }

    private static function frozen(array $event): array
    {
        $decision = json_decode((string)($event['DECISION_JSON'] ?? ''),true,64,JSON_THROW_ON_ERROR);
        $data = $decision['pack_execution'] ?? null;
        if (!is_array($data) || ($data['schema'] ?? null)!=='UC071_PACK_EXECUTION_V1'
            || ($data['coverage_policy'] ?? null)!=='NO_INVOICE_COVERAGE_VERIFIED'
            || !is_array($data['preview'] ?? null) || !is_array($data['ledger'] ?? null)
            || !is_array($data['plan'] ?? null)
            || ($data['plan']['status'] ?? null)!=='FUNDS_PLAN_READY'
            || !in_array($data['plan']['mode'] ?? null,['TRANSITIONAL','FULL'],true)
            || (($data['plan']['mode'] ?? null)==='TRANSITIONAL'
                && ($data['plan']['confirmed_funds_total'] ?? null)!=='0.00')) {
            throw new DomainException('PACK_EXECUTION_AUTHORIZATION_MISSING');
        }
        $plan = PackCourseChangeFundsPlan::build($data['preview'],
            (int)($event['SOURCE_ENROLLMENT_ID'] ?? 0),(int)($event['TARGET_ENROLLMENT_ID'] ?? 0),$data['ledger'],$data['plan']['mode']);
        if (!self::same($plan, $data['plan'])) throw new DomainException('PACK_EXECUTION_FROZEN_PLAN_CHANGED');
        return $data;
    }

    private function assertNoDirectInvoiceCoverage(PDO $db,array $ids,int $idpag): void
    {
        $placeholders=implode(',',array_fill(0,count($ids),'?'));
        foreach ([
            ["SELECT UUID_FACTURA FROM fact_rels WHERE IDPAG=? OR (SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID IN ($placeholders)) LIMIT 1 FOR UPDATE",array_merge([$idpag],array_map('strval',$ids))],
            ["SELECT UUID_FACTURA FROM factura_linia WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID IN ($placeholders) LIMIT 1 FOR UPDATE",array_map('strval',$ids)],
        ] as [$sql,$params]) {
            $stmt=$db->prepare($sql);
            if (!$stmt || !$stmt->execute($params)) throw new DomainException('PACK_EXECUTION_FISCAL_READ_UNAVAILABLE');
            if ($stmt->fetchColumn()!==false) throw new DomainException('PACK_EXECUTION_INVOICE_SCOPE_REVIEW');
        }
    }
}
