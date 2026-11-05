<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use RuntimeException;

/**
 * UC-011: read-only SIF -> WEB factual grouping preflight.
 *
 * PDO connections MUST be SELECT-only. No cross-database transaction or
 * personal invoice authorization is inferred from this projection.
 */
final class WebSifInvoiceBridgeReadService
{
    public function __construct(
        private ?WebSifInvoiceBridgePlanner $planner = null
    ) {
        $this->planner ??= new WebSifInvoiceBridgePlanner();
    }

    /**
     * Read-only family postflight within a caller-owned consistent snapshot.
     * This does not relax the writer/preview SIF autocommit requirement.
     */
    public function inspectHistoricalFamilySnapshot(PDO $sif, array $reviewedPlan): array
    {
        WebSifInvoiceBridgePlanner::assertHistoricalPlan($reviewedPlan);
        $profile = WebSifInvoiceBridgePlanner::historicalCohort($reviewedPlan['policy']);
        if ($sif->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || ($profile['policy'] ?? null) !== WebSifInvoiceBridgePlanner::RESOLVED33_POLICY
            || ($profile['resolved_shared_family_children'] ?? false) !== true
            || count($reviewedPlan['cases']) !== 33) {
            throw new \DomainException('HISTORICAL_RESOLVED_FAMILY_PLAN_REQUIRED');
        }
        $identity = self::historicalRows($sif, 'SELECT DATABASE() AS database_name,@@server_uuid AS server_uuid', []);
        if (count($identity) !== 1 || $identity[0]['database_name'] !== $reviewedPlan['targets']['sif']['database']
            || strtolower((string) $identity[0]['server_uuid']) !== $reviewedPlan['targets']['sif']['server_uuid']) {
            throw new \DomainException('HISTORICAL_TARGET_IDENTITY_CHANGED');
        }
        $groups = [];
        foreach ($reviewedPlan['cases'] as $case) {
            $children = self::assertHistoricalParentFamily($sif, $reviewedPlan, $case, true);
            self::assertHistoricalPreservedForeignComponent($sif, $case, $children);
            self::assertHistoricalSifGroupSnapshot($sif, $case, $children);
            $groups[$case['source_group']] = true;
        }
        return ['status'=>'QUALIFIED','documents'=>33,'source_groups'=>count($groups),
            'complete_material_checked_before_child_exclusions'=>true,'raw_old_family_preserved'=>true,
            'database_writes'=>false,'payment_authorized'=>false];
    }

    /**
     * SELECT-only reconciliation of an already imported, reviewed UC011 input.
     * The caller supplies its guarded SIF connection; no WEB link, connection,
     * import, document authorization or financial effect is created here.
     */
    public function inspectHistoricalMaterial(PDO $sif, array $normalizedPayload, string $sourceMaterialSha256): array
    {
        $id = $normalizedPayload['legacy_id'] ?? null;
        if ($sif->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || !is_int($id) || $id < 1
            || preg_match('/^[a-f0-9]{64}$/D', $sourceMaterialSha256) !== 1
            || ($normalizedPayload['invoice_status'] ?? null) !== 'HISTORICAL'
            || ($normalizedPayload['aeat_status'] ?? null) !== 'NO_VERIFACTU'
            || ($normalizedPayload['source_channel'] ?? null) !== 'MIGRACIO'
            || ($normalizedPayload['source_type'] ?? null) !== 'HISTORIC_WEB_FACTURES' || ($normalizedPayload['document'] ?? null) !== null
            || !is_array($normalizedPayload['lines'] ?? null) || $normalizedPayload['lines'] === []
            || count($normalizedPayload['lines']) > 1000
            || !is_array($normalizedPayload['relations'] ?? null) || $normalizedPayload['relations'] === []
            || count($normalizedPayload['relations']) > 1000) {
            throw new \DomainException('HISTORICAL_MATERIAL_INSPECTION_INPUT_REQUIRED');
        }
        $claims = self::historicalRows($sif,
            "SELECT * FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? LIMIT 2", [$id]);
        if (count($claims) !== 1) throw new \DomainException('HISTORICAL_MATERIAL_CLAIM_NOT_UNIQUE');
        $claim = $claims[0]; $uuid = $claim['UUID_FACTURA'] ?? null;
        if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1
            || ($claim['IDEMPOTENCY_KEY'] ?? null) !== ($normalizedPayload['idempotency_key'] ?? null)) {
            throw new \DomainException('HISTORICAL_MATERIAL_CLAIM_CHANGED');
        }
        $headers = self::historicalRows($sif, 'SELECT * FROM factura WHERE UUID_FACTURA=? LIMIT 2', [$uuid]);
        if (count($headers) !== 1 || ($headers[0]['IDEMPOTENCY_KEY'] ?? null) !== $claim['IDEMPOTENCY_KEY']
            || ($headers[0]['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
            || ($headers[0]['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
            || ($headers[0]['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO') {
            throw new \DomainException('HISTORICAL_MATERIAL_HEADER_CHANGED');
        }
        $lines = self::historicalRows($sif, 'SELECT * FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE,ID LIMIT 1001', [$uuid]);
        $relations = self::historicalRows($sif, 'SELECT * FROM fact_rels WHERE UUID_FACTURA=? ORDER BY ID LIMIT 1001', [$uuid]);
        if (count($lines) !== count($normalizedPayload['lines']) || count($relations) !== count($normalizedPayload['relations'])) {
            throw new \DomainException('HISTORICAL_MATERIAL_CARDINALITY_CHANGED');
        }
        $sourceAliases = array_values(array_filter($relations,
            static fn(array $row): bool => ($row['SOURCE_TYPE'] ?? null) === 'HISTORIC_WEB_FACTURES'));
        if (count($sourceAliases) !== 1 || ($sourceAliases[0]['RELATION_TYPE'] ?? null) !== 'HISTORIC_LINK'
            || (string) ($sourceAliases[0]['SOURCE_ID'] ?? '') !== (string) $id) {
            throw new \DomainException('HISTORICAL_MATERIAL_SOURCE_ALIAS_CHANGED');
        }
        $case = ['legacy_invoice_id'=>$id,'uuid_factura'=>$uuid,'normalized_payload'=>$normalizedPayload,
            'normalized_material_sha256'=>$sourceMaterialSha256];
        $expectedEdges = self::historicalSourceChildEdges($sif, [$case], true);
        $actualEdges = self::historicalRows($sif,
            'SELECT UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA,MODE_RECTIFICACIO,MOTIU,DETAILS
             FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? ORDER BY UUID_FACTURA_RECTIFICADA LIMIT 21', [$uuid]);
        self::sameHistoricalRows($expectedEdges, $actualEdges, 'HISTORICAL_MATERIAL_LINEAGE_CHANGED', true);
        $target = $normalizedPayload;
        if (($normalizedPayload['series'] ?? null) === 'R') {
            $r = $normalizedPayload['rectification']; $parents = $r['originals'] ?? [$r]; $resolved = [];
            foreach ($parents as $parent) {
                $matching = array_values(array_filter($expectedEdges, static function(array $edge) use ($parent): bool {
                    $details = json_decode($edge['DETAILS'], true, 16, JSON_THROW_ON_ERROR);
                    return ($details['legacy_original_id'] ?? null) === $parent['original_legacy_id'];
                }));
                if (count($matching) !== 1) throw new \DomainException('HISTORICAL_MATERIAL_LINEAGE_CHANGED');
                $parent['original_uuid_factura'] = $matching[0]['UUID_FACTURA_RECTIFICADA']; $resolved[] = $parent;
            }
            usort($resolved, static fn(array $a, array $b): int => strcmp($a['original_uuid_factura'], $b['original_uuid_factura']));
            $target['rectification'] = isset($r['originals']) ? ['originals'=>$resolved] : $resolved[0];
        }
        // Reuse the single existing repository-based persisted material mapper.
        self::assertPersistedHistoricalMaterial($case, $headers[0], $lines, $relations, $target);
        return ['status'=>'QUALIFIED','legacy_invoice_id'=>$id,'uuid_factura'=>$uuid,
            'source_material_sha256'=>$sourceMaterialSha256,'target_material_sha256'=>$headers[0]['IDEMPOTENCY_PAYLOAD_HASH'],
            'source_parent_UUID_rebinding_only'=>$target !== $normalizedPayload,
            'WEB_link_created'=>false,'database_writes'=>false,'payment_authorized'=>false];
    }

    public function preview(PDO $sif, PDO $web, string $uuid): array
    {
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid) !== 1) {
            return self::review('INVALID_DOCUMENT_UUID');
        }
        $uuid = strtolower($uuid);
        // Never read unrelated databases (especially production). Caller must
        // inject the intended SELECT-only connections and verify credentials.
        $sifDatabase = (string) $sif->query('SELECT DATABASE()')->fetchColumn();
        $webDatabase = (string) $web->query('SELECT DATABASE()')->fetchColumn();
        if ($sifDatabase !== 'sif_dev' || $webDatabase !== 'web_dev') {
            return self::review('DEV_DATABASE_PAIR_REQUIRED');
        }

        $statement = $sif->prepare(
            'SELECT UUID_FACTURA, TIPUS_FACTURA, ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL
             FROM factura WHERE UUID_FACTURA = ? LIMIT 2'
        );
        $statement->execute([$uuid]);
        $invoices = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($invoices) !== 1) {
            return self::review('SIF_DOCUMENT_MISSING_OR_DUPLICATE');
        }
        $invoice = $invoices[0];
        // Historical invoices must remain HISTORICAL/NO_VERIFACTU.
        if ($invoice['ESTAT_FACTURA'] !== 'HISTORICAL'
            || $invoice['ESTAT_AEAT'] !== 'NO_VERIFACTU'
            || $invoice['SOURCE_CHANNEL'] !== 'MIGRACIO') {
            return self::review('NOT_VERIFIED_HISTORICAL_DOCUMENT');
        }
        $fiscalType = strtoupper(trim((string) $invoice['TIPUS_FACTURA']));
        $docType = in_array($fiscalType, ['F1','F2'], true) ? 'INVOICE'
            : (in_array($fiscalType, ['R1','R2','R3','R4','R5'], true)
                ? 'RECTIFICATIVA' : null);
        if ($docType === null) return self::review('UNSUPPORTED_SIF_FISCAL_TYPE');

        $relations = $sif->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID, FACTURA_RELACIONADA
             FROM fact_rels WHERE UUID_FACTURA = ? LIMIT 1001'
        );
        $relations->execute([$uuid]);
        $sifRows = $relations->fetchAll(PDO::FETCH_ASSOC);
        if (count($sifRows) > 1000) return self::review('EXCESSIVE_SIF_RELATIONS');
        $sources = [];
        $sifLinks = [];
        $legacyOrigins = 0;
        foreach ($sifRows as $row) {
            $kind = strtoupper(trim((string) ($row['SOURCE_TYPE'] ?? '')));
            if ($kind === 'HISTORIC_WEB_FACTURES') $legacyOrigins++;
            if ($kind === 'INSCRIPCIO') {
                $id = $row['SOURCE_ID'] ?? null;
                if (!is_numeric($id) || (int) $id < 1 || (string)(int)$id !== (string)$id) {
                    return self::review('INVALID_SIF_SOURCE_ID');
                }
                $sources[(int) $id] = true;
            }
            $sifLinks[] = [
                'source_type' => $kind,
                'source_id' => $row['SOURCE_ID'],
                'factura_relacionada' => $row['FACTURA_RELACIONADA'],
            ];
        }
        if ($legacyOrigins !== 1) return self::review('LEGACY_ORIGIN_NOT_UNIQUE');
        if ($sources === []) return self::review('NO_EXPLICIT_SIF_ENROLLMENT_RELATIONS');

        $inscriptionIds = array_keys($sources);
        $marks = implode(',', array_fill(0, count($inscriptionIds), '?'));
        $sourceWeb = $web->prepare(
            "SELECT ID, FACTURA_RELACIONADA, `ANY`, ENTITAT
             FROM inscripcions WHERE ID IN ($marks)"
        );
        $sourceWeb->execute($inscriptionIds);
        $selected = $sourceWeb->fetchAll(PDO::FETCH_ASSOC);
        if (count($selected) !== count($inscriptionIds)) {
            return self::review('SIF_ENROLLMENTS_NOT_FOUND_IN_WEB');
        }
        $groups = [];
        foreach ($selected as $row) {
            $group = $row['FACTURA_RELACIONADA'] ?? null;
            if (!is_numeric($group) || (int) $group < 1
                || (string)(int)$group !== (string)$group) {
                return self::review('WEB_GROUP_ABSENT_OR_AMBIGUOUS');
            }
            $groups[(int)$group] = true;
        }

        // For every SIF source group, load ALL WEB members to detect reused
        // group numbers across academic years/entities before offering a link.
        $groupIds = array_keys($groups);
        $groupMarks = implode(',', array_fill(0, count($groupIds), '?'));
        $allWeb = $web->prepare(
            "SELECT ID, FACTURA_RELACIONADA, `ANY`, ENTITAT
             FROM inscripcions WHERE FACTURA_RELACIONADA IN ($groupMarks) LIMIT 5001"
        );
        $allWeb->execute($groupIds);
        $allRows = $allWeb->fetchAll(PDO::FETCH_ASSOC);
        if (count($allRows) > 5000) return self::review('EXCESSIVE_GROUP_MEMBERSHIP');

        $webRows = array_map(static fn (array $row): array => [
            'id' => $row['ID'],
            'factura_relacionada' => $row['FACTURA_RELACIONADA'],
            'academic_year' => $row['ANY'],
            'entity' => $row['ENTITAT'],
        ], $allRows);
        $result = $this->planner->plan([
            'uuid_factura' => $uuid,
            'document_type' => $docType,
            'confirmed_in_sif' => true,
        ], $sifLinks, $webRows);
        $result['live_sif_verified'] = true;
        $result['cross_database_atomic_snapshot'] = false;
        return $result;
    }

    /** SELECT-only verification of the exact reviewed plan; never returns write authority. */
    public function previewHistorical(PDO $sif, PDO $web, array $plan): array
    {
        WebSifInvoiceBridgePlanner::assertHistoricalPlan($plan);
        $items = [];
        $qualified = true;
        foreach ($plan['cases'] as $case) {
            try {
                $this->previewHistoricalCase($sif, $web, $plan, $case);
                $items[] = ['status' => 'QUALIFIED', 'reason_codes' => []];
            } catch (\DomainException $error) {
                $qualified = false;
                $items[] = ['status' => 'REVIEW_REQUIRED', 'reason_codes' => [$error->getMessage()]];
            }
        }
        return ['status' => $qualified ? 'QUALIFIED' : 'REVIEW_REQUIRED',
            'ready_for_write' => false, 'payment_authorized' => false,
            'invoice_download_authorized' => false, 'case_count' => count($items), 'cases' => $items];
    }

    /**
     * Re-resolve the real claim, material, typed R lineage and full WEB context.
     * Called again by the canonical writer under its WEB group locks. Only
     * WEB reads use FOR UPDATE; SIF invoices and source graphs stay immutable.
     */
    public function previewHistoricalCase(PDO $sif, PDO $web, array $plan, array $case, bool $lockWeb = false): array
    {
        WebSifInvoiceBridgePlanner::assertHistoricalPlan($plan);
        $profile = WebSifInvoiceBridgePlanner::historicalCohort($plan['policy']);
        WebSifInvoiceBridgePlanner::assertHistoricalCase($case);
        $registered = array_values(array_filter($plan['cases'], static fn(array $row): bool =>
            $row['legacy_invoice_id'] === $case['legacy_invoice_id']));
        if (count($registered) !== 1 || $registered[0] !== $case) {
            throw new \DomainException('HISTORICAL_CASE_NOT_IN_PLAN');
        }
        $this->assertHistoricalTargets($sif, $web, $plan['targets']);
        $uuid = $case['uuid_factura'];
        $id = $case['legacy_invoice_id'];
        $claims = self::historicalRows($sif,
            "SELECT * FROM historical_invoice_legacy_coverage
             WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? LIMIT 2", [$id]);
        if (count($claims) !== 1 || strtolower((string) ($claims[0]['UUID_FACTURA'] ?? '')) !== $uuid) {
            throw new \DomainException('HISTORICAL_CLAIM_IDENTITY_CHANGED');
        }
        self::sameHistoricalRows([$case['expected_claim']], $claims, 'HISTORICAL_CLAIM_CHANGED');
        $invoices = self::historicalRows($sif, 'SELECT * FROM factura WHERE UUID_FACTURA=? LIMIT 2', [$uuid]);
        if (count($invoices) !== 1) throw new \DomainException('HISTORICAL_INVOICE_NOT_UNIQUE');
        $invoice = $invoices[0];
        if (($invoice['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
            || ($invoice['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
            || ($invoice['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO'
            || !in_array($invoice['TIPUS_FACTURA'] ?? null, ['F1','F2','R1','R3','R4'], true)
            || (($invoice['TIPUS_FACTURA'][0] === 'R' ? 'RECTIFICATIVA' : 'INVOICE') !== $case['document_type'])
            || (string) ($claims[0]['IDEMPOTENCY_KEY'] ?? '') !== (string) ($invoice['IDEMPOTENCY_KEY'] ?? '')) {
            throw new \DomainException('HISTORICAL_DOCUMENT_PROVENANCE_CHANGED');
        }
        self::sameHistoricalRows([$case['expected_invoice']], $invoices, 'HISTORICAL_INVOICE_CHANGED');
        $lines = self::historicalRows($sif,
            'SELECT * FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE,ID LIMIT 1001', [$uuid]);
        $relations = self::historicalRows($sif,
            'SELECT * FROM fact_rels WHERE UUID_FACTURA=? ORDER BY ID LIMIT 1001', [$uuid]);
        if (count($lines) > 1000 || count($relations) > 1000) {
            throw new \DomainException('HISTORICAL_MATERIAL_EXCESSIVE');
        }
        self::sameHistoricalRows($case['expected_lines'], $lines, 'HISTORICAL_LINES_CHANGED');
        self::sameHistoricalRows($case['expected_relations'], $relations, 'HISTORICAL_RELATIONS_CHANGED');
        $aliases = array_values(array_filter($relations, static fn(array $r): bool =>
            ($r['SOURCE_TYPE'] ?? null) === 'HISTORIC_WEB_FACTURES'));
        if (count($aliases) !== 1 || ($aliases[0]['RELATION_TYPE'] ?? null) !== 'HISTORIC_LINK'
            || (string) $aliases[0]['SOURCE_ID'] !== (string) $id
            || (string) $aliases[0]['FACTURA_RELACIONADA'] !== (string) $case['source_group']) {
            throw new \DomainException('HISTORICAL_SOURCE_ALIAS_CHANGED');
        }
        $rectifications = self::historicalRows($sif,
            'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? ORDER BY UUID_FACTURA_RECTIFICADA LIMIT 21', [$uuid]);
        self::sameHistoricalRows($case['expected_rectifications'], $rectifications, 'HISTORICAL_RECTIFICATION_CHANGED', true);
        $isR = $case['document_type'] === 'RECTIFICATIVA';
        if (($isR && ($rectifications === [] || count($rectifications) > 20))
            || (!$isR && ($rectifications !== [] || $case['expected_parent_claims'] !== []
                || $case['expected_parent_invoices'] !== [] || $case['expected_parent_relations'] !== []))) {
            throw new \DomainException('HISTORICAL_RECTIFICATION_SCOPE_CHANGED');
        }
        $parentClaims = $parentInvoices = $parentRelations = [];
        $sourceR = $case['normalized_payload']['rectification'] ?? null;
        $sourceParents = $isR ? ($sourceR['originals'] ?? [$sourceR]) : [];
        if (count($sourceParents) !== count($rectifications)) {
            throw new \DomainException('HISTORICAL_RECTIFICATION_SOURCE_CHANGED');
        }
        $targetPayload = $case['normalized_payload'];
        $targetParents = [];
        foreach ($rectifications as $row) {
            $parentUuid = strtolower((string) $row['UUID_FACTURA_RECTIFICADA']);
            $details = json_decode((string) ($row['DETAILS'] ?? ''), true, 16, JSON_THROW_ON_ERROR);
            $parentId = is_array($details) ? ($details['legacy_original_id'] ?? null) : null;
            $parents = array_values(array_filter($sourceParents, static fn($p): bool =>
                is_int($parentId) && is_array($p) && ($p['original_legacy_id'] ?? null) === $parentId));
            if (count($parents) !== 1 || !is_array($details)) {
                throw new \DomainException('HISTORICAL_RECTIFICATION_DETAILS_CHANGED');
            }
            $parent = $parents[0];
            $expectedDetails = ['historical_only' => true, 'legacy_rectification_id' => $id,
                'legacy_original_id' => $parent['original_legacy_id'],
                'review_reference_sha256' => $parent['review_reference_sha256']];
            ksort($details); ksort($expectedDetails);
            if ($details !== $expectedDetails || $row['MODE_RECTIFICACIO'] !== $parent['mode']
                || $row['MOTIU'] !== $parent['reason']) {
                throw new \DomainException('HISTORICAL_RECTIFICATION_DETAILS_CHANGED');
            }
            $pc = self::historicalRows($sif,
                "SELECT * FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? LIMIT 2",
                [$parent['original_legacy_id']]);
            $pi = self::historicalRows($sif, 'SELECT * FROM factura WHERE UUID_FACTURA=? LIMIT 2', [$parentUuid]);
            $pr = self::historicalRows($sif,
                "SELECT * FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='HISTORIC_WEB_FACTURES' LIMIT 2", [$parentUuid]);
            if (count($pc) !== 1 || count($pi) !== 1 || count($pr) !== 1
                || strtolower((string) $pc[0]['UUID_FACTURA']) !== $parentUuid
                || (string) $pr[0]['SOURCE_ID'] !== (string) $parent['original_legacy_id']
                || ($pr[0]['RELATION_TYPE'] ?? null) !== 'HISTORIC_LINK'
                || ($pi[0]['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
                || ($pi[0]['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
                || ($pi[0]['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO'
                || !in_array($pi[0]['TIPUS_SERIE']??null,['A','D'],true)
                || ($pc[0]['IDEMPOTENCY_KEY']??null)!==($pi[0]['IDEMPOTENCY_KEY']??null)
                || ($pi[0]['NUM_VISIBLE'] ?? null) !== $parent['original_num_visible']
                || ($pi[0]['EMISSOR_NIF'] ?? null) !== ($invoice['EMISSOR_NIF'] ?? null)) {
                throw new \DomainException('HISTORICAL_PARENT_IDENTITY_CHANGED');
            }
            if ($pi[0]['TIPUS_SERIE']==='D') {
                $decision='DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01';
                if (($parent['original_archive_decision']??null)!==$decision) {
                    throw new \DomainException('HISTORICAL_PARENT_ARCHIVE_APPROVAL_CHANGED');
                }
                $audit=self::historicalRows($sif,"SELECT UUID_EVENT FROM sif_audit_event
                    WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=?
                    AND ACTION='IMPORT_HISTORICAL_ALIAS' AND RESULT='SUCCEEDED'
                    AND REASON_CODE='APPROVED_LEGACY_ALIAS'
                    AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.decision'))=?
                    AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.uuid_factura'))=?
                    AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.num_visible'))=? LIMIT 2",
                    [$parentUuid,$decision,$parentUuid,$parent['original_num_visible']]);
                if (count($audit)!==1) throw new \DomainException('HISTORICAL_PARENT_ARCHIVE_APPROVAL_CHANGED');
            }
            array_push($parentClaims, ...$pc); array_push($parentInvoices, ...$pi); array_push($parentRelations, ...$pr);
            // Target identity is re-resolved through the actual unique claim.
            // Only this UUID may differ from the pinned source's prepared R.
            $targetParent=$parent; $targetParent['original_uuid_factura']=$parentUuid;
            $targetParents[]=$targetParent;
        }
        if ($isR) {
            usort($targetParents,static fn(array $a,array $b):int=>strcmp($a['original_uuid_factura'],$b['original_uuid_factura']));
            $targetPayload['rectification']=isset($sourceR['originals'])?['originals'=>$targetParents]:$targetParents[0];
            HistoricalRectificationEvidence::assertPrepared($targetPayload['rectification'],$id);
        }
        self::assertPersistedHistoricalMaterial($case,$invoice,$lines,$relations,$targetPayload);
        self::sameHistoricalRows($case['expected_parent_claims'], $parentClaims, 'HISTORICAL_PARENT_CLAIM_CHANGED');
        self::sameHistoricalRows($case['expected_parent_invoices'], $parentInvoices, 'HISTORICAL_PARENT_INVOICE_CHANGED');
        self::sameHistoricalRows($case['expected_parent_relations'], $parentRelations, 'HISTORICAL_PARENT_SOURCE_CHANGED');
        if ($profile['full_group_preservation'] ?? false) {
            if ($profile['resolved_shared_family_children'] ?? false) {
                // Resolve and verify the entire finite cohort before an edge
                // or group row may be excluded as another new document.
                $validatedChildren = self::assertHistoricalParentFamily($sif, $plan, $case, true);
                self::assertHistoricalPreservedForeignComponent($sif, $case, $validatedChildren);
                self::assertHistoricalSifGroupSnapshot($sif, $case, $validatedChildren);
            } else {
                self::assertHistoricalPreservedForeignComponent($sif, $case);
                $validatedChildren = self::assertHistoricalParentFamily($sif, $plan, $case);
            }
        }
        $members = self::historicalRows($web,
            'SELECT ID,FACTURA_RELACIONADA,`ANY`,MES,CURS,IDPAG,ENTITAT FROM inscripcions
             WHERE FACTURA_RELACIONADA=? ORDER BY ID LIMIT 5001' . ($lockWeb ? ' FOR UPDATE' : ''), [$case['source_group']]);
        $result = $this->planner->planHistoricalDocumentary($case, $members);
        if ($profile['full_group_preservation'] ?? false) {
            if ($profile['shared_group_children'] ?? false) {
                self::assertHistoricalSharedWebGroups($web, $plan, $case, $validatedChildren, $lockWeb);
            } else self::assertHistoricalPreservedWebGroups($web, $case, $lockWeb);
        } elseif ($profile['preserve_parent_web_links']) {
            // Lock and retain the original link, including its PENDING state.
            // The new rectification is a separate group/document pair.
            $parentLinks = self::historicalRows($web,
                'SELECT * FROM fact_rels WHERE FACTURA_RELACIONADA=? AND (SIF_UUID_FACTURA IS NULL OR LOWER(SIF_UUID_FACTURA)<>?) ORDER BY ID LIMIT 3'
                . ($lockWeb ? ' FOR UPDATE' : ''), [$case['source_group'], $uuid]);
            self::sameHistoricalRows($case['expected_parent_web_links'], $parentLinks, 'HISTORICAL_PARENT_WEB_LINK_CHANGED');
        }
        $links = self::historicalRows($web,
            'SELECT * FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA)=? ORDER BY ID' . ($lockWeb ? ' FOR UPDATE' : ''), [$uuid]);
        $canonical=$result['candidates'][0]['idempotency_key'];
        $legacy=hash('sha256','SIF|WEB|FACT_RELS|V1|'.$case['source_group'].'|'.$uuid);
        $collisions=self::historicalRows($web,
            'SELECT * FROM fact_rels WHERE IDEMPOTENCY_KEY IN (?,?)' . ($lockWeb ? ' FOR UPDATE' : ''), [$canonical,$legacy]);
        $result['link_action']=WebInvoiceRelationWriter::inspectHistoricalLink($case,$links,$collisions);
        $outbox=self::historicalRows($sif,
            'SELECT STATUS FROM web_invoice_relation_outbox WHERE UUID_FACTURA=? LIMIT 2',[$uuid]);
        if (count($outbox)>1 || ($outbox!==[] && (!in_array($outbox[0]['STATUS']??null,
                ['PENDING','IN_PROGRESS','RETRY','DONE'],true)
            || ($outbox[0]['STATUS']==='DONE' && $result['link_action']!=='REPLAY')))) {
            throw new \DomainException('HISTORICAL_OUTBOX_REQUIRES_REVIEW');
        }
        $result['live_sif_verified'] = true;
        $result['target_identity_verified'] = true;
        $result['cross_database_atomic_snapshot'] = false;
        return $result;
    }

    private function assertHistoricalTargets(PDO $sif, PDO $web, array $targets): void
    {
        foreach (['sif' => $sif, 'web' => $web] as $channel => $db) {
            if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
                throw new \RuntimeException('HISTORICAL_STRICT_PDO_REQUIRED');
            }
            $rows = self::historicalRows($db, 'SELECT DATABASE() AS database_name, @@server_uuid AS server_uuid', []);
            if ($channel === 'sif' && $db->inTransaction()) {
                throw new \RuntimeException('HISTORICAL_SIF_AUTOCOMMIT_REQUIRED');
            }
            if (count($rows) !== 1 || ($rows[0]['database_name'] ?? null) !== $targets[$channel]['database']
                || strtolower((string) ($rows[0]['server_uuid'] ?? '')) !== $targets[$channel]['server_uuid']) {
                throw new \DomainException('HISTORICAL_TARGET_IDENTITY_CHANGED');
            }
        }
    }

    /** Selected only by a finite policy with fixed source-snapshot digests. */
    private static function assertHistoricalPreservedForeignComponent(PDO $sif, array $case, ?array $validatedChildren = null): void
    {
        if (!is_string($case['uuid_factura'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $case['uuid_factura']) !== 1) {
            throw new \DomainException('HISTORICAL_FOREIGN_COMPONENT_IDENTITY_INVALID');
        }
        WebSifInvoiceBridgePlanner::assertHistoricalForeignSifComponent($case);
        $component = $case['preserved_foreign_sif_component'];
        $uuids = array_column($component['factura'], 'UUID_FACTURA');
        if ($uuids === []) return;
        if ($validatedChildren !== null && (count($validatedChildren) !== 33
            || count(array_unique($validatedChildren)) !== 33
            || !in_array($case['uuid_factura'], $validatedChildren, true)
            || array_intersect($uuids, $validatedChildren) !== [])) {
            throw new \DomainException('HISTORICAL_RESOLVED_CHILD_SCOPE_CHANGED');
        }
        $marks = implode(',', array_fill(0, count($uuids), '?'));
        foreach (WebSifInvoiceBridgePlanner::HISTORICAL_PRESERVED_SIF_TABLES as $table) {
            if ($table === 'factura_rectificacio') {
                if ($validatedChildren === null) {
                    $sql = "SELECT * FROM factura_rectificacio WHERE (UUID_FACTURA_RECTIFICATIVA IN ($marks)
                        OR UUID_FACTURA_RECTIFICADA IN ($marks)) AND UUID_FACTURA_RECTIFICATIVA<>? LIMIT 1001";
                    $parameters = [...$uuids, ...$uuids, $case['uuid_factura']];
                } else {
                    $childMarks = implode(',', array_fill(0, count($validatedChildren), '?'));
                    $sql = "SELECT * FROM factura_rectificacio WHERE (UUID_FACTURA_RECTIFICATIVA IN ($marks)
                        OR UUID_FACTURA_RECTIFICADA IN ($marks)) AND UUID_FACTURA_RECTIFICATIVA NOT IN ($childMarks) LIMIT 1001";
                    $parameters = [...$uuids, ...$uuids, ...$validatedChildren];
                }
            } else {
                $sql = "SELECT * FROM `$table` WHERE UUID_FACTURA IN ($marks) LIMIT 1001";
                $parameters = $uuids;
            }
            $actual = self::historicalRows($sif, $sql, $parameters);
            self::sameHistoricalRows($component[$table], $actual, 'HISTORICAL_FOREIGN_COMPONENT_CHANGED_' . strtoupper($table));
        }
    }

    /** Complete retained group rows; the caller validates the child separately. */
    private static function assertHistoricalPreservedWebGroups(PDO $web, array $case, bool $lockWeb): void
    {
        if (!is_string($case['uuid_factura'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $case['uuid_factura']) !== 1) {
            throw new \DomainException('HISTORICAL_DOCUMENT_ID_INVALID');
        }
        // The fixed aggregate also binds empty reviewed groups and NULL values.
        WebSifInvoiceBridgePlanner::historicalWebPreservationDigest([$case]);
        foreach ($case['full_WEB_preservation_groups'] as $group) {
            $actual = self::historicalRows($web,
                'SELECT * FROM fact_rels WHERE FACTURA_RELACIONADA=? AND (SIF_UUID_FACTURA IS NULL OR LOWER(SIF_UUID_FACTURA)<>?) ORDER BY ID LIMIT 5001'
                . ($lockWeb ? ' FOR UPDATE' : ''), [$group['source_group'], $case['uuid_factura']]);
            self::sameHistoricalRows($group['rows'], $actual, 'HISTORICAL_PRESERVED_WEB_GROUP_CHANGED');
        }
    }

    /** The caller first validates the complete finite plan and actual claims. */
    private static function assertHistoricalParentFamily(PDO $sif, array $validatedPlan, array $case, bool $reviewedEmptyOrdinaryFamily = false): array
    {
        WebSifInvoiceBridgePlanner::historicalParentFamilyDigest([$case]);
        $component = $case['preserved_foreign_sif_component'];
        $endpoints = array_values(array_unique([...array_column($case['expected_parent_invoices'], 'UUID_FACTURA'),
            ...array_column($component['factura'], 'UUID_FACTURA')]));
        $children = self::historicalActualChildScope($sif, $validatedPlan);
        if ($children === [] || count($children) !== count(array_unique($children))) {
            throw new \DomainException('HISTORICAL_PARENT_FAMILY_PROOF_REQUIRED');
        }
        foreach ([...$endpoints, ...$children] as $uuid) {
            if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
                throw new \DomainException('HISTORICAL_PARENT_FAMILY_PROOF_REQUIRED');
            }
        }
        if ($endpoints === []) {
            if (!$reviewedEmptyOrdinaryFamily || count($children) !== 33
                || ($case['document_type'] ?? null) !== 'INVOICE'
                || $case['expected_parent_family_edges'] !== []
                || $case['expected_parent_claims'] !== [] || $case['expected_parent_invoices'] !== []
                || $case['expected_parent_relations'] !== []
                || array_filter($component, static fn(array $rows): bool => $rows !== []) !== []) {
                throw new \DomainException('HISTORICAL_PARENT_FAMILY_PROOF_REQUIRED');
            }
            $childMarks = implode(',', array_fill(0, count($children), '?'));
            $foreignIncoming = self::historicalRows($sif,
                "SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=?
                    AND UUID_FACTURA_RECTIFICATIVA NOT IN ($childMarks) LIMIT 2",
                [$case['uuid_factura'], ...$children]);
            if ($foreignIncoming !== []) throw new \DomainException('HISTORICAL_EMPTY_PARENT_FAMILY_CHANGED');
            return $children;
        }
        $marks = implode(',', array_fill(0, count($endpoints), '?'));
        $childMarks = implode(',', array_fill(0, count($children), '?'));
        $actual = self::historicalRows($sif,
            "SELECT * FROM factura_rectificacio WHERE (UUID_FACTURA_RECTIFICATIVA IN ($marks)
                OR UUID_FACTURA_RECTIFICADA IN ($marks)) AND UUID_FACTURA_RECTIFICATIVA NOT IN ($childMarks) LIMIT 1001",
            [...$endpoints, ...$endpoints, ...$children]);
        self::sameHistoricalRows($case['expected_parent_family_edges'], $actual, 'HISTORICAL_PARENT_FAMILY_CHANGED');
        return $children;
    }

    /** Complete raw group rows, including reviewed absence, before new children. */
    private static function assertHistoricalSifGroupSnapshot(PDO $sif, array $case, array $validatedChildren): void
    {
        if (count($validatedChildren) !== 33 || count(array_unique($validatedChildren)) !== 33
            || !in_array($case['uuid_factura'], $validatedChildren, true)) {
            throw new \DomainException('HISTORICAL_RESOLVED_CHILD_SCOPE_CHANGED');
        }
        $expected = array_values(array_filter($case['preserved_foreign_sif_component']['fact_rels'],
            static fn(array $row): bool => (string) ($row['FACTURA_RELACIONADA'] ?? '') === (string) $case['source_group']));
        $actual = self::historicalRows($sif,
            'SELECT * FROM fact_rels WHERE FACTURA_RELACIONADA=? ORDER BY ID LIMIT 5001', [$case['source_group']]);
        $allowed = array_fill_keys($validatedChildren, true);
        $retained = array_values(array_filter($actual,
            static fn(array $row): bool => !isset($allowed[$row['UUID_FACTURA'] ?? ''])));
        self::sameHistoricalRows($expected, $retained, 'HISTORICAL_SIF_GROUP_SNAPSHOT_CHANGED');
    }

    /** Before excluding a sibling pair, verify its full actual SIF material. */
    private static function assertHistoricalChildScopeMaterial(PDO $sif, array $plan, array $children): void
    {
        $marks = implode(',', array_fill(0, count($children), '?'));
        $lineCount = $relationCount = 0;
        foreach ($plan['cases'] as $child) {
            $lineCount += count($child['normalized_payload']['lines']);
            $relationCount += count($child['normalized_payload']['relations']);
        }
        $headers = self::historicalRows($sif, "SELECT * FROM factura WHERE UUID_FACTURA IN ($marks) LIMIT " . (count($children) + 1), $children);
        $lines = self::historicalRows($sif, "SELECT * FROM factura_linia WHERE UUID_FACTURA IN ($marks) ORDER BY UUID_FACTURA,ORDRE,ID LIMIT " . ($lineCount + 1), $children);
        $relations = self::historicalRows($sif, "SELECT * FROM fact_rels WHERE UUID_FACTURA IN ($marks) ORDER BY UUID_FACTURA,ID LIMIT " . ($relationCount + 1), $children);
        $headByUuid = $linesByUuid = $relsByUuid = [];
        foreach ($headers as $header) {
            $uuid = $header['UUID_FACTURA'];
            if (isset($headByUuid[$uuid])) throw new \DomainException('HISTORICAL_CHILD_SCOPE_MATERIAL_CHANGED');
            $headByUuid[$uuid] = $header;
        }
        foreach ($lines as $line) $linesByUuid[$line['UUID_FACTURA']][] = $line;
        foreach ($relations as $relation) $relsByUuid[$relation['UUID_FACTURA']][] = $relation;
        if (count($headers) !== count($children)) throw new \DomainException('HISTORICAL_CHILD_SCOPE_MATERIAL_CHANGED');
        foreach ($plan['cases'] as $child) {
            $uuid = $child['uuid_factura']; $header = $headByUuid[$uuid] ?? [];
            $childLines = $linesByUuid[$uuid] ?? []; $childRelations = $relsByUuid[$uuid] ?? [];
            self::sameHistoricalRows([$child['expected_invoice']], [$header], 'HISTORICAL_CHILD_SCOPE_MATERIAL_CHANGED');
            self::sameHistoricalRows($child['expected_lines'], $childLines, 'HISTORICAL_CHILD_SCOPE_MATERIAL_CHANGED');
            self::sameHistoricalRows($child['expected_relations'], $childRelations, 'HISTORICAL_CHILD_SCOPE_MATERIAL_CHANGED');
            $source = $child['normalized_payload']; $target = $source;
            if (($source['series'] ?? null) === 'R') {
                $r = $source['rectification']; $parents = $r['originals'] ?? [$r]; $resolved = [];
                foreach ($parents as $parent) {
                    $matches = [];
                    foreach ($child['expected_rectifications'] as $edge) {
                        $details = json_decode($edge['DETAILS'], true, 16, JSON_THROW_ON_ERROR);
                        if (($details['legacy_original_id'] ?? null) === $parent['original_legacy_id']) $matches[] = $edge;
                    }
                    if (count($matches) !== 1) throw new \DomainException('HISTORICAL_CHILD_SCOPE_MATERIAL_CHANGED');
                    $parent['original_uuid_factura'] = $matches[0]['UUID_FACTURA_RECTIFICADA']; $resolved[] = $parent;
                }
                usort($resolved, static fn(array $a, array $b): int => strcmp($a['original_uuid_factura'], $b['original_uuid_factura']));
                $target['rectification'] = isset($r['originals']) ? ['originals' => $resolved] : $resolved[0];
            }
            if (($header['IDEMPOTENCY_KEY'] ?? null) !== ($source['idempotency_key'] ?? null)
                || ($header['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL' || ($header['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
                || ($header['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO') throw new \DomainException('HISTORICAL_CHILD_SCOPE_MATERIAL_CHANGED');
            self::assertPersistedHistoricalMaterial($child, $header, $childLines, $childRelations, $target);
        }
    }

    /** Preserve old rows while admitting only validated canonical sibling pairs. */
    private static function assertHistoricalSharedWebGroups(PDO $web, array $plan, array $case, array $children, bool $lockWeb): void
    {
        $allowed = array_fill_keys($children, true); $pairs = [];
        foreach ($plan['cases'] as $child) {
            if (!isset($allowed[$child['uuid_factura']])) throw new \DomainException('HISTORICAL_CHILD_SCOPE_CLAIM_CHANGED');
            $pairs[$child['source_group']][$child['uuid_factura']] = $child;
        }
        foreach ($case['full_WEB_preservation_groups'] as $group) {
            $rows = self::historicalRows($web, 'SELECT * FROM fact_rels WHERE FACTURA_RELACIONADA=? ORDER BY ID LIMIT 5001'
                . ($lockWeb ? ' FOR UPDATE' : ''), [$group['source_group']]);
            $retained = $newRows = [];
            foreach ($rows as $row) {
                $uuid = strtolower((string) ($row['SIF_UUID_FACTURA'] ?? ''));
                if (isset($pairs[$group['source_group']][$uuid])) $newRows[$uuid][] = $row;
                else $retained[] = $row;
            }
            foreach ($newRows as $uuid => $candidateRows) {
                $candidate = $pairs[$group['source_group']][$uuid]; $canonical = $candidate;
                $canonical['expected_web_link'] = null;
                WebInvoiceRelationWriter::inspectHistoricalLink($canonical, $candidateRows, []);
                WebInvoiceRelationWriter::inspectHistoricalLink($candidate, $candidateRows, []);
            }
            self::sameHistoricalRows($group['rows'], $retained, 'HISTORICAL_PRESERVED_WEB_GROUP_CHANGED');
        }
    }

    /** Exclusions come from unique live typed claims, never plan UUIDs alone. */
    private static function historicalActualChildScope(PDO $sif, array $validatedPlan): array
    {
        $cases = $validatedPlan['cases'] ?? null;
        if (!is_array($cases) || !array_is_list($cases) || $cases === []) throw new \DomainException('HISTORICAL_CHILD_SCOPE_CLAIM_CHANGED');
        $ids = array_column($cases, 'legacy_invoice_id');
        if (count($ids) !== count($cases) || count($ids) !== count(array_unique($ids))) throw new \DomainException('HISTORICAL_CHILD_SCOPE_CLAIM_CHANGED');
        foreach ($ids as $id) if (!is_int($id) || $id < 1) throw new \DomainException('HISTORICAL_CHILD_SCOPE_CLAIM_CHANGED');
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $claims = self::historicalRows($sif,
            "SELECT * FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
                AND SOURCE_ID IN ($marks) LIMIT " . (count($ids) + 1), $ids);
        if (count($claims) !== count($cases)) throw new \DomainException('HISTORICAL_CHILD_SCOPE_CLAIM_CHANGED');
        $byId = [];
        foreach ($claims as $claim) {
            $id = (string) ($claim['SOURCE_ID'] ?? '');
            if (isset($byId[$id]) || ($claim['SOURCE_TYPE'] ?? null) !== 'HISTORIC_WEB_FACTURES') throw new \DomainException('HISTORICAL_CHILD_SCOPE_CLAIM_CHANGED');
            $byId[$id] = $claim;
        }
        $children = [];
        foreach ($cases as $child) {
            $claim = $byId[(string) $child['legacy_invoice_id']] ?? null;
            if (!is_array($claim) || ($claim['UUID_FACTURA'] ?? null) !== ($child['uuid_factura'] ?? null)
                || !is_array($child['expected_claim'] ?? null)) throw new \DomainException('HISTORICAL_CHILD_SCOPE_CLAIM_CHANGED');
            self::sameHistoricalRows([$child['expected_claim']], [$claim], 'HISTORICAL_CHILD_SCOPE_CLAIM_CHANGED');
            $children[] = $claim['UUID_FACTURA'];
        }
        // A legitimate cohort UUID must not hide a later changed parent edge.
        // Bind all excluded children's complete reviewed edge rows as well.
        $expectedEdges = [];
        foreach ($cases as $child) {
            if (!is_array($child['expected_rectifications'] ?? null) || !array_is_list($child['expected_rectifications'])) {
                throw new \DomainException('HISTORICAL_CHILD_SCOPE_EDGE_CHANGED');
            }
            foreach ($child['expected_rectifications'] as $edge) {
                if (!is_array($edge) || ($edge['UUID_FACTURA_RECTIFICATIVA'] ?? null) !== $child['uuid_factura']) {
                    throw new \DomainException('HISTORICAL_CHILD_SCOPE_EDGE_CHANGED');
                }
                $expectedEdges[] = $edge;
            }
        }
        $actualEdges = self::historicalRows($sif,
            "SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA IN ($marks) LIMIT " . (count($expectedEdges) + 1), $children);
        self::sameHistoricalRows($expectedEdges, $actualEdges, 'HISTORICAL_CHILD_SCOPE_EDGE_CHANGED');
        $sourceEdges = self::historicalSourceChildEdges($sif, $cases);
        $projected = [];
        foreach ($actualEdges as $edge) {
            $projected[] = array_intersect_key($edge, array_flip(['UUID_FACTURA_RECTIFICATIVA',
                'UUID_FACTURA_RECTIFICADA', 'MODE_RECTIFICACIO', 'MOTIU', 'DETAILS']));
        }
        self::sameHistoricalRows($sourceEdges, $projected, 'HISTORICAL_CHILD_SCOPE_LINEAGE_CHANGED', true);
        self::assertHistoricalChildScopeMaterial($sif, $validatedPlan, $children);
        return $children;
    }

    /** Gov47's selected A parents: source lineage and live origins, no amounts. */
    private static function historicalSourceChildEdges(PDO $sif, array $cases, bool $allowReviewedArchivedD = false): array
    {
        $repository = new \Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository(new \Prisma\Sif\Domain\UuidGenerator());
        $hasher = new PayloadIdempotencyValidator();
        $specifications = $parentIds = [];
        foreach ($cases as $child) {
            $source = $child['normalized_payload'] ?? null;
            if (!is_array($source) || !is_string($child['normalized_material_sha256'] ?? null)
                || !hash_equals($child['normalized_material_sha256'], $hasher->calculateHash($repository->historicalMaterial($source)))) {
                throw new \DomainException('HISTORICAL_SOURCE_MATERIAL_HASH_CHANGED');
            }
            $parents = [];
            if (($source['series'] ?? null) === 'R') {
                $r = $source['rectification'] ?? null;
                try { HistoricalRectificationEvidence::assertPrepared($r, $child['legacy_invoice_id']); }
                catch (\Throwable $error) { throw new \DomainException('HISTORICAL_CHILD_SCOPE_LINEAGE_CHANGED', 0, $error); }
                $parents = $r['originals'] ?? [$r];
            }
            foreach ($parents as $parent) $parentIds[$parent['original_legacy_id']] = true;
            $specifications[] = [$child, $source, $parents];
        }
        if ($parentIds === []) return [];
        $ids = array_keys($parentIds); $marks = implode(',', array_fill(0, count($ids), '?'));
        $claims = self::historicalRows($sif,
            "SELECT * FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
                AND SOURCE_ID IN ($marks) LIMIT " . (count($ids) + 1), $ids);
        if (count($claims) !== count($ids)) throw new \DomainException('HISTORICAL_CHILD_SCOPE_LINEAGE_CHANGED');
        $parentsById = []; $parentClaimsById = []; $uuids = [];
        foreach ($claims as $claim) {
            $id = (string) ($claim['SOURCE_ID'] ?? ''); $uuid = $claim['UUID_FACTURA'] ?? null;
            if (isset($parentsById[$id]) || !is_string($uuid)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
                throw new \DomainException('HISTORICAL_CHILD_SCOPE_LINEAGE_CHANGED');
            }
            $parentsById[$id] = $uuid; $parentClaimsById[$id] = $claim; $uuids[$uuid] = true;
        }
        $parentUuids = array_keys($uuids); $uuidMarks = implode(',', array_fill(0, count($parentUuids), '?'));
        $headers = self::historicalRows($sif, "SELECT * FROM factura WHERE UUID_FACTURA IN ($uuidMarks) LIMIT " . (count($parentUuids) + 1), $parentUuids);
        $origins = self::historicalRows($sif,
            "SELECT * FROM fact_rels WHERE UUID_FACTURA IN ($uuidMarks) AND SOURCE_TYPE='HISTORIC_WEB_FACTURES'
                AND RELATION_TYPE='HISTORIC_LINK' LIMIT " . (count($parentUuids) + 1), $parentUuids);
        $headerByUuid = $originByUuid = [];
        foreach ($headers as $header) {
            $uuid = $header['UUID_FACTURA'] ?? '';
            if (isset($headerByUuid[$uuid])) throw new \DomainException('HISTORICAL_CHILD_SCOPE_LINEAGE_CHANGED');
            $headerByUuid[$uuid] = $header;
        }
        foreach ($origins as $origin) {
            $uuid = $origin['UUID_FACTURA'] ?? '';
            if (isset($originByUuid[$uuid])) throw new \DomainException('HISTORICAL_CHILD_SCOPE_LINEAGE_CHANGED');
            $originByUuid[$uuid] = $origin;
        }
        $expected = [];
        foreach ($specifications as [$child, $source, $parents]) foreach ($parents as $parent) {
            $id = (string) $parent['original_legacy_id']; $uuid = $parentsById[$id] ?? '';
            $header = $headerByUuid[$uuid] ?? []; $origin = $originByUuid[$uuid] ?? [];
            if (($header['NUM_VISIBLE'] ?? null) !== $parent['original_num_visible']
                || !in_array($header['TIPUS_SERIE'] ?? null, $allowReviewedArchivedD ? ['A','D'] : ['A'], true)
                || ($header['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL' || ($header['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
                || ($header['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO'
                || strtoupper(trim((string) ($header['EMISSOR_NIF'] ?? ''))) !== strtoupper(trim((string) ($source['issuer']['nif'] ?? '')))
                || (string) ($origin['SOURCE_ID'] ?? '') !== $id) throw new \DomainException('HISTORICAL_CHILD_SCOPE_LINEAGE_CHANGED');
            if ($allowReviewedArchivedD
                && ($parentClaimsById[$id]['IDEMPOTENCY_KEY'] ?? null) !== ($header['IDEMPOTENCY_KEY'] ?? null)) {
                throw new \DomainException('HISTORICAL_PARENT_CLAIM_CHANGED');
            }
            if (($header['TIPUS_SERIE'] ?? null) === 'D') {
                $decision = 'DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01';
                if (($parent['original_archive_decision'] ?? null) !== $decision) {
                    throw new \DomainException('HISTORICAL_PARENT_ARCHIVE_APPROVAL_CHANGED');
                }
                $audit = self::historicalRows($sif, "SELECT UUID_EVENT FROM sif_audit_event
                    WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND ACTION='IMPORT_HISTORICAL_ALIAS'
                    AND RESULT='SUCCEEDED' AND REASON_CODE='APPROVED_LEGACY_ALIAS'
                    AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.decision'))=?
                    AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.uuid_factura'))=?
                    AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.num_visible'))=? LIMIT 2",
                    [$uuid,$decision,$uuid,$parent['original_num_visible']]);
                if (count($audit) !== 1) throw new \DomainException('HISTORICAL_PARENT_ARCHIVE_APPROVAL_CHANGED');
            }
            $expected[] = ['UUID_FACTURA_RECTIFICATIVA' => $child['uuid_factura'], 'UUID_FACTURA_RECTIFICADA' => $uuid,
                'MODE_RECTIFICACIO' => $parent['mode'], 'MOTIU' => $parent['reason'], 'DETAILS' => json_encode([
                    'historical_only' => true, 'legacy_rectification_id' => $child['legacy_invoice_id'],
                    'legacy_original_id' => $parent['original_legacy_id'], 'review_reference_sha256' => $parent['review_reference_sha256'],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)];
        }
        return $expected;
    }

    private static function historicalRows(PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || $stmt->execute($params) !== true
            || $stmt->errorCode() !== '00000') {
            throw new \RuntimeException('HISTORICAL_READ_FAILED');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || $stmt->errorCode() !== '00000') throw new \RuntimeException('HISTORICAL_READ_FAILED');
        return $rows;
    }

    /** Exact frozen snapshot, accepting only SQL integer/string representation differences. */
    private static function sameHistoricalRows(array $expected, array $actual, string $code, bool $jsonDetails = false): void
    {
        if (count($expected) !== count($actual)) throw new \DomainException($code);
        $normalize = static function(array $rows) use ($jsonDetails, $code): array {
            $result = [];
            foreach ($rows as $row) {
                if (!is_array($row)) throw new \DomainException($code);
                foreach ($row as $key => $value) {
                    if ($jsonDetails && $key === 'DETAILS') {
                        if (!is_string($value)) throw new \DomainException($code);
                        $value = json_decode($value, true, 16, JSON_THROW_ON_ERROR);
                        if (!is_array($value)) throw new \DomainException($code);
                        ksort($value);
                        $row[$key] = $value;
                    } elseif ($value !== null && (is_int($value) || is_string($value))) {
                        $row[$key] = (string) $value;
                    } elseif ($value !== null) throw new \DomainException($code);
                }
                ksort($row);
                $result[] = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            }
            sort($result, SORT_STRING);
            return $result;
        };
        if ($normalize($expected) !== $normalize($actual)) throw new \DomainException($code);
    }

    /** Only actual claim-resolved parent UUIDs may differ in target R material. */
    private static function assertHistoricalTargetMaterialSource(array $source,array $target): void
    {
        $expected=$source;
        if (($source['series']??null)==='R') {
            $sourceR=$source['rectification']??null;
            $targetR=$target['rectification']??null;
            if (!is_array($sourceR)||!is_array($targetR)) throw new \DomainException('HISTORICAL_TARGET_MATERIAL_NOT_SOURCE_BOUND');
            $parents=$sourceR['originals']??[$sourceR];
            $targets=$targetR['originals']??[$targetR];
            $mapped=[];
            if (count($parents)!==count($targets)) throw new \DomainException('HISTORICAL_TARGET_MATERIAL_NOT_SOURCE_BOUND');
            foreach ($parents as $parent) {
                $matches=array_values(array_filter($targets,static fn($row):bool=>is_array($row)
                    && ($row['original_legacy_id']??null)===($parent['original_legacy_id']??null)));
                if (count($matches)!==1 || !is_string($matches[0]['original_uuid_factura']??null)
                    || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$matches[0]['original_uuid_factura'])!==1) {
                    throw new \DomainException('HISTORICAL_TARGET_MATERIAL_NOT_SOURCE_BOUND');
                }
                $parent['original_uuid_factura']=$matches[0]['original_uuid_factura'];
                if ($parent!==$matches[0]) throw new \DomainException('HISTORICAL_TARGET_MATERIAL_NOT_SOURCE_BOUND');
                $mapped[]=$parent;
            }
            usort($mapped,static fn(array $a,array $b):int=>strcmp($a['original_uuid_factura'],$b['original_uuid_factura']));
            $expected['rectification']=isset($sourceR['originals'])?['originals'=>$mapped]:$mapped[0];
        }
        if ($expected!==$target) throw new \DomainException('HISTORICAL_TARGET_MATERIAL_NOT_SOURCE_BOUND');
    }

    /** Uses the UC011 repository's actual material normalization, without importing. */
    private static function assertPersistedHistoricalMaterial(array $case, array $invoice, array $lines, array $relations, ?array $targetPayload = null): void
    {
        $source = $case['normalized_payload'];
        $repository = new \Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository(new \Prisma\Sif\Domain\UuidGenerator());
        $hasher = new PayloadIdempotencyValidator();
        if (!hash_equals($case['normalized_material_sha256'], $hasher->calculateHash($repository->historicalMaterial($source)))) {
            throw new \DomainException('HISTORICAL_SOURCE_MATERIAL_HASH_CHANGED');
        }
        $targetPayload ??= $source;
        self::assertHistoricalTargetMaterialSource($source,$targetPayload);
        $targetHash=$hasher->calculateHash($repository->historicalMaterial($targetPayload));
        if (!hash_equals($targetHash,(string)($invoice['IDEMPOTENCY_PAYLOAD_HASH']??''))) {
            throw new \DomainException('HISTORICAL_SOURCE_MATERIAL_HASH_CHANGED');
        }
        $material = $repository->historicalMaterial($targetPayload);
        $persisted = $targetPayload;
        $header = ['num_visible'=>'NUM_VISIBLE','series'=>'TIPUS_SERIE','year'=>'ANY_FACT','num_seq'=>'NUM_SEQ',
            'type'=>'TIPUS_FACTURA','issue_date'=>'DATA_EMISSIO','operation_date'=>'DATA_OPERACIO',
            'payment_date'=>'DATA_PAGAMENT','payment_status'=>'ESTAT_COBRAMENT','legacy_e_fact'=>'E_FACT',
            'emesa_abans_cobrament'=>'EMESA_ABANS_COBRAMENT','invoice_status'=>'ESTAT_FACTURA',
            'aeat_status'=>'ESTAT_AEAT','operation_description'=>'DESCRIPCIO_OPERACIO'];
        foreach ($header as $key=>$column) {
            if (!array_key_exists($column,$invoice)) throw new \DomainException('HISTORICAL_HEADER_INCOMPLETE');
            $persisted[$key] = in_array($key,['year','num_seq','legacy_e_fact','emesa_abans_cobrament'],true)
                ? (int)$invoice[$column] : $invoice[$column];
        }
        $persisted['issuer'] = ['nif'=>$invoice['EMISSOR_NIF'],'name'=>$invoice['EMISSOR_NOM']];
        foreach (['name'=>'BILLING_NOM_RAO','nif'=>'BILLING_NIF_CIF','address'=>'BILLING_ADRECA','cp'=>'BILLING_CP',
            'city'=>'BILLING_POBLACIO','province'=>'BILLING_PROVINCIA','country'=>'BILLING_PAIS','email'=>'BILLING_EMAIL'] as $key=>$column) {
            $persisted['billing'][$key]=$invoice[$column];
        }
        $fiscal = ['import_base'=>'IMPORT_BASE','discount'=>'DESC_IMPORT','taxable_base'=>'BASE_IMPOSABLE',
            'iva_regim'=>'IVA_REGIM','iva_pct'=>'IVA_PCT','iva_import'=>'IVA_IMPORT',
            'inversion_subjecte_passiu'=>'INVERSIO_SUBJECTE_PASSIU','exemption_reason'=>'CAUSA_EXEMPCIO_NO_SUBJECTA',
            'rec_equivalence_pct'=>'RECARREC_EQUIVALENCIA_PCT','rec_equivalence_import'=>'RECARREC_EQUIVALENCIA_IMPORT','total'=>'TOTAL'];
        foreach ($fiscal as $key=>$column) $persisted['totals'][$key] = $key==='inversion_subjecte_passiu' ? (int)$invoice[$column] : $invoice[$column];
        $persisted['lines']=[];
        foreach ($lines as $row) {
            $line=[];
            foreach ($fiscal as $key=>$column) {
                $lineKey=$key==='discount'?'discount_amount':$key;
                $line[$lineKey]=$key==='inversion_subjecte_passiu'?(int)$row[$column]:$row[$column];
            }
            foreach (['concept'=>'CONCEPTE','detail'=>'DETALL','quantity'=>'QUANTITAT','unit_price'=>'PREU_UNITARI',
                'discount_origin'=>'DESC_ORIGEN','discount_mode'=>'DESC_MODE','discount_id'=>'DESC_ID',
                'discount_code'=>'DESC_CODI_PROMO','discount_pct'=>'DESC_PCT','discount_text'=>'DESC_TEXT_VISIBLE',
                'discount_internal_reason'=>'DESC_MOTIU_INTERN','source_type'=>'SOURCE_TYPE','source_id'=>'SOURCE_ID'] as $key=>$column) {
                $line[$key]=$row[$column];
            }
            // Preserve the owner's scalar identity types for source/discount IDs.
            foreach (['discount_id','source_id'] as $key) if (is_int($material['lines'][count($persisted['lines'])][$key]??null)) $line[$key]=(int)$line[$key];
            $persisted['lines'][]=$line;
        }
        $persisted['relations']=[];
        foreach ($relations as $row) {
            $rel=[];
            foreach (['factura_relacionada'=>'FACTURA_RELACIONADA','source_type'=>'SOURCE_TYPE','source_id'=>'SOURCE_ID',
                'relation_type'=>'RELATION_TYPE','idpag'=>'IDPAG','ds_order'=>'DS_ORDER','visible_alumne'=>'VISIBLE_ALUMNE'] as $key=>$column) $rel[$key]=$row[$column];
            foreach (['factura_relacionada','source_id','idpag','visible_alumne'] as $key) {
                if ($rel[$key]!==null && preg_match('/^-?[0-9]+$/D',(string)$rel[$key])===1) $rel[$key]=(int)$rel[$key];
            }
            $persisted['relations'][]=$rel;
        }
        if (!hash_equals($targetHash, $hasher->calculateHash($repository->historicalMaterial($persisted)))) {
            throw new \DomainException('HISTORICAL_PERSISTED_MATERIAL_CHANGED');
        }
    }

    private static function review(string $reason): array
    {
        return [
            'status' => 'REVIEW_REQUIRED',
            'ready_for_write' => false,
            'payment_authorized' => false,
            'invoice_download_authorized' => false,
            'reason_codes' => [$reason],
            'candidates' => [],
            'live_sif_verified' => false,
            'cross_database_atomic_snapshot' => false,
        ];
    }
}
