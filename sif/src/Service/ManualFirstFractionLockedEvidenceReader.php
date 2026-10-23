<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Closure;
use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * SELECT-only adapter for a separately managed, attested manual receipt source.
 * The source/table is NOT provided by this PR: provisioning, immutable writes,
 * external reconciliation, grants and migration need separate authorization.
 * Reader and HMAC verifier must BOTH pass before using the UC023 fiscal gate.
 */
final class ManualFirstFractionLockedEvidenceReader
{
    public function asLoader(): Closure
    {
        return Closure::fromCallable([$this, 'readLocked']);
    }

    public function readLocked(PDO $db, int $inscriptionId, string $reference): array
    {
        if (!$db->inTransaction() || $inscriptionId < 1
            || $reference === '' || strlen($reference) > 120
            || trim($reference) !== $reference
            || preg_match('/[\x00-\x1F\x7F]/', $reference) === 1) {
            throw SifException::conflict('UC023 evidence reader requires a locked exact external receipt');
        }
        try {
            $stmt = $db->prepare(
                'SELECT EVIDENCE_ID, VERSION, KEY_ID, ENVIRONMENT, STATUS, PROVENANCE,
                        UUID_OPERATION, ID_INSC, IDPAG, RECEIPT_REFERENCE,
                        METHOD, SOURCE_CHANNEL, AMOUNT, MOVEMENT_DATE, BANK_NAME,
                        EVIDENCE_SHA256, VERIFIED_BY, VERIFIED_AT, ATTESTATION_MAC
                 FROM manual_first_fraction_attested_receipt
                 WHERE RECEIPT_REFERENCE = ? LIMIT 2 FOR UPDATE'
            );
            if (!$stmt || !$stmt->execute([$reference])) {
                throw new \RuntimeException('Evidence read failed');
            }
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            throw SifException::unavailable('Independent receipt registry cannot be read');
        }
        if (!is_array($rows) || count($rows) !== 1) {
            throw SifException::conflict('Independent manual receipt is missing or ambiguous');
        }
        $r = $rows[0];
        if (!is_array($r) || ($r['RECEIPT_REFERENCE'] ?? null) !== $reference
            || (string) ($r['ID_INSC'] ?? '') !== (string) $inscriptionId) {
            throw SifException::conflict('Independent manual receipt belongs to another enrollment');
        }
        // Return ONLY fields covered by the HMAC verifier. Never infer status,
        // price, recipient, or provider provenance from a browser draft.
        return [
            'version' => $r['VERSION'] ?? null,
            'key_id' => $r['KEY_ID'] ?? null,
            'environment' => $r['ENVIRONMENT'] ?? null,
            'status' => $r['STATUS'] ?? null,
            'provenance' => $r['PROVENANCE'] ?? null,
            'uuid_operation' => $r['UUID_OPERATION'] ?? null,
            'inscription_id' => $r['ID_INSC'] ?? null,
            'idpag' => $r['IDPAG'] ?? null,
            'reference' => $r['RECEIPT_REFERENCE'],
            'method' => $r['METHOD'] ?? null,
            'source_channel' => $r['SOURCE_CHANNEL'] ?? null,
            'amount' => $r['AMOUNT'] ?? null,
            'movement_date' => $r['MOVEMENT_DATE'] ?? null,
            'bank' => $r['BANK_NAME'] ?? null,
            'evidence_id' => $r['EVIDENCE_ID'] ?? null,
            'evidence_sha256' => $r['EVIDENCE_SHA256'] ?? null,
            'verified_by' => $r['VERIFIED_BY'] ?? null,
            'verified_at' => $r['VERIFIED_AT'] ?? null,
            'mac' => $r['ATTESTATION_MAC'] ?? null,
        ];
    }
}
