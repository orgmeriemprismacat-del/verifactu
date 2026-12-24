<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Connection-owned fence for both invoice mail producers. No SMTP here. */
final class FiscalInvoiceDeliveryFence
{
    public static function withLock(\PDO $db, string $invoiceUuid, callable $work): mixed
    {
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $invoiceUuid) !== 1) {
            throw SifException::conflict('Fiscal delivery lock requires committed invoice identity');
        }
        // MySQL named locks are connection-scoped and survive COMMIT.
        $name = 'uc049_fiscal_' . $invoiceUuid;
        if (self::scalar($db, 'SELECT GET_LOCK(?,5)', [$name]) !== '1') {
            throw SifException::unavailable('Fiscal delivery lock unavailable');
        }
        try {
            return $work();
        } finally {
            // A failed rollback/release is an uncertain connection, never
            // report a successful enqueue or try another command on it.
            try {
                if ($db->inTransaction() && $db->rollBack() !== true) {
                    throw SifException::unavailable('Fiscal delivery rollback uncertain');
                }
            } finally {
                if (self::scalar($db, 'SELECT RELEASE_LOCK(?)', [$name]) !== '1') {
                    throw SifException::unavailable('Fiscal delivery lock release uncertain');
                }
            }
        }
    }

    /** Must be called under the shared lock before a manual fiscal enqueue. */
    public static function assertNoAutomaticCommand(\PDO $db, string $invoiceUuid): void
    {
        $stmt = $db->prepare("SELECT UUID_NOTIFICATION, TEMPLATE_CODE FROM notification_outbox
            WHERE UUID_FACTURA=? AND TEMPLATE_CODE IN (?,?,?) LIMIT 1");
        if (!$stmt || $stmt->execute([$invoiceUuid, GiftFiscalDeliveryPlanner::TEMPLATE, ManualWorkspaceInvoiceMail::DIRECT_PRIMARY, ManualWorkspaceInvoiceMail::DIRECT_COPY]) !== true) {
            throw SifException::unavailable('Fiscal delivery reconciliation unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || !in_array($stmt->errorCode(), ['00000','02000'], true)) {
            throw SifException::unavailable('Fiscal delivery reconciliation unavailable');
        }
        // Do not infer safety from CANCELLED/FAILED/SENT; reconcile the
        // earlier automatic command before admitting a different producer.
        if ($rows !== []) {
            throw SifException::conflict(($rows[0]['TEMPLATE_CODE'] ?? null) === GiftFiscalDeliveryPlanner::TEMPLATE
                ? 'REGAL automatic fiscal command requires reconciliation'
                : 'UC004 direct fiscal command requires reconciliation');
        }
    }

    private static function scalar(\PDO $db, string $sql, array $args): string
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || $stmt->execute($args) !== true) {
            throw SifException::unavailable('Fiscal delivery lock query failed');
        }
        $value = $stmt->fetchColumn();
        if (!in_array($stmt->errorCode(), ['00000','02000'], true)
            || (!is_string($value) && !is_int($value))) {
            throw SifException::unavailable('Fiscal delivery lock result uncertain');
        }
        return (string) $value;
    }
}
