<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Fail-closed plan, not an automatic WEB write.
 *
 * WEB.fact_rels represents (FACTURA_RELACIONADA, UUID_FACTURA), while SIF
 * fact_rels holds each original source. A grouped invoice with five enrollment
 * rows produces ONE group/document bridge, never five duplicate WEB rows.
 *
 * Consumer must verify the WEB enrollment group, document identity, source
 * status and current bridge before committing a signed sync operation.
 */
final class WebInvoiceRelationProjectionPlan
{
    public function build(array $invoice, array $sifRelations): array
    {
        $uuid = strtolower(trim((string) ($invoice['UUID_FACTURA'] ?? '')));
        $this->uuid($uuid);

        $invoiceType = strtoupper(trim((string) ($invoice['TIPUS_FACTURA'] ?? '')));
        // This is PrisMa's approved scope: no F3, R2, R5 or invented F4/F5.
        if (!in_array($invoiceType, ['F1', 'F2', 'R1', 'R3', 'R4'], true)) {
            throw new \DomainException('Unsupported fiscal invoice type for WEB projection');
        }
        $documentType = $invoiceType[0] === 'R' ? 'RECTIFICATIVA' : 'INVOICE';

        $invoiceStatus = strtoupper(trim((string) ($invoice['ESTAT_FACTURA'] ?? '')));
        $aeatStatus = strtoupper(trim((string) ($invoice['ESTAT_AEAT'] ?? '')));
        $historical = $invoiceStatus === 'HISTORICAL' || $aeatStatus === 'NO_VERIFACTU';
        if (!$historical && $invoiceStatus !== 'ISSUED') {
            throw new \DomainException('Invoice not issued and not historical');
        }
        // HISTORICAL requires a separate reconciliation approval, and is not
        // automatically classified as a current issued VeriFactu invoice.

        $groups = [];
        $sources = [];
        $unmapped = [];
        foreach ($sifRelations as $row) {
            if (!is_array($row)) {
                throw new \DomainException('Invalid invoice relation');
            }
            $relatedUuid = strtolower(trim((string) ($row['UUID_FACTURA'] ?? '')));
            if ($relatedUuid !== $uuid) {
                throw new \DomainException('Relation belongs to a different invoice');
            }
            $sourceType = strtoupper(trim((string) ($row['SOURCE_TYPE'] ?? '')));
            $sourceId = filter_var(
                $row['SOURCE_ID'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            $group = filter_var(
                $row['FACTURA_RELACIONADA'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($sourceType !== 'INSCRIPCIO' || $sourceId === false || $group === false) {
                // PACK, GIFT, USOC or ungrouped/manual invoice: never fabricate
                // a WEB enrollment relation when no validated origin exists.
                $unmapped[] = [
                    'source_type' => $sourceType,
                    'reason' => 'NEEDS_EXPLICIT_ORIGIN_MAPPING',
                ];
                continue;
            }
            if (isset($sources[$sourceId]) && $sources[$sourceId] !== $group) {
                throw new \DomainException('Same enrollment mapped to multiple fiscal groups');
            }
            $sources[$sourceId] = $group;
            $groups[$group] = true;
        }

        ksort($groups, SORT_NUMERIC);
        $bridges = [];
        foreach (array_keys($groups) as $group) {
            $bridges[] = [
                'FACTURA_RELACIONADA' => (int) $group,
                'SIF_UUID_FACTURA' => $uuid,
                'TIPUS_DOCUMENT' => $documentType,
                // Not inferred from historical payment tables or invoice sign.
                'FORMA_PAGAMENT' => null,
                'SYNC_STATE' => 'PENDING',
                'IDEMPOTENCY_KEY' => hash('sha256', 'SIF|WEB|FACT_RELS|V1|' . $group . '|' . $uuid),
                'INSCRIPCIONS_SIF' => array_values(array_map(
                    'intval',
                    array_keys(array_filter($sources, static fn ($value): bool => $value === $group))
                )),
            ];
        }

        return [
            'uuid_factura' => $uuid,
            'tipus_document' => $documentType,
            'requires_historical_approval' => $historical,
            'ready_to_write' => false, // Validation of WEB rows is a separate required gate.
            'bridges' => $bridges,
            'unmapped_relations' => $unmapped,
        ];
    }

    private function uuid(string $value): void
    {
        if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $value) !== 1) {
            throw new \DomainException('Invalid SIF invoice UUID');
        }
    }
}
