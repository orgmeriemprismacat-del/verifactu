<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

final class RectificationCommandService
{
    public function __construct(
        private \PDO $db,
        private ManualPaymentInvoiceRepository $invoices,
        private ManualRectificationPayloadBuilder $builder,
        private ManualRectificationService $issuer,
        private FiscalCorrectionDecisionGuard $decisionGuard,
        private PayloadIdempotencyValidator $fingerprints,
        private SifAuditEventRepository $auditEvents,
        private OperationalEventRepository $operationalEvents,
        private string $sourceEnvironment,
        private ?AeatRectificationMapper $aeatMapper = null,
        // Retained as positional/named constructor arguments for existing callers.
        // InvoiceService owns the atomic PDF job and its generator version.
        ?DocumentJobRepository $documentJobs = null,
        string $documentGeneratorVersion = 'invoice-documents-v1',
        private bool $requireSourceFingerprint = false
    ) {
        $this->sourceEnvironment = strtoupper(trim($this->sourceEnvironment));
        if ($this->sourceEnvironment === '') {
            throw new \RuntimeException('Rectification source environment is not configured');
        }
    }

    public function preview(
        array $actor,
        string $uuidFactura,
        array $input,
        array $classification,
        array $context = []
    ): array {
        $resolved = $this->assertActor($actor, 'preview');
        $prepared = $this->prepare($uuidFactura, $input, $classification, $resolved['actor_id']);
        $audit = $this->auditBase($resolved, $context, $prepared['classification']);

        $this->auditEvents->append($this->db, array_merge($audit, [
            'action' => 'RECTIFICATION_PREVIEW',
            'result' => 'SUCCEEDED',
            'resource_type' => 'FACTURA',
            'resource_id' => $prepared['invoice']['UUID_FACTURA'],
            'before_snapshot' => $this->invoiceSnapshot($prepared['invoice']),
            'changeset' => [
                'classification' => $prepared['classification'],
                'fingerprint' => $prepared['fingerprint'],
            ],
        ]));

        return [
            'ok' => true,
            'action' => 'preview',
            'uuid_factura_rectificada' => $prepared['invoice']['UUID_FACTURA'],
            'num_visible_rectificada' => $prepared['invoice']['NUM_VISIBLE'],
            'classification' => $prepared['classification'],
            'fingerprint' => $prepared['fingerprint'],
            // Fiscal delta only: this is NOT a refund or a balance to pay.
            'fiscal_effect' => $prepared['fiscal_effect'],
            'billing' => $prepared['payload']['billing'],
            'totals' => $prepared['payload']['totals'],
            'lines' => $prepared['payload']['lines'],
        ] + (isset($prepared['payload']['grouped_uc004_correction'])?['grouped_uc004_correction'=>$prepared['payload']['grouped_uc004_correction']]:[])
            + (isset($prepared['payload']['specialist_line_correction'])?['specialist_line_correction'=>$prepared['payload']['specialist_line_correction']]:[]);
    }

    public function confirm(
        array $actor,
        string $uuidFactura,
        array $input,
        array $classification,
        string $expectedFingerprint,
        array $context = []
    ): array {
        $resolved = $this->assertActor($actor, 'issue');
        $expectedFingerprint = strtolower(trim($expectedFingerprint));
        if (preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1) {
            throw SifException::validation('Invalid rectification expected fingerprint');
        }

        $prepared = $this->prepare($uuidFactura, $input, $classification, $resolved['actor_id']);
        if (!hash_equals($expectedFingerprint, $prepared['fingerprint'])) {
            throw SifException::conflict(
                'Rectification preview changed before confirmation; create a new preview'
            );
        }

        $workspaceDelivery = null;
        if (array_key_exists('manual_workspace_delivery', $context)) {
            $workspaceDelivery = ManualWorkspaceInvoiceMail::confirmSelection(
                ManualWorkspaceInvoiceMail::rectificationMailPreview($prepared['payload'],$prepared['input']),
                $context['manual_workspace_delivery'], 'Factura rectificativa'
            );
        }
        $audit = $this->auditBase($resolved, $context, $prepared['classification']);
        $this->auditEvents->append($this->db, array_merge($audit, [
            'action' => 'RECTIFICATION_CONFIRM',
            'result' => 'REQUESTED',
            'resource_type' => 'FACTURA',
            'resource_id' => $prepared['invoice']['UUID_FACTURA'],
            'before_snapshot' => $this->invoiceSnapshot($prepared['invoice']),
            'changeset' => [
                'classification' => $prepared['classification'],
                'fingerprint' => $prepared['fingerprint'],
            ] + (isset($lockedPayload[Uc004MultilineRectificationOwner::PROOF])?[Uc004MultilineRectificationOwner::PROOF=>$lockedPayload[Uc004MultilineRectificationOwner::PROOF]]:[]) + ($workspaceDelivery!==null?['manual_workspace_delivery'=>$workspaceDelivery]:[]),
        ]));

        $terminal = [];

        try {
            $result = $this->issuer->issueByUuid(
                $this->db,
                $prepared['invoice']['UUID_FACTURA'],
                $prepared['input'],
                function (
                    \PDO $db,
                    array $issued,
                    array $lockedOriginal,
                    array $normalizedInput
                ) use (
                    $expectedFingerprint,
                    $prepared,
                    $audit,
                    $resolved,
                    $context,
                    $workspaceDelivery,
                    &$terminal
                ): void {
                    // USOC two-payer cancellation is a single economic/fiscal
                    // lifecycle. Do not create another R if some other process
                    // has already rectified this original between the two
                    // early previews and this locked fiscal commit. General
                    // UC-005 flows may legitimately permit further R records.
                    if (($context['reject_previously_rectified_original'] ?? false) === true
                        && in_array(
                            strtoupper(trim((string) ($lockedOriginal['ESTAT_FACTURA'] ?? ''))),
                            ['RECTIFIED', 'CANCELLED'],
                            true
                        )
                    ) {
                        throw SifException::conflict(
                            'USOC original invoice was rectified or cancelled by another operation before fiscal confirmation'
                        );
                    }

                    // The ordinary direct amount workspace covers one issued
                    // F1 and a single difference. The link for this issue is
                    // already inside the transaction; any other link wins and
                    // rolls this attempt back. Allow exact idempotent recovery.
                    if(($prepared['classification']['reason_code']??null)==='ORDINARY_AMOUNT_CORRECTION'){
                        $q=$db->prepare('SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
                            WHERE UUID_FACTURA_RECTIFICADA=? AND UUID_FACTURA_RECTIFICATIVA<>? LIMIT 1 FOR UPDATE');
                        $q->execute([$lockedOriginal['UUID_FACTURA'],$issued['uuid_factura']]);
                        if($q->fetchColumn()!==false||(!($issued['idempotency_reused']??false)
                            &&($lockedOriginal['ESTAT_FACTURA']??null)!=='ISSUED'))
                            throw SifException::conflict('UC074_ORDINARY_SCOPE_REVIEW');
                    }

                    $lockedInput = $normalizedInput;
                    $lockedInput['type'] = $prepared['classification']['invoice_type'];

                    // UC-074 approval and the original invoice must still refer
                    // to the same immutable fiscal evidence INSIDE the issue transaction.
                    $approvedSourceFingerprint = strtolower(trim((string) (
                        $prepared['classification']['source_fingerprint'] ?? ''
                    )));
                    if ($this->requireSourceFingerprint || $approvedSourceFingerprint !== '') {
                        if (preg_match('/^[a-f0-9]{64}$/D', $approvedSourceFingerprint) !== 1) {
                            throw SifException::conflict(
                                'UC-074 approval lacks a valid original source fingerprint'
                            );
                        }

                        $lockedFiscalRecord = $this->invoices->findLatestFiscalRecordByUuid(
                            $db,
                            (string) $lockedOriginal['UUID_FACTURA'],
                            true
                        );
                        if ($lockedFiscalRecord === null) {
                            throw SifException::conflict(
                                'Original fiscal record is unavailable at rectification commit'
                            );
                        }

                        (new FiscalCorrectionSourceGuard())->assertUsable(
                            $lockedOriginal,
                            $lockedFiscalRecord
                        );
                        $actualSourceFingerprint = (new FiscalCorrectionSourceFingerprint())
                            ->calculate($lockedOriginal, $lockedFiscalRecord);
                        if (!hash_equals($approvedSourceFingerprint, $actualSourceFingerprint)) {
                            throw SifException::conflict(
                                'UC-074 approved original fiscal source changed before commit'
                            );
                        }
                    }

                    $lockedOriginalAeat = $this->originalAeatSnapshot(
                        $db,
                        $lockedOriginal,
                        true
                    );
                    $lockedPayload = $this->builder->forOriginalInvoice(
                        $lockedOriginal,
                        $lockedInput,
                        $lockedOriginalAeat
                    );
                    if(GroupedUc004Coverage::isCandidateKey($lockedOriginal['IDEMPOTENCY_KEY']??null))
                        $lockedPayload=GroupedUc004Coverage::prepareRectification($db,(string)$lockedOriginal['UUID_FACTURA'],$lockedPayload,$lockedInput,true);
                    $lockedPayload=SpecialistRectificationHistory::prepare($db,$lockedOriginal,$lockedPayload,$lockedInput,true);
                    $lockedFingerprint = $this->fingerprint(
                        $lockedOriginal,
                        $lockedPayload,
                        $prepared['classification']
                    );

                    if (!hash_equals($expectedFingerprint, $lockedFingerprint)) {
                        throw SifException::conflict(
                            'Rectification source changed while confirmation was being committed'
                        );
                    }

                    if($workspaceDelivery!==null){
                        $verified=ManualWorkspaceInvoiceMail::confirmSelection(
                            ManualWorkspaceInvoiceMail::rectificationMailPreview($lockedPayload,$lockedInput),
                            $context['manual_workspace_delivery'],'Factura rectificativa'
                        );
                        if(!ManualWorkspaceInvoiceMail::sameSelection($workspaceDelivery,$verified))
                            throw SifException::conflict('Rectification delivery changed under fiscal lock');
                        // Do not bind a new delivery choice to an existing
                        // canonical rectification that was already issued.
                        if(($issued['idempotency_reused']??false)===true)
                            throw SifException::conflict('Already issued rectification: recover original delivery');
                    }

                    $confirmedClassification = array_merge(
                        $prepared['classification'],
                        (new RectificationConfirmationSourceEvidence())->capture(
                            $db,
                            (string) $issued['uuid_factura']
                        )
                    );

                    // The issuer already ensured the PDF outbox in this transaction,
                    // including on replay. Reuse that evidence: a second generator
                    // version would create another PDF job; XML/QR jobs have no
                    // recipient worker (DEC-UC078-FORMATS-2026-10-16-01).
                    // A historical READY PDF may legitimately have no job at all.
                    $documentJobs = isset($issued['document_job'])
                        ? [$issued['document_job']] : [];

                    $after = [
                        'uuid_factura_rectificativa' => $issued['uuid_factura'],
                        'num_visible_rectificativa' => $issued['num_visible'],
                        'uuid_factura_rectificada' => $lockedOriginal['UUID_FACTURA'],
                        'mode' => $prepared['classification']['rectification_mode'],
                        'total' => $lockedPayload['totals']['total'],
                        'document_jobs' => $documentJobs,
                        'document_status' => $issued['document_status'] ?? null,
                    ];

                    $terminal['uuid_operational_event'] = $this->operationalEvents->append($db, [
                        'operation_type' => 'RECTIFICATION',
                        'source_type' => 'FACTURA',
                        'source_id' => $lockedOriginal['ID'] ?? null,
                        'uuid_factura' => $issued['uuid_factura'],
                        'fiscal_impact' => 'RECTIFICATION',
                        'economic_impact' => 'ADJUSTMENT',
                        'status' => ($issued['idempotency_reused'] ?? false) ? 'REUSED' : 'COMMITTED',
                        'reason_code' => $prepared['classification']['reason_code'],
                        'before_snapshot' => $this->invoiceSnapshot($lockedOriginal),
                        'after_snapshot' => $after,
                        'actor_type' => 'INTERNAL_USER',
                        'actor_id' => $resolved['actor_id'],
                        'actor_role' => $resolved['rectification_role'],
                        'source_channel' => $resolved['source_channel'],
                        'correlation_id' => $audit['correlation_id'],
                        'occurred_at' => $this->now(),
                    ]);

                    $terminal['uuid_audit_event'] = $this->auditEvents->append($db, array_merge($audit, [
                        'action' => 'RECTIFICATION_CONFIRM',
                        'result' => ($issued['idempotency_reused'] ?? false) ? 'REUSED' : 'SUCCEEDED',
                        'resource_type' => 'FACTURA',
                        'resource_id' => $issued['uuid_factura'],
                        'before_snapshot' => $this->invoiceSnapshot($lockedOriginal),
                        'after_snapshot' => $after,
                        'changeset' => [
                            'classification' => $confirmedClassification,
                            'fingerprint' => $lockedFingerprint,
                            'idempotency_reused' => (bool) ($issued['idempotency_reused'] ?? false),
                        ] + (isset($lockedPayload['specialist_line_correction'])?['specialist_line_correction'=>$lockedPayload['specialist_line_correction']]:[]) + (isset($lockedPayload['grouped_uc004_correction'])?['grouped_uc004_correction'=>$lockedPayload['grouped_uc004_correction']]:[]) + ($workspaceDelivery!==null?['manual_workspace_delivery'=>$workspaceDelivery]:[]),
                    ]));
                }
            );
        } catch (\Throwable $exception) {
            $this->appendFailureAudit($audit, $prepared, $exception);
            throw $exception;
        }

        return array_merge($result, [
            'action' => 'confirm',
            'classification' => $prepared['classification'],
            'fingerprint' => $prepared['fingerprint'],
            'fingerprint_verified' => true,
            'audit' => $terminal,
        ]);
    }

    private function prepare(
        string $uuidFactura,
        array $input,
        array $classification,
        string $actorId
    ): array {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::validation('Missing SIF invoice UUID');
        }

        $invoice = $this->invoices->findByUuid($this->db, $uuidFactura);
        if ($invoice === null) {
            throw SifException::validation('SIF invoice not found for rectification command');
        }

        // Never trust AEAT fields or the fiscal invoice type from the caller.
        unset(
            $input['aeat_header'],
            $input['aeat_fields'],
            $input['type'],
            $input['tipus_factura'],
            $input['year']
        );

        $input['created_by'] = $actorId;
        $decision = $this->decisionGuard->assertRectification($classification, $input);
        // The generic shape guard deliberately projects only classification
        // fields. Preserve the server-resolved immutable-source evidence needed
        // by the locked confirm check; never silently discard it at preview.
        $sourceFingerprint = $classification['source_fingerprint'] ?? null;
        if ($this->requireSourceFingerprint || array_key_exists('source_fingerprint', $classification)) {
            if (!is_string($sourceFingerprint) || preg_match('/^[a-f0-9]{64}$/D', $sourceFingerprint) !== 1) {
                throw SifException::conflict('UC-074 approval lacks a valid original source fingerprint');
            }
            $decision['source_fingerprint'] = $sourceFingerprint;
        }
        $input['type'] = $decision['invoice_type'];
        $originalAeat = $this->originalAeatSnapshot($this->db, $invoice, false);
        $payload = $this->builder->forOriginalInvoice($invoice, $input, $originalAeat);

        if(GroupedUc004Coverage::isCandidateKey($invoice['IDEMPOTENCY_KEY']??null)||isset($input['grouped_uc004_members']))
            $payload=GroupedUc004Coverage::prepareRectification($this->db,$uuidFactura,$payload,$input,false);

        $payload=SpecialistRectificationHistory::prepare($this->db,$invoice,$payload,$input,false);

        // In substitution mode the value is the corrected FINAL amount, not a refund delta.
        if ($decision['rectification_mode'] === 'SUBSTITUCIO'
            && str_starts_with((string) $payload['totals']['total'], '-')
        ) {
            throw SifException::validation(
                'UC-005 substitution S requires the corrected final total, not a negative delta'
            );
        }

        // Net fiscal effect is not a bank refund or a receivable.
        // Substitution needs the immutable AEAT original amount.
        $effectSource = 'RECTIFICATION_DELTA';
        $effectTotal = null;
        if ($decision['rectification_mode'] === 'DIFERENCIES') {
            $effectTotal = (new RectificationFiscalEffectCalculator())->effect(
                'DIFERENCIES',
                (string) $payload['totals']['total']
            );
        } else {
            $familyBase=$payload['grouped_uc004_correction']['substitution_base']['original_amounts']['taxable_base']
                ??$payload['specialist_line_correction']['substitution_base']['original_amounts']['taxable_base']??null;
            $multilineBase=isset($payload[Uc004MultilineRectificationOwner::PROOF])?($payload['rectification']['original_amounts']??null):null;
            if($multilineBase!==null)$familyBase=\Prisma\Sif\Domain\DecimalAmount::format(\Prisma\Sif\Domain\DecimalAmount::cents($multilineBase['taxable_base'])+\Prisma\Sif\Domain\DecimalAmount::cents($multilineBase['iva_import']));
            $originalRecordTotal = $familyBase ?? $originalAeat['record']['ImporteTotal'] ?? null;
            if (is_string($originalRecordTotal) || is_numeric($originalRecordTotal)) {
                $effectTotal = (new RectificationFiscalEffectCalculator())->effect(
                    'SUBSTITUCIO',
                    (string) $payload['totals']['total'],
                    (string) $originalRecordTotal
                );
                $effectSource = $familyBase!==null?'IMMUTABLE_AEAT_FAMILY':'IMMUTABLE_AEAT_ORIGINAL';
            } else {
                $effectSource = 'IMMUTABLE_ORIGINAL_UNAVAILABLE';
            }
        }

        return [
            'invoice' => $invoice,
            'input' => $input,
            'classification' => $decision,
            'payload' => $payload,
            'fiscal_effect' => [
                'amount' => $effectTotal,
                'source' => $effectSource,
                'refund_amount' => null,
            ],
            'fingerprint' => $this->fingerprint($invoice, $payload, $decision),
        ];
    }

    private function originalAeatSnapshot(\PDO $db, array $invoice, bool $forUpdate): ?array
    {
        $uuid = trim((string) ($invoice['UUID_FACTURA'] ?? ''));
        if ($uuid === '') {
            throw SifException::validation('Original invoice UUID is required for rectification');
        }

        $record = $this->invoices->findLatestFiscalRecordByUuid($db, $uuid, $forUpdate);
        if ($record === null) {
            return null;
        }

        $json = $record['PAYLOAD_JSON'] ?? null;
        if (!is_string($json) || trim($json) === '') {
            throw SifException::conflict('Original fiscal record payload is empty');
        }

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Original fiscal record payload is malformed');
        }

        $aeat = is_array($decoded) ? ($decoded['aeat'] ?? null) : null;

        return is_array($aeat) ? $aeat : null;
    }

    private function fingerprint(array $invoice, array $payload, array $classification): string
    {
        return $this->fingerprints->calculateHash([
            'original' => $this->fingerprintSnapshot($invoice),
            'payload' => $payload,
            'classification' => $classification,
        ]);
    }

    private function assertActor(array $actor, string $capability): array
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $scope = $actor['rectification_scope'] ?? null;
        $role = trim((string) ($actor['rectification_role'] ?? ''));
        $sourceChannel = strtoupper(trim((string) ($actor['source_channel'] ?? 'INTERNAL_API')));

        if (
            $actorId === ''
            || $role === ''
            || !is_array($scope)
            || ($scope[$capability] ?? false) !== true
        ) {
            throw SifException::forbidden('Resolved rectification scope is required');
        }

        return [
            'actor_id' => $actorId,
            'rectification_role' => $role,
            'source_channel' => $sourceChannel,
            'request_id' => trim((string) ($actor['request_id'] ?? '')),
        ];
    }

    private function auditBase(array $actor, array $context, array $classification): array
    {
        $requestId = $actor['request_id'];
        if ($requestId === '') {
            throw SifException::validation('Rectification request_id is required for audit');
        }

        $correlationId = trim((string) ($context['correlation_id'] ?? $requestId));
        if ($correlationId === '' || mb_strlen($correlationId, 'UTF-8') > 120) {
            throw SifException::validation('Invalid rectification correlation_id');
        }

        return [
            'request_id' => $requestId,
            'correlation_id' => $correlationId,
            'causation_id' => $context['causation_id'] ?? null,
            'source_environment' => $this->sourceEnvironment,
            'source_channel' => $actor['source_channel'],
            'actor_type' => 'INTERNAL_USER',
            'actor_id' => $actor['actor_id'],
            'actor_role' => $actor['rectification_role'],
            'reason_code' => $classification['reason_code'],
        ];
    }

    private function appendFailureAudit(array $audit, array $prepared, \Throwable $exception): void
    {
        try {
            $this->auditEvents->append($this->db, array_merge($audit, [
                'action' => 'RECTIFICATION_CONFIRM',
                'result' => 'FAILED',
                'resource_type' => 'FACTURA',
                'resource_id' => $prepared['invoice']['UUID_FACTURA'],
                'before_snapshot' => $this->invoiceSnapshot($prepared['invoice']),
                'changeset' => [
                    'classification' => $prepared['classification'],
                    'fingerprint' => $prepared['fingerprint'],
                ],
                'error_code' => substr(
                    strtoupper(str_replace('\\', '_', $exception::class)),
                    0,
                    80
                ),
            ]));
        } catch (\Throwable) {
            // Preserve the original command failure.
        }
    }

    private function fingerprintSnapshot(array $invoice): array
    {
        $snapshot = [];

        foreach ([
            'UUID_FACTURA',
            'NUM_VISIBLE',
            'TIPUS_SERIE',
            'ANY_FACT',
            'TIPUS_FACTURA',
            'DATA_EMISSIO',
            'BILLING_NOM_RAO',
            'BILLING_NIF_CIF',
            'BILLING_ADRECA',
            'BILLING_CP',
            'BILLING_POBLACIO',
            'BILLING_PROVINCIA',
            'BILLING_PAIS',
            'BILLING_EMAIL',
            'IMPORT_BASE',
            'BASE_IMPOSABLE',
            'IVA_REGIM',
            'IVA_PCT',
            'IVA_IMPORT',
            'CAUSA_EXEMPCIO_NO_SUBJECTA',
            'TOTAL',
        ] as $field) {
            $snapshot[$field] = $invoice[$field] ?? null;
        }

        return $snapshot;
    }

    private function invoiceSnapshot(array $invoice): array
    {
        $snapshot = [];

        foreach ([
            'UUID_FACTURA',
            'NUM_VISIBLE',
            'TIPUS_SERIE',
            'ANY_FACT',
            'TIPUS_FACTURA',
            'ESTAT_FACTURA',
            'ESTAT_COBRAMENT',
            'ESTAT_AEAT',
            'IMPORT_BASE',
            'BASE_IMPOSABLE',
            'IVA_REGIM',
            'IVA_PCT',
            'IVA_IMPORT',
            'CAUSA_EXEMPCIO_NO_SUBJECTA',
            'TOTAL',
        ] as $field) {
            $snapshot[$field] = $invoice[$field] ?? null;
        }

        return $snapshot;
    }

    private function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
            ->format('Y-m-d H:i:s');
    }
}

