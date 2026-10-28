<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalRecordRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

final class FiscalRecordService
{
    public function __construct(
        private TransactionRunner $transactions,
        private ManualPaymentInvoiceRepository $invoices,
        private FiscalRecordRepository $records,
        private FiscalRecordPayloadBuilder $payloads,
        private ?FiscalRecordUc074EvidenceGuard $uc074Guard = null,
        private ?FiscalRecordUc074SubsanationSourceVerifier $subsanationSourceVerifier = null,
        private ?FiscalRecordLegacyTestAuthorization $legacyTestAuthorization = null,
        private ?FiscalRecordExecutionObserver $executionObserver = null
    ) {
    }

    public function createCancellationByUuid(string $uuidFactura, array $input): array
    {
        $this->assertLegacyTestAuthorization();
        return $this->create('ANULACIO', 'uuid', $uuidFactura, $input);
    }

    public function createCancellationByNumVisible(string $numVisible, array $input): array
    {
        $this->assertLegacyTestAuthorization();
        return $this->create('ANULACIO', 'num_visible', $numVisible, $input);
    }

    public function createSubsanationByUuid(string $uuidFactura, array $input): array
    {
        $this->assertLegacyTestAuthorization();
        return $this->create('SUBSANACIO', 'uuid', $uuidFactura, $input);
    }

    public function createSubsanationByNumVisible(string $numVisible, array $input): array
    {
        $this->assertLegacyTestAuthorization();
        return $this->create('SUBSANACIO', 'num_visible', $numVisible, $input);
    }

    /**
     * Legacy no-approval writers cannot be invoked by a new PHP caller merely
     * by constructing FiscalRecordService. Only an explicitly constructed
     * TEST capability permits them; UC-074 approved entries are independent.
     */
    private function assertLegacyTestAuthorization(): void
    {
        if ($this->legacyTestAuthorization === null) {
            throw SifException::forbidden(
                'UC-074 requires a classified approval for fiscal record mutation'
            );
        }
    }

    /**
     * UC-074-controlled fiscal operation. The original and decision are checked
     * together under FOR UPDATE by the SAME transaction as the fiscal writer.
     * Legacy local CLI methods remain separate until an authorized cutover.
     */
    public function createApprovedCancellationByUuid(
        string $uuidFactura, array $input, string $decisionEventUuid,
        ?FiscalRecordUc075ExecutionContext $execution = null
    ): array {
        if ($execution === null) {
            throw SifException::forbidden('UC-075 cancellation requires an authenticated execution actor');
        }
        return $this->create('ANULACIO', 'uuid', $uuidFactura, $this->boundInput($input, $decisionEventUuid),
            $decisionEventUuid, $execution);
    }

    public function createApprovedSubsanationByUuid(
        string $uuidFactura, array $input, string $decisionEventUuid
    ): array {
        return $this->create('SUBSANACIO', 'uuid', $uuidFactura, $this->boundInput($input, $decisionEventUuid), $decisionEventUuid);
    }

    private function boundInput(array $input, string $eventUuid): array
    {
        if ($this->uc074Guard === null) {
            throw SifException::unavailable('UC-074 fiscal record approval guard is not configured');
        }
        if (array_key_exists('classification_event_uuid', $input)) {
            throw SifException::validation('UC-074 classification reference must be separate from input');
        }
        $input['classification_event_uuid'] = strtolower(trim($eventUuid));
        return $input;
    }

    /** Validate the existing record pipeline without persisting a new record. */
    public function previewByUuid(string $uuidFactura, string $recordType, array $input): array
    {
        if (!in_array($recordType, ['ANULACIO', 'SUBSANACIO'], true)) {
            throw SifException::validation('Unsupported fiscal record preview type');
        }
        return $this->transactions->run(function (\PDO $db) use ($uuidFactura, $recordType, $input): array {
            $invoice = $this->loadInvoice($db, 'uuid', $uuidFactura, true);
            $this->assertVerifactuInvoice($invoice);
            $previous = $this->records->latestForInvoice($db, $invoice['UUID_FACTURA'], true);
            if ($previous === null) {
                throw SifException::validation('Invoice has no fiscal registration record');
            }
            $delivery = $this->records->queueStateForRecord(
                $db, (string) $invoice['UUID_FACTURA'], (int) $previous['FISCAL_ORDER'], true
            );
            $previous['QUEUE_STATUS'] = $delivery['status'] ?? null;
            $previous['QUEUE_ATTEMPTS'] = $delivery['attempts'] ?? null;
            $source = (new FiscalCorrectionSourceFingerprint())->calculate($invoice, $previous);
            if (!array_key_exists('expected_source_fingerprint', $input)) {
                $input['expected_source_fingerprint'] = $source;
            }
            $this->assertExpectedSource($invoice, $previous, $input);
            $payload = $recordType === 'ANULACIO'
                ? $this->payloads->cancellation($invoice, $previous, $input)
                : $this->payloads->subsanation($invoice, $previous, $input);
            $key = $this->payloads->idempotencyKey($recordType, $invoice, $payload, $input);
            $existing = $this->records->findQueuedResult($db, $key, true, $payload['request_hash']);
            if ($existing === null) {
                $payload = (new FiscalRecordUc075CancellationOrigin())->restore($db, $invoice, $previous, $payload);
                (new FiscalRecordTransitionValidator())->validate($invoice, $previous, $payload);
            }
            return ['source_fingerprint' => $source, 'record_input' => $input,
                'idempotency_key' => $key, 'request_hash' => $payload['request_hash'],
                'payload' => $this->records->previewPayload($db, $recordType, $payload),
                'existing_result' => $existing];
        });
    }

    private function create(
        string $recordType, string $selectorType, string $selector, array $input,
        ?string $approvalEventUuid = null, ?FiscalRecordUc075ExecutionContext $execution = null
    ): array
    {
        try {
            return $this->createOrReuse($recordType, $selectorType, $selector, $input, $approvalEventUuid, $execution);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            return $this->reuseAfterDuplicate($recordType, $selectorType, $selector, $input, $approvalEventUuid, $exception);
        }
    }

    private function createOrReuse(
        string $recordType, string $selectorType, string $selector, array $input, ?string $approvalEventUuid,
        ?FiscalRecordUc075ExecutionContext $execution
    ): array
    {
        return $this->transactions->run(function (\PDO $db) use (
            $recordType, $selectorType, $selector, $input, $approvalEventUuid, $execution
        ): array {
            // Even an explicitly issued TEST capability cannot write via a
            // PDO connection pointing at any real production/DEV/PRE DB.
            if ($approvalEventUuid === null) {
                $this->legacyTestAuthorization?->assertConnection($db);
            }
            $invoice = $this->loadInvoice($db, $selectorType, $selector, true);
            $this->assertVerifactuInvoice($invoice);
            $previous = $this->records->latestForInvoice($db, $invoice['UUID_FACTURA'], true);
            if ($previous === null) {
                throw SifException::validation('Invoice has no fiscal registration record');
            }
            $delivery = $this->records->queueStateForRecord(
                $db,
                (string) $invoice['UUID_FACTURA'],
                (int) $previous['FISCAL_ORDER'],
                true
            );
            $previous['QUEUE_STATUS'] = $delivery['status'] ?? null;
            $previous['QUEUE_ATTEMPTS'] = $delivery['attempts'] ?? null;

            $payload = $recordType === 'ANULACIO'
                ? $this->payloads->cancellation($invoice, $previous, $input)
                : $this->payloads->subsanation($invoice, $previous, $input);
            $key = $this->payloads->idempotencyKey($recordType, $invoice, $payload, $input);
            $existing = $this->records->findQueuedResult($db, $key, true, $payload['request_hash'], $approvalEventUuid);
            if ($existing !== null) {
                // A replay has the exact same invoice and command hash, including
                // the approval UUID. Never issue an additional fiscal record.
                return $existing;
            }

            // Preserve main source binding after exact replay lookup.
            $this->assertExpectedSource($invoice, $previous, $input);

            if ($approvalEventUuid !== null) {
                if ($this->uc074Guard === null) {
                    throw SifException::unavailable('UC-074 fiscal record approval guard is missing');
                }
                // Existing exact replays have already returned above; a NEW
                // approved correction requires the canonical original AEAT
                // snapshot, otherwise the fiscal writer must never run.
                $payload = (new FiscalRecordUc075CancellationOrigin())->restore(
                    $db, $invoice, $previous, $payload
                );
                (new FiscalRecordUc074AeatOriginGuard())->assertOfficial($payload, $invoice);
                if ($recordType === 'SUBSANACIO') {
                    ($this->subsanationSourceVerifier
                        ?? new FiscalRecordUc074SubsanationSourceUnavailable())
                        ->assertAuthoritative($db, $invoice, $previous, $input);
                }
                $this->uc074Guard->assertApproved(
                    $db, $approvalEventUuid, $invoice, $previous, $recordType, $input, $payload
                );
                // Preserve an explicit audit-event reference in the immutable
                // fiscal registration payload, not only its request hash.
                $payload['uc074_classification_event_uuid'] = strtolower(trim($approvalEventUuid));
            }

            if ($execution !== null) {
                // Server-owned execution identity is auditable but is not part
                // of the functional request hash: a fresh signed transport can
                // replay the same approved command without another record.
                $payload['uc075_execution'] = $execution->payload();
            }

            (new FiscalRecordTransitionValidator())->validate($invoice, $previous, $payload);

            $result = $this->records->create(
                $db,
                $invoice,
                $recordType,
                $key,
                $payload,
                $recordType === 'ANULACIO'
            );
            if ($execution !== null && $approvalEventUuid !== null) {
                // UC075 and UC076 share the same transaction and fiscal writer.
                $execution->record($db, $approvalEventUuid, $result);
            }
            if ($approvalEventUuid !== null && $this->executionObserver !== null) {
                $this->executionObserver->recorded($db, $result, $approvalEventUuid);
            }
            return $result;
        });
    }

    private function reuseAfterDuplicate(
        string $recordType,
        string $selectorType,
        string $selector,
        array $input,
        ?string $approvalEventUuid, \PDOException $integrityFailure
    ): array {
        return $this->transactions->run(function (\PDO $db) use ($recordType, $selectorType, $selector, $input, $approvalEventUuid, $integrityFailure): array {
            // Even an explicitly issued TEST capability cannot write via a
            // PDO connection pointing at any real production/DEV/PRE DB.
            if ($approvalEventUuid === null) {
                $this->legacyTestAuthorization?->assertConnection($db);
            }
            $invoice = $this->loadInvoice($db, $selectorType, $selector, true);
            $previous = $this->records->latestForInvoice($db, $invoice['UUID_FACTURA'], true);
            if ($previous === null) {
                throw $integrityFailure;
            }
            $delivery = $this->records->queueStateForRecord(
                $db,
                (string) $invoice['UUID_FACTURA'],
                (int) $previous['FISCAL_ORDER'],
                true
            );
            $previous['QUEUE_STATUS'] = $delivery['status'] ?? null;
            $previous['QUEUE_ATTEMPTS'] = $delivery['attempts'] ?? null;

            $payload = $recordType === 'ANULACIO'
                ? $this->payloads->cancellation($invoice, $previous, $input)
                : $this->payloads->subsanation($invoice, $previous, $input);
            $key = $this->payloads->idempotencyKey($recordType, $invoice, $payload, $input);
            $existing = $this->records->findQueuedResult($db, $key, true, $payload['request_hash'], $approvalEventUuid);
            if ($existing === null) {
                // SQLSTATE 23000 also includes failed audit/control constraints.
                // Without an exact committed winner, preserve the actual error.
                throw $integrityFailure;
            }

            return $existing;
        });
    }

    private function loadInvoice(\PDO $db, string $selectorType, string $selector, bool $forUpdate): array
    {
        $invoice = $selectorType === 'uuid'
            ? $this->invoices->findByUuid($db, $selector, $forUpdate)
            : $this->invoices->findByNumVisible($db, $selector, $forUpdate);

        if ($invoice === null) {
            throw SifException::validation('Unknown invoice');
        }

        return $invoice;
    }

    private function assertVerifactuInvoice(array $invoice): void
    {
        if (($invoice['ESTAT_AEAT'] ?? '') === 'NO_VERIFACTU' || ($invoice['ESTAT_FACTURA'] ?? '') === 'HISTORICAL') {
            throw SifException::validation('Historical NO_VERIFACTU invoices do not accept fiscal records');
        }
    }

    private function assertExpectedSource(array $invoice, array $previous, array $input): void
    {
        if (!array_key_exists('expected_source_fingerprint', $input)) return;
        $expected = $input['expected_source_fingerprint'];
        if (!is_string($expected) || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1
            || !hash_equals($expected, (new FiscalCorrectionSourceFingerprint())->calculate($invoice, $previous))) {
            throw SifException::conflict('Fiscal record source changed after the approved proposal');
        }
    }
}
