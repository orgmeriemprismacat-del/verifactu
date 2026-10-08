<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class RedsysCallbackEvidenceVerifier
{
    public function verify(\PDO $db, string $dsOrder): array
    {
        $dsOrder = trim($dsOrder);
        if ($dsOrder === '') {
            throw SifException::validation('Missing Redsys DS_ORDER for evidence');
        }

        $intent = $this->one(
            $db,
            'SELECT UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID,
                    EXPECTED_AMOUNT, CURRENCY, TERMINAL, STATUS, SNAPSHOT_JSON
             FROM redsys_payment_intent
             WHERE DS_ORDER = ?',
            [$dsOrder]
        );

        $notification = $this->one(
            $db,
            'SELECT ID, DS_ORDER, IDPAG, IMPORT, CURRENCY_CODE, TERMINAL,
                    RESPONSE_CODE, STATUS, SIGNATURE_VALID, SIGNATURE_VERSION,
                    PAYLOAD_HASH
             FROM redsys_notifications
             WHERE DS_ORDER = ?',
            [$dsOrder]
        );

        $job = $this->one(
            $db,
            'SELECT q.UUID_JOB, q.UUID_INTENT, q.STATUS, q.ATTEMPTS,
                    q.UUID_FACTURA, q.UUID_PAYMENT, q.PROCESSED_AT,
                    q.CREATED_AT, q.UPDATED_AT
             FROM redsys_callback_queue q
             INNER JOIN redsys_notifications n ON n.ID = q.NOTIFICATION_ID
             WHERE n.DS_ORDER = ?',
            [$dsOrder]
        );

        $uuidFactura = trim((string) ($job['UUID_FACTURA'] ?? ''));
        $uuidPayment = trim((string) ($job['UUID_PAYMENT'] ?? ''));

        $invoice = $uuidFactura !== ''
            ? $this->one(
                $db,
                'SELECT UUID_FACTURA, NUM_VISIBLE, TOTAL, ESTAT_FACTURA,
                        ESTAT_COBRAMENT, EMESA_ABANS_COBRAMENT, SOURCE_CHANNEL
                 FROM factura
                 WHERE UUID_FACTURA = ?',
                [$uuidFactura]
            )
            : null;

        $payment = $uuidPayment !== ''
            ? $this->one(
                $db,
                'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL,
                        IMPORT, ESTAT, DS_ORDER, IDPAG
                 FROM payment_transaction
                 WHERE UUID_PAYMENT = ?',
                [$uuidPayment]
            )
            : null;

        $allocation = ($uuidPayment !== '' && $uuidFactura !== '')
            ? $this->one(
                $db,
                'SELECT COUNT(*) AS CNT,
                        COALESCE(SUM(IMPORT_ASSIGNAT), 0) AS TOTAL_ASSIGNAT
                 FROM payment_allocation
                 WHERE UUID_PAYMENT = ? AND UUID_FACTURA = ?',
                [$uuidPayment, $uuidFactura]
            )
            : null;

        $originSummary = $uuidFactura !== ''
            ? $this->one(
                $db,
                "SELECT COUNT(*) AS TOTAL,
                        SUM(CASE WHEN SOURCE_TYPE='INSCRIPCIO'
                                  AND RELATION_TYPE='ORIGIN'
                            THEN 1 ELSE 0 END) AS INSCRIPCIO_ORIGINS
                 FROM fact_rels
                 WHERE UUID_FACTURA = ?",
                [$uuidFactura]
            )
            : null;

        $coverageSummary = $uuidFactura !== ''
            ? $this->one(
                $db,
                "SELECT COUNT(*) AS COVERED_ORIGINS
                 FROM invoice_before_payment_coverage c
                 INNER JOIN fact_rels fr
                   ON fr.SOURCE_TYPE = c.SOURCE_TYPE
                  AND fr.SOURCE_ID = c.SOURCE_ID
                  AND fr.UUID_FACTURA = c.UUID_FACTURA
                 WHERE c.UUID_FACTURA = ?
                   AND c.SOURCE_TYPE = 'INSCRIPCIO'
                   AND fr.RELATION_TYPE = 'ORIGIN'",
                [$uuidFactura]
            )
            : null;

        $invoiceOriginIds = $uuidFactura !== ''
            ? $this->ids(
                $db,
                "SELECT SOURCE_ID
                 FROM fact_rels
                 WHERE UUID_FACTURA = ?
                   AND SOURCE_TYPE = 'INSCRIPCIO'
                   AND RELATION_TYPE = 'ORIGIN'
                 ORDER BY SOURCE_ID",
                [$uuidFactura]
            )
            : [];

        $coverageOriginIds = $uuidFactura !== ''
            ? $this->ids(
                $db,
                "SELECT SOURCE_ID
                 FROM invoice_before_payment_coverage
                 WHERE UUID_FACTURA = ?
                   AND SOURCE_TYPE = 'INSCRIPCIO'
                 ORDER BY SOURCE_ID",
                [$uuidFactura]
            )
            : [];

        $snapshotOriginIds = $this->snapshotInscriptionOrigins($intent);

        $expectedAmount = $this->money($intent['EXPECTED_AMOUNT'] ?? null);
        $notificationAmount = $this->money($notification['IMPORT'] ?? null);
        $paymentAmount = $this->money($payment['IMPORT'] ?? null);
        $allocatedAmount = $this->money($allocation['TOTAL_ASSIGNAT'] ?? null);
        $originCount = (int) ($originSummary['INSCRIPCIO_ORIGINS'] ?? 0);
        $coveredOriginCount = (int) ($coverageSummary['COVERED_ORIGINS'] ?? 0);
        $invoiceBeforePayment = (int) ($invoice['EMESA_ABANS_COBRAMENT'] ?? 0) === 1;

        $checks = [
            'intent_present' => is_array($intent),
            'notification_present' => is_array($notification),
            'notification_validated' => is_array($notification)
                && strtoupper((string) ($notification['STATUS'] ?? '')) === 'VALIDATED',
            'notification_signature_valid' => is_array($notification)
                && (int) ($notification['SIGNATURE_VALID'] ?? 0) === 1,
            'intent_notification_amount_match' => $expectedAmount !== ''
                && $expectedAmount === $notificationAmount,
            'intent_notification_terminal_match' => is_array($intent)
                && is_array($notification)
                && trim((string) ($intent['TERMINAL'] ?? '')) !== ''
                && trim((string) ($intent['TERMINAL'] ?? ''))
                    === trim((string) ($notification['TERMINAL'] ?? '')),
            'intent_notification_currency_match' => $this->currencyMatches(
                (string) ($intent['CURRENCY'] ?? ''),
                (string) ($notification['CURRENCY_CODE'] ?? '')
            ),
            'job_present' => is_array($job),
            'job_processed' => is_array($job)
                && strtoupper((string) ($job['STATUS'] ?? '')) === 'PROCESSED',
            'job_invoice_identity_present' => $uuidFactura !== '',
            'job_payment_identity_present' => $uuidPayment !== '',
            'invoice_present' => is_array($invoice),
            'payment_present' => is_array($payment),
            'payment_confirmed_charge' => is_array($payment)
                && strtoupper((string) ($payment['TIPUS_MOVIMENT'] ?? '')) === 'CHARGE'
                && strtoupper((string) ($payment['ESTAT'] ?? '')) === 'CONFIRMED',
            'payment_is_redsys' => is_array($payment)
                && strtoupper((string) ($payment['METODE'] ?? '')) === 'REDSYS'
                && strtoupper((string) ($payment['SOURCE_CHANNEL'] ?? '')) === 'REDSYS',
            'payment_ds_order_matches' => is_array($payment)
                && trim((string) ($payment['DS_ORDER'] ?? '')) === $dsOrder,
            'payment_amount_matches_intent' => $paymentAmount !== ''
                && $paymentAmount === $expectedAmount,
            'payment_idpag_matches_intent' => $this->idpagMatches($intent, $payment),
            'allocation_to_job_invoice_present' => is_array($allocation)
                && (int) ($allocation['CNT'] ?? 0) === 1,
            'allocation_amount_matches_payment' => $allocatedAmount !== ''
                && $allocatedAmount === $paymentAmount,
            'origin_relations_present' => $originCount > 0,
            'invoice_origin_set_matches_snapshot' => $snapshotOriginIds !== []
                && $invoiceOriginIds === $snapshotOriginIds,
            'uc004_coverage_complete_if_reused' => !$invoiceBeforePayment
                || (
                    $originCount > 0
                    && $coveredOriginCount === $originCount
                    && $coverageOriginIds === $snapshotOriginIds
                    && $invoiceOriginIds === $snapshotOriginIds
                ),
        ];

        $failed = array_keys(array_filter(
            $checks,
            static fn (bool $ok): bool => !$ok
        ));

        return [
            'ok' => $failed === [],
            'scope' => 'uc-003-redsys-callback-evidence',
            'ds_order' => $dsOrder,
            'source_type' => strtoupper((string) ($intent['SOURCE_TYPE'] ?? '')),
            'checks' => $checks,
            'failed' => $failed,
            'evidence' => [
                'uuid_intent' => $intent['UUID_INTENT'] ?? null,
                'intent_status' => $intent['STATUS'] ?? null,
                'notification_id' => isset($notification['ID'])
                    ? (int) $notification['ID']
                    : null,
                'notification_status' => $notification['STATUS'] ?? null,
                'response_code' => $notification['RESPONSE_CODE'] ?? null,
                'uuid_job' => $job['UUID_JOB'] ?? null,
                'queue_status' => $job['STATUS'] ?? null,
                'attempts' => isset($job['ATTEMPTS'])
                    ? (int) $job['ATTEMPTS']
                    : null,
                'processed_at' => $job['PROCESSED_AT'] ?? null,
                'uuid_factura' => $uuidFactura !== '' ? $uuidFactura : null,
                'num_visible' => $invoice['NUM_VISIBLE'] ?? null,
                'invoice_status' => $invoice['ESTAT_FACTURA'] ?? null,
                'payment_status' => $invoice['ESTAT_COBRAMENT'] ?? null,
                'invoice_before_payment_reused' => $invoiceBeforePayment,
                'uuid_payment' => $uuidPayment !== '' ? $uuidPayment : null,
                'expected_amount' => $expectedAmount !== '' ? $expectedAmount : null,
                'payment_amount' => $paymentAmount !== '' ? $paymentAmount : null,
                'inscription_origin_count' => $originCount,
                'covered_origin_count' => $coveredOriginCount,
                'origin_set_matches_snapshot' => $snapshotOriginIds !== []
                    && $invoiceOriginIds === $snapshotOriginIds,
            ],
        ];
    }

    private function snapshotInscriptionOrigins(?array $intent): array
    {
        if (!is_array($intent)) {
            return [];
        }

        $raw = $intent['SNAPSHOT_JSON'] ?? null;
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }

        try {
            $snapshot = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        if (!is_array($snapshot)) {
            return [];
        }

        $origins = [];
        $inscription = $snapshot['inscription'] ?? null;
        if (is_array($inscription)) {
            $this->addOrigin($origins, $inscription['ID'] ?? $inscription['id'] ?? null);
        }

        foreach ($snapshot['items'] ?? [] as $item) {
            if (!is_array($item)) {
                continue;
            }

            $candidate = $item['inscription'] ?? null;
            if (!is_array($candidate)) {
                continue;
            }

            $this->addOrigin(
                $origins,
                $candidate['ID'] ?? $candidate['id'] ?? null
            );
        }

        $ids = array_keys($origins);
        sort($ids, SORT_NUMERIC);

        return $ids;
    }

    private function addOrigin(array &$origins, mixed $value): void
    {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        if (is_int($value) && $value > 0) {
            $origins[$value] = true;
        }
    }

    private function ids(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $values = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        $ids = [];
        foreach (is_array($values) ? $values : [] as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $ids[$id] = true;
            }
        }

        $result = array_keys($ids);
        sort($result, SORT_NUMERIC);

        return $result;
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function money(mixed $value): string
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return '';
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function currencyMatches(string $intentCurrency, string $notificationCurrency): bool
    {
        $intentCurrency = strtoupper(trim($intentCurrency));
        $notificationCurrency = strtoupper(trim($notificationCurrency));

        if ($intentCurrency === '' || $notificationCurrency === '') {
            return false;
        }

        if ($intentCurrency === $notificationCurrency) {
            return true;
        }

        return $intentCurrency === 'EUR' && $notificationCurrency === '978';
    }

    private function idpagMatches(?array $intent, ?array $payment): bool
    {
        if (!is_array($intent) || !is_array($payment)) {
            return false;
        }

        $intentIdpag = $intent['IDPAG'] ?? null;
        if ($intentIdpag === null || $intentIdpag === '') {
            return true;
        }

        return (int) $intentIdpag > 0
            && (int) $intentIdpag === (int) ($payment['IDPAG'] ?? 0);
    }
}
