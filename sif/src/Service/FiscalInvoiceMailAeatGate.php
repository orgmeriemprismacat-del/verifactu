<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only AEAT registration gate for PACK fiscal mail.
 * An accepted-with-errors record is registered but still needs subsanation.
 * Never changes fiscal records, outbox status or PDF custody.
 */
final class FiscalInvoiceMailAeatGate
{
    /** @param list<string> $invoiceUuids
     *  @return array{ready:bool,reason?:string}
     */
    public function check(\PDO $sif, array $invoiceUuids): array
    {
        if ($sif->inTransaction()) {
            throw new \RuntimeException('PACK AEAT mail gate requires committed SIF reads');
        }
        $reason = null;
        $seen = [];
        foreach ($invoiceUuids as $uuid) {
            if (!is_string($uuid)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid) !== 1) {
                throw new \RuntimeException('PACK mail invoice UUID invalid');
            }
            $uuid = strtolower($uuid);
            if (isset($seen[$uuid])) {
                continue;
            }
            $seen[$uuid] = true;
            $statement = $sif->prepare(
                'SELECT ESTAT_FACTURA, ESTAT_AEAT FROM factura WHERE UUID_FACTURA = ?'
            );
            if (!$statement instanceof \PDOStatement || !$statement->execute([$uuid])) {
                throw new \RuntimeException('PACK mail AEAT registration lookup unavailable');
            }
            $invoices = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($invoices) || count($invoices) !== 1) {
                throw new \RuntimeException('PACK mail fiscal invoice missing or ambiguous');
            }
            if (($invoices[0]['ESTAT_FACTURA'] ?? null) !== 'ISSUED') {
                throw new \RuntimeException('PACK mail invoice is not fiscally issued');
            }
            $status = strtoupper(trim((string) ($invoices[0]['ESTAT_AEAT'] ?? '')));
            if (CoursePaymentFiscalMailAttachment::isAeatRegistered($status)) {
                continue;
            }
            $hold = CoursePaymentFiscalMailAttachment::aeatHoldReason($status);
            // A rejected invoice takes precedence over other pending invoices.
            if ($hold === 'REVIEW_AEAT') {
                $reason = 'REVIEW_AEAT';
            } elseif ($reason === null) {
                $reason = 'WAIT_AEAT';
            }
        }
        return $reason === null
            ? ['ready' => true]
            : ['ready' => false, 'reason' => $reason];
    }
}
