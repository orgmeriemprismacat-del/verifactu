<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Contract\FiscalCorrectionCaseSourceInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\FiscalRecordRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Server source/preflight adapter. Fiscal rules remain in the canonical services. */
final class FiscalCorrectionCaseSource implements FiscalCorrectionCaseSourceInterface
{
    public function __construct(private PDO $db, private array $config) {}

    public function build(array $actor, array $request, string $caseUuid): array
    {
        // Invoice review is the only producer integrated by this front. A name,
        // source UUID or human attestation cannot attest a cancellation/change.
        if (($request['source_type'] ?? '') !== 'INVOICE_REVIEW'
            || ($request['source_id'] ?? '') !== $request['uuid_factura']) {
            throw SifException::conflict('UC-074 source requires its owning business adapter');
        }
        [$invoice, $record, $queue] = $this->readSource($request['uuid_factura']);
        $sourceHash = (new FiscalCorrectionSourceFingerprint())->calculate($invoice, $record);
        $businessHash = self::businessFingerprint($request, $caseUuid, $invoice, $record, $queue);
        $cause = $request['cause'];
        $details = $request['details'];
        $base = [
            'decision' => 'REVIEW_REQUIRED', 'target_uc' => 'UC-008/081',
            'reason_code' => 'SOURCE_REVIEW_REQUIRED',
            'justification' => 'Cal revisar els fets i la font abans de proposar un efecte fiscal.',
            'source_fingerprint' => $sourceHash, 'business_source_fingerprint' => $businessHash,
            'plan' => [], 'available' => false,
            'display' => ['invoice_number' => (string) $invoice['NUM_VISIBLE'],
                'original_total' => (string) $invoice['TOTAL'], 'currency' => 'EUR'],
        ];
        try {
            if (in_array($cause, ['RECIPIENT_CORRECTION', 'RECTIFICATION'], true)) {
                $this->keys($details, $cause === 'RECIPIENT_CORRECTION'
                    ? ['billing'] : ['invoice_type', 'correction']);
                if ($cause === 'RECIPIENT_CORRECTION') {
                    $correction = ['reason' => $cause, 'mode' => 'SUBSTITUCIO',
                        'amount' => $invoice['TOTAL'],
                        'billing' => $details['billing'] ?? null];
                    $invoiceType = 'R4';
                } else {
                    $correction = $details['correction'] ?? null;
                    if (!is_array($correction)) {
                        throw SifException::validation('UC-074 correction is required');
                    }
                    // Existing human legal classification, never an automatic
                    // price/sign/cancellation to R-type heuristic.
                    $invoiceType = $details['invoice_type'] ?? '';
                    $correction['reason'] = isset($correction['specialist_line_scope'])
                        ? 'SPECIALIST_LINE_CORRECTION' : 'DOCUMENTED_MANUAL_RECTIFICATION';
                }
                // A native specialist scope has a deterministic chain
                // reference, not a generic case reference. The case itself
                // still binds request, actor, source fingerprint and payload.
                $correction['reference'] = self::rectificationReference($caseUuid,$request['uuid_factura'],$correction);
                $approval = ['reason_code' => $correction['reason'],
                    'invoice_type' => $invoiceType,
                    'rectification_mode' => $correction['mode'] ?? ''];
                $candidate = $this->classifier()->proposeRectification(
                    $actor, $request['uuid_factura'], $correction, $approval
                );
                if (!hash_equals($sourceHash, $candidate['source_fingerprint'])) {
                    throw SifException::conflict('UC-074 source changed during proposal');
                }
                $immutable = json_decode((string) $record['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR);
                $originalFiscalTotal = $immutable['aeat']['record']['ImporteTotal'] ?? null;
                if (!is_string($originalFiscalTotal)) {
                    throw SifException::conflict('UC-074 original immutable amount is unavailable');
                }
                $totals = $candidate['preview']['totals'];
                $billing = $candidate['preview']['billing'];
                $line = $candidate['preview']['lines'][0];
                $display = array_replace($base['display'], ['original_total' => $originalFiscalTotal]) + [
                    'description' => $request['business_facts'],
                    'amount' => (string) $totals['total'], 'mode' => $correction['mode'],
                    'invoice_type' => $invoiceType, 'base' => (string) $totals['taxable_base'],
                    'tax_rate' => (string) $totals['iva_pct'], 'tax_amount' => (string) $totals['iva_import'],
                    'difference' => (new RectificationFiscalEffectCalculator())->effect(
                        $correction['mode'], (string) $totals['total'], $originalFiscalTotal),
                    'concept' => (string) $line['concept'], 'quantity' => (string) $line['quantity'],
                    'unit_price' => (string) $line['unit_price'], 'discount_amount' => (string) $line['discount_amount'],
                ];
                foreach (['name', 'nif', 'address', 'cp', 'city', 'province', 'country'] as $field) {
                    if (is_string($billing[$field] ?? null)) $display['billing_' . $field] = $billing[$field];
                }
                return array_replace($base, [
                    'decision' => 'RECTIFICATION', 'target_uc' => 'UC-005',
                    'reason_code' => $approval['reason_code'],
                    'justification' => 'Rectificació validada pel servei canònic; requereix confirmació humana. No ordena cap devolució.',
                    'plan' => ['correction' => $candidate['correction'], 'approval' => $approval,
                        'payload_idempotency_key' => $candidate['payload_idempotency_key'],
                        'invoice_payload' => $candidate['invoice_payload'], 'payload_hash' => $candidate['payload_hash']],
                    'available' => true,
                    'display' => $display,
                ]);
            }
            if (in_array($cause, ['REGISTRATION_CANCELLATION', 'REGISTRATION_SUBSANATION'], true)) {
                $cancellation = $cause === 'REGISTRATION_CANCELLATION';
                $this->keys($details, $cancellation ? ['reason', 'detail'] : ['correction_summary']);
                $input = ['reason' => $cancellation ? 'IMPROPER_REGISTRATION' : 'REGISTRATION_REPAIR',
                    'detail' => $this->text($details['detail'] ?? $request['business_facts'], 4000),
                    'created_by' => $actor['actor_id'], 'reference' => 'UC074:' . $caseUuid];
                $rejected = strtoupper((string) $record['ESTAT_AEAT']) === 'REJECTED';
                $neverSent = strtoupper((string) $record['ESTAT_AEAT']) === 'PENDING'
                    && ($queue['status'] ?? null) === 'PENDING' && ($queue['attempts'] ?? null) === 0;
                if ($cancellation) {
                    $input['cancellation_mode'] = $rejected ? 'RECHAZO_PREVIO' : ($neverSent ? 'SIN_REGISTRO_PREVIO' : 'NORMAL');
                } else {
                    $input['correction_summary'] = $this->text($details['correction_summary'] ?? '', 2000, 12);
                    // Reuse UC076's authoritative immutable-invoice resolver,
                    // including source/hash/queue evidence revalidated by its writer.
                    $previous = $record + ['QUEUE_STATUS' => $queue['status'] ?? null,
                        'QUEUE_ATTEMPTS' => $queue['attempts'] ?? null];
                    $input += (new TransactionRunner($this->db))->run(function (PDO $db) use ($invoice, $previous): array {
                        return (new FiscalSubsanationFrozenInvoiceSource())->resolve($db, $invoice, $previous);
                    });
                    $input['subsanation_kind'] = $input['subsanation_state']['recommended_kind'];
                }
                $type = $cancellation ? 'ANULACIO' : 'SUBSANACIO';
                $preview = $this->records()->previewByUuid($request['uuid_factura'], $type, $input);
                if (!hash_equals($sourceHash, $preview['source_fingerprint'])) {
                    throw SifException::conflict('UC-074 registration changed during proposal');
                }
                return array_replace($base, ['decision' => $type,
                    'target_uc' => $cancellation ? 'UC-075' : 'UC-076',
                    'reason_code' => $input['reason'],
                    'justification' => $cancellation
                        ? 'Anul·lació de registre improcedent, sense devolució bancària automàtica.'
                        : 'Subsanació del registre amb les dades immutables de la factura; no modifica la factura emesa.',
                    'plan' => ['record_input' => $preview['record_input'],
                        'idempotency_key' => $preview['idempotency_key'], 'request_hash' => $preview['request_hash']],
                    'available' => true,
                    'display' => $base['display'] + ['amount' => '0.00',
                        'mode' => $input['cancellation_mode'] ?? $input['subsanation_kind']],
                ]);
            }
            if ($cause === 'NO_CHANGE_REVIEW') {
                $this->keys($details, []);
                (new FiscalCorrectionSourceGuard())->assertUsable($invoice, $record);
                if (in_array(strtoupper((string) $invoice['ESTAT_FACTURA']), ['CANCELLED', 'RECTIFIED'], true)) {
                    throw SifException::conflict('Source requires fiscal review');
                }
                $cfg = $this->config['fiscal_correction'];
                if (($cfg['no_effect_enabled'] ?? false) !== true) {
                    return array_replace($base, ['reason_code' => 'NO_EFFECT_ROUTE_UNAVAILABLE']);
                }
                $input = ['reason_code' => 'DOCUMENT_REVIEW_UNCHANGED',
                    'source_operation_type' => 'INVOICE_REVIEW', 'source_operation_id' => $caseUuid,
                    'approval_evidence' => ['legal_basis' => $request['legal_basis'],
                        'business_facts' => $request['business_facts'], 'no_fiscal_change_confirmed' => true]];
                (new FiscalNoEffectApprovalPolicy($cfg['policy_version'],
                    $cfg['no_effect_reason_codes'], $cfg['no_effect_operation_types']))->classify($input);
                return array_replace($base, ['decision' => 'NO_FISCAL_EFFECT', 'target_uc' => 'UC-074',
                    'reason_code' => 'DOCUMENT_REVIEW_UNCHANGED',
                    'justification' => 'Tancament d’una revisió documental sense modificar dades, imports, pagaments o operacions acadèmiques.',
                    'plan' => ['no_effect_input' => $input], 'available' => true,
                    'display' => $base['display'] + ['amount' => '0.00'],
                ]);
            }
            if ($cause === 'BEFORE_PAYMENT') {
                $this->keys($details, []);
                return array_replace($base, ['target_uc' => 'UC-004', 'reason_code' => 'UC004_NOT_IMPLEMENTED',
                    'justification' => 'L’emissió abans de cobrament depèn d’UC-004, pendent d’implementació.']);
            }
            if ($cause === 'NEW_ORDINARY') {
                $this->keys($details, ['operation_uuid']);
                // Invoice review cannot supply an authoritative commercial
                // issuance payload by declaring an operation UUID or an amount.
                return array_replace($base, ['target_uc' => 'UC-001', 'reason_code' => 'COMMERCIAL_SOURCE_REQUIRED',
                    'justification' => 'Cal la proposta autoritativa de l’operació comercial i la seva cobertura UC-001; no es clona la factura revisada.']);
            }
            $this->keys($details, []);
            return $base;
        } catch (SifException $e) {
            if ($e->getCode() !== 409) { throw $e; }
            return $base; // durable manual review, never substitute a fiscal route
        }
    }

    public static function rectificationReference(string $caseUuid,string $original,array $correction):string
    {
        if(!isset($correction['specialist_line_scope']))return 'UC074:'.$caseUuid;
        $scope=$correction['specialist_line_scope'];
        if(!is_array($scope)||($scope['schema']??null)!=='SPECIALIST_LINE_CHAIN_V1'
            ||($scope['original']??null)!==$original||($correction['reason']??null)!=='SPECIALIST_LINE_CORRECTION')
            throw SifException::validation('UC-074 specialist chain scope does not bind source invoice');
        return 'SPECIALIST-CHAIN:'.(new PayloadIdempotencyValidator())->calculateHash($scope);
    }

    public function verify(array $actor, array $case): void
    {
        [$invoice, $record, $queue] = $this->readSource($case['uuid_factura']);
        $source = (new FiscalCorrectionSourceFingerprint())->calculate($invoice, $record);
        $business = self::businessFingerprint($case['request'], $case['case_uuid'], $invoice, $record, $queue);
        if (!hash_equals($case['proposal']['source_fingerprint'], $source)
            || !hash_equals($case['proposal']['business_source_fingerprint'], $business)) {
            throw SifException::conflict('UC-074 source changed; a new proposal is required');
        }
    }

    public static function businessFingerprint(array $request, string $caseUuid, array $invoice, array $record, ?array $queue): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash([
            'purpose' => 'UC074_INVOICE_REVIEW_V1', 'case_uuid' => $caseUuid, 'request' => $request,
            'invoice_state' => $invoice['ESTAT_FACTURA'] ?? null,
            'invoice_aeat' => $invoice['ESTAT_AEAT'] ?? null,
            'record_aeat' => $record['ESTAT_AEAT'] ?? null,
            'source_fingerprint' => (new FiscalCorrectionSourceFingerprint())->calculate($invoice, $record),
            'delivery' => $queue === null ? null : array_intersect_key($queue, array_flip(['status', 'attempts'])),
        ]);
    }

    private function readSource(string $uuid): array
    {
        $repo = new ManualPaymentInvoiceRepository();
        $invoice = $repo->findByUuid($this->db, $uuid);
        $record = $repo->findLatestFiscalRecordByUuid($this->db, $uuid);
        if ($invoice === null || $record === null) {
            throw SifException::conflict('UC-074 requires a SIF invoice and its immutable fiscal record');
        }
        $queue = (new FiscalRecordRepository(new HashCalculator()))->queueStateForRecord(
            $this->db, $uuid, (int) $record['FISCAL_ORDER']
        );
        return [$invoice, $record, $queue];
    }

    private function classifier(): FiscalCorrectionClassifier
    {
        $cfg = $this->config['fiscal_correction'];
        return new FiscalCorrectionClassifier($this->db, new TransactionRunner($this->db),
            new ManualPaymentInvoiceRepository(), new FiscalCorrectionDecisionRepository(),
            new SifAuditEventRepository(new UuidGenerator()), new FiscalCorrectionDecisionGuard(),
            new ManualRectificationPayloadBuilder(), new RectificationDecisionFingerprint(),
            $this->config['env'], $cfg['policy_version']);
    }
    private function records(): FiscalRecordService
    {
        return new FiscalRecordService(new TransactionRunner($this->db), new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()), new FiscalRecordPayloadBuilder());
    }
    private function keys(array $input, array $allowed): void
    {
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw SifException::validation('Unsupported UC-074 cause detail');
        }
    }
    private function text(mixed $value, int $max, int $min = 1): string
    {
        if (!is_string($value) || strlen(trim($value)) < $min || strlen(trim($value)) > $max) {
            throw SifException::validation('Invalid UC-074 cause detail');
        }
        return trim($value);
    }
}
