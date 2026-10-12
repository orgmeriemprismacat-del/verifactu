<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

/** Server-owned evidence, captured after fiscal links are written and before commit. */
final class RectificationConfirmationSourceEvidence
{
    public function capture(\PDO $db, string $rectificationUuid): array
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Confirmation source evidence requires an active transaction');
        }
        $rectificationUuid = strtolower(trim($rectificationUuid));
        $links = $db->prepare(
            'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
             WHERE UUID_FACTURA_RECTIFICATIVA = ?
             ORDER BY UUID_FACTURA_RECTIFICADA FOR UPDATE'
        );
        $links->execute([$rectificationUuid]);
        $sources = [];
        foreach ($links->fetchAll(\PDO::FETCH_COLUMN) as $uuid) {
            $uuid = strtolower(trim((string) $uuid));
            if ($uuid === '' || $uuid === $rectificationUuid || isset($sources[$uuid])) {
                throw SifException::conflict('Invalid or duplicate confirmation source');
            }
            $sources[$uuid] = true;
        }
        if ($sources === []) {
            throw SifException::conflict('Confirmation has no linked originals');
        }
        ksort($sources);
        $invoices = new ManualPaymentInvoiceRepository();
        $hashes = new FiscalCorrectionSourceFingerprint();
        $guard = new FiscalCorrectionSourceGuard();
        $fingerprints = [];
        foreach (array_keys($sources) as $uuid) {
            $invoice = $invoices->findByUuid($db, $uuid, true);
            $record = $invoices->findLatestFiscalRecordByUuid($db, $uuid, true);
            if ($invoice === null || $record === null) {
                throw SifException::conflict('Confirmation source fiscal evidence is unavailable');
            }
            $guard->assertUsable($invoice, $record);
            $fingerprints[$uuid] = $hashes->calculate($invoice, $record);
        }
        $evidence = ['source_fingerprints' => $fingerprints];
        if (count($fingerprints) === 1) {
            $evidence['source_fingerprint'] = reset($fingerprints);
        }
        return $evidence;
    }
}
