<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class DocumentRepository
{
    /**
     * Legacy metadata-only registration. CREATED does not mean that bytes were
     * durably written or verified. New fiscal generation must use registerVerifiedDocument().
     */
    public function registerDocument(
        \PDO $db,
        string $uuidFactura,
        string $type,
        string $path,
        string $contents
    ): array {
        [$type, $path] = $this->validateMetadata($type, $path);
        $hash = hash('sha256', $contents);

        $db->prepare(
            'INSERT INTO factura_documents (UUID_FACTURA, TIPUS, PATH_FITXER, HASH_FITXER, ESTAT)
             VALUES (?, ?, ?, ?, \'CREATED\')'
        )->execute([$uuidFactura, $type, $path, $hash]);

        return [
            'ok' => true,
            'document_id' => (int) $db->lastInsertId(),
            'hash' => $hash,
            'status' => 'CREATED',
        ];
    }

    /**
     * Registers a fiscal artefact only after PrivateDocumentStore has written,
     * re-read and SHA-256 verified the exact same bytes.
     */
    public function registerVerifiedDocument(
        \PDO $db,
        string $uuidFactura,
        string $type,
        string $path,
        string $contents,
        string $verifiedHash
    ): array {
        [$type, $path] = $this->validateMetadata($type, $path);
        $verifiedHash = strtolower(trim($verifiedHash));
        $actualHash = hash('sha256', $contents);

        if (preg_match('/^[0-9a-f]{64}$/D', $verifiedHash) !== 1
            || !hash_equals($verifiedHash, $actualHash)) {
            throw SifException::conflict('Verified document hash does not match registered bytes');
        }

        $db->prepare(
            'INSERT INTO factura_documents (UUID_FACTURA, TIPUS, PATH_FITXER, HASH_FITXER, ESTAT)
             VALUES (?, ?, ?, ?, \'READY\')'
        )->execute([$uuidFactura, $type, $path, $actualHash]);

        return [
            'ok' => true,
            'document_id' => (int) $db->lastInsertId(),
            'hash' => $actualHash,
            'status' => 'READY',
        ];
    }

    private function validateMetadata(string $type, string $path): array
    {
        $type = strtoupper(trim($type));
        $path = trim($path);

        if (!in_array($type, ['PDF', 'XML', 'QR'], true)) {
            throw SifException::validation('Invalid document type');
        }

        if ($path === '' || strlen($path) > 255) {
            throw SifException::validation('Invalid document path');
        }

        return [$type, $path];
    }
}
