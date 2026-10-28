<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/** UC-035: SELECT-only source; the caller owns one consistent snapshot. */
final class FiscalAuditReadRepository
{
    private const MAX_RECORDS = 1000;
    private const MAX_QUEUES = 2000;
    private const MAX_ATTEMPTS = 5000;

    public function snapshot(\PDO $db, string $invoiceUuid): array
    {
        if (!$db->inTransaction()) {
            throw SifException::unavailable('Fiscal audit requires a consistent transaction');
        }
        $invoice = $this->one($db,
            'SELECT UUID_FACTURA, NUM_VISIBLE, ESTAT_FACTURA, ESTAT_COBRAMENT, ESTAT_AEAT
             FROM factura WHERE UUID_FACTURA = ?', [$invoiceUuid]);
        if ($invoice === null) {
            throw SifException::notFound('Fiscal invoice not found');
        }

        // The predecessor is GLOBAL, not the previous record for this invoice.
        // Other invoices may be interleaved between its alta and corrections.
        $records = $this->rows($db,
            'SELECT r.ID, r.UUID_FACTURA, r.FISCAL_ORDER, r.TIPUS_REGISTRE,
                    r.HASH_FACT, r.HASH_FACT_ANT, r.PAYLOAD_JSON, r.AEAT_RESPONSE_JSON,
                    r.ESTAT_AEAT, r.DATE_CREATED, r.DATE_SENT,
                    p.FISCAL_ORDER AS PREVIOUS_FISCAL_ORDER,
                    p.HASH_FACT AS PREVIOUS_RECORD_HASH,
                    p.HASH_FACT_ANT AS PREVIOUS_RECORD_PREVIOUS_HASH,
                    p.PAYLOAD_JSON AS PREVIOUS_PAYLOAD_JSON
             FROM factura_registres r
             LEFT JOIN factura_registres p ON p.FISCAL_ORDER = r.FISCAL_ORDER - 1
             WHERE r.UUID_FACTURA = ? ORDER BY r.FISCAL_ORDER LIMIT 1001',
            [$invoiceUuid], self::MAX_RECORDS);
        $queues = $this->rows($db,
            'SELECT ID, UUID_FACTURA, PAYLOAD_JSON, STATUS, ATTEMPTS,
                    NEXT_RETRY_AT, SENT_AT, AEAT_ERROR_CODE
             FROM fiscal_queue WHERE UUID_FACTURA = ? ORDER BY ID LIMIT 2001',
            [$invoiceUuid], self::MAX_QUEUES);
        // Include foreign-record and orphan attempts attached to this invoice's
        // queues so the projector can report, rather than hide, corruption.
        $attempts = $this->rows($db,
            'SELECT a.UUID_ATTEMPT, a.FACTURA_REGISTRE_ID, a.FISCAL_QUEUE_ID,
                    a.ATTEMPT_NO, a.ENVIRONMENT, a.ENDPOINT_CODE, a.STATUS,
                    a.RESPONSE_CODE, a.RESPONSE_CSV, a.ERROR_CODE,
                    a.STARTED_AT, a.FINISHED_AT
             FROM aeat_submission_attempt a
             LEFT JOIN factura_registres r ON r.ID = a.FACTURA_REGISTRE_ID
             WHERE r.UUID_FACTURA = ? OR a.FISCAL_QUEUE_ID IN
                 (SELECT ID FROM fiscal_queue WHERE UUID_FACTURA = ?)
             ORDER BY a.ATTEMPT_NO, a.ID LIMIT 5001',
            [$invoiceUuid, $invoiceUuid], self::MAX_ATTEMPTS);
        $head = $this->one($db,
            'SELECT LAST_FISCAL_ORDER, LAST_HASH FROM fiscal_chain_state WHERE ID = 1');
        $latest = $this->one($db,
            'SELECT ID, UUID_FACTURA, FISCAL_ORDER, HASH_FACT, HASH_FACT_ANT, PAYLOAD_JSON
             FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1');

        return [
            'invoice' => $invoice, 'records' => $records, 'queues' => $queues,
            'attempts' => $attempts, 'chain_head' => $head, 'latest_record' => $latest,
        ];
    }

    private function one(\PDO $db, string $sql, array $parameters = []): ?array
    {
        $rows = $this->rows($db, $sql, $parameters, 1);
        return $rows[0] ?? null;
    }

    private function rows(\PDO $db, string $sql, array $parameters, int $maximum): array
    {
        try {
            $statement = $db->prepare($sql);
            if ($statement === false || !$statement->execute($parameters)) {
                throw SifException::unavailable('Fiscal audit read failed');
            }
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)
                || !in_array((string) $statement->errorCode(), ['00000', '02000'], true)
                || count($rows) > $maximum
            ) {
                // Never label a truncated or failed SELECT as complete history.
                throw SifException::unavailable('Fiscal audit read incomplete or unavailable');
            }
            return $rows;
        } catch (\Throwable $exception) {
            throw SifException::unavailable('Fiscal audit read incomplete or unavailable');
        }
    }
}
