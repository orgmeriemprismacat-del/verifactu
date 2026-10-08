<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class HistoricalInvoiceInventoryService
{
    public function inventory(
        \PDO $sifDb,
        \PDO $legacyDb,
        ?int $legacyInvoiceId = null,
        ?PrivateDocumentStore $documentStore = null,
        ?array $materialEvidence = null
    ): array {
        if ($legacyInvoiceId !== null && $legacyInvoiceId <= 0) {
            throw SifException::validation('Invalid historical invoice legacy ID');
        }

        $sql = 'SELECT id, factura_relacionada, TIPUS, any, ordre, num, data, data_pagament,
                       generada, rao, cif, adreca, cp, poblacio, concepte1, concepte2,
                       import, entitat, forma_pagament, curs, hores, observacions, E_FACT
                FROM factures';
        $params = [];
        if ($legacyInvoiceId !== null) {
            $sql .= ' WHERE id = ?';
            $params[] = $legacyInvoiceId;
        }
        $sql .= ' ORDER BY id';

        $stmt = $legacyDb->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = $this->assess(
                $sifDb,
                $row,
                $documentStore,
                $materialEvidence
            );
        }

        $summary = [
            'total' => count($items),
            'imported_match' => 0,
            'not_imported' => 0,
            'mismatch' => 0,
            'ambiguous' => 0,
            'invalid_legacy' => 0,
            'documents_total' => 0,
            'documents_verified' => 0,
            'documents_unverified' => 0,
            'document_evidence_missing' => 0,
            'blocking' => 0,
        ];

        foreach ($items as $item) {
            $status = (string) ($item['status'] ?? '');
            if ($status === 'IMPORTED_MATCH') {
                $summary['imported_match']++;
            } elseif ($status === 'NOT_IMPORTED') {
                $summary['not_imported']++;
            } elseif ($status === 'IMPORTED_MISMATCH') {
                $summary['mismatch']++;
                $summary['blocking']++;
            } elseif ($status === 'AMBIGUOUS_SIF_MATCH') {
                $summary['ambiguous']++;
                $summary['blocking']++;
            } elseif ($status === 'INVALID_LEGACY_INVOICE') {
                $summary['invalid_legacy']++;
                $summary['blocking']++;
            }

            if (($item['document_evidence'] ?? '') === 'LEGACY_RENDERED_NO_SIF_DOCUMENT') {
                $summary['document_evidence_missing']++;
                $summary['blocking']++;
            }

            foreach ((array) ($item['documents'] ?? []) as $document) {
                $summary['documents_total']++;
                if (($document['verification'] ?? '') === 'VERIFIED') {
                    $summary['documents_verified']++;
                } else {
                    $summary['documents_unverified']++;
                }
            }
        }

        $operationallyReconciled = $summary['blocking'] === 0
            && $summary['not_imported'] === 0
            && $summary['documents_unverified'] === 0;
        $materiallyReconciled = $items !== []
            && array_reduce(
                $items,
                static fn (bool $carry, array $item): bool =>
                    $carry && (($item['materially_reconciled'] ?? false) === true),
                true
            );

        return [
            'ok' => true,
            'read_only' => true,
            'document_verification_enabled' => $documentStore !== null,
            'material_evidence_enabled' => is_array($materialEvidence),
            'material_evidence_hash' => is_array($materialEvidence)
                ? ($materialEvidence['evidence_hash'] ?? null)
                : null,
            'operationally_reconciled' => $operationallyReconciled,
            'materially_reconciled' => $materiallyReconciled,
            'fully_reconciled' => $operationallyReconciled && $materiallyReconciled,
            'summary' => $summary,
            'groups' => $this->aggregateByYearSeries($items),
            'items' => $items,
        ];
    }

    private function assess(
        \PDO $sifDb,
        array $legacy,
        ?PrivateDocumentStore $documentStore,
        ?array $materialEvidence
    ): array {
        $legacyId = $this->positiveInt($legacy['id'] ?? null);
        $numVisible = trim((string) ($legacy['num'] ?? ''));
        $issueDate = trim((string) ($legacy['data'] ?? ''));
        $billingNif = strtoupper(trim((string) ($legacy['cif'] ?? '')));
        $billingName = trim((string) ($legacy['rao'] ?? ''));
        $billingAddress = trim((string) ($legacy['adreca'] ?? ''));
        $billingCp = trim((string) ($legacy['cp'] ?? ''));
        $billingCity = trim((string) ($legacy['poblacio'] ?? ''));
        $paymentDate = $this->dateOrNull($legacy['data_pagament'] ?? null);
        $total = $this->moneyOrNull($legacy['import'] ?? null);
        $relation = $this->nullablePositiveInt($legacy['factura_relacionada'] ?? null);
        $number = $this->numberIdentity($numVisible, $legacy['any'] ?? null, $legacy['ordre'] ?? null);
        $legacySeriesHint = strtoupper(trim((string) ($legacy['TIPUS'] ?? $legacy['tipus'] ?? '')));
        $legacyEFact = $this->binaryFlagOrNull($legacy['E_FACT'] ?? null);
        $legacyMaterialHash = $this->legacyMaterialHash($legacy);

        $base = [
            'legacy_id' => $legacyId,
            'num_visible' => $numVisible,
            'year' => $number['year'],
            'series' => $number['series'],
            'num_seq' => $number['num_seq'],
            'legacy_series_hint' => $legacySeriesHint === '' ? null : $legacySeriesHint,
            'issue_date' => $issueDate,
            'payment_date' => $paymentDate,
            'billing_nif_fingerprint' => $billingNif === '' ? null : hash('sha256', $billingNif),
            'billing_name_fingerprint' => $billingName === '' ? null : hash('sha256', $billingName),
            'billing_address_fingerprint' => $billingAddress === '' ? null : hash('sha256', $billingAddress),
            'billing_cp_fingerprint' => $billingCp === '' ? null : hash('sha256', $billingCp),
            'billing_city_fingerprint' => $billingCity === '' ? null : hash('sha256', $billingCity),
            'total' => $total,
            'factura_relacionada' => $relation,
            'legacy_e_fact' => $legacyEFact,
            'legacy_document_generated' => trim((string) ($legacy['generada'] ?? '')) !== '',
            'legacy_material_hash' => $legacyMaterialHash,
            'unreconciled_source_fields' => $this->unreconciledSourceFields($legacy),
        ];

        if ($legacyId <= 0
            || $numVisible === ''
            || $issueDate === ''
            || $billingNif === ''
            || $total === null
        ) {
            return $base + [
                'status' => 'INVALID_LEGACY_INVOICE',
                'reason' => 'Legacy invoice is missing identity, date, billing NIF or amount.',
                'documents' => [],
            ];
        }

        if (($legacy['E_FACT'] ?? null) !== null
            && ($legacy['E_FACT'] ?? '') !== ''
            && $legacyEFact === null
        ) {
            return $base + [
                'status' => 'INVALID_LEGACY_INVOICE',
                'reason' => 'Legacy invoice E_FACT is not a valid 0/1 flag.',
                'documents' => [],
            ];
        }

        if ($legacySeriesHint !== '' && !in_array($legacySeriesHint, ['A', 'R'], true)) {
            return $base + [
                'status' => 'INVALID_LEGACY_INVOICE',
                'reason' => 'Legacy invoice TIPUS is not a supported A/R series.',
                'documents' => [],
            ];
        }

        if ($legacySeriesHint !== ''
            && $number['series'] !== null
            && $legacySeriesHint !== $number['series']
        ) {
            return $base + [
                'status' => 'INVALID_LEGACY_INVOICE',
                'reason' => 'Legacy invoice TIPUS does not match NUM series.',
                'documents' => [],
            ];
        }

        if ($number['series'] === 'R' && $relation === null) {
            return $base + [
                'status' => 'INVALID_LEGACY_INVOICE',
                'reason' => 'Legacy rectifying invoice is missing factura_relacionada lineage.',
                'documents' => [],
            ];
        }

        $matches = $this->sifMatches($sifDb, $legacyId);
        if ($matches === []) {
            return $base + [
                'status' => 'NOT_IMPORTED',
                'documents' => [],
            ];
        }

        if (count($matches) !== 1) {
            return $base + [
                'status' => 'AMBIGUOUS_SIF_MATCH',
                'match_count' => count($matches),
                'documents' => [],
            ];
        }

        $invoice = $matches[0];
        $differences = [];

        $this->compare(
            $differences,
            'identity',
            'num_visible',
            $numVisible,
            trim((string) ($invoice['NUM_VISIBLE'] ?? ''))
        );
        $this->compare(
            $differences,
            'identity',
            'series',
            $number['series'],
            trim((string) ($invoice['TIPUS_SERIE'] ?? ''))
        );
        $this->compare(
            $differences,
            'identity',
            'year',
            $number['year'],
            isset($invoice['ANY_FACT']) ? (int) $invoice['ANY_FACT'] : null
        );
        $this->compare(
            $differences,
            'identity',
            'num_seq',
            $number['num_seq'],
            isset($invoice['NUM_SEQ']) ? (int) $invoice['NUM_SEQ'] : null
        );
        $this->compare(
            $differences,
            'identity',
            'issue_date',
            substr($issueDate, 0, 10),
            substr((string) ($invoice['DATA_EMISSIO'] ?? ''), 0, 10)
        );

        $this->compareSensitive(
            $differences,
            'recipient',
            'billing_nif',
            $billingNif,
            strtoupper(trim((string) ($invoice['BILLING_NIF_CIF'] ?? '')))
        );
        if ($billingName !== '') {
            $this->compareSensitive(
                $differences,
                'recipient',
                'billing_name',
                $billingName,
                trim((string) ($invoice['BILLING_NOM_RAO'] ?? ''))
            );
        }
        if ($billingAddress !== '') {
            $this->compareSensitive(
                $differences,
                'recipient',
                'billing_address',
                $billingAddress,
                trim((string) ($invoice['BILLING_ADRECA'] ?? ''))
            );
        }
        if ($billingCp !== '') {
            $this->compareSensitive(
                $differences,
                'recipient',
                'billing_cp',
                $billingCp,
                trim((string) ($invoice['BILLING_CP'] ?? ''))
            );
        }
        if ($billingCity !== '') {
            $this->compareSensitive(
                $differences,
                'recipient',
                'billing_city',
                $billingCity,
                trim((string) ($invoice['BILLING_POBLACIO'] ?? ''))
            );
        }

        $this->compare(
            $differences,
            'economic',
            'total',
            $total,
            $this->moneyOrNull($invoice['TOTAL'] ?? null)
        );
        if ($paymentDate !== null || $this->dateOrNull($invoice['DATA_PAGAMENT'] ?? null) !== null) {
            $this->compare(
                $differences,
                'economic',
                'payment_date',
                $paymentDate,
                $this->dateOrNull($invoice['DATA_PAGAMENT'] ?? null)
            );
        }

        $this->compare(
            $differences,
            'governance',
            'invoice_status',
            'HISTORICAL',
            strtoupper(trim((string) ($invoice['ESTAT_FACTURA'] ?? '')))
        );
        $this->compare(
            $differences,
            'governance',
            'aeat_status',
            'NO_VERIFACTU',
            strtoupper(trim((string) ($invoice['ESTAT_AEAT'] ?? '')))
        );

        if ($legacyEFact !== null) {
            $this->compare(
                $differences,
                'relations',
                'legacy_e_fact',
                $legacyEFact,
                (int) ($invoice['E_FACT'] ?? 0)
            );
            $this->compare(
                $differences,
                'relations',
                'emesa_abans_cobrament',
                $legacyEFact,
                (int) ($invoice['EMESA_ABANS_COBRAMENT'] ?? 0)
            );
        }

        $sifRelation = $this->nullablePositiveInt($invoice['FACTURA_RELACIONADA'] ?? null);
        if ($relation !== null || $sifRelation !== null) {
            $this->compare(
                $differences,
                'relations',
                'factura_relacionada',
                $relation,
                $sifRelation
            );
        }

        $legacyClaim = $this->legacyCoverageClaim($sifDb, $legacyId);
        $claimOwned = $legacyClaim !== null
            && (string) ($legacyClaim['UUID_FACTURA'] ?? '') === (string) $invoice['UUID_FACTURA'];
        $this->compare(
            $differences,
            'relations',
            'legacy_origin_claim',
            true,
            $claimOwned
        );

        $documents = $this->documents(
            $sifDb,
            (string) $invoice['UUID_FACTURA'],
            $documentStore
        );
        $legacyRendered = (bool) $base['legacy_document_generated'];
        $documentEvidence = $documents === []
            ? ($legacyRendered
                ? 'LEGACY_RENDERED_NO_SIF_DOCUMENT'
                : 'NO_LEGACY_RENDER_EVIDENCE')
            : 'SIF_DOCUMENT_METADATA_PRESENT';

        $documentStatus = $this->documentReconciliationStatus(
            $documents,
            $legacyRendered,
            $documentStore !== null
        );
        $sifMaterialHash = $this->sifMaterialHash(
            $sifDb,
            (string) $invoice['UUID_FACTURA']
        );
        $materialEvidenceAssessment = $this->materialEvidenceAssessment(
            $materialEvidence,
            $legacyId,
            $numVisible,
            (string) $invoice['UUID_FACTURA'],
            $legacyMaterialHash,
            $sifMaterialHash,
            $documents
        );

        $fiscalReconciliation = $materialEvidenceAssessment['valid']
            ? [
                'status' => 'MATCH',
                'evidence_hash' => $materialEvidenceAssessment['evidence_hash'],
                'source_document_hash' => $materialEvidenceAssessment['source_document_hash'],
            ]
            : [
                'status' => $materialEvidenceAssessment['status'] ?? 'NOT_PROVABLE_FROM_LEGACY_FACTURES',
                'reason' => $materialEvidenceAssessment['reason']
                    ?? 'Legacy factures does not expose complete VAT/regime/exemption/recargo evidence.',
            ];

        $sourceMaterialReconciliation = $materialEvidenceAssessment['valid']
            ? [
                'status' => 'MATCH',
                'evidence_hash' => $materialEvidenceAssessment['evidence_hash'],
                'review_reference_hash' => $materialEvidenceAssessment['review_reference_hash'],
            ]
            : [
                'status' => $base['unreconciled_source_fields'] === []
                    ? 'COVERED'
                    : ($materialEvidenceAssessment['status'] ?? 'INCOMPLETE'),
                'unreconciled_fields' => $base['unreconciled_source_fields'],
                'reason' => $materialEvidenceAssessment['reason'] ?? null,
            ];

        $reconciliation = [
            'identity' => ['status' => $this->dimensionStatus($differences, 'identity')],
            'recipient' => ['status' => $this->dimensionStatus($differences, 'recipient')],
            'economic' => ['status' => $this->dimensionStatus($differences, 'economic')],
            'relations' => ['status' => $this->dimensionStatus($differences, 'relations')],
            'governance' => ['status' => $this->dimensionStatus($differences, 'governance')],
            'documents' => ['status' => $documentStatus],
            'fiscal' => $fiscalReconciliation,
            'source_material' => $sourceMaterialReconciliation,
        ];
        $materiallyReconciled = $this->materiallyReconciled($reconciliation);

        return $base + [
            'status' => $differences === [] ? 'IMPORTED_MATCH' : 'IMPORTED_MISMATCH',
            'uuid_factura' => (string) $invoice['UUID_FACTURA'],
            'sif_material_hash' => $sifMaterialHash,
            'differences' => $differences,
            'reconciliation' => $reconciliation,
            'materially_reconciled' => $materiallyReconciled,
            'material_evidence' => $materialEvidenceAssessment['public'],
            'document_evidence' => $documentEvidence,
            'documents' => $documents,
        ];
    }

    private function sifMatches(\PDO $db, int $legacyId): array
    {
        $stmt = $db->prepare(
            "SELECT DISTINCT
                    f.UUID_FACTURA, f.NUM_VISIBLE, f.TIPUS_SERIE, f.ANY_FACT, f.NUM_SEQ,
                    f.DATA_EMISSIO, f.DATA_PAGAMENT,
                    f.BILLING_NOM_RAO, f.BILLING_NIF_CIF, f.BILLING_ADRECA,
                    f.BILLING_CP, f.BILLING_POBLACIO,
                    f.TOTAL, f.ESTAT_FACTURA, f.ESTAT_AEAT,
                    f.E_FACT, f.EMESA_ABANS_COBRAMENT, fr.FACTURA_RELACIONADA
             FROM fact_rels fr
             INNER JOIN factura f ON f.UUID_FACTURA = fr.UUID_FACTURA
             WHERE fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
               AND fr.SOURCE_ID = ?
             ORDER BY f.UUID_FACTURA"
        );
        $stmt->execute([$legacyId]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function documents(
        \PDO $db,
        string $uuidFactura,
        ?PrivateDocumentStore $documentStore
    ): array {
        $stmt = $db->prepare(
            'SELECT ID, TIPUS, PATH_FITXER, STORAGE_REF, HASH_FITXER, ESTAT
             FROM factura_documents
             WHERE UUID_FACTURA = ?
             ORDER BY ID'
        );
        $stmt->execute([$uuidFactura]);

        $documents = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $path = (string) ($row['PATH_FITXER'] ?? '');
            $storageRef = trim((string) ($row['STORAGE_REF'] ?? ''));
            $verificationPath = $storageRef !== '' ? $storageRef : $path;
            $hash = strtolower(trim((string) ($row['HASH_FITXER'] ?? '')));
            $assessment = [
                'id' => (int) ($row['ID'] ?? 0),
                'type' => strtoupper(trim((string) ($row['TIPUS'] ?? ''))),
                'status' => strtoupper(trim((string) ($row['ESTAT'] ?? ''))),
                'hash' => $hash,
                'path_hash' => hash('sha256', $path),
                'storage_ref_hash' => $storageRef === '' ? null : hash('sha256', $storageRef),
                'private_storage' => $storageRef !== '',
                'verification' => $documentStore === null ? 'NOT_CHECKED' : 'UNVERIFIED',
            ];

            if ($documentStore !== null) {
                try {
                    $bytes = $documentStore->readVerified($verificationPath, $hash);
                    $assessment['verification'] = 'VERIFIED';
                    $assessment['size_bytes'] = strlen($bytes);
                } catch (\Throwable $exception) {
                    $assessment['verification'] = match ((int) $exception->getCode()) {
                        403 => 'PATH_OUTSIDE_STORAGE',
                        409 => 'HASH_MISMATCH',
                        default => 'UNAVAILABLE',
                    };
                }
            }

            $documents[] = $assessment;
        }

        return $documents;
    }

    private function materialEvidenceAssessment(
        ?array $materialEvidence,
        int $legacyId,
        string $numVisible,
        string $uuidFactura,
        string $legacyMaterialHash,
        string $sifMaterialHash,
        array $documents
    ): array {
        $none = [
            'valid' => false,
            'status' => 'NOT_PROVABLE_FROM_LEGACY_FACTURES',
            'reason' => 'No approved material reconciliation evidence was supplied.',
            'public' => null,
        ];
        if (!is_array($materialEvidence)) {
            return $none;
        }

        $items = is_array($materialEvidence['items'] ?? null)
            ? $materialEvidence['items']
            : [];
        $item = $items[$legacyId] ?? null;
        if (!is_array($item)) {
            return [
                'valid' => false,
                'status' => 'EVIDENCE_MISSING',
                'reason' => 'Material evidence does not cover this legacy invoice.',
                'public' => null,
            ];
        }

        $sourceDocumentHash = strtolower(trim((string) ($item['source_document_hash'] ?? '')));
        $documentVerified = false;
        foreach ($documents as $document) {
            if (($document['verification'] ?? '') !== 'VERIFIED'
                || !in_array(($document['type'] ?? ''), ['PDF', 'XML'], true)
                || ($document['private_storage'] ?? false) !== true
                || ($document['status'] ?? '') !== 'ARCHIVED'
            ) {
                continue;
            }
            $hash = strtolower(trim((string) ($document['hash'] ?? '')));
            if ($hash !== '' && hash_equals($sourceDocumentHash, $hash)) {
                $documentVerified = true;
                break;
            }
        }

        $matches = (int) ($item['legacy_id'] ?? 0) === $legacyId
            && hash_equals($numVisible, (string) ($item['num_visible'] ?? ''))
            && hash_equals(
                strtolower($uuidFactura),
                strtolower((string) ($item['uuid_factura'] ?? ''))
            )
            && hash_equals(
                strtolower($legacyMaterialHash),
                strtolower((string) ($item['legacy_material_hash'] ?? ''))
            )
            && hash_equals(
                strtolower($sifMaterialHash),
                strtolower((string) ($item['sif_material_hash'] ?? ''))
            )
            && ($item['fiscal_review'] ?? null) === 'MATCH'
            && ($item['source_material_review'] ?? null) === 'MATCH'
            && $documentVerified;

        $public = [
            'evidence_hash' => $materialEvidence['evidence_hash'] ?? null,
            'source_document_hash' => $sourceDocumentHash,
            'legacy_material_hash' => $legacyMaterialHash,
            'review_reference_hash' => $item['review_reference_hash'] ?? null,
            'approved_by_hash' => $item['approved_by_hash'] ?? null,
            'approved_at' => $item['approved_at'] ?? null,
            'matches_current_sif' => $matches,
            'source_document_verified' => $documentVerified,
        ];

        if (!$matches) {
            return [
                'valid' => false,
                'status' => 'EVIDENCE_MISMATCH',
                'reason' => 'Material evidence does not match the current invoice or a verified original document.',
                'public' => $public,
            ];
        }

        return [
            'valid' => true,
            'status' => 'MATCH',
            'evidence_hash' => $materialEvidence['evidence_hash'] ?? null,
            'source_document_hash' => $sourceDocumentHash,
            'legacy_material_hash' => $legacyMaterialHash,
            'review_reference_hash' => $item['review_reference_hash'] ?? null,
            'public' => $public,
        ];
    }

    private function legacyMaterialHash(array $legacy): string
    {
        $fields = [
            'id', 'factura_relacionada', 'TIPUS', 'any', 'ordre', 'num',
            'data', 'data_pagament', 'generada', 'rao', 'cif', 'adreca',
            'cp', 'poblacio', 'concepte1', 'concepte2', 'import', 'entitat',
            'forma_pagament', 'curs', 'hores', 'observacions', 'E_FACT',
        ];

        $snapshot = [];
        foreach ($fields as $field) {
            $value = $legacy[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            if ($field === 'import' && is_numeric($value)) {
                $value = number_format((float) $value, 2, '.', '');
            }
            if (in_array($field, ['id', 'factura_relacionada', 'any', 'ordre', 'hores'], true)
                && $value !== null
                && $value !== ''
                && is_numeric($value)
            ) {
                $value = (int) $value;
            }
            if ($field === 'E_FACT' && $value !== null && $value !== '') {
                $normalized = $this->binaryFlagOrNull($value);
                $value = $normalized === null ? (string) $value : $normalized;
            }
            $snapshot[$field] = $value;
        }

        return hash(
            'sha256',
            json_encode(
                $snapshot,
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION
                | JSON_THROW_ON_ERROR
            )
        );
    }

    private function sifMaterialHash(\PDO $db, string $uuidFactura): string
    {
        $stmt = $db->prepare('SELECT * FROM factura WHERE UUID_FACTURA = ? LIMIT 1');
        $stmt->execute([$uuidFactura]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($invoice)) {
            throw SifException::notFound('Historical SIF invoice not found for material snapshot');
        }

        $lineStmt = $db->prepare(
            'SELECT * FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ORDRE, ID'
        );
        $lineStmt->execute([$uuidFactura]);
        $lines = $lineStmt->fetchAll(\PDO::FETCH_ASSOC);

        $relationStmt = $db->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, FACTURA_RELACIONADA, IDPAG, DS_ORDER, VISIBLE_ALUMNE
             FROM fact_rels
             WHERE UUID_FACTURA = ?
             ORDER BY SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, ID'
        );
        $relationStmt->execute([$uuidFactura]);
        $relations = $relationStmt->fetchAll(\PDO::FETCH_ASSOC);

        $invoiceFields = [
            'NUM_VISIBLE', 'TIPUS_SERIE', 'ANY_FACT', 'NUM_SEQ', 'TIPUS_FACTURA',
            'DATA_EMISSIO', 'DATA_OPERACIO', 'DATA_PAGAMENT',
            'EMISSOR_NIF', 'EMISSOR_NOM', 'DESCRIPCIO_OPERACIO',
            'BILLING_NOM_RAO', 'BILLING_NIF_CIF', 'BILLING_ADRECA',
            'BILLING_CP', 'BILLING_POBLACIO', 'BILLING_PROVINCIA',
            'BILLING_PAIS', 'BILLING_EMAIL',
            'IMPORT_BASE', 'DESC_IMPORT', 'BASE_IMPOSABLE', 'IVA_REGIM',
            'IVA_PCT', 'IVA_IMPORT', 'INVERSIO_SUBJECTE_PASSIU',
            'CAUSA_EXEMPCIO_NO_SUBJECTA', 'RECARREC_EQUIVALENCIA_PCT',
            'RECARREC_EQUIVALENCIA_IMPORT', 'TOTAL',
            'E_FACT', 'EMESA_ABANS_COBRAMENT', 'ESTAT_FACTURA',
            'ESTAT_COBRAMENT', 'ESTAT_AEAT', 'SOURCE_CHANNEL',
        ];
        $lineFields = [
            'ORDRE', 'CONCEPTE', 'DETALL', 'QUANTITAT', 'PREU_UNITARI',
            'IMPORT_BASE', 'DESC_ORIGEN', 'DESC_MODE', 'DESC_ID', 'DESC_CODI_PROMO',
            'DESC_PCT', 'DESC_IMPORT', 'DESC_TEXT_VISIBLE', 'DESC_MOTIU_INTERN',
            'BASE_IMPOSABLE', 'IVA_REGIM', 'IVA_PCT', 'IVA_IMPORT',
            'INVERSIO_SUBJECTE_PASSIU', 'CAUSA_EXEMPCIO_NO_SUBJECTA',
            'RECARREC_EQUIVALENCIA_PCT', 'RECARREC_EQUIVALENCIA_IMPORT',
            'TOTAL', 'SOURCE_TYPE', 'SOURCE_ID',
        ];

        $snapshot = [
            'invoice' => $this->projectFields($invoice, $invoiceFields),
            'lines' => array_map(
                fn (array $line): array => $this->projectFields($line, $lineFields),
                is_array($lines) ? $lines : []
            ),
            'relations' => array_map(
                fn (array $relation): array => $this->projectFields($relation, [
                    'SOURCE_TYPE', 'SOURCE_ID', 'RELATION_TYPE',
                    'FACTURA_RELACIONADA', 'IDPAG', 'DS_ORDER', 'VISIBLE_ALUMNE',
                ]),
                is_array($relations) ? $relations : []
            ),
        ];

        usort(
            $snapshot['relations'],
            static fn (array $left, array $right): int => strcmp(
                json_encode(
                    $left,
                    JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_PRESERVE_ZERO_FRACTION
                    | JSON_THROW_ON_ERROR
                ),
                json_encode(
                    $right,
                    JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_PRESERVE_ZERO_FRACTION
                    | JSON_THROW_ON_ERROR
                )
            )
        );

        return hash(
            'sha256',
            json_encode(
                $snapshot,
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION
                | JSON_THROW_ON_ERROR
            )
        );
    }

    private function projectFields(array $row, array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            $value = $row[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            $result[$field] = $value;
        }

        return $result;
    }

    private function aggregateByYearSeries(array $items): array
    {
        $groups = [];

        foreach ($items as $item) {
            $series = trim((string) ($item['series'] ?? ''));
            $year = (int) ($item['year'] ?? 0);
            $key = ($series === '' ? '?' : $series) . '|' . $year;

            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'series' => $series === '' ? null : $series,
                    'year' => $year > 0 ? $year : null,
                    'total' => 0,
                    'legacy_total_cents' => 0,
                    'first_seq' => null,
                    'last_seq' => null,
                    'first_num_visible' => null,
                    'last_num_visible' => null,
                    'imported_match' => 0,
                    'not_imported' => 0,
                    'mismatch' => 0,
                    'ambiguous' => 0,
                    'invalid_legacy' => 0,
                    'materially_reconciled' => true,
                ];
            }

            $group =& $groups[$key];
            $group['total']++;
            $group['legacy_total_cents'] += $this->moneyToCents($item['total'] ?? null);

            $seq = is_numeric($item['num_seq'] ?? null) ? (int) $item['num_seq'] : null;
            if ($seq !== null && $seq > 0) {
                if ($group['first_seq'] === null || $seq < $group['first_seq']) {
                    $group['first_seq'] = $seq;
                    $group['first_num_visible'] = $item['num_visible'] ?? null;
                }
                if ($group['last_seq'] === null || $seq > $group['last_seq']) {
                    $group['last_seq'] = $seq;
                    $group['last_num_visible'] = $item['num_visible'] ?? null;
                }
            }

            if (($item['materially_reconciled'] ?? false) !== true) {
                $group['materially_reconciled'] = false;
            }

            $status = (string) ($item['status'] ?? '');
            if ($status === 'IMPORTED_MATCH') {
                $group['imported_match']++;
            } elseif ($status === 'NOT_IMPORTED') {
                $group['not_imported']++;
            } elseif ($status === 'IMPORTED_MISMATCH') {
                $group['mismatch']++;
            } elseif ($status === 'AMBIGUOUS_SIF_MATCH') {
                $group['ambiguous']++;
            } elseif ($status === 'INVALID_LEGACY_INVOICE') {
                $group['invalid_legacy']++;
            }
            unset($group);
        }

        $result = [];
        foreach ($groups as $group) {
            $group['legacy_total'] = number_format(
                ((int) $group['legacy_total_cents']) / 100,
                2,
                '.',
                ''
            );
            unset($group['legacy_total_cents']);
            $group['operationally_reconciled'] = $group['not_imported'] === 0
                && $group['mismatch'] === 0
                && $group['ambiguous'] === 0
                && $group['invalid_legacy'] === 0;
            $group['reconciled'] = $group['operationally_reconciled']
                && $group['materially_reconciled'];
            $result[] = $group;
        }

        usort($result, static function (array $left, array $right): int {
            return [$left['year'] ?? 0, $left['series'] ?? '']
                <=> [$right['year'] ?? 0, $right['series'] ?? ''];
        });

        return $result;
    }

    private function numberIdentity(string $numVisible, mixed $legacyYear, mixed $legacyOrder): array
    {
        if (preg_match('/^([A-Z])(\d{4})\/0*(\d+)$/D', strtoupper($numVisible), $match) === 1) {
            return [
                'series' => $match[1],
                'year' => (int) $match[2],
                'num_seq' => (int) $match[3],
            ];
        }

        return [
            'series' => null,
            'year' => is_numeric($legacyYear) ? (int) $legacyYear : null,
            'num_seq' => is_numeric($legacyOrder) ? (int) $legacyOrder : null,
        ];
    }

    private function compare(
        array &$differences,
        string $dimension,
        string $field,
        mixed $legacy,
        mixed $sif
    ): void {
        if ($legacy === $sif) {
            return;
        }

        $differences[] = [
            'dimension' => $dimension,
            'field' => $field,
            'legacy' => $legacy,
            'sif' => $sif,
        ];
    }

    private function compareSensitive(
        array &$differences,
        string $dimension,
        string $field,
        string $legacy,
        string $sif
    ): void {
        if ($legacy === $sif) {
            return;
        }

        $differences[] = [
            'dimension' => $dimension,
            'field' => $field,
            'legacy_fingerprint' => hash('sha256', $legacy),
            'sif_fingerprint' => hash('sha256', $sif),
        ];
    }

    private function legacyCoverageClaim(\PDO $db, int $legacyId): ?array
    {
        $stmt = $db->prepare(
            "SELECT UUID_FACTURA, IDEMPOTENCY_KEY
             FROM historical_invoice_legacy_coverage
             WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
               AND SOURCE_ID = ?
             LIMIT 1"
        );
        $stmt->execute([$legacyId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function dimensionStatus(array $differences, string $dimension): string
    {
        foreach ($differences as $difference) {
            if (($difference['dimension'] ?? '') === $dimension) {
                return 'MISMATCH';
            }
        }

        return 'MATCH';
    }

    private function documentReconciliationStatus(
        array $documents,
        bool $legacyRendered,
        bool $verificationEnabled
    ): string {
        if ($documents === []) {
            return $legacyRendered ? 'MISSING' : 'NOT_PROVABLE';
        }

        if (!$verificationEnabled) {
            return 'NOT_VERIFIED';
        }

        foreach ($documents as $document) {
            if (($document['verification'] ?? '') !== 'VERIFIED') {
                return 'MISMATCH';
            }
        }

        return 'MATCH';
    }

    private function materiallyReconciled(array $reconciliation): bool
    {
        foreach (['identity', 'recipient', 'economic', 'relations', 'governance', 'documents', 'fiscal', 'source_material'] as $dimension) {
            if (($reconciliation[$dimension]['status'] ?? '') !== 'MATCH'
                && !(($dimension === 'source_material')
                    && (($reconciliation[$dimension]['status'] ?? '') === 'COVERED'))
            ) {
                return false;
            }
        }

        return true;
    }

    private function unreconciledSourceFields(array $legacy): array
    {
        $fields = [];
        foreach (['concepte1', 'concepte2', 'entitat', 'forma_pagament', 'curs', 'hores', 'observacions'] as $field) {
            $value = $legacy[$field] ?? null;
            if ($value === null || trim((string) $value) === '') {
                continue;
            }
            $fields[] = $field;
        }

        return $fields;
    }

    private function dateOrNull(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }

        return substr($value, 0, 19);
    }

    private function binaryFlagOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!in_array($value, [0, 1, '0', '1', false, true], true)) {
            return null;
        }

        return (int) (bool) $value;
    }

    private function positiveInt(mixed $value): int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : 0;
    }

    private function nullablePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || !is_numeric($value) || (int) $value <= 0) {
            return null;
        }

        return (int) $value;
    }

    private function moneyOrNull(mixed $value): ?string
    {
        if (!is_numeric($value)) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function moneyToCents(mixed $value): int
    {
        if (!is_numeric($value)) {
            return 0;
        }

        return (int) round((float) $value * 100, 0, PHP_ROUND_HALF_UP);
    }
}
