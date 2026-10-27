<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/**
 * Private SIF adapter. No anonymous or browser-facing grant issuer exists.
 * The verified actor/recipient/representation comes from UC-102/UC-126,
 * never from headers, IDPAG, a shared email or a document UUID alone.
 */
final class ExternalDocumentGrantRepository
{
    public function findForDocument(\PDO $db, string $opaqueToken, int $documentId): ?array
    {
        $this->requireDurableConnection($db);
        if ($documentId <= 0 || preg_match('/^[a-f0-9]{64}$/D', $opaqueToken) !== 1) {
            throw SifException::forbidden('Fiscal document access denied');
        }
        $tokenHash = hash('sha256', $opaqueToken);
        $stmt = $db->prepare(
            'SELECT UUID_GRANT, FACTURA_DOCUMENT_ID, UUID_FACTURA, RECIPIENT_NIF_HASH, SUBJECT_TYPE,
                    SUBJECT_ID, IDENTITY_BINDING_ID, REPRESENTED_ENTITY_ID,
                    STATUS, EXPIRES_AT, REVOKED_AT
             FROM fiscal_document_access_grant
             WHERE TOKEN_HASH = ? AND FACTURA_DOCUMENT_ID = ?
             LIMIT 1'
        );
        if ($stmt === false || !$stmt->execute([$tokenHash, $documentId])) {
            throw SifException::unavailable('Fiscal document grant lookup failed');
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Revocation remains a server-only operation and never removes historic
     * audit rows. Returns false for already-revoked/unknown grant IDs.
     */
    public function revoke(\PDO $db, string $grantUuid, string $operatorId): bool
    {
        $this->requireDurableConnection($db);
        if (preg_match('/^[a-fA-F0-9-]{36}$/D', $grantUuid) !== 1
            || $operatorId === '' || strlen($operatorId) > 120
            || preg_match('/[\x00-\x1f\x7f]/', $operatorId) === 1) {
            throw SifException::validation('Invalid fiscal document grant revocation');
        }
        $stmt = $db->prepare(
            "UPDATE fiscal_document_access_grant
             SET STATUS='REVOKED', REVOKED_AT=UTC_TIMESTAMP(6), REVOKED_BY=?
             WHERE UUID_GRANT=? AND STATUS='ACTIVE' AND REVOKED_AT IS NULL"
        );
        if ($stmt === false || !$stmt->execute([$operatorId, strtolower($grantUuid)])) {
            throw SifException::unavailable('Fiscal document grant revocation failed');
        }
        if ($db->inTransaction()) {
            throw SifException::unavailable('Fiscal document grant revocation was not committed');
        }
        return $stmt->rowCount() === 1;
    }

    private function requireDurableConnection(\PDO $db): void
    {
        if ($db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $db->inTransaction()) {
            throw SifException::unavailable('Fiscal document grants require durable PDO');
        }
    }
}
