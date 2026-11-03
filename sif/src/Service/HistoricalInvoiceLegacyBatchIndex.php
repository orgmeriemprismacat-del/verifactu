<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only, in-memory coverage index for historical invoice source rows.
 * Returns technical identifiers and classification codes, never customer data.
 * READY_FOR_DOCUMENT_REVIEW is NOT permission to import.
 */
final class HistoricalInvoiceLegacyBatchIndex
{
    /**
     * @param list<array<string,mixed>> $invoices gestio.factures rows
     * @param list<array<string,mixed>> $links gestio.facts_rels rows
     * @return array<string,mixed>
     */
    public function inspect(array $invoices, array $links): array
    {
        $invoiceKeys = [];
        $numbers = [];
        $ids = [];
        $linkKeys = [];
        $orphanLinks = [];

        foreach ($invoices as $row) {
            $id = $this->positive($row['id'] ?? null);
            $identity = $this->identity($row, false);
            $key = $identity === null ? null : implode('|', $identity);
            $number = $this->visibleIdentity($row['num'] ?? null);
            if ($id !== null) {
                $ids[$id] = ($ids[$id] ?? 0) + 1;
            }
            if ($key !== null) {
                $invoiceKeys[$key] = ($invoiceKeys[$key] ?? 0) + 1;
            }
            if ($number !== null) {
                $signature = implode('|', $number);
                $numbers[$signature] = ($numbers[$signature] ?? 0) + 1;
            }
        }

        foreach ($links as $row) {
            $identity = $this->identity($row, true);
            $key = $identity === null ? null : implode('|', $identity);
            if ($key !== null) {
                $linkKeys[$key][] = $row;
            } else {
                $orphanLinks[] = $this->positive($row['ID'] ?? null);
            }
        }

        $items = [];
        $counts = [];
        $sourceKeys = [];
        foreach ($invoices as $row) {
            $id = $this->positive($row['id'] ?? null);
            $identity = $this->identity($row, false);
            $key = $identity === null ? null : implode('|', $identity);
            $number = $this->visibleIdentity($row['num'] ?? null);
            $signature = $number === null ? null : implode('|', $number);
            $matched = $key === null ? [] : ($linkKeys[$key] ?? []);
            $relationIds = [];
            foreach ($matched as $link) {
                $relationIds[] = $this->positive($link['ID'] ?? null);
            }
            $reason = 'READY_FOR_DOCUMENT_REVIEW';
            if ($id === null || $key === null
                || $this->positive($row['factura_relacionada'] ?? null) === null
            ) {
                $reason = 'INCOMPLETE_SOURCE_IDENTITY';
            } elseif (($ids[$id] ?? 0) !== 1) {
                $reason = 'DUPLICATE_LEGACY_ID';
            } elseif (($invoiceKeys[$key] ?? 0) !== 1) {
                $reason = 'DUPLICATE_DOCUMENT_IDENTITY';
            } elseif ($number === null) {
                $reason = 'INVALID_DOCUMENT_NUMBER';
            } elseif (array_slice($identity, 0, 3) !== $number) {
                $reason = 'NUMBER_COMPONENT_MISMATCH';
            } elseif (($numbers[$signature] ?? 0) !== 1) {
                $reason = 'GLOBAL_NUMBER_COLLISION';
            } elseif ($matched === []) {
                $reason = 'NO_MATCHING_RELATIONS';
            } elseif (count(array_unique($relationIds)) !== count($relationIds)
                || in_array(null, $relationIds, true)
            ) {
                $reason = 'DUPLICATE_OR_INVALID_RELATION_ID';
            } else {
                $states = array_map(
                    static fn (array $link): string => strtolower(trim((string) ($link['ESTAT'] ?? ''))),
                    $matched
                );
                if (in_array('verifactu', $states, true)) {
                    $reason = 'POSSIBLE_VERIFACTU_REVIEW';
                } elseif (in_array('no_generada', $states, true)) {
                    $reason = 'NOT_GENERATED_REVIEW';
                } elseif (count(array_filter($states, static fn (string $s): bool => $s !== 'generada')) > 0) {
                    $reason = 'UNKNOWN_RELATION_STATUS';
                } elseif (count(array_filter($matched, fn (array $link): bool =>
                    $this->positive($link['FACTURA_RELACIONADA'] ?? null)
                        !== $this->positive($row['factura_relacionada'] ?? null)
                )) > 0) {
                    $reason = 'GROUP_MISMATCH';
                } elseif ($identity[0] === 'R') {
                    $reason = 'RECTIFICATION_LINKAGE_REVIEW';
                }
            }
            $counts[$reason] = ($counts[$reason] ?? 0) + 1;
            $items[] = [
                'legacy_invoice_id' => $id,
                'relation_ids' => $relationIds,
                'status' => $reason,
                'eligible_for_import' => false,
            ];
            if ($key !== null) {
                $sourceKeys[$key] = true;
            }
        }

        foreach ($links as $row) {
            $identity = $this->identity($row, true);
            $key = $identity === null ? null : implode('|', $identity);
            if ($key === null || !isset($sourceKeys[$key])) {
                $orphanLinks[] = $this->positive($row['ID'] ?? null);
            }
        }

        return [
            'read_only' => true,
            'ready_for_import' => false,
            'invoice_rows' => count($invoices),
            'relation_rows' => count($links),
            'status_counts' => $counts,
            'orphan_relation_ids' => array_values(array_unique($orphanLinks, SORT_REGULAR)),
            'items' => $items,
        ];
    }

    private function visibleIdentity(mixed $number): ?array
    {
        if (!is_string($number) || preg_match('/^([AR])([0-9]{4})\/0*([1-9][0-9]*)$/iD', trim($number), $m) !== 1) {
            return null;
        }
        $year = $this->positive((int) $m[2]);
        $order = $this->positive($m[3]);
        return $year === null || $order === null ? null : [strtoupper($m[1]), $year, $order];
    }

    private function identity(array $row, bool $relation): ?array
    {
        $series = strtoupper(trim((string) ($row[$relation ? 'TIPUS' : 'tipus'] ?? '')));
        $year = $this->positive($row[$relation ? 'ANY' : 'any'] ?? null);
        $order = $this->positive($row[$relation ? 'ORDRE' : 'ordre'] ?? null);
        $entity = strtoupper(trim((string) ($row[$relation ? 'ENTITAT' : 'entitat'] ?? '')));
        if (!in_array($series, ['A', 'R'], true) || $year === null || $order === null
            || $entity === '' || !preg_match('/^[A-Z0-9_-]{1,5}$/D', $entity)
        ) {
            return null;
        }
        return [$series, $year, $order, $entity];
    }

    private function positive(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return null;
        }
        $validated = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        return $validated === false ? null : (int) $validated;
    }
}
