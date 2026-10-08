<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\InvoiceVisibilityPolicyInterface;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

final class InvoiceQueryService
{
    public function __construct(
        private \PDO $db,
        private InvoiceReadRepository $invoices,
        private InvoiceVisibilityPolicyInterface $visibility,
        private ?InvoiceQueryCriteriaValidator $criteriaValidator = null,
        private ?string $expectedFiscalPolicyVersion = null,
        private ?string $expectedSourceEnvironment = null
    ) {
        $this->criteriaValidator ??= new InvoiceQueryCriteriaValidator();

        if ($this->expectedFiscalPolicyVersion !== null) {
            $this->expectedFiscalPolicyVersion = trim(
                $this->expectedFiscalPolicyVersion
            );
        }
        if ($this->expectedSourceEnvironment !== null) {
            $this->expectedSourceEnvironment = strtoupper(trim(
                $this->expectedSourceEnvironment
            ));
        }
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

    public function search(array $actor, array $criteria, int $limit = 50): array
    {
        $criteria = $this->criteriaValidator->validate($criteria);
        $limit = max(1, min(100, $limit));
        $rows = $this->invoices->search($this->db, $criteria, $limit + 1);
        $results = [];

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

            $results[] = $projected['invoice'];
        }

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
        $sourceFiscalRecord = (new ManualPaymentInvoiceRepository())
            ->findLatestFiscalRecordByUuid($this->db, $uuid);

        $decision = $this->correctionDecisionProjection(
            $this->invoices->latestFiscalCorrectionDecision($this->db, $uuid),
            $invoice,
            $sourceFiscalRecord
        );
        if ($decision !== null) {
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

    private function correctionDecisionProjection(
        ?array $event,
        array $invoice,
        ?array $sourceFiscalRecord
    ): ?array {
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
        $fingerprint = strtolower(trim((string) ($changeset['correction_fingerprint'] ?? '')));
        $sourceFingerprint = strtolower(trim((string) ($changeset['source_fingerprint'] ?? '')));
        if (!is_array($classification)
            || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1
        ) {
            return null;
        }

        $decision = strtoupper(trim((string) ($classification['decision'] ?? '')));
        $sourceUc = strtoupper(trim((string) ($classification['source_uc'] ?? '')));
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

        $typeCompatibilityValid = false;
        try {
            (new FiscalRectificationTypeCompatibility())->assertCompatible(
                $invoice,
                $invoiceType
            );
            $typeCompatibilityValid = true;
        } catch (\Throwable) {
            $typeCompatibilityValid = false;
        }

        $policyVersion = trim((string) ($classification['policy_version'] ?? ''));
        $policyVersionValid = $this->expectedFiscalPolicyVersion === null
            || (
                $this->expectedFiscalPolicyVersion !== ''
                && hash_equals($this->expectedFiscalPolicyVersion, $policyVersion)
            );
        $decisionEnvironment = strtoupper(trim((string) (
            $event['SOURCE_ENVIRONMENT'] ?? ''
        )));
        $sourceEnvironmentValid = $this->expectedSourceEnvironment === null
            || (
                $this->expectedSourceEnvironment !== ''
                && hash_equals(
                    $this->expectedSourceEnvironment,
                    $decisionEnvironment
                )
            );

        $sourceStateValid = false;
        $sourceFingerprintValid = false;
        if (preg_match('/^[a-f0-9]{64}$/D', $sourceFingerprint) === 1
            && is_array($sourceFiscalRecord)
        ) {
            try {
                (new FiscalCorrectionSourceGuard())->assertUsable(
                    $invoice,
                    $sourceFiscalRecord
                );
                $sourceStateValid = true;
                $sourceFingerprintValid = hash_equals(
                    $sourceFingerprint,
                    (new FiscalCorrectionSourceFingerprint())->calculate(
                        $invoice,
                        $sourceFiscalRecord
                    )
                );
            } catch (\Throwable) {
                $sourceFingerprintValid = false;
            }
        }

        return [
            'event_uuid' => strtolower((string) $event['UUID_EVENT']),
            'eligible_for_uc005' => $eligible,
            'correction_fingerprint_valid' => $projectedFingerprintValid,
            'source_fingerprint_valid' => $sourceFingerprintValid,
            'source_state_valid' => $sourceStateValid,
            'policy_version_valid' => $policyVersionValid,
            'source_environment_valid' => $sourceEnvironmentValid,
            'rectification_type_compatible' => $typeCompatibilityValid,
            'ready_for_uc005_ui' => $eligible
                && $projectedFingerprintValid
                && $sourceFingerprintValid
                && $sourceStateValid
                && $policyVersionValid
                && $sourceEnvironmentValid
                && $typeCompatibilityValid,
            'reason_code' => strtoupper(trim((string) ($event['REASON_CODE'] ?? ''))),
            'correction_fingerprint' => $fingerprint,
            'correction' => $correction,
            'classification' => [
                'decision' => $decision,
                'source_uc' => $sourceUc,
                'reason_code' => strtoupper(trim((string) ($classification['reason_code'] ?? ''))),
                'policy_version' => $policyVersion,
                'invoice_type' => $invoiceType,
                'rectification_mode' => $mode,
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
