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
    public const HISTORICAL_POLICY = 'C45-HISTORICAL-DOCUMENTARY-72-V1';
    public const HISTORICAL_AUTHORITY_SHA256 = '44e3e0a5163d77cbbbb09ecedff18e680bbfe4d2a4bd41ccd37bcc7ae80dd804';
    public const HISTORICAL_HANDOFF_SHA256 = 'd4ff2294f658b97656ce996079a478414bd68e84b09102052be811e13959a17b';
    public const HISTORICAL_CASE_SET_SHA256 = 'ef3ccee9e524c7e845c3fadd44719b5f716be923563eb4a0a82caa4268410f2a';
    public const HISTORICAL_CONTEXT_SHA256 = 'ad39386bbe64b2a9c0837efe504721acacc649e302e428f86f28bfbcfea431f7';

    /** Exact reviewed cohort, not a generic historical-write permission. */
    public static function assertHistoricalPlan(array $plan): void
    {
        if (($plan['format'] ?? null) !== 'PRISMA_WEB_HISTORICAL_DOCUMENTARY_PLAN_V1'
            || ($plan['policy'] ?? null) !== self::HISTORICAL_POLICY
            || ($plan['authority_sha256'] ?? null) !== self::HISTORICAL_AUTHORITY_SHA256
            || ($plan['source']['handoff_sha256'] ?? null) !== self::HISTORICAL_HANDOFF_SHA256
            || ($plan['source']['case_set_sha256'] ?? null) !== self::HISTORICAL_CASE_SET_SHA256
            || ($plan['source']['context_sha256'] ?? null) !== self::HISTORICAL_CONTEXT_SHA256
            || !is_array($plan['cases'] ?? null) || !array_is_list($plan['cases'])
            || count($plan['cases']) !== 72) {
            throw new \DomainException('HISTORICAL_PLAN_NOT_REVIEWED_72');
        }
        self::assertHistoricalTargetPair($plan['targets']??[]);
        $ids = $uuids = $tuples = [];
        $counts = ['PERMITTED_SOURCE65' => 0, 'SEPARATE7_NORMAL_OWNER_ROUTE' => 0];
        $types = ['INVOICE' => 0, 'RECTIFICATIVA' => 0];
        foreach ($plan['cases'] as $case) {
            if (!is_array($case)) throw new \DomainException('HISTORICAL_CASE_INVALID');
            self::assertHistoricalCase($case);
            $id = $case['legacy_invoice_id'];
            $uuid = $case['uuid_factura'];
            $cohort = $case['cohort'] ?? '';
            if (isset($ids[$id]) || isset($uuids[$uuid]) || !array_key_exists($cohort, $counts)) {
                throw new \DomainException('HISTORICAL_CASE_DUPLICATE_OR_OUTSIDE_COHORT');
            }
            $ids[$id] = $uuids[$uuid] = true;
            $counts[$cohort]++;
            $types[$case['document_type']]++;
            $tuples[] = [$id, $cohort, $case['input_sha256'], $case['normalized_material_sha256']];
        }
        usort($tuples, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $digest = hash('sha256', json_encode($tuples,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if (!hash_equals(self::HISTORICAL_CONTEXT_SHA256,self::historicalContextDigest($plan['cases']))
            || !hash_equals(self::HISTORICAL_CASE_SET_SHA256, $digest)
            || $counts !== ['PERMITTED_SOURCE65' => 65, 'SEPARATE7_NORMAL_OWNER_ROUTE' => 7]
            || $types !== ['INVOICE' => 64, 'RECTIFICATIVA' => 8]) {
            throw new \DomainException('HISTORICAL_CASE_SET_CHANGED');
        }
    }

    /** Shared by preparation and execution; profiles never authorize a connection. */
    public static function assertHistoricalTargetPair(array $targets): void
    {
        foreach (['sif', 'web'] as $channel) {
            $target = $targets[$channel] ?? null;
            if (!is_array($target)
                || !is_string($target['database'] ?? null)
                || preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $target['database']) !== 1
                || !self::historicalUuid($target['server_uuid'] ?? null)) {
                throw new \DomainException('HISTORICAL_TARGET_PROFILE_REQUIRED');
            }
        }
        $pair=[$targets['sif']['database'],$targets['web']['database']];
        $lab=preg_match('/^(migration_lab_c45_[a-z0-9_]+)_sif$/D',$pair[0],$match)===1
            && $pair[1]===$match[1].'_web';
        if ($pair!==['sif_dev','web_dev'] && !$lab) {
            throw new \DomainException('HISTORICAL_DEV_OR_ISOLATED_LAB_PAIR_REQUIRED');
        }
    }

    /** Structural proof only; no authorization or connection is created here. */
    public static function assertHistoricalCase(array $case): void
    {
        foreach (['legacy_invoice_id', 'source_group'] as $field) {
            if (!is_int($case[$field] ?? null) || self::positiveInt($case[$field]) === null) {
                throw new \DomainException('HISTORICAL_CASE_ID_INVALID');
            }
        }
        foreach (['input_sha256', 'normalized_material_sha256'] as $field) {
            if (!is_string($case[$field] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $case[$field]) !== 1) {
                throw new \DomainException('HISTORICAL_SOURCE_HASH_INVALID');
            }
        }
        if (!self::historicalUuid($case['uuid_factura'] ?? null)
            || !in_array($case['document_type'] ?? null, ['INVOICE', 'RECTIFICATIVA'], true)) {
            throw new \DomainException('HISTORICAL_DOCUMENT_ID_INVALID');
        }
        foreach (['normalized_payload', 'expected_invoice', 'expected_claim'] as $field) {
            if (!is_array($case[$field] ?? null) || $case[$field] === [] || array_is_list($case[$field])) {
                throw new \DomainException('HISTORICAL_MATERIAL_REQUIRED');
            }
        }
        foreach (['expected_lines', 'expected_relations', 'expected_rectifications',
                  'expected_parent_claims', 'expected_parent_invoices', 'expected_parent_relations',
                  'source_members'] as $field) {
            if (!is_array($case[$field] ?? null) || !array_is_list($case[$field])) {
                throw new \DomainException('HISTORICAL_MATERIAL_REQUIRED');
            }
        }
        if ($case['expected_lines'] === [] || $case['expected_relations'] === []
            || $case['source_members'] === [] || count($case['source_members']) > 5000
            || !array_key_exists('expected_web_link', $case)
            || ($case['expected_web_link'] !== null && !is_array($case['expected_web_link']))) {
            throw new \DomainException('HISTORICAL_MATERIAL_REQUIRED');
        }
        self::historicalMembers($case['source_members'], $case['source_group']);
    }

    /** Complete original membership is documentary evidence, never SIF origins. */
    public function planHistoricalDocumentary(array $case, array $currentMembers): array
    {
        self::assertHistoricalCase($case);
        if (self::historicalMembers($case['source_members'], $case['source_group'])
            !== self::historicalMembers($currentMembers, $case['source_group'])) {
            throw new \DomainException('HISTORICAL_WEB_MEMBERSHIP_CHANGED');
        }
        $group = $case['source_group'];
        $uuid = $case['uuid_factura'];
        $type = $case['document_type'];
        return [
            'status' => 'QUALIFIED_DOCUMENTARY_CANDIDATE',
            'ready_for_write' => false,
            'payment_authorized' => false,
            'invoice_download_authorized' => false,
            'sif_origins_to_create' => [],
            'reason_codes' => ['HISTORICAL_EXACT_PLAN_AND_LIVE_REVALIDATION_REQUIRED',
                               'GROUP_MEMBERSHIP_NOT_INDIVIDUAL_AUTHORIZATION'],
            'candidates' => [[
                'factura_relacionada' => $group, 'sif_uuid_factura' => $uuid,
                'tipus_document' => $type, 'forma_pagament' => null,
                'sync_state' => 'VERIFIED',
                'idempotency_key' => 'web-sif-group-v1:' . hash('sha256', $group . '|' . $uuid . '|' . $type),
                'web_group_membership_rows' => count($currentMembers),
            ]],
        ];
    }

    public static function historicalContextDigest(array $cases): string
    {
        $tuples=[];
        foreach ($cases as $case) {
            $members=self::historicalMembers($case['source_members'],$case['source_group']);
            $rows=[];
            foreach ($members as $member) {
                $rows[] = [$member['ID'],$member['FACTURA_RELACIONADA'],$member['ANY'],
                    $member['MES'],$member['CURS'],$member['IDPAG'],$member['ENTITAT']];
            }
            $tuples[]=[$case['legacy_invoice_id'],$rows];
        }
        usort($tuples,static fn(array $a,array $b):int=>$a[0]<=>$b[0]);
        return hash('sha256',json_encode($tuples,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    }

    private static function historicalMembers(array $rows, int $group): array
    {
        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) throw new \DomainException('HISTORICAL_WEB_CONTEXT_INVALID');
            $keys = array_keys($row);
            sort($keys);
            $wanted = ['ANY', 'CURS', 'ENTITAT', 'FACTURA_RELACIONADA', 'ID', 'IDPAG', 'MES'];
            if ($keys !== $wanted || self::positiveInt($row['ID']) === null
                || (string) $row['FACTURA_RELACIONADA'] !== (string) $group) {
                throw new \DomainException('HISTORICAL_FULL_WEB_CONTEXT_REQUIRED');
            }
            $id = (string) $row['ID'];
            if (isset($result[$id])) throw new \DomainException('HISTORICAL_DUPLICATE_WEB_MEMBER');
            foreach ($row as $key => $value) {
                if ($value !== null && !is_int($value) && !is_string($value)) {
                    throw new \DomainException('HISTORICAL_WEB_CONTEXT_INVALID');
                }
                // SQL integers may be returned as strings. NULL, zero, empty and
                // a named entity remain distinct; no year/entity filter is added.
                $row[$key] = $value === null ? null : (string) $value;
            }
            ksort($row);
            $result[$id] = $row;
        }
        ksort($result, SORT_NUMERIC);
        return $result;
    }

    private static function historicalUuid(mixed $uuid): bool
    {
        return is_string($uuid)
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) === 1;
    }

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
