<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * Private explicit handoff for an ALREADY CONFIRMED manual course receipt.
 *
 * Enqueueing is atomic in the SIF transaction; WEB is SELECT-only. Recipient
 * identity is bound to a persisted fund movement, not operator/browser input.
 * A later delivery worker must re-read recipient and receipt before SMTP.
 */
final class ManualCourseReceiptNoticeService
{
    public function __construct(private NotificationOutboxRepository $outbox)
    {
    }

    public function preview(PDO $sif, PDO $web, string $uuidPayment): array
    {
        return $this->sourcePlan($sif, $web, $uuidPayment, false);
    }

    /** Only message preparation reads presentation facts; the v1 envelope remains immutable. */
    public function previewMessage(PDO $sif, PDO $web, string $uuidPayment): array
    {
        return $this->sourcePlan($sif, $web, $uuidPayment, false, true);
    }

    public function queue(PDO $sif, PDO $web, string $uuidPayment): array
    {
        if ($sif->inTransaction()) {
            throw new \LogicException('Manual notice queue owns one SIF transaction');
        }

        // BEGIN may throw or return false *after* opening a transaction on
        // an unreliable connection. Never leak that transaction to another
        // operation, where a later COMMIT could accidentally persist mail.
        try {
            if (!$sif->beginTransaction()) {
                throw new \RuntimeException('Manual receipt outbox BEGIN not acknowledged');
            }
        } catch (\Throwable) {
            try {
                if ($sif->inTransaction()) {
                    $sif->rollBack();
                }
            } catch (\Throwable) {
                // Connection is unsafe: caller must discard it, not retry money.
            }
            throw SifException::unavailable(
                'Manual receipt notice BEGIN uncertain; inspect the original UUID_PAYMENT'
            );
        }
        $commitAttempted = false;
        try {
            $plan = $this->sourcePlan($sif, $web, $uuidPayment, true);
            if ($plan['template_code'] === 'MANUAL_INSTALLMENT_RECEIPT'
                && getenv('SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED') !== '1') {
                throw SifException::unavailable('UC-023 installment notice needs separate private authorization');
            }
            $result = $this->outbox->enqueue($sif, $plan);
            // COMMIT false or an exception is not a confirmed queued notice.
            // The SIF receipt/F1 are already committed independently; never
            // change their outcome or submit a second payment to repair mail.
            $commitAttempted = true;
            if (!$sif->commit()) {
                throw new \RuntimeException('Manual receipt outbox COMMIT did not acknowledge');
            }
            return $result;
        } catch (\Throwable $error) {
            try {
                if ($sif->inTransaction() && !$sif->rollBack()) {
                    throw new \RuntimeException('Manual notice rollback did not acknowledge');
                }
            } catch (\Throwable) {
                throw SifException::unavailable(
                    'Manual receipt notice transaction uncertain; reconcile the original UUID_PAYMENT'
                );
            }
            if ($commitAttempted) {
                throw SifException::unavailable(
                    'Manual receipt notice COMMIT acknowledgement ambiguous; inspect the original outbox key'
                );
            }
            throw $error;
        }
    }

    private function sourcePlan(PDO $sif, PDO $web, string $uuidPayment, bool $lock, bool $message = false): array
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $uuidPayment)) {
            throw SifException::validation('Invalid manual course receipt UUID');
        }
        if ($lock && !$sif->inTransaction()) {
            throw new \LogicException('Manual receipt lock requires SIF transaction');
        }
        $uuidPayment = strtolower($uuidPayment);

        $payment = $this->one($sif,
            'SELECT UUID_PAYMENT, IDEMPOTENCY_KEY, ESTAT, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL, DS_ORDER,
                    REFERENCIA_BANCARIA, IDPAG, IMPORT, DATA_MOVIMENT
             FROM payment_transaction WHERE UUID_PAYMENT = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$uuidPayment]);
        if ($payment === null) {
            throw SifException::notFound('Manual receipt does not exist');
        }

        $allocations = $this->all($sif,
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             FROM payment_allocation WHERE UUID_PAYMENT = ? ORDER BY UUID_FACTURA LIMIT 2'
                . ($lock ? ' FOR UPDATE' : ''),
            [$uuidPayment]);
        $funds = $this->all($sif,
            'SELECT UUID_PAYMENT, UUID_FACTURA, ID_FACTURA_LINIA, ID_INSC_DESTI, MOVEMENT_TYPE, IMPORT, CURRENCY
             FROM enrollment_fund_movement WHERE UUID_PAYMENT = ? ORDER BY ID LIMIT 2'
                . ($lock ? ' FOR UPDATE' : ''),
            [$uuidPayment]);
        if (count($allocations) !== 1 || count($funds) !== 1) {
            throw SifException::conflict('Manual receipt requires unique invoice and enrollment fund');
        }
        $allocation = $allocations[0];
        $fund = $funds[0];

        $invoice = $this->one($sif,
            'SELECT UUID_FACTURA, NUM_VISIBLE, ESTAT_FACTURA, TIPUS_SERIE, TIPUS_FACTURA, TOTAL
             FROM factura WHERE UUID_FACTURA = ?' . ($lock ? ' FOR UPDATE' : ''),
            [(string) $allocation['UUID_FACTURA']]);
        if ($invoice === null) {
            throw SifException::conflict('Manual receipt invoice is missing');
        }
        // Both ordinary existing-invoice and first-installment receipts
        // require a live original F1/A, never a rectification/special series.
        // An ISSUED legacy header can still have a linked rectification:
        // neither notice variant may silently certify that original as live.
        if (($invoice['TIPUS_SERIE'] ?? null) !== 'A'
            || ($invoice['TIPUS_FACTURA'] ?? null) !== 'F1') {
            throw SifException::conflict('Manual receipt requires an ordinary original F1/A invoice');
        }
        $rectified = $this->one($sif,
            'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
             WHERE UUID_FACTURA_RECTIFICADA = ? LIMIT 1'
                . ($lock ? ' FOR UPDATE' : ''),
            [(string) $allocation['UUID_FACTURA']]
        );
        if ($rectified !== null) {
            throw SifException::conflict('Manual receipt invoice has a linked rectification');
        }

        // One enrolled person must be the unambiguous fiscal source.
        // Discount lines are allowed only when tied to that same enrollment.
        $lines = $this->all($sif,
            'SELECT ID, SOURCE_TYPE, SOURCE_ID, TOTAL, DESC_IMPORT, CONCEPTE FROM factura_linia
             WHERE UUID_FACTURA = ? ORDER BY ID LIMIT 201',
            [(string) $allocation['UUID_FACTURA']]);
        $fundEnrollmentId = self::id($fund['ID_INSC_DESTI'] ?? null);
        if ($lines === [] || count($lines) > 200) {
            throw SifException::conflict('Manual receipt fiscal source is incomplete');
        }
        $anchorId = self::id($fund['ID_FACTURA_LINIA'] ?? null);
        $seenLineIds = [];
        $anchorVerified = false;
        $concept = null;
        $positiveProducts = 0;
        $netInvoiceCents = 0;
        foreach ($lines as $line) {
            $lineId = self::id($line['ID'] ?? null);
            if (isset($seenLineIds[$lineId])) {
                throw SifException::conflict('Manual receipt invoice has duplicate fiscal line identity');
            }
            $seenLineIds[$lineId] = true;
            $totalRaw = $line['TOTAL'] ?? null;
            if (!is_string($totalRaw)) {
                throw SifException::conflict('Manual receipt fiscal line amount is invalid');
            }
            if (($line['SOURCE_TYPE'] ?? null) === 'INSCRIPCIO'
                && self::id($line['SOURCE_ID'] ?? null) === $fundEnrollmentId
            ) {
                $lineCents = \Prisma\Sif\Domain\StrictMoneyCents::parse($totalRaw);
                if ($lineCents <= 0 || ++$positiveProducts !== 1) {
                    throw SifException::conflict('Manual receipt requires one positive enrollment product line');
                }
                if ($lineId === $anchorId) {
                    $anchorVerified = true;
                    $concept = $line['CONCEPTE'] ?? null;
                }
            } elseif (in_array($line['SOURCE_TYPE'] ?? null, ['', null], true)
                && in_array($line['SOURCE_ID'] ?? null, ['', null], true)
                && str_starts_with($totalRaw, '-')
            ) {
                // Separate frozen fiscal discounts carry no other enrollment
                // origin. Their signed total must match the positive discount
                // value; they never create a second funded participant.
                $lineCents = -\Prisma\Sif\Domain\StrictMoneyCents::parse(substr($totalRaw, 1));
                $discount = $line['DESC_IMPORT'] ?? null;
                if ($lineCents >= 0 || !is_string($discount)
                    || \Prisma\Sif\Domain\StrictMoneyCents::parse($discount) !== -$lineCents
                ) {
                    throw SifException::conflict('Manual receipt discount line is not fiscally reconciled');
                }
            } else {
                throw SifException::conflict('Manual receipt invoice contains foreign fiscal lines');
            }
            $netInvoiceCents += $lineCents;
        }
        if (!$anchorVerified || $positiveProducts !== 1
            || $netInvoiceCents <= 0
            || !is_string($invoice['TOTAL'] ?? null)
            || $netInvoiceCents !== \Prisma\Sif\Domain\StrictMoneyCents::parse($invoice['TOTAL'])
        ) {
            throw SifException::conflict('Manual receipt invoice net total or funded line is inconsistent');
        }
        $relations = $this->all($sif,
            'SELECT SOURCE_TYPE, SOURCE_ID, RELATION_TYPE FROM fact_rels WHERE UUID_FACTURA = ? ORDER BY ID LIMIT 201',
            [(string) $allocation['UUID_FACTURA']]);
        if ($relations === [] || count($relations) > 200) {
            throw SifException::conflict('Manual receipt fiscal origin is incomplete');
        }
        $direct = false;
        foreach ($relations as $relation) {
            if (($relation['SOURCE_TYPE'] ?? null) === 'INSCRIPCIO'
                && ($relation['RELATION_TYPE'] ?? null) === 'ORIGIN'
                && self::id($relation['SOURCE_ID'] ?? null) === $fundEnrollmentId) {
                $direct = true;
                continue;
            }
            if (!in_array($relation['SOURCE_TYPE'] ?? null, ['CURS', 'COURSE'], true)) {
                throw SifException::conflict('Manual receipt belongs to a special fiscal family');
            }
        }
        if (!$direct) {
            throw SifException::conflict('Manual receipt has no direct enrollment origin');
        }
        $invoice['SOURCE_TYPE'] = 'INSCRIPCIO';

        $enrollment = $this->one($web,
            'SELECT ID, IDPAG, TIPUS_INSC, CORREU FROM inscripcions WHERE ID = ?',
            [$fundEnrollmentId]);
        if ($enrollment === null) {
            throw SifException::conflict('Manual receipt recipient is missing from WEB');
        }

        $plan = ManualCourseReceiptNoticePlan::build(
            $payment, $allocation, $invoice, $fund, $enrollment
        );
        if ($message) {
            $date = $payment['DATA_MOVIMENT'] ?? null;
            if (!is_string($concept) || trim($concept)==='' || strlen($concept)>720
                || preg_match('/[[:cntrl:]]/',$concept)
                || !is_string($date) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2}) [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',$date,$parts)
                || !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])) {
                throw SifException::conflict('Manual receipt presentation facts unavailable');
            }
            $plan['presentation']=['concept'=>$concept,'date'=>$parts[3].'/'.$parts[2].'/'.$parts[1]];
        }
        return $plan;
    }

    private static function id(mixed $value): int
    {
        if ((!is_int($value) && (!is_string($value)
                || preg_match('/^[1-9][0-9]*$/D', $value) !== 1))
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw SifException::conflict('Manual receipt enrollment ID is not exact');
        }
        return (int) $value;
    }

    private function one(PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function all(PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::conflict('Manual receipt lookup returned no list');
        }
        return $rows;
    }
}
