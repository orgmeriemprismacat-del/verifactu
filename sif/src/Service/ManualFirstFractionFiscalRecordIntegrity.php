<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;

/**
 * UC-023 read-only ALTA integrity, using the canonical SIF hash calculator.
 * No invoice, chain or AEAT writer is implemented here.
 */
final class ManualFirstFractionFiscalRecordIntegrity
{
    public function __construct(private ?HashCalculator $hashes = null)
    {
        $this->hashes ??= new HashCalculator();
    }

    public function assertMatches(array $record, array $invoice): void
    {
        $json = $record['PAYLOAD_JSON'] ?? null;
        $digest = $record['HASH_FACT'] ?? null;
        $previous = $record['HASH_FACT_ANT'] ?? null;
        if (!is_string($json)
            || !is_string($digest)
            || preg_match('/^[a-f0-9]{64}$/Di', $digest) !== 1
            || ($previous !== null && (!is_string($previous)
                || preg_match('/^[a-f0-9]{64}$/Di', $previous) !== 1))) {
            throw SifException::conflict('UC023 fiscal ALTA hash inputs are incomplete');
        }
        try {
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC023 fiscal ALTA record payload is invalid JSON');
        }
        $order = $record['FISCAL_ORDER'] ?? null;
        if (!is_array($payload)
            || ($payload['uuid_factura'] ?? null) !== ($invoice['UUID_FACTURA'] ?? null)
            || ($payload['num_visible'] ?? null) !== ($invoice['NUM_VISIBLE'] ?? null)
            || ($payload['fiscal_order'] ?? null) !== (int) $order
            || ($payload['type'] ?? null) !== 'F1'
            || ($payload['billing']['nif'] ?? null) !== ($invoice['BILLING_NIF_CIF'] ?? null)
            || ($payload['totals']['total'] ?? null) !== ($invoice['TOTAL'] ?? null)) {
            throw SifException::conflict('UC023 fiscal ALTA record differs from the issued F1');
        }
        $computed = $this->hashes->calculate($payload, $previous);
        if (!hash_equals(strtolower($digest), strtolower($computed))) {
            throw SifException::conflict('UC023 fiscal ALTA hash does not match canonical signed payload');
        }
    }
}
