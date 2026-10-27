<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class DocumentAccessRepository
{
    public function findById(\PDO $db, int $documentId): ?array
    {
        $stmt = $db->prepare(
            'SELECT ID, UUID_FACTURA, TIPUS, PATH_FITXER, STORAGE_REF,
                    HASH_FITXER, ESTAT, CREATED_AT
             FROM factura_documents
             WHERE ID = ?'
        );
        if ($stmt === false || !$stmt->execute([$documentId])) {
            // ERRMODE_SILENT must not turn an unsuccessful SELECT into a 404.
            // A failed lookup has not established that the document is absent.
            throw SifException::unavailable('Document lookup failed');
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }
}
