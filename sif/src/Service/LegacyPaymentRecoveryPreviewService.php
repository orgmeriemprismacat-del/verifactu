<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Staff-only read-only evidence inspector. NEVER authorizes payment, billing,
 * redirect or new DS_ORDER. V1 tokens are intentionally not accepted.
 */
final class LegacyPaymentRecoveryPreviewService
{
    public static function validateInput(array $input): array
    {
        $keys = array_keys($input);
        sort($keys);
        if ($keys !== ['id', 'identity_type']) {
            throw SifException::validation('Invalid recovery request keys');
        }
        $type = $input['identity_type'];
        $id = $input['id'];
        if (!is_string($type)
            || !in_array($type, ['ENROLLMENT_ID', 'LEGACY_IDPAG'], true)
            || !is_int($id) || $id <= 0 || $id > 2147483647) {
            throw SifException::validation('Invalid legacy recovery identity');
        }
        return ['identity_type' => $type, 'id' => $id];
    }

    public function preview(\PDO $legacy, \PDO $sif, array $payload): array
    {
        $input = self::validateInput($payload);
        $idpag = $input['id'];
        if ($input['identity_type'] === 'ENROLLMENT_ID') {
            $found = $this->rows($legacy,
                'SELECT IDPAG FROM inscripcions WHERE ID = ? LIMIT 2',
                [$input['id']], 1);
            if (count($found) !== 1 || !self::positive($found[0]['IDPAG'] ?? null)) {
                throw SifException::conflict('Enrollment payment relation requires manual review');
            }
            $idpag = (int) $found[0]['IDPAG'];
        }

        $legacyRows = $this->rows($legacy,
            'SELECT ID, IDPAG, TIPUS_INSC, ' . chr(96) . 'INSC CURS' . chr(96) .
            ' AS INSC_STATUS, FACTURA_RELACIONADA FROM inscripcions ' .
            'WHERE IDPAG = ? ORDER BY ID LIMIT 101', [$idpag], 100);
        if (!$legacyRows) throw SifException::conflict('Legacy payment group not found');
        $ids = [];
        $hasInvoiceRef = 0;
        $packCount = 0;
        $unexpectedStatuses = 0;
        foreach ($legacyRows as $row) {
            $id = $row['ID'] ?? null;
            if (!self::positive($id) || (int) ($row['IDPAG'] ?? 0) !== $idpag
                || isset($ids[(int) $id])) {
                throw SifException::conflict('Legacy payment group is inconsistent');
            }
            $ids[(int) $id] = true;
            if (strtoupper((string) ($row['TIPUS_INSC'] ?? '')) === 'P') ++$packCount;
            if (self::positive($row['FACTURA_RELACIONADA'] ?? null)) ++$hasInvoiceRef;
            if (!in_array((string) ($row['INSC_STATUS'] ?? ''), ['0','1','M'], true)) ++$unexpectedStatuses;
        }
        if ($input['identity_type'] === 'ENROLLMENT_ID' && !isset($ids[$input['id']])) {
            throw SifException::conflict('Enrollment changed payment group');
        }

        $intents = $this->rows($sif,
            'SELECT STATUS FROM redsys_payment_intent WHERE IDPAG = ? LIMIT 101',
            [$idpag], 100);
        $notifications = $this->rows($sif,
            'SELECT n.STATUS, n.SIGNATURE_VALID FROM redsys_notifications n ' .
            'INNER JOIN redsys_payment_intent i ON i.DS_ORDER = n.DS_ORDER ' .
            'WHERE i.IDPAG = ? LIMIT 101', [$idpag], 100);
        // Do not miss invoices or charges linked directly to inscriptions.
        // IDPAG may be NULL after a transfer, cancellation or manual posting.
        $idsList = array_keys($ids);
        $marks = implode(',', array_fill(0, count($idsList), '?'));
        $invoiceRelations = $this->count($sif,
            "SELECT COUNT(DISTINCT UUID_FACTURA) FROM fact_rels " .
            "WHERE IDPAG = ? OR (SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID IN ($marks))",
            array_merge([$idpag], $idsList));
        $payments = $this->count($sif,
            "SELECT COUNT(DISTINCT pt.UUID_PAYMENT) FROM payment_transaction pt " .
            "WHERE pt.IDPAG = ? OR EXISTS (" .
            "SELECT 1 FROM enrollment_fund_movement fm " .
            "WHERE fm.UUID_PAYMENT = pt.UUID_PAYMENT " .
            "AND (fm.ID_INSC_ORIGEN IN ($marks) OR fm.ID_INSC_DESTI IN ($marks))) " .
            "OR EXISTS (SELECT 1 FROM payment_allocation pa " .
            "INNER JOIN fact_rels fr ON fr.UUID_FACTURA = pa.UUID_FACTURA " .
            "WHERE pa.UUID_PAYMENT = pt.UUID_PAYMENT " .
            "AND (fr.IDPAG = ? OR (fr.SOURCE_TYPE = 'INSCRIPCIO' " .
            "AND fr.SOURCE_ID IN ($marks))))",
            array_merge([$idpag], $idsList, $idsList, [$idpag], $idsList));
        $callbacks = $this->count($sif,
            'SELECT COUNT(*) FROM redsys_callback_queue q ' .
            'INNER JOIN redsys_payment_intent i ON i.UUID_INTENT = q.UUID_INTENT ' .
            'WHERE i.IDPAG = ?', [$idpag]);
        $beforePayment = $this->count($sif,
            "SELECT COUNT(*) FROM invoice_before_payment_coverage " .
            "WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID IN ($marks)",
            $idsList);
        $fundMovements = $this->count($sif,
            "SELECT COUNT(*) FROM enrollment_fund_movement " .
            "WHERE ID_INSC_ORIGEN IN ($marks) OR ID_INSC_DESTI IN ($marks)",
            array_merge($idsList, $idsList));
        $cancellations = $this->count($sif,
            "SELECT COUNT(*) FROM enrollment_cancellation_case " .
            "WHERE ENROLLMENT_ID IN ($marks)", $idsList);

        $signed = 0;
        $invalid = 0;
        foreach ($notifications as $row) {
            if ((string) ($row['STATUS'] ?? '') === 'VALIDATED'
                && (int) ($row['SIGNATURE_VALID'] ?? 0) === 1) ++$signed;
            if ((int) ($row['SIGNATURE_VALID'] ?? 0) !== 1) ++$invalid;
        }
        $reason = ['V1_URL_NOT_AUTHORIZATION', 'BILLING_CONFIRMATION_REQUIRED',
                   'SIF_RECONCILIATION_REQUIRED'];
        if (count($ids) > 1 || $packCount > 0) $reason[] = 'MULTIPLE_ENROLLMENTS';
        if ($unexpectedStatuses) $reason[] = 'LEGACY_STATUS_REVIEW';
        if ($invalid) $reason[] = 'CALLBACK_SIGNATURE_REVIEW';
        if ($fundMovements || $cancellations) $reason[] = 'ENROLLMENT_LIFECYCLE_REVIEW';
        if ($intents || $notifications || $invoiceRelations || $payments || $callbacks
            || $beforePayment || $hasInvoiceRef || $fundMovements || $cancellations) {
            $reason[] = 'EXISTING_FISCAL_OR_PAYMENT_EVIDENCE';
        }

        return [
            'ok' => true,
            'status' => 'REVIEW_REQUIRED',
            'payment_authorized' => false,
            'billing_confirmed' => false,
            'may_create_intent' => false,
            'idpag' => $idpag,
            'evidence' => [
                'enrollments' => count($ids),
                'pack_entries' => $packCount,
                'legacy_invoice_refs' => $hasInvoiceRef,
                'unexpected_legacy_statuses' => $unexpectedStatuses,
                'sif_intents' => count($intents),
                'sif_notifications' => count($notifications),
                'validated_signed_notifications' => $signed,
                'sif_invoice_relations' => $invoiceRelations,
                'sif_payment_transactions' => $payments,
                'sif_callback_jobs' => $callbacks,
                'sif_before_payment_claims' => $beforePayment,
                'sif_enrollment_fund_movements' => $fundMovements,
                'sif_enrollment_cancellation_cases' => $cancellations,
            ],
            'reason_codes' => $reason,
        ];
    }

    private function rows(\PDO $db, string $sql, array $params, int $max): array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > $max) {
            throw SifException::conflict('Ambiguous legacy payment evidence');
        }
        return $rows;
    }

    private function count(\PDO $db, string $sql, array $params): int
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $number = $stmt->fetchColumn();
        if (!is_numeric($number) || (int) $number < 0) {
            throw SifException::conflict('SIF evidence count unavailable');
        }
        return (int) $number;
    }

    private static function positive(mixed $value): bool
    {
        return (is_int($value) || (is_string($value) && ctype_digit($value)))
            && (int) $value > 0 && (int) $value <= 2147483647;
    }
}
