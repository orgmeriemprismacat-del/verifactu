<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/** Read the unique issued-invoice source, never the browser or a mutable profile. */
final class FiscalSubsanationSourceRepository
{
    public function original(\PDO $db, string $uuid): array
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Subsanation source requires the command transaction');
        }
        $stmt = $db->prepare(
            "SELECT * FROM factura_registres
             WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA'
             ORDER BY FISCAL_ORDER LIMIT 2 FOR UPDATE"
        );
        $stmt->execute([$uuid]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            throw SifException::conflict('Subsanation requires one immutable original invoice record');
        }
        return $rows[0];
    }
}
