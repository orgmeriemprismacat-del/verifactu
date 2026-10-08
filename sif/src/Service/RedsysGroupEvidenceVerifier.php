<?php

namespace Prisma\Sif\Service;

final class RedsysGroupEvidenceVerifier
{
    public function verify(\PDO $sifDb, \PDO $legacyDb, string $dsOrder): array
    {
        $dsOrder = trim($dsOrder);
        if ($dsOrder === '') {
            throw new \InvalidArgumentException('DS_ORDER is required');
        }

        $intent = $this->one(
            $sifDb,
            'SELECT UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID,
                    EXPECTED_AMOUNT, CURRENCY, STATUS
             FROM redsys_payment_intent
             WHERE DS_ORDER = ?',
            [$dsOrder]
        );
        $notification = $this->one(
            $sifDb,
            'SELECT ID, DS_ORDER, IDPAG, IMPORT, STATUS, SIGNATURE_VALID
             FROM redsys_notifications
             WHERE DS_ORDER = ?',
            [$dsOrder]
        );

        $queue = null;
        if ($notification !== null) {
            $queue = $this->one(
                $sifDb,
                'SELECT UUID_JOB, STATUS, ATTEMPTS, RESULT_JSON, UUID_FACTURA,
                        UUID_PAYMENT, LAST_ERROR, PROCESSED_AT
                 FROM redsys_callback_queue
                 WHERE NOTIFICATION_ID = ?',
                [(int) $notification['ID']]
            );
        }

        $uuidFactura = trim((string) ($queue['UUID_FACTURA'] ?? ''));
        $uuidPayment = trim((string) ($queue['UUID_PAYMENT'] ?? ''));

        $invoice = $uuidFactura === '' ? null : $this->one(
            $sifDb,
            'SELECT UUID_FACTURA, NUM_VISIBLE, TOTAL, ESTAT_COBRAMENT,
                    ESTAT_FACTURA, SOURCE_CHANNEL
             FROM factura
             WHERE UUID_FACTURA = ?',
            [$uuidFactura]
        );
        $payment = $uuidPayment === '' ? null : $this->one(
            $sifDb,
            'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL,
                    IMPORT, DS_ORDER, IDPAG, ESTAT
             FROM payment_transaction
             WHERE UUID_PAYMENT = ?',
            [$uuidPayment]
        );

        $lines = $uuidFactura === '' ? [] : $this->all(
            $sifDb,
            'SELECT ID, ORDRE, TOTAL, SOURCE_TYPE, SOURCE_ID
             FROM factura_linia
             WHERE UUID_FACTURA = ?
             ORDER BY ORDRE',
            [$uuidFactura]
        );
        $relations = $uuidFactura === '' ? [] : $this->all(
            $sifDb,
            'SELECT SOURCE_TYPE, SOURCE_ID, IDPAG, DS_ORDER
             FROM fact_rels
             WHERE UUID_FACTURA = ?
             ORDER BY ID',
            [$uuidFactura]
        );

        $allocation = ($uuidFactura === '' || $uuidPayment === '') ? null : $this->one(
            $sifDb,
            'SELECT COUNT(*) AS CNT, COALESCE(SUM(IMPORT_ASSIGNAT), 0) AS TOTAL
             FROM payment_allocation
             WHERE UUID_FACTURA = ? AND UUID_PAYMENT = ?',
            [$uuidFactura, $uuidPayment]
        );
        $fiscalRecord = $uuidFactura === '' ? null : $this->one(
            $sifDb,
            "SELECT COUNT(*) AS CNT
             FROM factura_registres
             WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA'",
            [$uuidFactura]
        );
        $fiscalQueue = $uuidFactura === '' ? null : $this->one(
            $sifDb,
            'SELECT COUNT(*) AS CNT FROM fiscal_queue WHERE UUID_FACTURA = ?',
            [$uuidFactura]
        );

        $commercialOperation = $intent === null ? null : $this->one(
            $sifDb,
            'SELECT UUID_OPERATION, UUID_INTENT, UUID_FACTURA, SOURCE_TYPE,
                    SOURCE_ID, NET_AMOUNT
             FROM commercial_operation
             WHERE UUID_INTENT = ?',
            [(string) ($intent['UUID_INTENT'] ?? '')]
        );
        $uuidOperation = trim((string) ($commercialOperation['UUID_OPERATION'] ?? ''));

        $commercialLines = $uuidOperation === '' ? [] : $this->all(
            $sifDb,
            'SELECT UUID_LINE, ORDRE, NET_AMOUNT, PARTICIPANT_PARTY_KEY
             FROM commercial_operation_line
             WHERE UUID_OPERATION = ?
             ORDER BY ORDRE',
            [$uuidOperation]
        );
        $commercialParties = $uuidOperation === '' ? [] : $this->all(
            $sifDb,
            'SELECT PARTY_ROLE, PARTY_KEY, LINE_AMOUNT
             FROM commercial_operation_party
             WHERE UUID_OPERATION = ?',
            [$uuidOperation]
        );
        $commercialLinks = ($uuidOperation === '' || $uuidFactura === '') ? null : $this->one(
            $sifDb,
            'SELECT COUNT(*) AS CNT,
                    COUNT(DISTINCT oil.UUID_LINE) AS DISTINCT_LINES,
                    COALESCE(SUM(oil.LINKED_AMOUNT), 0) AS TOTAL
             FROM operation_line_invoice_link oil
             INNER JOIN commercial_operation_line col
                ON col.UUID_LINE = oil.UUID_LINE
             INNER JOIN factura_linia fl
                ON fl.ID = oil.FACTURA_LINE_ID
             WHERE col.UUID_OPERATION = ?
               AND fl.UUID_FACTURA = ?',
            [$uuidOperation, $uuidFactura]
        );

        $inscriptionIds = [];
        $groupRelations = 0;
        $relationOrdersMatch = true;
        foreach ($relations as $relation) {
            $sourceType = strtoupper((string) ($relation['SOURCE_TYPE'] ?? ''));
            if ($sourceType === 'GRUP') {
                $groupRelations++;
            } elseif ($sourceType === 'INSCRIPCIO'
                && is_numeric($relation['SOURCE_ID'] ?? null)
            ) {
                $inscriptionIds[] = (int) $relation['SOURCE_ID'];
            }

            if ((string) ($relation['DS_ORDER'] ?? '') !== $dsOrder) {
                $relationOrdersMatch = false;
            }
        }
        $inscriptionIds = array_values(array_unique($inscriptionIds));

        $payerCount = 0;
        $participantCount = 0;
        foreach ($commercialParties as $party) {
            $role = strtoupper((string) ($party['PARTY_ROLE'] ?? ''));
            if ($role === 'PAYER') {
                $payerCount++;
            } elseif ($role === 'PARTICIPANT') {
                $participantCount++;
            }
        }

        $legacyRows = $this->legacyRows($legacyDb, $inscriptionIds);
        $legacyPaid = count($legacyRows) === count($inscriptionIds)
            && $inscriptionIds !== [];
        $legacyMarked = $legacyPaid;
        $legacyEnrollmentStateClosed = $legacyPaid;
        foreach ($legacyRows as $row) {
            $legacyPaid = $legacyPaid
                && $this->money($row['PAGAMENT'] ?? null)
                    === $this->money($row['A_PAGAR'] ?? null)
                && trim((string) ($row['DATA_PAG'] ?? '')) !== '';
            $legacyMarked = $legacyMarked
                && $uuidFactura !== ''
                && str_contains(
                    (string) ($row['OBSERVACIONS'] ?? ''),
                    $uuidFactura
                );
            $legacyEnrollmentStateClosed = $legacyEnrollmentStateClosed
                && strtoupper(trim((string) ($row['INSC_CURS'] ?? ''))) !== 'M';
        }

        $expectedAmount = $this->money($intent['EXPECTED_AMOUNT'] ?? null);
        $notificationAmount = $this->money($notification['IMPORT'] ?? null);
        $invoiceTotal = $this->money($invoice['TOTAL'] ?? null);
        $paymentAmount = $this->money($payment['IMPORT'] ?? null);
        $lineTotal = $this->sumMoney(array_column($lines, 'TOTAL'));
        $allocationTotal = $this->money($allocation['TOTAL'] ?? null);
        $commercialLinkedTotal = $this->money($commercialLinks['TOTAL'] ?? null);

        $resultJson = json_decode((string) ($queue['RESULT_JSON'] ?? ''), true);
        $legacySyncExecuted = is_array($resultJson)
            && ($resultJson['legacy_sync_executed'] ?? false) === true;

        $checks = [
            'intent_group' => $intent !== null
                && strtoupper((string) ($intent['SOURCE_TYPE'] ?? '')) === 'GRUP',
            'notification_validated' => $notification !== null
                && (string) ($notification['STATUS'] ?? '') === 'VALIDATED'
                && (int) ($notification['SIGNATURE_VALID'] ?? 0) === 1,
            'identity_matches' => $intent !== null && $notification !== null
                && (int) ($intent['IDPAG'] ?? 0) > 0
                && (int) ($intent['IDPAG'] ?? 0)
                    === (int) ($notification['IDPAG'] ?? -1)
                && (string) ($intent['SOURCE_ID'] ?? '')
                    === (string) ($intent['IDPAG'] ?? ''),
            'amount_matches_end_to_end' => $expectedAmount !== null
                && $expectedAmount === $notificationAmount
                && $expectedAmount === $invoiceTotal
                && $expectedAmount === $paymentAmount
                && $expectedAmount === $lineTotal
                && $expectedAmount === $allocationTotal,
            'callback_processed' => $queue !== null
                && (string) ($queue['STATUS'] ?? '') === 'PROCESSED'
                && $uuidFactura !== ''
                && $uuidPayment !== ''
                && trim((string) ($queue['LAST_ERROR'] ?? '')) === '',
            'invoice_paid' => $invoice !== null
                && (string) ($invoice['ESTAT_FACTURA'] ?? '') === 'ISSUED'
                && (string) ($invoice['ESTAT_COBRAMENT'] ?? '') === 'PAID'
                && (string) ($invoice['SOURCE_CHANNEL'] ?? '') === 'REDSYS',
            'single_confirmed_charge' => $payment !== null
                && (string) ($payment['TIPUS_MOVIMENT'] ?? '') === 'CHARGE'
                && (string) ($payment['METODE'] ?? '') === 'REDSYS'
                && (string) ($payment['ESTAT'] ?? '') === 'CONFIRMED'
                && (string) ($payment['DS_ORDER'] ?? '') === $dsOrder,
            'commercial_operation_linked' => $commercialOperation !== null
                && (string) ($commercialOperation['SOURCE_TYPE'] ?? '')
                    === 'GROUP_PAYMENT'
                && (string) ($commercialOperation['UUID_FACTURA'] ?? '')
                    === $uuidFactura
                && $this->money($commercialOperation['NET_AMOUNT'] ?? null)
                    === $invoiceTotal,
            'commercial_parties_complete' => $payerCount === 1
                && $participantCount === count($lines)
                && count($lines) >= 1,
            'commercial_lines_complete' => count($commercialLines) === count($lines)
                && count($commercialLines) >= 1
                && (int) ($commercialLinks['CNT'] ?? 0) === count($commercialLines)
                && (int) ($commercialLinks['DISTINCT_LINES'] ?? 0)
                    === count($commercialLines),
            'commercial_line_amount_matches_invoice' =>
                $commercialLinkedTotal !== null
                && $commercialLinkedTotal === $invoiceTotal,
            'relations_complete' => $groupRelations === 1
                && count($inscriptionIds) === count($lines)
                && count($inscriptionIds) >= 1
                && $relationOrdersMatch,
            'single_invoice_allocation' => (int) ($allocation['CNT'] ?? 0) === 1,
            'fiscal_record_present' => (int) ($fiscalRecord['CNT'] ?? 0) >= 1,
            'fiscal_queue_present' => (int) ($fiscalQueue['CNT'] ?? 0) >= 1,
            'legacy_sync_reported' => $legacySyncExecuted,
            'legacy_inscriptions_paid' => $legacyPaid,
            'legacy_invoice_marker_present' => $legacyMarked,
            'legacy_morosity_state_closed' => $legacyEnrollmentStateClosed,
        ];

        $failed = array_keys(array_filter(
            $checks,
            static fn (bool $ok): bool => !$ok
        ));

        return [
            'ok' => $failed === [],
            'ds_order' => $dsOrder,
            'uuid_intent' => (string) ($intent['UUID_INTENT'] ?? ''),
            'uuid_job' => (string) ($queue['UUID_JOB'] ?? ''),
            'uuid_factura' => $uuidFactura,
            'uuid_payment' => $uuidPayment,
            'uuid_operation' => $uuidOperation,
            'commercial_line_count' => count($commercialLines),
            'participant_count' => $participantCount,
            'num_visible' => (string) ($invoice['NUM_VISIBLE'] ?? ''),
            'idpag' => (int) ($intent['IDPAG'] ?? 0),
            'amount' => $expectedAmount,
            'notification_status' => (string) ($notification['STATUS'] ?? ''),
            'queue_status' => (string) ($queue['STATUS'] ?? ''),
            'inscription_ids' => $inscriptionIds,
            'checks' => $checks,
            'failed' => $failed,
        ];
    }

    private function legacyRows(\PDO $legacyDb, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $legacyDb->prepare(
            "SELECT ID, A_PAGAR, PAGAMENT, `DATA PAG` AS DATA_PAG,
                    OBSERVACIONS, `INSC CURS` AS INSC_CURS
             FROM inscripcions
             WHERE ID IN ({$marks}) AND TIPUS_INSC = 'G'"
        );
        $stmt->execute($ids);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function all(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function money(mixed $value): ?string
    {
        return is_numeric($value)
            ? number_format((float) $value, 2, '.', '')
            : null;
    }

    private function sumMoney(array $values): ?string
    {
        if ($values === []) {
            return null;
        }

        $sum = 0.0;
        foreach ($values as $value) {
            if (!is_numeric($value)) {
                return null;
            }
            $sum += (float) $value;
        }

        return number_format($sum, 2, '.', '');
    }
}
