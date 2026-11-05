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
    public const SEPARATE10_POLICY = 'C46-HISTORICAL-DOCUMENTARY-SEPARATE10-V1';
    public const SOURCE243_POLICY = 'C47-HISTORICAL-DOCUMENTARY-SEPARATE243-V1';
    public const PREPAID_GIFT2_POLICY = 'C48-HISTORICAL-DOCUMENTARY-PREPAID-GIFT2-V1';
    public const SOURCE8_POLICY = 'C49-HISTORICAL-DOCUMENTARY-SEPARATE8-V1';
    public const RESOLVED33_POLICY = 'C50-HISTORICAL-DOCUMENTARY-RESOLVED33-V1';

    public static function historicalPolicies(): array
    {
        return [self::HISTORICAL_POLICY, self::SEPARATE10_POLICY, self::SOURCE243_POLICY, self::PREPAID_GIFT2_POLICY, self::SOURCE8_POLICY, self::RESOLVED33_POLICY];
    }

    /** Finite reviewed batches. A caller cannot supply a new count or digest. */
    public static function historicalCohort(string $policy): array
    {
        return match ($policy) {
            self::HISTORICAL_POLICY => [
                'policy' => self::HISTORICAL_POLICY, 'authority_sha256' => self::HISTORICAL_AUTHORITY_SHA256,
                'handoff_sha256' => self::HISTORICAL_HANDOFF_SHA256, 'case_set_sha256' => self::HISTORICAL_CASE_SET_SHA256,
                'context_sha256' => self::HISTORICAL_CONTEXT_SHA256,
                'source_cases_sha256' => '73bd305807dfdaddbc298ec7697f1441d43bec8ca4ac190c3a9680768777c000',
                'source_format' => 'PRISMA_WEB_HISTORICAL_SOURCE_CASES_V1', 'count' => 72,
                'cohorts' => ['PERMITTED_SOURCE65' => 65, 'SEPARATE7_NORMAL_OWNER_ROUTE' => 7],
                'types' => ['INVOICE' => 64, 'RECTIFICATIVA' => 8],
                'archive_entry' => 'canonical-normalized72_PRIVATE.json', 'payload_inputs' => true,
                'preserve_parent_web_links' => false, 'plan_error' => 'HISTORICAL_PLAN_NOT_REVIEWED_72',
                'native_scope' => 'ISOLATED_MYSQL_8_0_40_DOCUMENTARY_72',
            ],
            self::SEPARATE10_POLICY => [
                'policy' => self::SEPARATE10_POLICY,
                'authority_sha256' => 'f2b19735dc4ba0458e45870f72ddadf779e95f218fa7061dc05110557e5c2265',
                'handoff_sha256' => 'da69ce2d9525b5d6d73ee843a529d543776762e5f1b1b6a8e25532b32c9194a8',
                'case_set_sha256' => '216f2d35009146e78261a912c0f3b2bc9c96b536c0c3bd57ea674719875187e5',
                'context_sha256' => 'c37e7e2670b1429bef69f87dc9949404dbd5425478f79d4cdeb105cd431b4a44',
                'source_cases_sha256' => 'bf706eab54c5bc0ef77ab9a008e22642837300a46e6c78fe3358451c5cc6b392',
                'source_format' => 'PRISMA_C45_R10_DOCUMENTARY_SOURCE_CASES_V1', 'count' => 10,
                'cohorts' => ['SEPARATE10_SOURCE_BACKED_ORDINARY_OWNER_IMPORTS' => 10],
                'types' => ['INVOICE' => 0, 'RECTIFICATIVA' => 10],
                'archive_entry' => 'documentary-ten-handoff_PRIVATE.json', 'payload_inputs' => false,
                'parent_web_sha256' => '25ed22b400559ca628cbcde13cdb268c3758ea0df2b432f90867d8badf1a446c',
                'preserve_parent_web_links' => true, 'plan_error' => 'HISTORICAL_PLAN_NOT_REVIEWED_SEPARATE10',
                'native_scope' => 'ISOLATED_MYSQL_8_0_40_DOCUMENTARY_SEPARATE10',
            ],
            self::SOURCE243_POLICY => [
                'policy' => self::SOURCE243_POLICY,
                'authority_sha256' => '246461f21975effd2a0e2c991dbd52e9abc92f16ca4460e14ba321dade942767',
                'handoff_sha256' => '757bb08fe0cba18042d1121e7071629ccce11faf86257bd5b8bf5701ce8009b9',
                'case_set_sha256' => 'd5ac4e790d0a729d0270276a17e5cdf94ecc1f3d10755f92fbff39c33f11ec90',
                'context_sha256' => '9e85ff4b1c67f5ad43a85e5057acf0f6fa09409ea398153110cd360a75db8ea1',
                'source_cases_sha256' => '3e7cfdb254768f4a6ffece997f396ad96a8cc202accdc751f50697e961e707b6',
                'source_format' => 'PRISMA_C46_SOURCE_BACKED_LEGACY_RETURNS_V1', 'count' => 243,
                'cohorts' => ['SEPARATE243_SOURCE_BACKED_NORMAL_OWNER_IMPORTS' => 243],
                'types' => ['INVOICE' => 0, 'RECTIFICATIVA' => 243],
                'archive_entry' => 'documentary-source-backed243-handoff_PRIVATE.json', 'payload_inputs' => false,
                'payload_input_pattern' => '~(?:^|/)pure/case-[0-9]{5}/flat-input_PRIVATE\.json$~D',
                'preserve_parent_web_links' => true, 'full_group_preservation' => true,
                'web_preservation_sha256' => '5015f7842ce0165d71df8e6fb6f87ae4e019020c49e7a31a335932c1bca762d0',
                'foreign_sif_sha256' => '6247c295b018ee0fc8506724b1989078d41e2a3333292e5d48ffd35c8e00a227',
                'parent_family_sha256' => '9dc9b0141d858340dadac5d4244d8f80a71d14537eea452dc58a44b66492ae58',
                'plan_error' => 'HISTORICAL_PLAN_NOT_REVIEWED_SEPARATE243',
                'native_scope' => 'ISOLATED_MYSQL_8_0_40_DOCUMENTARY_SEPARATE243',
            ],
            self::PREPAID_GIFT2_POLICY => [
                'policy' => self::PREPAID_GIFT2_POLICY,
                'authority_sha256' => '49fbd41c5121f97b776fc715b792a64819e22b651dd0ae3d03953dfb2cc233d7',
                'handoff_sha256' => 'f2a2310c9c1d94f43e7796f18fe79d14461408c7a16d3f4b7cb2041f98ec8f7e',
                'case_set_sha256' => '7acd0e1ce6e2852bb3338c63aab0933dd9f74958ac90cc027d1dee878d62dfec',
                'context_sha256' => '3236cb9fd2a2aad31d7eb8c1e310d2f9ddb76c38626a13238f36bff0e22e4af9',
                'source_cases_sha256' => 'bebf2eeb3a847763bad98cf6ea2b8fd970328fa81c923a56e202abe8c19d3155',
                'source_format' => 'PRISMA_C48_PREPAID_GIFT_SOURCE_CASES_V1', 'count' => 2,
                'cohorts' => ['SEPARATE2_PREPAID_GIFT_NORMAL_OWNER_IMPORTS' => 2],
                'types' => ['INVOICE' => 2, 'RECTIFICATIVA' => 0],
                'archive_entry' => 'documentary-prepaid-gift2-handoff_PRIVATE.json', 'payload_inputs' => false,
                'payload_input_pattern' => '~(?:^|/)pure/case-[0-9]{5}/flat-input_PRIVATE\.json$~D',
                'preserve_parent_web_links' => true, 'full_group_preservation' => true,
                'component_web_groups_required' => false, 'shared_group_children' => true,
                'web_preservation_sha256' => '97b3dd129b5c1792813b1620e0cbb2e5c3c7112ca1acba45aaf39fa53406ba75',
                'foreign_sif_sha256' => '96fae95bf1011ccffc9d9dec580ccb3d7bfa963b523d9705307a521f1a5c51bd',
                'parent_family_sha256' => '84df39e5239b0a5b73e2cc28429603f9f3f1b13b484f8c7a07dcd0903addfb89',
                'plan_error' => 'HISTORICAL_PLAN_NOT_REVIEWED_PREPAID_GIFT2',
                'native_scope' => 'ISOLATED_MYSQL_8_0_40_DOCUMENTARY_PREPAID_GIFT2',
            ],
            self::SOURCE8_POLICY => [
                'policy' => self::SOURCE8_POLICY,
                'authority_sha256' => '2ae59b7b085a68339f7b648213ce2bcf78f6fe36890e230e7184c862d35b37ae',
                'handoff_sha256' => '21402a3558fcf1cbd9ab71b1dcc4a58fa125ea31903bd52774b8e47b0bfa2ac5',
                'case_set_sha256' => '1841d679e2bcee7fa0aa6cfdc559f1c69966e2f2cec0114d7db95675ecb3a8ca',
                'context_sha256' => 'ceaf0d131282e33cf737f77d24a064bbb5e0242c0e0d93504449ebf22e569ad4',
                'source_cases_sha256' => '17c834878afa83967ff74feec8bfa8781e3f3d42c0e7256aa0c45d2486446bae',
                'source_format' => 'PRISMA_C49_SOURCE_BACKED_LEGACY_RETURNS_V1', 'count' => 8,
                'cohorts' => ['SEPARATE8_SOURCE_BACKED_NORMAL_OWNER_IMPORTS' => 8],
                'types' => ['INVOICE' => 0, 'RECTIFICATIVA' => 8],
                'archive_entry' => 'documentary-source-backed8-handoff_PRIVATE.json', 'payload_inputs' => false,
                'payload_input_pattern' => '~(?:^|/)pure/case-[0-9]{5}/flat-input_PRIVATE\.json$~D',
                'preserve_parent_web_links' => true, 'full_group_preservation' => true,
                'web_preservation_sha256' => 'ca9cf9673011b9a4e4b040523b9345afdc91479abccdf00c5251b1e379e7240f',
                'foreign_sif_sha256' => 'b0efcab4543c4c80486422723693f9d565c249d871033438695333ee05935771',
                'parent_family_sha256' => 'c13c461077d0945f76298cb285b8bea4b0c97971f34a1b42084933d990fa5cbd',
                'plan_error' => 'HISTORICAL_PLAN_NOT_REVIEWED_SEPARATE8',
                'native_scope' => 'ISOLATED_MYSQL_8_0_40_DOCUMENTARY_SEPARATE8',
            ],
            self::RESOLVED33_POLICY => [
                'policy' => self::RESOLVED33_POLICY,
                'authority_sha256' => '6b32f58defecaa3fea7a994730765b863789c2fd7c1b409135ae61f6fb9bd270',
                'handoff_sha256' => 'f5c0e87161d2787865bbddef5a21e33107c7933ca8a35876ca33376a620c5489',
                'case_set_sha256' => 'b3557b3a5b1c933da486a944afa5ad0ed508d655d7634a3cbe14e4674e3480c9',
                'context_sha256' => '11ed5771f3fdee3dfbdd80c3d8a6802826982222442f5015dee890adde979038',
                'source_cases_sha256' => '8952fc404b2f4118ddf7fe0ff6d5013e93557c6f8a37158125f0cb87c249a344',
                'source_format' => 'PRISMA_C50_RESOLVED_SOURCE_DOCUMENTARY_CASES_V1', 'count' => 33,
                'cohorts' => ['C50_RESOLVED_SOURCE_DOCUMENTARY_CASES' => 33],
                'types' => ['INVOICE' => 9, 'RECTIFICATIVA' => 24],
                'archive_entry' => 'documentary-residual33-handoff_PRIVATE.json', 'payload_inputs' => false,
                'payload_input_pattern' => '~(?:^|/)inputs/case-[0-9]{5}/flat-input_PRIVATE\.json$~D',
                'preserve_parent_web_links' => true, 'full_group_preservation' => true,
                'shared_group_children' => true, 'resolved_shared_family_children' => true,
                'web_preservation_sha256' => 'e4c9b371ed1414846504c01b5e8d808df28c090b769f801da289302452c03049',
                'foreign_sif_sha256' => '060cef7876e82e09e1bc75fe5b0660c2ee27fff24604eafddf91b4f380122de4',
                'parent_family_sha256' => '7bcdf3b4bb436af1d74c1c80a3c349425f6c47aa9a6e6ac3081f9b358a19736a',
                'plan_error' => 'HISTORICAL_PLAN_NOT_REVIEWED_RESOLVED33',
                'native_scope' => 'ISOLATED_MYSQL_8_0_40_DOCUMENTARY_RESOLVED33',
            ],
            default => throw new \DomainException('HISTORICAL_COHORT_NOT_REVIEWED'),
        };
    }

    public static function historicalCohortForSource(string $sha256): array
    {
        foreach (self::historicalPolicies() as $policy) {
            $cohort = self::historicalCohort($policy);
            if (hash_equals($cohort['source_cases_sha256'], $sha256)) return $cohort;
        }
        throw new \DomainException('HISTORICAL_SOURCE_CASES_NOT_REVIEWED');
    }

    /** Full original WEB rows, including keys, payment metadata and timestamps. */
    public static function historicalParentWebDigest(array $cases): string
    {
        $tuples = [];
        foreach ($cases as $case) {
            $rows = $case['expected_parent_web_links'] ?? null;
            if (!is_array($rows) || !array_is_list($rows)) throw new \DomainException('HISTORICAL_PARENT_WEB_PROOF_REQUIRED');
            $normalized = [];
            foreach ($rows as $row) {
                if (!is_array($row) || array_is_list($row)) throw new \DomainException('HISTORICAL_PARENT_WEB_PROOF_REQUIRED');
                ksort($row, SORT_STRING);
                foreach ($row as &$value) {
                    if ($value !== null && !is_scalar($value)) throw new \DomainException('HISTORICAL_PARENT_WEB_PROOF_REQUIRED');
                    if ($value !== null) $value = (string) $value;
                }
                unset($value); $normalized[] = $row;
            }
            usort($normalized, static fn(array $a, array $b): int => strcmp(json_encode($a, JSON_THROW_ON_ERROR), json_encode($b, JSON_THROW_ON_ERROR)));
            $tuples[] = [$case['legacy_invoice_id'], $normalized];
        }
        usort($tuples, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        return hash('sha256', json_encode($tuples, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** Read-only proof encoding; this helper does not enable another cohort. */
    public static function historicalWebPreservationDigest(array $cases): string
    {
        $tuples = [];
        foreach ($cases as $case) {
            $groups = $case['full_WEB_preservation_groups'] ?? null;
            if (!is_array($groups) || !array_is_list($groups) || $groups === []) {
                throw new \DomainException('HISTORICAL_WEB_GROUP_PROOF_REQUIRED');
            }
            $seen = $normalized = [];
            foreach ($groups as $group) {
                $id = $group['source_group'] ?? null;
                if (!is_int($id) || $id < 1 || isset($seen[$id])
                    || !is_array($group['rows'] ?? null) || !array_is_list($group['rows']) || count($group['rows']) > 5000) {
                    throw new \DomainException('HISTORICAL_WEB_GROUP_PROOF_REQUIRED');
                }
                $seen[$id] = true;
                foreach ($group['rows'] as $row) {
                    if (!is_array($row) || (string) ($row['FACTURA_RELACIONADA'] ?? '') !== (string) $id) {
                        throw new \DomainException('HISTORICAL_WEB_GROUP_PROOF_REQUIRED');
                    }
                }
                $normalized[] = [$id, self::historicalProofRows($group['rows'])];
            }
            usort($normalized, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
            $tuples[] = [$case['legacy_invoice_id'], $normalized];
        }
        usort($tuples, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        return hash('sha256', json_encode($tuples, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public const HISTORICAL_PRESERVED_SIF_TABLES = ['factura', 'factura_linia',
        'historical_invoice_legacy_coverage', 'fact_rels', 'factura_rectificacio'];

    /** No capacity or allocation calculation: complete already-reviewed rows. */
    public static function historicalForeignSifDigest(array $cases): string
    {
        $tuples = [];
        foreach ($cases as $case) {
            self::assertHistoricalForeignSifComponent($case);
            $tables = [];
            foreach (self::HISTORICAL_PRESERVED_SIF_TABLES as $table) {
                $tables[$table] = self::historicalProofRows($case['preserved_foreign_sif_component'][$table]);
            }
            $tuples[] = [$case['legacy_invoice_id'], $tables];
        }
        usort($tuples, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        return hash('sha256', json_encode($tuples, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** Explicit empty edge sets bind absence in the reviewed parent family. */
    public static function historicalParentFamilyDigest(array $cases): string
    {
        $tuples = [];
        foreach ($cases as $case) {
            $edges = $case['expected_parent_family_edges'] ?? null;
            if (!is_array($edges) || !array_is_list($edges) || count($edges) > 1000) {
                throw new \DomainException('HISTORICAL_PARENT_FAMILY_PROOF_REQUIRED');
            }
            foreach ($edges as $edge) {
                if (!is_array($edge) || !self::historicalUuid($edge['UUID_FACTURA_RECTIFICATIVA'] ?? null)
                    || !self::historicalUuid($edge['UUID_FACTURA_RECTIFICADA'] ?? null)
                    || ($edge['UUID_FACTURA_RECTIFICATIVA'] ?? null) === ($case['uuid_factura'] ?? null)) {
                    throw new \DomainException('HISTORICAL_PARENT_FAMILY_PROOF_REQUIRED');
                }
            }
            $tuples[] = [$case['legacy_invoice_id'], self::historicalProofRows($edges)];
        }
        usort($tuples, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        return hash('sha256', json_encode($tuples, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public static function assertHistoricalForeignSifComponent(array $case): void
    {
        $component = $case['preserved_foreign_sif_component'] ?? null;
        $keys = is_array($component) ? array_keys($component) : []; sort($keys);
        $wanted = self::HISTORICAL_PRESERVED_SIF_TABLES; sort($wanted);
        if (!is_array($component) || $keys !== $wanted) throw new \DomainException('HISTORICAL_FOREIGN_COMPONENT_PROOF_REQUIRED');
        foreach ($wanted as $table) {
            if (!is_array($component[$table]) || !array_is_list($component[$table]) || count($component[$table]) > 1000) {
                throw new \DomainException('HISTORICAL_FOREIGN_COMPONENT_PROOF_REQUIRED');
            }
            self::historicalProofRows($component[$table]);
        }
        $invoices = [];
        foreach ($component['factura'] as $row) {
            $uuid = $row['UUID_FACTURA'] ?? null;
            if (!self::historicalUuid($uuid) || isset($invoices[$uuid]) || $uuid === ($case['uuid_factura'] ?? null)) {
                throw new \DomainException('HISTORICAL_FOREIGN_COMPONENT_IDENTITY_INVALID');
            }
            $invoices[$uuid] = true;
        }
        foreach (['factura_linia', 'historical_invoice_legacy_coverage', 'fact_rels'] as $table) {
            foreach ($component[$table] as $row) {
                if (!isset($invoices[$row['UUID_FACTURA'] ?? ''])) throw new \DomainException('HISTORICAL_FOREIGN_COMPONENT_IDENTITY_INVALID');
            }
        }
        foreach ($component['factura_rectificacio'] as $row) {
            if (!isset($invoices[$row['UUID_FACTURA_RECTIFICATIVA'] ?? ''])
                || !isset($invoices[$row['UUID_FACTURA_RECTIFICADA'] ?? ''])) {
                throw new \DomainException('HISTORICAL_FOREIGN_COMPONENT_IDENTITY_INVALID');
            }
        }
    }

    private static function historicalProofRows(array $rows): array
    {
        $normalized = [];
        foreach ($rows as $row) {
            if (!is_array($row) || $row === [] || array_is_list($row)) throw new \DomainException('HISTORICAL_IMMUTABLE_PROOF_ROW_REQUIRED');
            ksort($row, SORT_STRING);
            foreach ($row as &$value) {
                if ($value !== null && !is_int($value) && !is_string($value)) throw new \DomainException('HISTORICAL_IMMUTABLE_PROOF_ROW_REQUIRED');
                if ($value !== null) $value = (string) $value;
            }
            unset($value); $normalized[] = $row;
        }
        usort($normalized, static fn(array $a, array $b): int => strcmp(json_encode($a, JSON_THROW_ON_ERROR), json_encode($b, JSON_THROW_ON_ERROR)));
        return $normalized;
    }

    /** Exact source and parent groups; no candidate row can be adopted as old. */
    private static function assertHistoricalWebPreservationGroups(array $case, array $profile): void
    {
        self::historicalWebPreservationDigest([$case]);
        $wanted = [$case['source_group'] => true];
        $relations = $case['expected_parent_relations'];
        if ($profile['component_web_groups_required'] ?? true) {
            array_push($relations, ...($case['preserved_foreign_sif_component']['fact_rels'] ?? []));
        }
        foreach ($relations as $relation) {
            if (!is_array($relation)) throw new \DomainException('HISTORICAL_WEB_GROUP_PROOF_REQUIRED');
            if (($relation['SOURCE_TYPE'] ?? null) !== 'HISTORIC_WEB_FACTURES') continue;
            $group = self::positiveInt($relation['FACTURA_RELACIONADA'] ?? null);
            if ($group === null) throw new \DomainException('HISTORICAL_WEB_GROUP_PROOF_REQUIRED');
            $wanted[$group] = true;
        }
        $actual = [];
        foreach ($case['full_WEB_preservation_groups'] as $group) {
            $actual[$group['source_group']] = true;
            foreach ($group['rows'] as $row) {
                if (is_string($row['SIF_UUID_FACTURA'] ?? null) && strtolower($row['SIF_UUID_FACTURA']) === $case['uuid_factura']) {
                    throw new \DomainException('HISTORICAL_WEB_GROUP_PROOF_REQUIRED');
                }
            }
        }
        ksort($wanted); ksort($actual);
        if ($actual !== $wanted) throw new \DomainException('HISTORICAL_WEB_GROUP_PROOF_REQUIRED');
    }

    /** Exact reviewed cohort, not a generic historical-write permission. */
    public static function assertHistoricalPlan(array $plan): void
    {
        $profile = self::historicalCohort(is_string($plan['policy'] ?? null) ? $plan['policy'] : '');
        if (($plan['format'] ?? null) !== 'PRISMA_WEB_HISTORICAL_DOCUMENTARY_PLAN_V1'
            || ($plan['authority_sha256'] ?? null) !== $profile['authority_sha256']
            || ($plan['source']['handoff_sha256'] ?? null) !== $profile['handoff_sha256']
            || ($plan['source']['case_set_sha256'] ?? null) !== $profile['case_set_sha256']
            || ($plan['source']['context_sha256'] ?? null) !== $profile['context_sha256']
            || ($profile['preserve_parent_web_links'] && ($plan['source']['source_cases_sha256'] ?? null) !== $profile['source_cases_sha256'])
            || !is_array($plan['cases'] ?? null) || !array_is_list($plan['cases'])
            || count($plan['cases']) !== $profile['count']) {
            throw new \DomainException($profile['plan_error']);
        }
        self::assertHistoricalTargetPair($plan['targets']??[]);
        $ids = $uuids = $tuples = [];
        $counts = array_fill_keys(array_keys($profile['cohorts']), 0);
        $types = ['INVOICE' => 0, 'RECTIFICATIVA' => 0];
        foreach ($plan['cases'] as $case) {
            if (!is_array($case)) throw new \DomainException('HISTORICAL_CASE_INVALID');
            self::assertHistoricalCase($case);
            if ($profile['full_group_preservation'] ?? false) {
                self::assertHistoricalWebPreservationGroups($case, $profile);
                self::assertHistoricalForeignSifComponent($case);
                self::historicalParentFamilyDigest([$case]);
            } elseif ($profile['preserve_parent_web_links']) self::assertHistoricalParentWebLinks($case);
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
        if (!hash_equals($profile['context_sha256'],self::historicalContextDigest($plan['cases']))
            || !hash_equals($profile['case_set_sha256'], $digest)
            || $counts !== $profile['cohorts'] || $types !== $profile['types']) {
            throw new \DomainException('HISTORICAL_CASE_SET_CHANGED');
        }
        if ($profile['full_group_preservation'] ?? false) {
            foreach (['web_preservation_sha256' => self::historicalWebPreservationDigest($plan['cases']),
                      'foreign_sif_sha256' => self::historicalForeignSifDigest($plan['cases']),
                      'parent_family_sha256' => self::historicalParentFamilyDigest($plan['cases'])] as $field => $digest) {
                if (!hash_equals($profile[$field], $digest)) throw new \DomainException('HISTORICAL_REVIEWED_SNAPSHOT_SOURCE_CHANGED');
            }
        } elseif ($profile['preserve_parent_web_links']
            && !hash_equals($profile['parent_web_sha256'], self::historicalParentWebDigest($plan['cases']))) {
            throw new \DomainException('HISTORICAL_PARENT_WEB_SOURCE_CHANGED');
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
        $lab=preg_match('/^(migration_lab_c4[56]_[a-z0-9_]+)_sif$/D',$pair[0],$match)===1
            && $pair[1]===$match[1].'_web';
        if ($pair!==['sif_dev','web_dev'] && !$lab) {
            throw new \DomainException('HISTORICAL_DEV_OR_ISOLATED_LAB_PAIR_REQUIRED');
        }
    }

    /** The separate ten retain each original's full, still-PENDING WEB row. */
    public static function assertHistoricalParentWebLinks(array $case): void
    {
        $rows = $case['expected_parent_web_links'] ?? null;
        if (!is_array($rows) || !array_is_list($rows) || count($rows) !== 1
            || count($case['expected_parent_claims'] ?? []) !== 1) {
            throw new \DomainException('HISTORICAL_PARENT_WEB_PROOF_REQUIRED');
        }
        $row = $rows[0]; $parent = $case['expected_parent_claims'][0];
        if (!is_array($row) || (string) ($row['FACTURA_RELACIONADA'] ?? '') !== (string) $case['source_group']
            || ($row['SIF_UUID_FACTURA'] ?? null) !== ($parent['UUID_FACTURA'] ?? null)
            || ($row['TIPUS_DOCUMENT'] ?? null) !== 'INVOICE' || ($row['SYNC_STATE'] ?? null) !== 'PENDING'
            || !isset($row['ID']) || !array_key_exists('IDEMPOTENCY_KEY', $row)
            || !array_key_exists('FORMA_PAGAMENT', $row)) {
            throw new \DomainException('HISTORICAL_PARENT_WEB_PROOF_REQUIRED');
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
