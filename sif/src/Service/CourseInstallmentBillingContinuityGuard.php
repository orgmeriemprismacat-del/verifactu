<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * DEC-UC014-CONTINUITAT-DESTINATARI-FRACCIONS: one CURS enrollment is
 * one contracted service, even when it receives several independent F1s.
 *
 * Read-only authoritative SIF preflight for the reviewed PAY billing form,
 * repeated by the signed intent and receipt settlement under their locks.
 * A different cardholder/payer is not an invoice recipient change.
 */
final class CourseInstallmentBillingContinuityGuard
{
    public const REVIEW_REASON = 'COURSE_INSTALLMENT_BILLING_REVIEW_REQUIRED';

    /**
     * @return array{status:string,checked:int} No PII or previous invoice IDs.
     */
    public function check(\PDO $db, int $enrollmentId, int $idpag, array $billing): array
    {
        if ($enrollmentId < 1 || $idpag < 1) {
            throw SifException::validation('Invalid course installment billing identity');
        }

        // Use the canonical AEAT recipient identity (NIF or classified IDOtro).
        // This must never be inferred from the cardholder's document.
        $current = FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing);
        $lock = $db->inTransaction() ? ' FOR UPDATE' : '';
        $find = $db->prepare(
            "SELECT DISTINCT f.UUID_FACTURA, f.BILLING_NIF_CIF, f.TIPUS_SERIE,
                    f.TIPUS_FACTURA, f.ESTAT_FACTURA,
                    EXISTS(SELECT 1 FROM factura_rectificacio x
                           WHERE x.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA
                              OR x.UUID_FACTURA_RECTIFICATIVA = f.UUID_FACTURA)
                      AS HAS_RECTIFICATION,
                    EXISTS(SELECT 1 FROM fact_rels other_rel
                           WHERE other_rel.UUID_FACTURA = f.UUID_FACTURA
                             AND (other_rel.SOURCE_TYPE <> 'INSCRIPCIO'
                               OR other_rel.SOURCE_ID <> ?
                               OR other_rel.RELATION_TYPE <> 'ORIGIN'))
                      AS HAS_OTHER_RELATIONS
             FROM factura f JOIN fact_rels r ON r.UUID_FACTURA = f.UUID_FACTURA
             WHERE r.SOURCE_TYPE = 'INSCRIPCIO' AND r.SOURCE_ID = ?
               AND r.RELATION_TYPE = 'ORIGIN'
             ORDER BY f.UUID_FACTURA LIMIT 51" . $lock
        );
        if (!$find instanceof \PDOStatement
            || $find->execute([$enrollmentId, $enrollmentId]) !== true) {
            throw SifException::unavailable('Course fiscal history is unavailable');
        }
        $previous = $find->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($previous) || count($previous) > 50) {
            throw SifException::conflict(self::REVIEW_REASON);
        }
        if ($previous === []) {
            // Never assume first invoice if an unattributed older confirmed
            // receipt was already assigned to this enrolment's fund ledger.
            $fund = $db->prepare(
                "SELECT 1 FROM enrollment_fund_movement m
                 JOIN payment_transaction p ON p.UUID_PAYMENT = m.UUID_PAYMENT
                 WHERE m.ID_INSC_DESTI = ? AND p.ESTAT = 'CONFIRMED'
                   AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION')
                 LIMIT 1"
            );
            if (!$fund instanceof \PDOStatement || $fund->execute([$enrollmentId]) !== true) {
                throw SifException::unavailable('Cannot verify prior course receipts');
            }
            if ($fund->fetchColumn() !== false) {
                throw SifException::conflict(self::REVIEW_REASON);
            }
            return ['status' => 'NO_PREVIOUS_INVOICE', 'checked' => 0];
        }

        $record = $db->prepare(
            "SELECT PAYLOAD_JSON FROM factura_registres
             WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA'
             ORDER BY ID ASC LIMIT 1" . $lock
        );
        if (!$record instanceof \PDOStatement) {
            throw SifException::unavailable('Course invoice ALTA lookup is unavailable');
        }

        foreach ($previous as $invoice) {
            $root=(string)($invoice['UUID_FACTURA']??'');
            if (($invoice['ESTAT_FACTURA'] ?? null) === 'HISTORICAL' && HistoricalClosedCourseCoverage::enabled()) {
                $old = HistoricalClosedCourseCoverage::read($db, $root, $enrollmentId, $idpag);
                self::assertSameBilling($old['billing'], $billing, $current);
                continue;
            }
            $grouped=GroupedUc004Coverage::isShared($db,$root,$db->inTransaction());
            if($grouped){
                $members=GroupedUc004Coverage::readAll($db,$root,$db->inTransaction());
                if(!isset($members[$enrollmentId])||(string)$members[$enrollmentId]['IDPAG']!==(string)$idpag
                    ||$members[$enrollmentId]['TOTAL']==='0.00')throw SifException::conflict(self::REVIEW_REASON);
                $effective=$members[$enrollmentId]['FISCAL_DOCUMENT']??$root;
                $q=$db->prepare('SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=?'.$lock);
                $q->execute([$effective]);$invoice['BILLING_NIF_CIF']=$q->fetchColumn();
                $invoice['UUID_FACTURA']=$effective;
            }
            if (($invoice['TIPUS_SERIE'] ?? null) !== 'A'
                || ($invoice['TIPUS_FACTURA'] ?? null) !== 'F1'
                || (!$grouped&&(($invoice['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
                || (int) ($invoice['HAS_RECTIFICATION'] ?? 1) !== 0
                || (int) ($invoice['HAS_OTHER_RELATIONS'] ?? 1) !== 0))) {
                throw SifException::conflict(self::REVIEW_REASON);
            }
            $uuid = (string) ($invoice['UUID_FACTURA'] ?? '');
            if ($record->execute([$uuid]) !== true) {
                throw SifException::unavailable('Cannot inspect original course invoice');
            }
            $raw = $record->fetchColumn();
            if (!is_string($raw) || $raw === '') {
                throw SifException::conflict(self::REVIEW_REASON);
            }
            try {
                $snapshot = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw SifException::conflict(self::REVIEW_REASON);
            }
            $original = is_array($snapshot) ? ($snapshot['billing'] ?? null) : null;
            if (!is_array($original)) {
                throw SifException::conflict(self::REVIEW_REASON);
            }

            // The header must still match its immutable fiscal ALTA.
            CourseReceiptFiscalRecipientGuard::assertSameInvoiceRecipient(
                $original,
                (string) ($invoice['BILLING_NIF_CIF'] ?? ''),
                FiscalRecipientIdentificationBoundary::toAeatIdentifier($original)
            );
            self::assertSameBilling($original, $billing, $current);
        }
        return ['status' => 'MATCHED_PREVIOUS_INVOICES', 'checked' => count($previous)];
    }

    /**
     * @param array<string,mixed> $original Frozen ALTA billing, never browser data
     * @param array<string,mixed> $currentBilling Normalized/confirmed new billing
     */
    public static function assertSameBilling(
        array $original,
        array $currentBilling,
        ?array $currentIdentifier = null
    ): void {
        $frozen = FiscalRecipientIdentificationBoundary::toAeatIdentifier($original);
        $currentIdentifier ??= FiscalRecipientIdentificationBoundary::toAeatIdentifier($currentBilling);
        if ($frozen !== $currentIdentifier) {
            throw SifException::conflict(self::REVIEW_REASON);
        }

        // Same fiscal recipient, not necessarily same payer. Validate the
        // stable fiscal fields of this same course service. Email delivery is
        // not a legal invoice recipient identifier and is deliberately omitted.
        foreach (['name', 'address', 'cp', 'city', 'province', 'country'] as $field) {
            if (!is_string($original[$field] ?? null)
                || !is_string($currentBilling[$field] ?? null)
                || !hash_equals(
                    self::clean($original[$field]),
                    self::clean($currentBilling[$field])
                )) {
                throw SifException::conflict(self::REVIEW_REASON);
            }
        }
    }

    private static function clean(string $text): string
    {
        $normalized = preg_replace('/[\p{Z}\s]+/u', ' ', trim($text));
        if (!is_string($normalized)) {
            throw SifException::conflict(self::REVIEW_REASON);
        }
        return $normalized;
    }
}
