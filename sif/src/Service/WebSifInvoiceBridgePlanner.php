<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only, offline candidate builder for web.fact_rels.
 *
 * INPUT MUST COME FROM A TRUSTED SIF/WEB SERVER QUERY, never from the browser.
 * A group-to-document relation is not proof of a student's invoice ownership.
 * This class cannot emit an invoice, allocate a payment or write to either DB.
 */
final class WebSifInvoiceBridgePlanner
{
    public function plan(array $document, array $sifRelations, array $enrollments): array
    {
        $base = [
            'status' => 'REVIEW_REQUIRED',
            'ready_for_write' => false,
            'payment_authorized' => false,
            'invoice_download_authorized' => false,
            'reason_codes' => [],
            'candidates' => [],
        ];
        $uuid = strtolower(trim((string) ($document['uuid_factura'] ?? '')));
        $type = (string) ($document['document_type'] ?? '');
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1
            || !in_array($type, ['INVOICE', 'RECTIFICATIVA'], true)
            || ($document['confirmed_in_sif'] ?? null) !== true) {
            $base['reason_codes'][] = 'UNVERIFIED_SIF_DOCUMENT';
            return $base;
        }
        if ($sifRelations === [] || count($sifRelations) > 1000 || count($enrollments) > 5000) {
            $base['reason_codes'][] = 'MISSING_OR_EXCESSIVE_EVIDENCE';
            return $base;
        }
        $sourceIds = [];
        $sourceGroups = [];
        $sourcesWithoutGroup = [];
        foreach ($sifRelations as $relation) {
            if (!is_array($relation) || !isset($relation['source_type'])) {
                $base['reason_codes'][] = 'INVALID_SIF_RELATION';
                return $base;
            }
            if (strtoupper(trim((string) $relation['source_type'])) !== 'INSCRIPCIO') {
                continue;
            }
            $id = self::positiveInt($relation['source_id'] ?? null);
            if ($id === null) {
                $base['reason_codes'][] = 'INVALID_SIF_ENROLLMENT_SOURCE';
                return $base;
            }
            $sourceIds[$id] = true;
            $sourceGroupRaw = $relation['factura_relacionada'] ?? null;
            if ($sourceGroupRaw !== null && $sourceGroupRaw !== '') {
                $sourceGroup = self::positiveInt($sourceGroupRaw);
                if ($sourceGroup === null
                    || (isset($sourceGroups[$id]) && $sourceGroups[$id] !== $sourceGroup)) {
                    $base['reason_codes'][] = 'CONFLICTING_SIF_GROUP_RELATION';
                    return $base;
                }
                $sourceGroups[$id] = $sourceGroup;
            } else {
                $sourcesWithoutGroup[$id] = true;
            }
        }
        // Preserve absent-group evidence for each enrollment, regardless of
        // row order. WEB membership cannot resolve contradictory SIF origins.
        // Entirely absent groups retain the existing legacy resolution path.
        if (array_intersect_key($sourceGroups, $sourcesWithoutGroup) !== []) {
            $base['reason_codes'][] = 'MIXED_SIF_GROUP_EVIDENCE';
            return $base;
        }
        if ($sourceIds === []) {
            $base['reason_codes'][] = 'NO_EXPLICIT_SIF_ENROLLMENT_RELATIONS';
            return $base;
        }
        $matched = [];
        $allGroupScopes = [];
        $allGroupCounts = [];
        foreach ($enrollments as $row) {
            if (!is_array($row)) {
                $base['reason_codes'][] = 'INVALID_WEB_ENROLLMENT';
                return $base;
            }
            $id = self::positiveInt($row['id'] ?? null);
            $group = self::positiveInt($row['factura_relacionada'] ?? null);
            $year = trim((string) ($row['academic_year'] ?? ''));
            // WEB.ENTITAT is nullable: NULL is a legitimate private enrollment,
            // but must remain a distinct scope from every named entity.
            $rawEntity = $row['entity'] ?? null;
            $entity = $rawEntity === null ? null : trim((string) $rawEntity);
            if ($id === null || $group === null || $year === ''
                || ($entity !== null && $entity === '')
                || strlen($year) > 32 || ($entity !== null && strlen($entity) > 80)) {
                $base['reason_codes'][] = 'INCOMPLETE_WEB_ENROLLMENT_SCOPE';
                return $base;
            }
            if (isset($matched[$id])) {
                $base['reason_codes'][] = 'DUPLICATE_WEB_ENROLLMENT_ID';
                return $base;
            }
            $matched[$id] = $group;
            $allGroupScopes[$group][$year . "\0" . ($entity === null ? 'NULL' : 'ENTITY:' . $entity)] = true;
            $allGroupCounts[$group] = ($allGroupCounts[$group] ?? 0) + 1;
        }
        $groups = [];
        foreach (array_keys($sourceIds) as $id) {
            if (!isset($matched[$id])) {
                $base['reason_codes'][] = 'SIF_SOURCE_NOT_FOUND_IN_WEB';
                return $base;
            }
            $group = $matched[$id];
            if (isset($sourceGroups[$id]) && $sourceGroups[$id] !== $group) {
                $base['reason_codes'][] = 'SIF_AND_WEB_GROUP_MISMATCH';
                return $base;
            }
            if (count($allGroupScopes[$group]) !== 1) {
                $base['reason_codes'][] = 'GROUP_REUSED_ACROSS_SCOPES';
                return $base;
            }
            $groups[$group] = true;
        }
        ksort($groups, SORT_NUMERIC);
        foreach (array_keys($groups) as $group) {
            $key = 'web-sif-group-v1:' . hash('sha256', $group . '|' . $uuid . '|' . $type);
            $base['candidates'][] = [
                'factura_relacionada' => $group,
                'sif_uuid_factura' => $uuid,
                'tipus_document' => $type,
                'forma_pagament' => null,
                'sync_state' => 'REVIEW_REQUIRED',
                'idempotency_key' => $key,
                'sif_enrollment_sources' => count(array_filter(
                    array_keys($sourceIds),
                    static fn (int $id): bool => $matched[$id] === $group
                )),
                'web_group_membership_rows' => $allGroupCounts[$group],
            ];
        }
        // A cross-DB snapshot cannot independently prove a consistent,
        // authorized write or per-student access. Revalidate at the writer.
        $base['reason_codes'][] = 'LIVE_SIF_AND_SCOPE_REVALIDATION_REQUIRED';
        $base['reason_codes'][] = 'GROUP_MEMBERSHIP_NOT_INDIVIDUAL_AUTHORIZATION';
        return $base;
    }

    private static function positiveInt(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value))) {
            return null;
        }
        $num = (string) $value;
        if (strlen($num) > 10 || (strlen($num) === 10 && strcmp($num, '2147483647') > 0)) {
            return null;
        }
        $id = (int) $num;
        return $id > 0 ? $id : null;
    }
}
