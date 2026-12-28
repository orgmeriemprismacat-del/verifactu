<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\InvoiceVisibilityPolicyInterface;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceReadRepository;

final class InvoiceQueryService
{
    public function __construct(
        private \PDO $db,
        private InvoiceReadRepository $invoices,
        private InvoiceVisibilityPolicyInterface $visibility,
        private ?InvoiceQueryCriteriaValidator $criteriaValidator = null
    ) {
        $this->criteriaValidator ??= new InvoiceQueryCriteriaValidator();
    }

    public function view(array $actor, string $uuidFactura): array
    {
        $criteria = $this->criteriaValidator->validate(['uuid_factura' => $uuidFactura]);
        $uuidFactura = $criteria['uuid_factura'];

        $invoice = $this->invoices->findByUuid($this->db, $uuidFactura);
        if ($invoice === null) {
            throw SifException::notFound('Invoice not found');
        }

        $relations = $this->invoices->findRelations($this->db, $uuidFactura);
        $resolvedRelations = $this->invoices->findResolvedRelations($this->db, $uuidFactura);
        if (!$this->visibility->canView($actor, $invoice, $resolvedRelations)) {
            throw SifException::forbidden('Invoice access denied');
        }

        $projected = $this->visibility->project(
            $actor,
            $this->buildView($invoice, $relations, $resolvedRelations)
        );
        if (!isset($projected['invoice']) || !is_array($projected['invoice'])) {
            throw SifException::forbidden('Invoice projection is not authorized');
        }

        return $projected;
    }

    /** Exact selected-enrollment document summary. No payment or fiscal-job
     * reconstruction; PDF delivery has its own independent authorization. */
    public function viewEnrollmentDocuments(array $actor,string $uuidFactura,int $id): ?array
    {
        if ($id<1) throw SifException::validation('Invalid enrollment id');
        $criteria=$this->criteriaValidator->validate(['uuid_factura'=>$uuidFactura]);
        $uuid=$criteria['uuid_factura'];
        $invoice=$this->invoices->findByUuid($this->db,$uuid);
        if ($invoice===null) throw SifException::notFound('Invoice not found');
        $relations=$this->invoices->findRelations($this->db,$uuid);
        $resolved=$this->invoices->findResolvedRelations($this->db,$uuid);
        if (!$this->visibility->canView($actor,$invoice,$resolved))
            throw SifException::forbidden('Invoice access denied');
        $lines=$this->invoices->findLines($this->db,$uuid);
        $linked=static fn(array $r):bool=>in_array(strtoupper((string)($r['SOURCE_TYPE']??'')),['INSCRIPCIO','ENROLLMENT'],true)
            && (string)($r['SOURCE_ID']??'')===(string)$id;
        if (!array_filter(array_merge($lines,$relations,$resolved),$linked)) {
            $resolved=array_merge($resolved,$this->invoices->findInheritedEnrollmentSourceLines($this->db,$uuid,$id));
            if (!array_filter($resolved,$linked)) return null;
        }
        $sources=static fn(array $rows):array=>array_map(
            static fn(array $r):array=>['SOURCE_TYPE'=>$r['SOURCE_TYPE']??null,'SOURCE_ID'=>$r['SOURCE_ID']??null],$rows);
        // Keep source evidence for scope/exclusivity but include display fields
        // only for a line directly attributed to this exact selected enrollment.
        // Inherited rectification links and other participants remain source-only.
        $selectedLines=array_map(static function(array $r)use($linked):array {
            $source=['SOURCE_TYPE'=>$r['SOURCE_TYPE']??null,'SOURCE_ID'=>$r['SOURCE_ID']??null];
            return $linked($r)?$source+array_intersect_key($r,array_flip(['CONCEPTE','DETALL','TOTAL'])):$source;
        },$lines);
        $status=strtoupper((string)($invoice['ESTAT_FACTURA']??''));
        $type=strtoupper((string)($invoice['TIPUS_FACTURA']??''));
        $series=strtoupper((string)($invoice['TIPUS_SERIE']??''));
        $documents=[];
        foreach ($this->invoices->findDocumentMetadata($this->db,$uuid) as $doc) {
            if (($doc['UUID_FACTURA']??null)!==$uuid||strtoupper((string)($doc['TIPUS']??''))!=='PDF') continue;
            $documents[]=array_intersect_key($doc,array_flip(['ID','UUID_FACTURA','TIPUS','ESTAT']));
        }
        $view=['ok'=>true,'invoice'=>[
            'uuid_factura'=>$uuid,'num_visible'=>$invoice['NUM_VISIBLE']??null,
            'tipus_factura'=>$type,
            'data_emissio'=>$invoice['DATA_EMISSIO']??null,'estat_factura'=>$invoice['ESTAT_FACTURA']??null,
            'estat_cobrament'=>$invoice['ESTAT_COBRAMENT']??null,
            'totals'=>['total'=>$invoice['TOTAL']??null],
            'is_rectificative'=>$series==='R'||str_starts_with($type,'R'),
            'is_rectified_original'=>$status==='RECTIFIED',
            'is_historical'=>$status==='HISTORICAL'||strtoupper((string)($invoice['ESTAT_AEAT']??''))==='NO_VERIFACTU'
                ||strtoupper((string)($invoice['SOURCE_CHANNEL']??''))==='MIGRACIO',
            ],'lines'=>$selectedLines,'relations'=>$sources($relations),'resolved_relations'=>$sources($resolved),
            'documents'=>$documents];
        $projected=$this->visibility->project($actor,$view);
        // MINIMAL and denied scopes do not carry relation evidence.
        if (!isset($projected['invoice'])||!array_filter(array_merge($projected['lines']??[],
            $projected['relations']??[],$projected['resolved_relations']??[]),$linked))
            throw SifException::forbidden('Invoice projection is not authorized');
        return $projected;
    }

    public function search(array $actor, array $criteria, int $limit = 50): array
    {
        // Context pagination counts only visible results; never count denied invoices.
        $visibleOffset = $criteria['enrollment_offset'] ?? 0;
        $withDocuments = $criteria['enrollment_documents'] ?? false;
        $scoped = array_key_exists('enrollment_offset', $criteria) || array_key_exists('enrollment_documents', $criteria);
        unset($criteria['enrollment_offset'], $criteria['enrollment_documents']);
        $criteria = $this->criteriaValidator->validate($criteria);
        if (!is_int($visibleOffset) || $visibleOffset < 0 || $visibleOffset > 1000000 || !is_bool($withDocuments)
            || ($scoped && (($criteria['source_type'] ?? null) !== 'INSCRIPCIO'
                || count($criteria['source_ids'] ?? []) !== 1))) {
            throw SifException::validation('Invalid enrollment query page');
        }
        $limit = max(1, min(100, $limit));
        $results = [];
        $offset = 0;
        $batchSize = min(101, max(25, $limit + 1));

        do {
            $rows = $this->invoices->search($this->db, $criteria, $batchSize, $offset, $scoped);
            $rowCount = count($rows);

            foreach ($rows as $invoice) {
                $uuid = (string) $invoice['UUID_FACTURA'];
                $resolvedRelations = $this->invoices->findResolvedRelations($this->db, $uuid);

                if (!$this->visibility->canView($actor, $invoice, $resolvedRelations)) {
                    continue;
                }

                $fiscalRecord = $this->invoices->latestFiscalRecord($this->db, $uuid);
                $summary = [
                    'ok' => true,
                    'invoice' => $this->invoiceProjection($invoice, $fiscalRecord),
                    'relations' => $resolvedRelations,
                ];
                $projected = $this->visibility->project($actor, $summary);
                if (!isset($projected['invoice']) || !is_array($projected['invoice'])) {
                    continue;
                }

                if ($visibleOffset > 0) {
                    --$visibleOffset;
                    continue;
                }
                $item = $projected['invoice'];
                if ($withDocuments) {
                    // Query projection is authoritative. MINIMAL never acquires
                    // PDF identifiers or the protected relation evidence.
                    $item['enrollment_documents'] = [];
                    if (count($results) < $limit && is_bool($item['is_historical']??null)) {
                        $view = $this->viewEnrollmentDocuments($actor, $uuid, (int) $criteria['source_ids'][0]);
                        if ($view !== null) {
                            $item['enrollment_documents'] = $view['documents'];
                        }
                    }
                }
                $results[] = $item;
                if (count($results) > $limit) {
                    break 2;
                }
            }

            $offset += $rowCount;
        } while ($rowCount === $batchSize);

        $hasMore = count($results) > $limit;
        if ($hasMore) {
            $results = array_slice($results, 0, $limit);
        }

        return [
            'ok' => true,
            'results' => $results,
            'count' => count($results),
            'has_more' => $hasMore,
        ];
    }

    private function buildView(
        array $invoice,
        array $relations,
        array $resolvedRelations
    ): array
    {
        $uuid = (string) $invoice['UUID_FACTURA'];

        $fiscalRecord = $this->invoices->latestFiscalRecord($this->db, $uuid);

        $decision = $this->correctionDecisionProjection(
            $this->invoices->latestFiscalCorrectionDecision($this->db, $uuid)
        );
        if ($decision !== null
            && ($decision['classification']['decision'] ?? null) === 'RECTIFICATION'
        ) {
            $execution = $this->invoices->findRectificationExecutionByDecisionEvent(
                $this->db,
                (string) $decision['event_uuid']
            );
            $decision['executed'] = $execution !== null;
            if ($execution !== null) {
                $decision['ready_for_uc005_ui'] = false;
                $decision['execution'] = [
                    'audit_event_uuid' => strtolower((string) $execution['UUID_EVENT']),
                    'result' => strtoupper((string) $execution['RESULT']),
                    'uuid_factura_rectificativa' => (string) ($execution['RESOURCE_ID'] ?? ''),
                    'occurred_at' => $execution['OCCURRED_AT'] ?? null,
                    'recorded_at' => $execution['RECORDED_AT'] ?? null,
                ];
            }
        }

        return [
            'ok' => true,
            'invoice' => $this->invoiceProjection($invoice, $fiscalRecord),
            'lines' => $this->invoices->findLines($this->db, $uuid),
            'relations' => $relations,
            'resolved_relations' => $resolvedRelations,
            'rectifications' => $this->invoices->findRectifications($this->db, $uuid),
            'payments' => $this->invoices->findPayments($this->db, $uuid),
            'fiscal_record' => $fiscalRecord,
            'fiscal_correction_decision' => $decision,
            'documents' => $this->invoices->findDocumentMetadata($this->db, $uuid),
            'document_jobs' => $this->invoices->findDocumentJobs($this->db, $uuid),
        ];
    }

    private function correctionDecisionProjection(?array $event): ?array
    {
        if ($event === null) {
            return null;
        }

        $changeset = [];
        $rawChangeset = $event['CHANGESET_JSON'] ?? null;
        if (is_string($rawChangeset) && trim($rawChangeset) !== '') {
            try {
                $decoded = json_decode($rawChangeset, true, 64, JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    $changeset = $decoded;
                }
            } catch (\JsonException) {
                return null;
            }
        } elseif (is_array($rawChangeset)) {
            $changeset = $rawChangeset;
        }

        $classification = $changeset['classification'] ?? null;
        if (!is_array($classification)) {
            return null;
        }

        if (!is_string($classification['decision'] ?? null)) {
            return null;
        }
        $decision = strtoupper(trim($classification['decision']));
        $sourceUc = is_string($classification['source_uc'] ?? null)
            ? strtoupper(trim($classification['source_uc'])) : '';
        if ($decision === 'NO_FISCAL_EFFECT') {
            return $this->noEffectDecisionProjection($event, $changeset, $classification, $sourceUc);
        }
        // Do not fabricate a rectification-shaped view of a future decision.
        if ($decision !== 'RECTIFICATION') {
            return null;
        }
        if (!is_string($changeset['correction_fingerprint'] ?? null)) {
            return null;
        }
        $fingerprint = strtolower(trim($changeset['correction_fingerprint']));
        if (preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) {
            return null;
        }
        $invoiceType = strtoupper(trim((string) ($classification['invoice_type'] ?? '')));
        $mode = strtoupper(trim((string) ($classification['rectification_mode'] ?? '')));

        $correction = $this->correctionSnapshotProjection($changeset['correction'] ?? null);
        $eligible = $decision === 'RECTIFICATION'
            && $sourceUc === 'UC-74'
            && in_array($invoiceType, ['R1', 'R2', 'R3', 'R4', 'R5'], true)
            && in_array($mode, ['DIFERENCIES', 'SUBSTITUCIO'], true);
        $projectedFingerprintValid = $correction !== null
            && hash_equals(
                $fingerprint,
                (new RectificationDecisionFingerprint())->calculate($correction)
            );

        return [
            'event_uuid' => strtolower((string) $event['UUID_EVENT']),
            'eligible_for_uc005' => $eligible,
            'correction_fingerprint_valid' => $projectedFingerprintValid,
            'ready_for_uc005_ui' => $eligible && $projectedFingerprintValid,
            'reason_code' => strtoupper(trim((string) ($event['REASON_CODE'] ?? ''))),
            'correction_fingerprint' => $fingerprint,
            'correction' => $correction,
            'classification' => [
                'decision' => $decision,
                'source_uc' => $sourceUc,
                'reason_code' => strtoupper(trim((string) ($classification['reason_code'] ?? ''))),
                'policy_version' => trim((string) ($classification['policy_version'] ?? '')),
                'invoice_type' => $invoiceType,
                'rectification_mode' => $mode,
            ],
            'occurred_at' => $event['OCCURRED_AT'] ?? null,
            'recorded_at' => $event['RECORDED_AT'] ?? null,
        ];
    }

    private function noEffectDecisionProjection(
        array $event,
        array $changeset,
        array $classification,
        string $sourceUc
    ): ?array {
        // This is an already-recorded approval, not a new classification or
        // proof of current executability. Keep the no-effect producer's own
        // shape; its source evidence is not a rectification fingerprint.
        $reason = $classification['reason_code'] ?? null;
        $version = $classification['policy_version'] ?? null;
        $operation = $classification['source_operation_type'] ?? null;
        $operationId = $classification['source_operation_id'] ?? null;
        if ($sourceUc !== 'UC-74'
            || !is_string($reason) || preg_match('/^[A-Z0-9_.:-]{1,80}$/D', $reason) !== 1
            || !is_string($version) || trim($version) === '' || strlen($version) > 40
            || !is_string($operation) || preg_match('/^[A-Z0-9_.:-]{1,80}$/D', $operation) !== 1
            || !is_string($operationId) || preg_match('/^[A-Za-z0-9._:|-]{1,120}$/D', $operationId) !== 1
        ) {
            return null;
        }
        foreach (['source_fingerprint', 'business_source_fingerprint'] as $field) {
            if (!is_string($changeset[$field] ?? null)
                || preg_match('/^[a-f0-9]{64}$/Di', $changeset[$field]) !== 1
            ) {
                return null;
            }
        }

        return [
            'event_uuid' => strtolower((string) ($event['UUID_EVENT'] ?? '')),
            'eligible_for_uc005' => false,
            'correction_fingerprint_valid' => false,
            'ready_for_uc005_ui' => false,
            'reason_code' => strtoupper(trim((string) ($event['REASON_CODE'] ?? ''))),
            'correction_fingerprint' => null,
            'correction' => null,
            'classification' => [
                'decision' => 'NO_FISCAL_EFFECT',
                'source_uc' => 'UC-74',
                'reason_code' => $reason,
                'policy_version' => trim($version),
                'source_operation_type' => $operation,
                'source_operation_id' => $operationId,
                'invoice_type' => null,
                'rectification_mode' => null,
            ],
            'occurred_at' => $event['OCCURRED_AT'] ?? null,
            'recorded_at' => $event['RECORDED_AT'] ?? null,
        ];
    }

    private function correctionSnapshotProjection(mixed $correction): ?array
    {
        if (!is_array($correction)) {
            return null;
        }

        $result = [];

        foreach ([
            'amount',
            'reason',
            'mode',
            'concept',
            'detail',
            'reference',
            'operation_description',
        ] as $field) {
            if (!array_key_exists($field, $correction)) {
                continue;
            }
            $value = $correction[$field];
            if (is_scalar($value) || $value === null) {
                $result[$field] = $value;
            }
        }

        if (isset($correction['fiscal']) && is_array($correction['fiscal'])) {
            $result['fiscal'] = array_intersect_key(
                $correction['fiscal'],
                array_flip([
                    'import_base',
                    'taxable_base',
                    'iva_regim',
                    'iva_pct',
                    'iva_import',
                    'total',
                    'exemption_reason',
                ])
            );
        }

        if (isset($correction['fiscal_lines']) && is_array($correction['fiscal_lines'])
            && array_is_list($correction['fiscal_lines'])
            && $correction['fiscal_lines'] !== [] && count($correction['fiscal_lines']) <= 100) {
            $fields = array_flip(['concept', 'detail', 'taxable_base', 'iva_regim',
                'iva_pct', 'iva_import', 'total', 'exemption_reason', 'tax_code',
                'tax_regime_key', 'tax_qualification']);
            $lines = [];
            foreach ($correction['fiscal_lines'] as $line) {
                if (!is_array($line)) return null;
                foreach ($line as $value) {
                    if (!is_scalar($value) && $value !== null) return null;
                }
                $lines[] = array_intersect_key($line, $fields);
            }
            $result['fiscal_lines'] = $lines;
        }

        if (isset($correction['billing']) && is_array($correction['billing'])) {
            $result['billing'] = array_intersect_key(
                $correction['billing'],
                array_flip([
                    'name',
                    'nif',
                    'address',
                    'cp',
                    'city',
                    'province',
                    'country',
                    'email',
                    'id_type',
                    'id_country',
                ])
            );
        }

        return $result === [] ? null : $result;
    }

    private function invoiceProjection(array $invoice, ?array $fiscalRecord = null): array
    {
        $invoiceAeat = $invoice['ESTAT_AEAT'] ?? null;
        $recordAeat = $fiscalRecord['ESTAT_AEAT'] ?? null;
        $aeatDivergent = $recordAeat !== null
            && $recordAeat !== ''
            && $invoiceAeat !== $recordAeat;

        $invoiceStatus = strtoupper((string) ($invoice['ESTAT_FACTURA'] ?? ''));
        $invoiceType = strtoupper((string) ($invoice['TIPUS_FACTURA'] ?? ''));
        $series = strtoupper((string) ($invoice['TIPUS_SERIE'] ?? ''));
        $sourceChannel = strtoupper((string) ($invoice['SOURCE_CHANNEL'] ?? ''));
        $isHistorical = $invoiceStatus === 'HISTORICAL'
            || strtoupper((string) $invoiceAeat) === 'NO_VERIFACTU'
            || $sourceChannel === 'MIGRACIO';
        $isRectificative = $series === 'R' || str_starts_with($invoiceType, 'R');
        $isRectifiedOriginal = $invoiceStatus === 'RECTIFIED';
        $isBeforePayment = (int) ($invoice['EMESA_ABANS_COBRAMENT'] ?? 0) === 1;

        return [
            'uuid_factura' => $invoice['UUID_FACTURA'],
            'num_visible' => $invoice['NUM_VISIBLE'],
            'tipus_serie' => $invoice['TIPUS_SERIE'],
            'any_fact' => (int) $invoice['ANY_FACT'],
            'num_seq' => (int) $invoice['NUM_SEQ'],
            'tipus_factura' => $invoice['TIPUS_FACTURA'],
            'data_emissio' => $invoice['DATA_EMISSIO'],
            'data_operacio' => $invoice['DATA_OPERACIO'],
            'emesa_abans_cobrament' => (int) $invoice['EMESA_ABANS_COBRAMENT'],
            'is_before_payment' => $isBeforePayment,
            'is_rectificative' => $isRectificative,
            'is_rectified_original' => $isRectifiedOriginal,
            'is_historical' => $isHistorical,
            'e_fact' => (int) $invoice['E_FACT'],
            'estat_factura' => $invoice['ESTAT_FACTURA'],
            'estat_cobrament' => $invoice['ESTAT_COBRAMENT'],
            'estat_aeat' => $invoiceAeat,
            'pdf_status' => $this->invoices->latestPdfStatus($this->db, (string) $invoice['UUID_FACTURA']),
            'estat_aeat_factura' => $invoiceAeat,
            'estat_aeat_registre' => $recordAeat,
            'estat_aeat_divergent' => $aeatDivergent,
            'billing' => [
                'name' => $invoice['BILLING_NOM_RAO'],
                'nif' => $invoice['BILLING_NIF_CIF'],
                'address' => $invoice['BILLING_ADRECA'],
                'cp' => $invoice['BILLING_CP'],
                'city' => $invoice['BILLING_POBLACIO'],
                'province' => $invoice['BILLING_PROVINCIA'],
                'country' => $invoice['BILLING_PAIS'],
                'email' => $invoice['BILLING_EMAIL'],
            ],
            'totals' => [
                'import_base' => $invoice['IMPORT_BASE'],
                'discount' => $invoice['DESC_IMPORT'],
                'taxable_base' => $invoice['BASE_IMPOSABLE'],
                'iva_regim' => $invoice['IVA_REGIM'],
                'iva_pct' => $invoice['IVA_PCT'],
                'iva_import' => $invoice['IVA_IMPORT'],
                'total' => $invoice['TOTAL'],
            ],
            'source_channel' => $invoice['SOURCE_CHANNEL'],
            'created_by' => $invoice['CREATED_BY'],
            'created_at' => $invoice['CREATED_AT'],
        ];
    }
}
