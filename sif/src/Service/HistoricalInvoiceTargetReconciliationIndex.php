<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-011: offline comparison of legacy documents with the SIF historical index.
 * All results are REVIEW_ONLY: a number match is never evidence of fiscal identity.
 * No connections, side effects, fiscal issuance or personal fields in the result.
 */
final class HistoricalInvoiceTargetReconciliationIndex
{
    /**
     * @param list<array<string,mixed>> $legacyRows gestio.factures
     * @param list<array<string,mixed>> $sifRows sif.factura
     * @param list<array<string,mixed>> $claims historical_invoice_legacy_coverage
     * @param list<array<string,mixed>> $relations sif.fact_rels (historical origin)
     */
    public function inspect(array $legacyRows, array $sifRows, array $claims, array $relations): array
    {
        $legacyIds = [];
        $legacyNumbers = [];
        $sifNumbers = [];
        $claimsById = [];
        $relationsById = [];
        $invalidSifNumbers = 0;

        foreach ($legacyRows as $row) {
            $this->assertRow($row);
            $id = $this->positive($row['id'] ?? null);
            $parts = $this->number($row['num'] ?? null);
            if ($id !== null) {
                $legacyIds[$id] = ($legacyIds[$id] ?? 0) + 1;
            }
            if ($parts !== null) {
                $legacyNumbers[$parts['key']] = ($legacyNumbers[$parts['key']] ?? 0) + 1;
            }
        }
        foreach ($sifRows as $row) {
            $this->assertRow($row);
            $parts = $this->number($row['NUM_VISIBLE'] ?? null);
            if ($parts === null) {
                $invalidSifNumbers++;
            } else {
                $sifNumbers[$parts['key']][] = $row;
            }
        }
        foreach ($claims as $row) {
            $this->assertRow($row);
            $id = $this->positive($row['SOURCE_ID'] ?? null);
            if ($id !== null && ($row['SOURCE_TYPE'] ?? null) === 'HISTORIC_WEB_FACTURES') {
                $claimsById[$id][] = $row;
            }
        }
        foreach ($relations as $row) {
            $this->assertRow($row);
            $id = $this->positive($row['SOURCE_ID'] ?? null);
            if ($id !== null && ($row['SOURCE_TYPE'] ?? null) === 'HISTORIC_WEB_FACTURES') {
                $relationsById[$id][] = $row;
            }
        }

        $items = [];
        $counts = [];
        foreach ($legacyRows as $row) {
            $id = $this->positive($row['id'] ?? null);
            $parts = $this->number($row['num'] ?? null);
            $status = $this->classify(
                $row, $id, $parts, $legacyIds, $legacyNumbers,
                $sifNumbers, $claimsById, $relationsById
            );
            $counts[$status] = ($counts[$status] ?? 0) + 1;
            $items[] = [
                'legacy_invoice_id' => $id,
                'status' => $status,
                'eligible_for_import' => false,
            ];
        }

        $sifOnly = 0;
        foreach ($sifNumbers as $key => $rows) {
            if (!isset($legacyNumbers[$key])) {
                $sifOnly += count($rows);
            }
        }
        ksort($counts);
        return [
            'ok' => true,
            'read_only' => true,
            'ready_for_import' => false,
            'fully_reconciled' => false,
            'legacy_rows' => count($legacyRows),
            'sif_rows' => count($sifRows),
            'sif_only_rows' => $sifOnly,
            'invalid_sif_numbers' => $invalidSifNumbers,
            'status_counts' => $counts,
            'items' => $items,
        ];
    }

    private function classify(
        array $source, ?int $id, ?array $parts,
        array $legacyIds, array $legacyNumbers, array $sifNumbers,
        array $claimsById, array $relationsById
    ): string {
        if ($id === null) {
            return 'INVALID_LEGACY_ID';
        }
        if (($legacyIds[$id] ?? 0) !== 1) {
            return 'DUPLICATE_LEGACY_ID';
        }
        if ($parts === null) {
            return 'INVALID_LEGACY_NUMBER';
        }
        if (!$this->sameComponents($source, $parts, 'tipus', 'any', 'ordre')) {
            return 'LEGACY_NUMBER_COMPONENT_MISMATCH';
        }
        if (($legacyNumbers[$parts['key']] ?? 0) !== 1) {
            return 'DUPLICATE_LEGACY_NUMBER';
        }
        $sifMatches = $sifNumbers[$parts['key']] ?? [];
        $claimMatches = $claimsById[$id] ?? [];
        if ($sifMatches === []) {
            return $claimMatches === []
                ? 'NOT_PRESENT_IN_SIF_DOCUMENT_REVIEW'
                : 'LEGACY_CLAIM_WITHOUT_NUMBER_MATCH';
        }
        if (count($sifMatches) !== 1) {
            return 'DUPLICATE_SIF_NUMBER';
        }
        $sif = $sifMatches[0];
        if (!$this->sameComponents($sif, $parts, 'TIPUS_SERIE', 'ANY_FACT', 'NUM_SEQ')) {
            return 'SIF_NUMBER_COMPONENT_MISMATCH';
        }
        if (($sif['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
            || ($sif['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
            || ($sif['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO'
        ) {
            return 'SIF_NONHISTORICAL_NUMBER_COLLISION';
        }
        if (count($claimMatches) !== 1
            || !$this->sameOwner($claimMatches[0], $sif)
        ) {
            return 'LEGACY_CLAIM_MISSING_OR_CONFLICT';
        }
        $originRelations = $relationsById[$id] ?? [];
        if (count($originRelations) !== 1
            || ($originRelations[0]['RELATION_TYPE'] ?? null) !== 'HISTORIC_LINK'
            || ($originRelations[0]['UUID_FACTURA'] ?? null) !== ($sif['UUID_FACTURA'] ?? null)
        ) {
            return 'LEGACY_ORIGIN_RELATION_MISSING_OR_CONFLICT';
        }
        // Exact technical identifiers still do NOT establish original-document,
        // issuer, line, payment or custody reconciliation. Never return GO.
        return 'LINKED_REQUIRES_MATERIAL_REVIEW';
    }

    private function sameOwner(array $claim, array $sif): bool
    {
        $uuid = $sif['UUID_FACTURA'] ?? null;
        $key = $sif['IDEMPOTENCY_KEY'] ?? null;
        return is_string($uuid) && $uuid !== '' && is_string($key) && $key !== ''
            && ($claim['UUID_FACTURA'] ?? null) === $uuid
            && ($claim['IDEMPOTENCY_KEY'] ?? null) === $key;
    }

    private function sameComponents(
        array $row, array $parts, string $series, string $year, string $sequence
    ): bool {
        return strtoupper(trim((string) ($row[$series] ?? ''))) === $parts['series']
            && $this->positive($row[$year] ?? null) === $parts['year']
            && $this->positive($row[$sequence] ?? null) === $parts['sequence'];
    }

    private function number(mixed $value): ?array
    {
        if (!is_string($value)
            || preg_match('/^([AR])([0-9]{4})\/0*([1-9][0-9]*)$/iD', trim($value), $m) !== 1
        ) {
            return null;
        }
        $year = (int) $m[2];
        $digits = ltrim($m[3], '0');
        if ($year === 0 || strlen($digits) > 10
            || (strlen($digits) === 10 && strcmp($digits, '2147483647') > 0)
        ) {
            return null;
        }
        $seq = (int) $digits;
        $series = strtoupper($m[1]);
        return [
            'series' => $series,
            'year' => $year,
            'sequence' => $seq,
            'key' => $series . '|' . $year . '|' . $seq,
        ];
    }

    private function positive(mixed $value): ?int
    {
        if (is_int($value) && $value <= 0) {
            return null;
        }
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return null;
        }
        $digits = ltrim((string) $value, '0');
        if ($digits === '' || strlen($digits) > 10
            || (strlen($digits) === 10 && strcmp($digits, '2147483647') > 0)
        ) {
            return null;
        }
        return (int) $digits;
    }

    private function assertRow(mixed $row): void
    {
        if (!is_array($row) || array_is_list($row)) {
            throw new \InvalidArgumentException('UC-011 expected keyed source rows');
        }
    }
}
