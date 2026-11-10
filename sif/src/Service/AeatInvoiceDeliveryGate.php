<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only fiscal delivery gate. A PDF may be generated before AEAT replies,
 * but a "VERI*FACTU verified" mail must not claim acceptance until the
 * matching immutable ALTA is acknowledged without review.
 *
 * This does not prove that the public AEAT QR lookup has indexed the invoice.
 */
final class AeatInvoiceDeliveryGate
{
    /** @return array{ready:bool, reason:string} */
    public function inspect(\PDO $db, string $invoiceUuid): array
    {
        $uuid = strtolower(trim($invoiceUuid));
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
            throw SifException::validation('Fiscal delivery invoice UUID invalid');
        }
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::unavailable('Fiscal delivery requires authoritative autocommit reads');
        }
        $stmt = $db->prepare(
            "SELECT f.ESTAT_FACTURA AS INVOICE_STATUS,
                    f.ESTAT_AEAT AS INVOICE_AEAT,
                    r.FISCAL_ORDER AS RECORD_ORDER,
                    r.TIPUS_REGISTRE AS RECORD_TYPE,
                    r.ESTAT_AEAT AS RECORD_AEAT,
                    r.DATE_SENT AS RECORD_SENT_AT,
                    r.AEAT_RESPONSE_JSON AS RECORD_RESPONSE,
                    q.STATUS AS QUEUE_STATUS,
                    q.SENT_AT AS QUEUE_SENT_AT,
                    JSON_UNQUOTE(JSON_EXTRACT(q.PAYLOAD_JSON, '$.fiscal_order')) AS QUEUE_ORDER
             FROM factura f
             LEFT JOIN factura_registres r ON r.ID = (
                 SELECT rr.ID FROM factura_registres rr
                 WHERE rr.UUID_FACTURA = f.UUID_FACTURA
                 ORDER BY rr.FISCAL_ORDER DESC LIMIT 1
             )
             LEFT JOIN fiscal_queue q ON q.ID = (
                 SELECT qq.ID FROM fiscal_queue qq
                 WHERE qq.UUID_FACTURA = f.UUID_FACTURA
                 ORDER BY qq.ID DESC LIMIT 1
             )
             WHERE f.UUID_FACTURA = ? LIMIT 2"
        );
        if (!$stmt instanceof \PDOStatement || $stmt->execute([$uuid]) !== true) {
            throw SifException::unavailable('Fiscal delivery AEAT status read unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
            throw SifException::unavailable('Fiscal delivery AEAT status fetch unavailable');
        }
        if ($rows === []) {
            return ['ready' => false, 'reason' => 'INVOICE_MISSING'];
        }
        if (count($rows) !== 1 || !is_array($rows[0])) {
            throw SifException::conflict('Fiscal delivery invoice status ambiguous');
        }

        return self::classify($rows[0]);
    }

    /** @param array<string,mixed> $row
     *  @return array{ready:bool, reason:string}
     */
    public static function classify(array $row): array
    {
        if (($row['INVOICE_STATUS'] ?? null) !== 'ISSUED') {
            return ['ready' => false, 'reason' => 'INVOICE_NOT_ISSUED'];
        }
        $invoiceAeat = strtoupper((string) ($row['INVOICE_AEAT'] ?? ''));
        $recordAeat = strtoupper((string) ($row['RECORD_AEAT'] ?? ''));
        $queueStatus = strtoupper((string) ($row['QUEUE_STATUS'] ?? ''));
        if (in_array($invoiceAeat, ['REJECTED', 'ERROR'], true)
            || in_array($recordAeat, ['REJECTED', 'ERROR'], true)
            || $queueStatus === 'DEAD_LETTER') {
            return ['ready' => false, 'reason' => 'AEAT_INCIDENT'];
        }
        if ($invoiceAeat === 'ACCEPTED_WITH_ERRORS'
            || $recordAeat === 'ACCEPTED_WITH_ERRORS'
            || $queueStatus === 'REVIEW') {
            return ['ready' => false, 'reason' => 'AEAT_REVIEW'];
        }
        if ($invoiceAeat !== 'ACCEPTED'
            || $recordAeat !== 'ACCEPTED'
            || $queueStatus !== 'SENT') {
            return ['ready' => false, 'reason' => 'AEAT_PENDING'];
        }
        $recordOrder = $row['RECORD_ORDER'] ?? null;
        $queueOrder = $row['QUEUE_ORDER'] ?? null;
        if (($row['RECORD_TYPE'] ?? '') !== 'ALTA'
            || (!is_int($recordOrder) && !is_string($recordOrder))
            || !ctype_digit((string) $recordOrder)
            || (int) $recordOrder < 1
            || !is_string($queueOrder) || !ctype_digit($queueOrder)
            || (string) $recordOrder !== $queueOrder
            || empty($row['RECORD_SENT_AT'])
            || empty($row['QUEUE_SENT_AT'])) {
            return ['ready' => false, 'reason' => 'AEAT_EVIDENCE_MISMATCH'];
        }
        $response = $row['RECORD_RESPONSE'] ?? null;
        if (!is_string($response) || $response === '') {
            return ['ready' => false, 'reason' => 'AEAT_EVIDENCE_MISMATCH'];
        }
        try {
            $decoded = json_decode($response, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['ready' => false, 'reason' => 'AEAT_EVIDENCE_MISMATCH'];
        }
        if (!is_array($decoded)
            || ($decoded['estado_registro'] ?? null) !== 'Correcto'
            || !is_string($decoded['response_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $decoded['response_sha256']) !== 1) {
            return ['ready' => false, 'reason' => 'AEAT_EVIDENCE_MISMATCH'];
        }
        if (($decoded['requires_review'] ?? null) !== false
            || ($decoded['duplicate'] ?? null) !== false) {
            return ['ready' => false, 'reason' => 'AEAT_REVIEW'];
        }
        return ['ready' => true, 'reason' => 'AEAT_ACCEPTED'];
    }

    public function assertAccepted(\PDO $db, string $invoiceUuid): void
    {
        $result = $this->inspect($db, $invoiceUuid);
        if ($result['ready'] !== true) {
            throw SifException::conflict('FISCAL_INVOICE_DELIVERY_' . $result['reason']);
        }
    }
}
