<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;

/**
 * UC-013 fail-closed preflight for a two-payer USOC cancellation.
 *
 * It reconciles already-confirmed invoice allocations into the canonical fund
 * ledger BEFORE fiscal side effects. It does not execute a bank refund and does
 * not prove the real-world payer identity: that still requires separate evidence.
 * The transactional source-invoice guard in UC-006 (#545) remains mandatory.
 */
final class UsocCancellationRefundPreflightService
{
    public function assertReady(
        \PDO $db,
        int $enrollmentId,
        array $payerPlans,
        array $decisions,
        string $correlationId
    ): void {
        if ($enrollmentId <= 0 || $db->inTransaction()) {
            throw SifException::conflict('USOC refund preflight requires an enrollment and no active transaction');
        }

        $refunds = [];
        foreach (['student', 'entity'] as $role) {
            $decision = $decisions[$role] ?? null;
            $plan = $payerPlans[$role] ?? null;
            if (!is_array($decision) || !is_array($plan)) {
                throw SifException::conflict('Missing USOC payer preflight data: ' . $role);
            }
            if (($decision['economic_action'] ?? '') !== 'REFUND') {
                continue;
            }
            $uuid = strtolower(trim((string) ($plan['invoice_uuid'] ?? '')));
            if ($uuid === '') {
                throw SifException::conflict('USOC refund requires a payer-specific source invoice');
            }
            $refunds[$role] = [
                'uuid_factura' => $uuid,
                'amount' => $this->cents((string) ($decision['refund_amount'] ?? '')),
            ];
            if ($refunds[$role]['amount'] <= 0) {
                throw SifException::validation('USOC refund amount must be positive');
            }

            // Validate the same payment shape that ManualRefundService will
            // write later, before any invoice rectification can be committed.
            $rawPayload = (new ManualRefundPayloadBuilder())->forExistingInvoice(
                $uuid,
                [
                    'idempotency_key' => $correlationId . '|' . strtoupper($role),
                    'amount' => (string) $decision['refund_amount'],
                    'movement_date' => (string) ($decision['refund_movement_date'] ?? ''),
                    'reference' => (string) ($decision['refund_reference'] ?? ''),
                    'bank' => (string) ($decision['refund_bank'] ?? ''),
                ] + ($role==='entity'&&UsocEntityRefundOwner::selected()?[]:['source_enrollment_id'=>$enrollmentId])
            );
            (new PaymentPayloadValidator())->validate($rawPayload);
            $dateText = (string) ($decision['refund_movement_date'] ?? '');
            $date = \DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $dateText,
                new \DateTimeZone('Europe/Madrid')
            );
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date === false || $date->format('Y-m-d H:i:s') !== $dateText
                || ($errors !== false
                    && (($errors['warning_count'] ?? 0) > 0
                        || ($errors['error_count'] ?? 0) > 0))
            ) {
                throw SifException::validation('USOC refund movement date is invalid');
            }
        }
        if ($refunds === []) {
            return;
        }
        if (count($refunds) === 2
            && $refunds['student']['uuid_factura'] === $refunds['entity']['uuid_factura']
        ) {
            throw SifException::conflict('USOC student and entity refunds cannot share one source invoice');
        }

        $db->beginTransaction();
        try {
            $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
            $reconciliation = new EnrollmentCancellationFundReconciliationService(
                $db,
                new InvoiceReadRepository(),
                $funds
            );

            // Reconcile both payers first. Never confuse the shared ID_INSC
            // balance with funds attributable to each payer's own invoice.
            foreach ($refunds as $role => $refund) {
                if($role==='entity'&&UsocEntityRefundOwner::selected()){
                    if(UsocEntityRefundOwner::lockedAvailable($db,$enrollmentId,$refund['uuid_factura'])<$refund['amount'])
                        throw SifException::conflict('USOC entity refund exceeds independent invoice funds');
                    continue;
                }
                $reconciliation->reconcile(
                    $enrollmentId,
                    [['uuid_factura' => $refund['uuid_factura']]],
                    $correlationId . '|PAYER:' . strtoupper($role)
                );
            }

            foreach ($refunds as $role => $refund) {
                if($role==='entity'&&UsocEntityRefundOwner::selected())continue;
                if ($this->directAvailableCents(
                    $db,
                    $enrollmentId,
                    $refund['uuid_factura']
                ) < $refund['amount']) {
                    throw SifException::conflict(
                        'USOC ' . $role . ' refund lacks unconsumed direct funds from the same invoice'
                    );
                }
            }

            $db->commit();
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function directAvailableCents(
        \PDO $db,
        int $enrollmentId,
        string $uuidInvoice
    ): int {
        $query = $db->prepare(
            "SELECT m.IMPORT,
                    COALESCE((
                        SELECT SUM(p.IMPORT)
                        FROM enrollment_fund_movement_provenance p
                        JOIN enrollment_fund_movement consumer
                          ON consumer.UUID_MOVEMENT = p.UUID_MOVEMENT
                        WHERE p.UUID_SOURCE_MOVEMENT = m.UUID_MOVEMENT
                          AND p.RELATION_TYPE = 'CONSUMES'
                          AND NOT EXISTS (
                              SELECT 1 FROM enrollment_fund_movement rev
                              WHERE rev.MOVEMENT_TYPE = 'REVERSAL'
                                AND rev.REVERSES_UUID_MOVEMENT = consumer.UUID_MOVEMENT
                          )
                    ), 0) AS USED_AMOUNT
             FROM enrollment_fund_movement m
             WHERE m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
               AND m.ID_INSC_DESTI = ?
               AND m.UUID_FACTURA = ?
               AND m.CURRENCY = 'EUR'
               AND NOT EXISTS (
                   SELECT 1 FROM enrollment_fund_movement rev
                   WHERE rev.MOVEMENT_TYPE = 'REVERSAL'
                     AND rev.REVERSES_UUID_MOVEMENT = m.UUID_MOVEMENT
               )
             ORDER BY m.ID
             FOR UPDATE"
        );
        $query->execute([$enrollmentId, $uuidInvoice]);
        $available = 0;
        foreach ($query->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $left = $this->cents((string) $row['IMPORT'])
                - $this->cents((string) $row['USED_AMOUNT']);
            if ($left < 0) {
                throw SifException::conflict('USOC source fund lot is over-consumed');
            }
            $available += $left;
        }
        return $available;
    }

    private function cents(string $value): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Invalid exact USOC refund amount');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
