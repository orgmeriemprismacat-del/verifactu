<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Current physical DEV snapshot only. The caller opens the read-only
 * repeatable-read transaction. Reuses the canonical chain and queue audits;
 * never repairs, writes, issues or sends. No identities or payloads are returned.
 */
final class DevFiscalChainPreflight
{
    public function inspect(\PDO $db): array
    {
        if (!$db->inTransaction()) {
            throw SifException::unavailable('Fiscal preflight snapshot unavailable');
        }
        // Keep the HTTP diagnostic bounded: the queue verifier has the same
        // physical row limit. Do not return a partial chain as verified.
        $total = $this->count($db, 'SELECT COUNT(*) FROM factura_registres');
        if ($total > 20000) {
            throw SifException::unavailable('Fiscal preflight snapshot exceeds audit limit');
        }
        $chain = (new FiscalAuditChainVerifier())->verify($db);
        $queue = (new FiscalQueueSnapshotVerifier())->verify($db);
        $without = $this->count($db, 'SELECT COUNT(*) FROM factura f WHERE NOT EXISTS (
            SELECT 1 FROM factura_registres r WHERE r.UUID_FACTURA = f.UUID_FACTURA)');
        $nativeWithout = $this->count($db, "SELECT COUNT(*) FROM factura f WHERE NOT EXISTS (
            SELECT 1 FROM factura_registres r WHERE r.UUID_FACTURA = f.UUID_FACTURA)
            AND CASE WHEN f.ESTAT_FACTURA = 'HISTORICAL'
                OR f.ESTAT_AEAT IN ('NO_VERIFACTU', 'HISTORICAL') THEN 0 ELSE 1 END = 1");
        $unboundControls = $this->count($db, 'SELECT COUNT(*) FROM factura_registre_control c
            WHERE NOT EXISTS (SELECT 1 FROM factura_registres r WHERE r.ID = c.FACTURA_REGISTRE_ID)
            OR (c.PREVIOUS_REGISTRE_ID IS NOT NULL AND NOT EXISTS (
                SELECT 1 FROM factura_registres p WHERE p.ID = c.PREVIOUS_REGISTRE_ID))');
        if (!$db->inTransaction() || (string) $total !== ($chain['record_count'] ?? null)
            || $total !== ($queue['record_count'] ?? null)) {
            throw SifException::unavailable('Fiscal preflight snapshot incomplete');
        }
        $failed = $chain['status'] === 'FAIL' || $queue['status'] === 'FAIL'
            || $nativeWithout > 0 || $unboundControls > 0;
        $verified = !$failed && $chain['full_chain_verified'] === true && $chain['warnings'] === []
            && $queue['status'] === 'PASS';
        return [
            'ok' => $verified,
            'status' => $verified ? 'CURRENT_SNAPSHOT_VERIFIED_ONLY' : ($failed ? 'FAIL' : 'REVIEW'),
            'diagnostic_only' => true,
            // A coherent current chain is not proof of the old head after a test-data deletion.
            'historical_anchor_verified' => false,
            'issuance_authorized' => false,
            'remote_acceptance_proven' => false,
            'chain' => $chain,
            'queues' => $queue,
            'dependencies' => [
                'invoices_without_record' => $without,
                'native_invoices_without_record' => $nativeWithout,
                'historical_or_nonverifactu_without_record' => $without - $nativeWithout,
                'controls_without_record' => $unboundControls,
            ],
        ];
    }

    private function count(\PDO $db, string $sql): int
    {
        try {
            if (!$db->inTransaction()) throw new \RuntimeException();
            $stmt = $db->query($sql);
            $value = $stmt === false ? false : $stmt->fetchColumn();
            if ((!is_int($value) && !is_string($value))
                || preg_match('/^(0|[1-9][0-9]*)$/D', (string) $value) !== 1
                || strlen((string) $value) > 15 || $stmt === false
                || !in_array($stmt->errorCode(), ['00000', '02000'], true) || !$db->inTransaction()) {
                throw new \RuntimeException();
            }
            return (int) $value;
        } catch (\Throwable) {
            throw SifException::unavailable('Fiscal preflight count unavailable');
        }
    }
}
