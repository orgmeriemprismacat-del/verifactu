<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** UC-011 read-only R lineage candidates. Group membership is never an approved fiscal link. */
final class HistoricalRectificationCandidateIndex
{
    public function inspect(
        array $invoices, array $sifOrigins, int $afterId = 0, int $limit = 100,
        ?array $sifRectifications = null
    ): array
    {
        if ($afterId < 0 || $limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Invalid UC011 R page');
        }
        $byGroup = [];
        $seenIds = [];
        $rectifications = [];
        foreach ($invoices as $row) {
            $this->assertRow($row);
            $id = $this->positive($row['id'] ?? null);
            if ($id !== null) {
                $seenIds[$id] = ($seenIds[$id] ?? 0) + 1;
            }
            $series = strtoupper(trim((string) ($row['tipus'] ?? '')));
            if ($series === 'A' && $id !== null && $this->group($row) !== null) {
                $byGroup[$this->group($row)][] = $row;
            }
            if ($series === 'R' && ($id === null || $id > $afterId)) {
                $rectifications[] = $row;
            }
        }
        usort($rectifications, fn (array $a, array $b): int =>
            ($this->positive($a['id'] ?? null) ?? PHP_INT_MAX) <=> ($this->positive($b['id'] ?? null) ?? PHP_INT_MAX));
        // afterId is an exclusive cursor. If two R rows share the same source
        // ID, slicing them across two pages would silently skip one. An
        // invalid ID cannot be represented in the cursor either: stop safely.
        $paginationSafe = true;
        foreach ($rectifications as $candidateRow) {
            $candidateId = $this->positive($candidateRow['id'] ?? null);
            if ($candidateId === null || ($seenIds[$candidateId] ?? 0) !== 1) {
                $paginationSafe = false;
                break;
            }
        }
        $origins = [];
        $invalidOriginTokens = [];
        foreach ($sifOrigins as $row) {
            $this->assertRow($row);
            $type = strtoupper(trim((string) ($row['SOURCE_TYPE'] ?? '')));
            if ($type !== 'HISTORIC_WEB_FACTURES') {
                continue;
            }
            $id = $this->positive($row['SOURCE_ID'] ?? null);
            if ($id === null) {
                continue;
            }
            // Case-insensitive MySQL comparisons may find legacy rows with
            // different material tokens. They are quarantined, not "missing".
            if (($row['SOURCE_TYPE'] ?? null) !== 'HISTORIC_WEB_FACTURES'
                || ($row['RELATION_TYPE'] ?? null) !== 'HISTORIC_LINK') {
                $invalidOriginTokens[$id] = true;
                continue;
            }
            $origins[$id][] = $row;
        }
        $lineageByR = [];
        $invalidLineageRows = 0;
        if ($sifRectifications !== null) {
            foreach ($sifRectifications as $rectification) {
                $this->assertRow($rectification);
                $child = trim((string) ($rectification['UUID_FACTURA_RECTIFICATIVA'] ?? ''));
                if ($child === '') {
                    $invalidLineageRows++;
                    continue;
                }
                $lineageByR[$child][] = $rectification;
            }
        }
        $originByUuid = [];
        foreach ($sifOrigins as $origin) {
            if (($origin['SOURCE_TYPE'] ?? null) === 'HISTORIC_WEB_FACTURES'
                && ($origin['RELATION_TYPE'] ?? null) === 'HISTORIC_LINK') {
                $uuid = trim((string) ($origin['UUID_FACTURA'] ?? ''));
                if ($uuid !== '') {
                    $originByUuid[$uuid][] = $origin;
                }
            }
        }
        $unmatchedLineageRows = 0;
        if ($sifRectifications !== null) {
            foreach ($lineageByR as $childUuid => $links) {
                if (!isset($originByUuid[$childUuid])) {
                    $unmatchedLineageRows += count($links);
                }
            }
        }
        $items = [];
        $statusCounts = [];
        foreach (array_slice($rectifications, 0, $limit) as $r) {
            $id = $this->positive($r['id'] ?? null);
            $groupKey = $this->group($r);
            $candidates = $groupKey !== null ? ($byGroup[$groupKey] ?? []) : [];
            $status = 'NO_ORIGINAL_CANDIDATE';
            $parent = null;
            if ($id === null || ($seenIds[$id] ?? 0) !== 1) {
                $status = 'DUPLICATE_OR_INVALID_RECTIFICATION_ID';
            } elseif (isset($invalidOriginTokens[$id])) {
                $status = 'RECTIFICATION_NONCANONICAL_SOURCE_REVIEW';
            } elseif (count($origins[$id] ?? []) > 1) {
                $status = 'RECTIFICATION_DUPLICATE_SIF_ORIGIN_REVIEW';
            } elseif (count($origins[$id] ?? []) === 1) {
                // Do not mistake one already-linked R invoice for one original.
                // Existing SIF data may validly contain multiple parent links.
                $status = 'ALREADY_LINKED_BY_SOURCE_ID';
                $childInvoice = $origins[$id][0];
                if (($childInvoice['TIPUS_SERIE'] ?? null) !== 'R'
                    || ($childInvoice['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
                    || ($childInvoice['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
                    || ($childInvoice['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO') {
                    $status = 'LINKED_R_INVOICE_CLASSIFICATION_REVIEW';
                } elseif ($sifRectifications !== null) {
                    $childUuid = (string) ($origins[$id][0]['UUID_FACTURA'] ?? '');
                    $links = $lineageByR[$childUuid] ?? [];
                    if ($childUuid === '' || $links === []) {
                        $status = 'LINKED_R_WITHOUT_RECTIFICATION_LINEAGE_REVIEW';
                    } else {
                        $parentUuids = [];
                        $modes = [];
                        $reasonsPresent = true;
                        $invalid = false;
                        $duplicateParentOrigin = false;
                        $badParentState = false;
                        $badParentSeries = false;
                        $parentDAlias = false;
                        foreach ($links as $link) {
                            $parentUuid = trim((string) ($link['UUID_FACTURA_RECTIFICADA'] ?? ''));
                            $mode = strtoupper(trim((string) ($link['MODE_RECTIFICACIO'] ?? '')));
                            $parentOrigins = $originByUuid[$parentUuid] ?? [];
                            if ($parentUuid === '' || $parentUuid === $childUuid || $parentOrigins === []) {
                                $invalid = true;
                            } elseif (count($parentOrigins) !== 1) {
                                $duplicateParentOrigin = true;
                            } else {
                                $original = $parentOrigins[0];
                                if (($original['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
                                    || ($original['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
                                    || ($original['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO') {
                                    $badParentState = true;
                                }
                                if (($original['TIPUS_SERIE'] ?? null) === 'D') {
                                    $parentDAlias = true; // Requires immutable approved D audit.
                                } elseif (($original['TIPUS_SERIE'] ?? null) !== 'A') {
                                    $badParentSeries = true;
                                }
                            }
                            $parentUuids[] = $parentUuid;
                            $modes[$mode] = true;
                            if (trim((string) ($link['MOTIU'] ?? '')) === '') {
                                $reasonsPresent = false;
                            }
                        }
                        if ($invalid) {
                            $status = 'LINKED_R_ORPHAN_OR_SELF_PARENT_REVIEW';
                        } elseif ($duplicateParentOrigin) {
                            $status = 'LINKED_R_DUPLICATE_PARENT_SOURCE_REVIEW';
                        } elseif ($badParentState) {
                            $status = 'LINKED_R_PARENT_CLASSIFICATION_REVIEW';
                        } elseif ($badParentSeries) {
                            $status = 'LINKED_R_PARENT_SERIES_REVIEW';
                        } elseif ($parentDAlias) {
                            $status = 'LINKED_R_D_ARCHIVE_PARENT_REVIEW';
                        } elseif (count($modes) !== 1
                            || !in_array(array_key_first($modes), ['DIFERENCIES', 'SUBSTITUCIO'], true)) {
                            $status = 'LINKED_R_MODE_INCONSISTENT_REVIEW';
                        } elseif (!$reasonsPresent) {
                            $status = 'LINKED_R_REASON_MISSING_REVIEW';
                        } elseif (count($parentUuids) !== count(array_unique($parentUuids))) {
                            $status = 'LINKED_R_DUPLICATE_PARENT_REVIEW';
                        } elseif (count($parentUuids) > 1) {
                            $status = 'LINKED_R_MULTIPLE_ORIGINALS_REVIEW';
                        }
                    }
                }
            } elseif (trim((string) ($r['entitat'] ?? '')) === '') {
                $status = 'ISSUER_IDENTITY_MISSING_REVIEW';
            } elseif (strtoupper(trim((string) ($r['entitat'] ?? ''))) !== 'ASSO') {
                $status = 'ISSUER_OUT_OF_SCOPE_REVIEW';
            } elseif (count($candidates) > 1) {
                $status = 'MULTIPLE_ORIGINAL_CANDIDATES';
            } elseif (count($candidates) === 1) {
                $parentId = $this->positive($candidates[0]['id'] ?? null);
                $linked = $parentId === null ? [] : ($origins[$parentId] ?? []);
                if (isset($invalidOriginTokens[$parentId])) {
                    $status = 'ORIGINAL_NONCANONICAL_SOURCE_REVIEW';
                } elseif ($parentId === null || ($seenIds[$parentId] ?? 0) !== 1 || count($linked) > 1) {
                    $status = 'AMBIGUOUS_ORIGINAL_IDENTITY';
                } elseif ($linked === []) {
                    $status = 'ORIGINAL_NOT_LINKED_IN_SIF';
                    $parent = ['legacy_source_id' => $parentId];
                } else {
                    $origin = $linked[0];
                    $parent = [
                        'legacy_source_id' => $parentId,
                        'sif_uuid_factura' => (string) ($origin['UUID_FACTURA'] ?? ''),
                        'sif_num_visible' => (string) ($origin['NUM_VISIBLE'] ?? ''),
                    ];
                    if ($parent['sif_uuid_factura'] === '' || $parent['sif_num_visible'] === '') {
                        $status = 'AMBIGUOUS_ORIGINAL_IDENTITY';
                        $parent = null;
                    } elseif (($origin['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
                        || ($origin['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
                        || ($origin['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO') {
                        $status = 'ORIGINAL_SIF_CLASSIFICATION_REVIEW';
                        $parent = null;
                    } elseif (($origin['TIPUS_SERIE'] ?? null) === 'D') {
                        // An approved D archive alias is reviewable, but only
                        // independent immutable audit evidence can authorize it.
                        $status = 'SINGLE_D_ARCHIVE_CANDIDATE_REVIEW';
                    } elseif (($origin['TIPUS_SERIE'] ?? null) === 'A') {
                        $status = 'SINGLE_ORIGINAL_CANDIDATE_REVIEW';
                    } else {
                        $status = 'ORIGINAL_SIF_SERIES_REVIEW';
                        $parent = null;
                    }
                }
            }
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
            $items[] = [
                'legacy_rectification_id' => $id,
                'candidate' => $parent,
                'status' => $status,
                'mode' => null,
                'reason' => null,
                'import_authorized' => false,
            ];
        }
        ksort($statusCounts);
        return [
            'ok' => true,
            'read_only' => true,
            'ready_for_import' => false,
            'existing_lineage_checked' => $sifRectifications !== null,
            'existing_lineage_rows' => $sifRectifications === null ? null : count($sifRectifications),
            'invalid_lineage_rows' => $sifRectifications === null ? null : $invalidLineageRows,
            'lineage_without_historical_origin_rows' => $sifRectifications === null ? null : $unmatchedLineageRows,
            'rectification_candidates_seen' => count($rectifications),
            'returned' => count($items),
            'has_more' => count($rectifications) > $limit,
            'pagination_safe' => $paginationSafe,
            'pagination_issue' => $paginationSafe ? null : 'INVALID_OR_DUPLICATE_R_SOURCE_ID',
            'next_after_id' => $paginationSafe
                ? ($items !== [] ? end($items)['legacy_rectification_id'] : $afterId)
                : null,
            'status_counts' => $statusCounts,
            'items' => $items,
        ];
    }

    private function group(array $row): ?string
    {
        $n = $this->positive($row['factura_relacionada'] ?? null);
        $entity = strtoupper(trim((string) ($row['entitat'] ?? '')));
        return $n === null || $entity === '' ? null : $entity . ':' . $n;
    }

    private function positive(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return null;
        }
        $num = filter_var($value, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        return $num === false ? null : (int) $num;
    }

    private function assertRow(mixed $row): void
    {
        if (!is_array($row) || array_is_list($row)) {
            throw new \InvalidArgumentException('Invalid UC011 R source row');
        }
    }
}
