<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * The generic manual/bank payment handlers do not persist verified
 * per-enrollment fund ownership. They must not accept PACK/GRUP receipts
 * on existing joint invoices; use the authorized atomic connector instead.
 *
 * This guard is intentionally independent of optional DEV/TEST flags: an
 * unsupported shared manual payment stays blocked in all environments.
 */
final class SharedManualPaymentAttributionGuard
{
    public function assertGenericRouteAllowed(\PDO $db, string $uuidFactura): void
    {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::validation('Manual payment is missing fiscal invoice UUID');
        }
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM fact_rels
             WHERE UUID_FACTURA = ?
               AND UPPER(SOURCE_TYPE) IN ('PACK', 'GRUP')"
        );
        $stmt->execute([$uuidFactura]);
        if ((int) $stmt->fetchColumn() > 0) {
            throw SifException::conflict(
                'Shared PACK/GRUP invoice requires verified atomic manual receipt allocation'
            );
        }
    }
}
