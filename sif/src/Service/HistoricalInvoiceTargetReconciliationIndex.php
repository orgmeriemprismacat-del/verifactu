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
        $sifByUuid = [];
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
            $uuid = (string) ($row['UUID_FACTURA'] ?? '');
            if ($uuid !== '') {
                $sifByUuid[$uuid][] = $row;
            }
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
                $sifNumbers, $sifByUuid, $claimsById, $relationsById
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
        // Separate origin identity from number-only comparison. A valid
        // D-archive alias changes the number but not the SOURCE_ID/UUID.
        $matchedUuids = [];
        foreach ($legacyRows as $row) {
            $sourceId = $this->positive($row['id'] ?? null);
            foreach ($relationsById[$sourceId] ?? [] as $relation) {
                $matchedUuids[(string) ($relation['UUID_FACTURA'] ?? '')] = true;
            }
        }
        $unmatchedOrigins = 0;
        foreach ($sifRows as $row) {
            if (!isset($matchedUuids[(string) ($row['UUID_FACTURA'] ?? '')])) {
                $unmatchedOrigins++;
            }
        }
        ksort($counts);
        return [
            'sif_without_legacy_origin_rows' => $unmatchedOrigins,
            'sif_only_rows_number_based' => $sifOnly,
            'ok' => true,
            'read_only' => true,
            'ready_for_import' => false,
            'fully_reconciled' => false,
            'legacy_rows' => count($legacyRows),
            'sif_rows' => count($sifRows),
            // Source-ID identity, not number-only matching. A reviewed D alias
            // must not be counted as a missing GESTIO invoice.
            'sif_only_rows' => $unmatchedOrigins,
            'invalid_sif_numbers' => $invalidSifNumbers,
            'status_counts' => $counts,
            'items' => $items,
        ];
    }

    private function classify(
        array $source, ?int $id, ?array $parts,
        array $legacyIds, array $legacyNumbers, array $sifNumbers,
        array $sifByUuid, array $claimsById, array $relationsById
    ): string {
        if ($id === null) {
            return 'INVALID_LEGACY_ID';
        }
        if (($legacyIds[$id] ?? 0) !== 1) {
            return 'DUPLICATE_LEGACY_ID';
        }
        $claimMatches = $claimsById[$id] ?? [];
        $originRelations = $relationsById[$id] ?? [];
        // SOURCE_ID + UUID is the only safe identity join. A normalized number
        // may belong to another invoice, especially after approved D aliases.
        if ($originRelations !== []) {
            if (count($originRelations) !== 1
                || ($originRelations[0]['RELATION_TYPE'] ?? null) !== 'HISTORIC_LINK') {
                return 'LEGACY_ORIGIN_RELATION_MISSING_OR_CONFLICT';
            }
            $originUuid = (string) ($originRelations[0]['UUID_FACTURA'] ?? '');
            $targets = $sifByUuid[$originUuid] ?? [];
            if (count($targets) !== 1) {
                return 'LEGACY_ORIGIN_TARGET_MISSING_OR_DUPLICATED';
            }
            $target = $targets[0];
            if (($target['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
                || ($target['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
                || ($target['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO') {
                return 'SIF_NONHISTORICAL_ORIGIN_CONFLICT';
            }
            if ($claimMatches === []) {
                return 'LEGACY_CLAIM_BACKFILL_REQUIRED';
            }
            if (count($claimMatches) !== 1 || !$this->sameOwner($claimMatches[0], $target)) {
                return 'LEGACY_CLAIM_MISSING_OR_CONFLICT';
            }
            if ($parts === null) {
                return 'LINKED_NONCANONICAL_ORIGINAL_NUMBER_REVIEW';
            }
            $targetNumber = $this->number($target['NUM_VISIBLE'] ?? null);
            if ($targetNumber === null || $targetNumber['key'] !== $parts['key']) {
                // The approved D aliases and legacy number changes still map
                // by SOURCE_ID/UUID. An audit is required, never a new import.
                return 'LINKED_RENUMBERED_ALIAS_EVIDENCE_REVIEW';
            }
            if (!$this->sameComponents($source, $parts, 'tipus', 'any', 'ordre')) {
                return 'LINKED_LEGACY_NUMBER_ANOMALY_REVIEW';
            }
            if (count($sifNumbers[$targetNumber['key']] ?? []) !== 1) {
                return 'DUPLICATE_SIF_NUMBER';
            }
            if (!$this->sameComponents($target, $parts, 'TIPUS_SERIE', 'ANY_FACT', 'NUM_SEQ')) {
                return 'SIF_NUMBER_COMPONENT_MISMATCH';
            }
            return 'LINKED_REQUIRES_MATERIAL_REVIEW';
        }
        if ($claimMatches !== []) {
            return 'LEGACY_CLAIM_WITHOUT_ORIGIN_RELATION';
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
        // Number-only coincidence never establishes an invoice identity.
        return 'NUMBER_MATCH_BUT_ORIGIN_ID_UNVERIFIED';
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
            || preg_match('/^([ARD])([0-9]{4})\/0*([1-9][0-9]*)$/iD', trim($value), $m) !== 1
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
