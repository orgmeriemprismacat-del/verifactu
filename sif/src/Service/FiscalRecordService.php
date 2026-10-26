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
        private FiscalRecordPayloadBuilder $payloads
    ) {
    }

    public function createCancellationByUuid(string $uuidFactura, array $input): array
    {
        return $this->create('ANULACIO', 'uuid', $uuidFactura, $input);
    }

    public function createCancellationByNumVisible(string $numVisible, array $input): array
    {
        return $this->create('ANULACIO', 'num_visible', $numVisible, $input);
    }

    public function createSubsanationByUuid(string $uuidFactura, array $input): array
    {
        return $this->create('SUBSANACIO', 'uuid', $uuidFactura, $input);
    }

    public function createSubsanationByNumVisible(string $numVisible, array $input): array
    {
        return $this->create('SUBSANACIO', 'num_visible', $numVisible, $input);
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
                (new FiscalRecordTransitionValidator())->validate($invoice, $previous, $payload);
            }
            return ['source_fingerprint' => $source, 'record_input' => $input,
                'idempotency_key' => $key, 'request_hash' => $payload['request_hash'],
                'payload' => $this->records->previewPayload($db, $recordType, $payload),
                'existing_result' => $existing];
        });
    }

    private function create(string $recordType, string $selectorType, string $selector, array $input): array
    {
        try {
            return $this->createOrReuse($recordType, $selectorType, $selector, $input);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            return $this->reuseAfterDuplicate($recordType, $selectorType, $selector, $input);
        }
    }

    private function createOrReuse(string $recordType, string $selectorType, string $selector, array $input): array
    {
        return $this->transactions->run(function (\PDO $db) use ($recordType, $selectorType, $selector, $input): array {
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
            $existing = $this->records->findQueuedResult($db, $key, true, $payload['request_hash']);
            if ($existing !== null) {
                return $existing;
            }

            // A replay is resolved first: successful annulment changes the
            // source itself, so checking stale-source before reuse breaks ACK
            // loss recovery. A genuinely new command is checked under both locks.
            $this->assertExpectedSource($invoice, $previous, $input);
            (new FiscalRecordTransitionValidator())->validate($invoice, $previous, $payload);

            return $this->records->create(
                $db,
                $invoice,
                $recordType,
                $key,
                $payload,
                $recordType === 'ANULACIO'
            );
        });
    }

    private function reuseAfterDuplicate(
        string $recordType,
        string $selectorType,
        string $selector,
        array $input
    ): array {
        return $this->transactions->run(function (\PDO $db) use ($recordType, $selectorType, $selector, $input): array {
            $invoice = $this->loadInvoice($db, $selectorType, $selector, true);
            $previous = $this->records->latestForInvoice($db, $invoice['UUID_FACTURA'], true);
            if ($previous === null) {
                throw new \RuntimeException('Duplicate key detected, but fiscal record could not be loaded.');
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
            $existing = $this->records->findQueuedResult($db, $key, true, $payload['request_hash']);
            if ($existing === null) {
                throw new \RuntimeException('Duplicate key detected, but queued fiscal record could not be loaded.');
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
