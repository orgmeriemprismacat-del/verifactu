<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC-023 recovery continuation ONLY: one already-confirmed installment ->
 * original UUID_PAYMENT -> UC-047 summary -> UC-058 outbox.
 *
 * Invoked exclusively after CourseInstallmentFamilyWebProjection::sync()
 * acknowledged its WEB commit. This class does not issue F1/CHARGE, update
 * WEB enrollment balances, send SMTP or create a competing recovery CLI.
 */
final class Uc023FamilyPostcommitRecovery
{
    public function __construct(
        private ?\Closure $resolveReceipts = null,
        private ?\Closure $applySummary = null,
        private ?\Closure $enqueueNotice = null
    ) {}

    public function resume(PDO $sif, array $config, int $inscriptionId, array $family): array
    {
        $pending = [
            'postcommit_status' => 'PENDING_OR_REVIEW',
            'receipt_count' => 0,
            'verified_summary_count' => 0,
            'queued_or_reused_count' => 0,
            'receipts' => [],
            'smtp_attempted' => false,
            'retry_payment' => false,
        ];
        try {
            $environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
            $familyIdpag = self::positiveId($family['idpag'] ?? null);
            if ((!in_array($environment, ['development', 'test', 'preproduction'], true)&&!ManualLinkedRuntime::active(null,true))
                || $familyIdpag === null
                || $sif->inTransaction() || $inscriptionId <= 0
                || ($family['ok'] ?? null) !== true
                || ($family['inscription_id'] ?? null) !== $inscriptionId
                || !is_string($family['projected_payment'] ?? null)
                || self::cents($family['projected_payment']) <= 0
                || !is_array($family['invoice_uuids'] ?? null)
                || !array_is_list($family['invoice_uuids'])
                || count($family['invoice_uuids']) < 1
                || count($family['invoice_uuids']) > 50) {
                throw new \LogicException('UC023 WEB family is not confirmed');
            }
            $invoices = [];
            foreach ($family['invoice_uuids'] as $invoice) {
                if (!self::uuid($invoice) || isset($invoices[$invoice])) {
                    throw new \LogicException('UC023 WEB family invoice identities are invalid');
                }
                $invoices[$invoice] = true;
            }
            $sources = $this->resolveReceipts !== null
                ? ($this->resolveReceipts)($sif, $inscriptionId, $family)
                : $this->readOriginalReceipts($sif, $inscriptionId, $familyIdpag);
            if (!is_array($sources) || !array_is_list($sources)
                || count($sources) < 1 || count($sources) > 100) {
                throw new \LogicException('UC023 recovery has no bounded original receipts');
            }
            // Validate the COMPLETE batch before any UC-047 write or UC-058
            // enqueue; an ambiguous sibling cannot be ignored silently.
            $originals = [];
            $recoveredCents = 0;
            foreach ($sources as $row) {
                if (!is_array($row)) {
                    throw new \LogicException('Invalid original UC023 receipt');
                }
                $payment = $row['uuid_payment'] ?? null;
                $invoice = $row['uuid_factura'] ?? null;
                if (!self::uuid($payment) || !self::uuid($invoice)
                    || isset($originals[$payment])
                    || ($row['inscription_id'] ?? null) !== $inscriptionId
                    || ($row['idpag'] ?? null) !== $familyIdpag
                    || !isset($invoices[$invoice])
                    || !is_string($row['receipt_amount'] ?? null)
                    || self::cents($row['receipt_amount']) <= 0) {
                    throw new \LogicException('UC023 original SIF receipt mismatches WEB projection');
                }
                $recoveredCents += self::cents($row['receipt_amount']);
                $originals[$payment] = [
                    'uuid_payment' => $payment,
                    'uuid_factura' => $invoice,
                    'inscription_id' => $inscriptionId,
                ];
            }
            // The SIF receipts may be a subset of all payments in the WEB
            // family, but can never exceed its acknowledged paid total.
            // This also rejects a stale WEB projection before UC-047 writes.
            if ($recoveredCents > self::cents($family['projected_payment'])) {
                throw new \LogicException('UC023 original funds exceed acknowledged WEB projection');
            }
        } catch (\Throwable) {
            return $pending + ['code' => 'UC023_RECOVERY_RECEIPT_IDENTITY_NOT_VERIFIED'];
        }

        $entries = [];
        $summaryCount = 0;
        $queuedCount = 0;
        foreach ($originals as $payment => $original) {
            $summary = [];
            $notice = [];
            try {
                // The projector returns an academic payment status such as
                // PARTIALLY_PAID. UC-047 needs a distinct typed PROJECTED ACK;
                // never overwrite the original academic result in the CLI.
                $familyAck = array_replace($family, ['status' => 'PROJECTED']);
                $summary = $this->applySummary !== null
                    ? ($this->applySummary)($sif, $config, $payment, $familyAck)
                    : (new Uc047PostcommitInvoiceSummaryRuntime())
                        ->afterCommit($sif, $config, $payment, $familyAck);
                if (self::verifiedSummary($summary, $payment)) {
                    ++$summaryCount;
                    $typedFamily = [
                        'status' => 'PROJECTED',
                        'uuid_factura' => $original['uuid_factura'],
                        'inscription_id' => $inscriptionId,
                        'projected_payment' => $family['projected_payment'],
                        'retry_payment' => false,
                    ];
                    $notice = $this->enqueueNotice !== null
                        ? ($this->enqueueNotice)($sif, $config, $payment, $typedFamily, $summary, $original)
                        : (new Uc023PostcommitManualNoticeRuntime())
                            ->afterCommit($sif, $config, $payment, $typedFamily, $summary, $original);
                }
            } catch (\Throwable) {
                // COMMITs already acknowledged cannot be undone or retried as
                // monetary operations. Inspect the original outbox/journal.
            }
            $noticeOk = self::confirmedNotice($notice);
            if ($noticeOk) {
                ++$queuedCount;
            }
            $entries[] = [
                'uuid_payment' => $payment,
                'uuid_factura' => $original['uuid_factura'],
                'summary_status' => self::verifiedSummary($summary, $payment)
                    ? 'VERIFIED' : 'PENDING_OR_REVIEW',
                'notification_status' => $noticeOk ? 'QUEUED_OR_REUSED' : 'PENDING',
                'notification_outbox_status' => $noticeOk ? $notice['outbox_status'] : null,
                'notification_idempotency_reused' => $noticeOk ? $notice['idempotency_reused'] : null,
                'smtp_attempted' => false,
                'retry_payment' => false,
            ];
        }

        return [
            'postcommit_status' => $queuedCount === count($entries)
                ? 'VERIFIED_AND_QUEUED_OR_REUSED' : 'PENDING_OR_REVIEW',
            'receipt_count' => count($entries),
            'verified_summary_count' => $summaryCount,
            'queued_or_reused_count' => $queuedCount,
            'receipts' => $entries,
            'smtp_attempted' => false,
            'retry_payment' => false,
        ];
    }

    /**
     * SELECT-only reconstruction of every distinct original installment.
     * Fail closed on duplicates, foreign allocations, non-manual receipts or
     * inconsistent cents. No bank reference or email appears in the result.
     */
    private function readOriginalReceipts(PDO $sif, int $idInsc, int $expectedIdpag): array
    {
        $stmt = $sif->prepare("SELECT DISTINCT p.UUID_PAYMENT
            FROM fact_rels fr
            JOIN payment_allocation a ON a.UUID_FACTURA = fr.UUID_FACTURA
            JOIN payment_transaction p ON p.UUID_PAYMENT = a.UUID_PAYMENT
            WHERE fr.SOURCE_TYPE = 'INSCRIPCIO' AND fr.RELATION_TYPE = 'ORIGIN'
              AND fr.SOURCE_ID = ? AND a.TIPUS_ASSIGNACIO = 'INSTALLMENT_PAYMENT'
              AND p.ESTAT = 'CONFIRMED' AND p.TIPUS_MOVIMENT = 'CHARGE'
            ORDER BY p.UUID_PAYMENT LIMIT 101");
        $stmt->execute([$idInsc]);
        $found = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($found) || $found === [] || count($found) > 100) {
            throw SifException::conflict('UC023 recovery cannot establish bounded receipt identities');
        }
        $originals = [];
        foreach ($found as $candidate) {
            $payment = $candidate['UUID_PAYMENT'] ?? null;
            if (!self::uuid($payment)) {
                throw SifException::conflict('UC023 recovery payment UUID is invalid');
            }
            $stmt = $sif->prepare("SELECT p.UUID_PAYMENT, p.IDPAG, p.IMPORT AS PAYMENT_AMOUNT,
                    p.ESTAT, p.TIPUS_MOVIMENT, p.SOURCE_CHANNEL, p.METODE, p.DS_ORDER,
                    a.UUID_FACTURA, a.IMPORT_ASSIGNAT, a.TIPUS_ASSIGNACIO,
                    f.ID_INSC_DESTI, f.IMPORT AS FUND_AMOUNT, f.MOVEMENT_TYPE, f.CURRENCY,
                    i.ESTAT_FACTURA, i.TIPUS_SERIE, i.TIPUS_FACTURA
                FROM payment_transaction p
                JOIN payment_allocation a ON a.UUID_PAYMENT = p.UUID_PAYMENT
                JOIN enrollment_fund_movement f ON f.UUID_PAYMENT = p.UUID_PAYMENT
                    AND f.UUID_FACTURA = a.UUID_FACTURA
                JOIN factura i ON i.UUID_FACTURA = a.UUID_FACTURA
                JOIN fact_rels fr ON fr.UUID_FACTURA = a.UUID_FACTURA
                    AND fr.SOURCE_TYPE = 'INSCRIPCIO'
                    AND fr.RELATION_TYPE = 'ORIGIN' AND fr.SOURCE_ID = ?
                WHERE p.UUID_PAYMENT = ? LIMIT 3");
            $stmt->execute([$idInsc, $payment]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $counts = $sif->prepare("SELECT
                (SELECT COUNT(*) FROM payment_allocation WHERE UUID_PAYMENT = ?) AS ALLOCATIONS,
                (SELECT COUNT(*) FROM enrollment_fund_movement WHERE UUID_PAYMENT = ?) AS FUNDS");
            $counts->execute([$payment, $payment]);
            $totals = $counts->fetchAll(PDO::FETCH_ASSOC);
            if (!is_array($rows) || count($rows) !== 1
                || !is_array($totals) || count($totals) !== 1
                || (string) ($totals[0]['ALLOCATIONS'] ?? '') !== '1'
                || (string) ($totals[0]['FUNDS'] ?? '') !== '1') {
                throw SifException::conflict('UC023 recovery payment has ambiguous fiscal allocations');
            }
            $row = $rows[0];
            $invoice = $row['UUID_FACTURA'] ?? null;
            $rawId = $row['ID_INSC_DESTI'] ?? null;
            if (($row['UUID_PAYMENT'] ?? null) !== $payment
                || self::positiveId($row['IDPAG'] ?? null) !== $expectedIdpag
                || !self::uuid($invoice)
                || (!is_int($rawId) && !is_string($rawId))
                || (string) $rawId !== (string) $idInsc
                || ($row['ESTAT'] ?? null) !== 'CONFIRMED'
                || ($row['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
                || ($row['SOURCE_CHANNEL'] ?? null) !== 'INTRANET'
                || !in_array($row['METODE'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
                || !in_array($row['DS_ORDER'] ?? null, [null, ''], true)
                || ($row['TIPUS_ASSIGNACIO'] ?? null) !== 'INSTALLMENT_PAYMENT'
                || ($row['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION'
                || ($row['CURRENCY'] ?? null) !== 'EUR'
                || ($row['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
                || ($row['TIPUS_SERIE'] ?? null) !== 'A'
                || ($row['TIPUS_FACTURA'] ?? null) !== 'F1') {
                throw SifException::conflict('UC023 original manual receipt is not qualified');
            }
            $amount = self::cents($row['PAYMENT_AMOUNT'] ?? null);
            if ($amount <= 0
                || self::cents($row['IMPORT_ASSIGNAT'] ?? null) !== $amount
                || self::cents($row['FUND_AMOUNT'] ?? null) !== $amount) {
                throw SifException::conflict('UC023 manual receipt money or allocation differs');
            }
            $originals[] = [
                'uuid_payment' => $payment,
                'uuid_factura' => $invoice,
                'inscription_id' => $idInsc,
                'idpag' => $expectedIdpag,
                'receipt_amount' => intdiv($amount, 100) . '.'
                    . str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT),
            ];
        }
        return $originals;
    }

    private static function verifiedSummary(mixed $summary, string $payment): bool
    {
        return is_array($summary) && ($summary['status'] ?? null) === 'VERIFIED'
            && ($summary['uuid_payment'] ?? null) === $payment
            && ($summary['invoice_count'] ?? null) === 1
            && ($summary['retry_payment'] ?? null) === false
            && ($summary['invoice_issued'] ?? null) === false
            && ($summary['payment_created'] ?? null) === false;
    }

    private static function confirmedNotice(mixed $notice): bool
    {
        if (!is_array($notice)) {
            return false;
        }
        $reused = $notice['idempotency_reused'] ?? null;
        $state = $notice['outbox_status'] ?? null;
        return ($notice['status'] ?? null) === 'QUEUED_OR_REUSED'
            && ($notice['notification_queued'] ?? null) === true
            && self::uuid($notice['uuid_notification'] ?? null)
            && is_bool($reused)
            && ($state === 'PENDING' || ($reused && in_array($state, ['SENDING', 'SENT'], true)))
            && ($notice['smtp_attempted'] ?? null) === false
            && ($notice['retry_payment'] ?? null) === false;
    }

    private static function positiveId(mixed $value): ?int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : (int) $id;
    }

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::conflict('UC023 recovered amount is not exact decimal');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value) === 1;
    }
}
