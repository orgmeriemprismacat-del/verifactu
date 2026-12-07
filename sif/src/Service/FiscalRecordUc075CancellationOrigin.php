<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\{RecordFactory, XmlCodec};
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;

/**
 * Verify an approved cancellation's immutable source. For a rejected
 * cancellation, recover its ALTA without replacing the rejected predecessor.
 * Legacy writers and UC-076 are intentionally outside this helper's scope.
 */
final class FiscalRecordUc075CancellationOrigin
{
    public function restore(\PDO $db, array $invoice, array $previous, array $payload): array
    {
        if (($payload['record_type'] ?? null) !== 'ANULACIO') {
            return $payload;
        }
        if (!$db->inTransaction()) {
            throw SifException::conflict('UC-075 cancellation origin requires the locked fiscal transaction');
        }

        $previousType = $previous['TIPUS_REGISTRE'] ?? null;
        if (!in_array($previousType, ['ALTA', 'SUBSANACIO', 'ANULACIO'], true)) {
            throw SifException::conflict('UC-075 predecessor has an unsupported fiscal record type');
        }
        $rejected = $this->storedPayload($previous, $invoice, $previousType);
        $recoverRejectedCancellation = ($payload['cancellation_mode'] ?? null) === 'RECHAZO_PREVIO'
            && $previousType === 'ANULACIO'
            && ($previous['ESTAT_AEAT'] ?? null) === 'REJECTED';
        if (!$recoverRejectedCancellation) {
            (new FiscalRecordUc074AeatOriginGuard())->assertOfficial($payload, $invoice);
            (new XmlCodec())->request($payload['aeat_original']);
            if (!is_array($rejected['aeat'] ?? null)
                || !hash_equals(
                    (new PayloadIdempotencyValidator())->calculateHash($rejected['aeat']),
                    (new PayloadIdempotencyValidator())->calculateHash($payload['aeat_original'])
                )
            ) {
                throw SifException::conflict('UC-075 ALTA origin differs from its locked predecessor');
            }
            return $payload;
        }

        if (($rejected['aeat']['type'] ?? null) !== 'RegistroAnulacion'
            || ($rejected['aeat_original']['type'] ?? null) !== 'RegistroAlta'
        ) {
            throw SifException::conflict('Rejected cancellation has no frozen ALTA origin');
        }
        (new XmlCodec())->request($rejected['aeat']);

        // The latest ALTA-type record can be the initial ALTA or a subsequent
        // subsanation. It must precede the rejected cancellation and belong to
        // the SAME locked invoice; no caller-supplied record ID is accepted.
        $stmt = $db->prepare(
            "SELECT * FROM factura_registres
             WHERE UUID_FACTURA = ?
               AND TIPUS_REGISTRE IN ('ALTA', 'SUBSANACIO')
               AND FISCAL_ORDER < ?
             ORDER BY FISCAL_ORDER DESC LIMIT 1 FOR UPDATE"
        );
        $stmt->execute([(string) $invoice['UUID_FACTURA'], (int) $previous['FISCAL_ORDER']]);
        $source = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($source)
            || !in_array($source['TIPUS_REGISTRE'] ?? null, ['ALTA', 'SUBSANACIO'], true)
            || (int) ($source['FISCAL_ORDER'] ?? 0) >= (int) $previous['FISCAL_ORDER']
        ) {
            throw SifException::conflict('UC-075 ALTA origin is unavailable before the rejected cancellation');
        }
        $sourcePayload = $this->storedPayload($source, $invoice, (string) $source['TIPUS_REGISTRE']);
        $snapshot = $sourcePayload['aeat'] ?? null;
        if (!is_array($snapshot) || ($snapshot['type'] ?? null) !== 'RegistroAlta') {
            throw SifException::conflict('UC-075 source is not an immutable AEAT ALTA');
        }
        (new FiscalRecordUc074AeatOriginGuard())->assertOfficial(['aeat_original' => $snapshot], $invoice);
        (new XmlCodec())->request($snapshot);

        $fingerprints = new PayloadIdempotencyValidator();
        if (!hash_equals(
            $fingerprints->calculateHash($rejected['aeat_original']),
            $fingerprints->calculateHash($snapshot)
        ) || (new RecordFactory())->identity($rejected['aeat']) !== (new RecordFactory())->identity($snapshot)) {
            throw SifException::conflict('UC-075 ALTA origin differs from the rejected cancellation snapshot');
        }

        // previous_record, request_hash and all approval/queue fields stay
        // unchanged. UC-074 approval is still bound to the rejected record.
        $payload['aeat_original'] = $snapshot;
        return $payload;
    }

    private function storedPayload(array $record, array $invoice, string $type): array
    {
        $uuid = $invoice['UUID_FACTURA'] ?? null;
        $order = $record['FISCAL_ORDER'] ?? null;
        $storedHash = $record['HASH_FACT'] ?? null;
        $previousHash = $record['HASH_FACT_ANT'] ?? null;
        if (!is_string($uuid) || $uuid === ''
            || ($record['UUID_FACTURA'] ?? null) !== $uuid
            || filter_var($record['ID'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            || filter_var($order, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            || !is_string($storedHash) || preg_match('/^[a-fA-F0-9]{64}$/D', $storedHash) !== 1
            || ($previousHash !== null && (!is_string($previousHash)
                || preg_match('/^[a-fA-F0-9]{64}$/D', $previousHash) !== 1))
            || ((int) $order > 1 && $previousHash === null)
            || !is_string($record['PAYLOAD_JSON'] ?? null)
        ) {
            throw SifException::conflict('UC-075 fiscal origin row is incomplete or belongs to another invoice');
        }
        try {
            $payload = json_decode($record['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC-075 fiscal origin payload is malformed');
        }
        if (!is_array($payload)
            || ($payload['uuid_factura'] ?? null) !== $uuid
            // Initial invoice ALTA payloads have `type` (F1/F2/R...), not
            // record_type. Correction payloads carry their own record_type.
            || ($type !== 'ALTA' && ($payload['record_type'] ?? null) !== $type)
            || ($type === 'ALTA' && isset($payload['record_type']) && $payload['record_type'] !== 'ALTA')
            || ($payload['fiscal_order'] ?? null) !== (int) $order
            || !hash_equals(strtolower($storedHash), (new HashCalculator())->calculate($payload, $previousHash))
        ) {
            throw SifException::conflict('UC-075 fiscal origin identity or immutable hash is invalid');
        }
        return $payload;
    }
}
