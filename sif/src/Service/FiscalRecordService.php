<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\AeatPersistedInvoiceSnapshotBuilder;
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
        private ?AeatPersistedInvoiceSnapshotBuilder $subsanations = null
    ) {
        $this->subsanations ??= new AeatPersistedInvoiceSnapshotBuilder();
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

            $input = $this->serverFiscalInput($db, $recordType, $invoice, $previous, $input);
            $payload = $recordType === 'ANULACIO'
                ? $this->payloads->cancellation($invoice, $previous, $input)
                : $this->payloads->subsanation($invoice, $previous, $input);
            $key = $this->payloads->idempotencyKey($recordType, $invoice, $payload, $input);
            $existing = $this->records->findQueuedResult($db, $key, true, $payload['request_hash']);
            if ($existing !== null) {
                return $existing;
            }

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

            $input = $this->serverFiscalInput($db, $recordType, $invoice, $previous, $input);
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

    private function serverFiscalInput(
        \PDO $db,
        string $recordType,
        array $invoice,
        array $previous,
        array $input
    ): array {
        if ($recordType !== 'SUBSANACIO' || !$this->officialEnvironment()) {
            return $input;
        }

        if (array_key_exists('corrected_fields', $input)) {
            throw SifException::validation(
                'Raw AEAT corrected_fields are server-derived and cannot be supplied by clients'
            );
        }

        $previousPayload = json_decode((string) ($previous['PAYLOAD_JSON'] ?? '{}'), true);
        if (!is_array($previousPayload) || !isset($previousPayload['aeat'])) {
            throw SifException::conflict(
                'Official subsanation requires a previous immutable AEAT snapshot'
            );
        }

        $input['corrected_fields'] = $this->subsanations->correctedFields($db, $invoice);

        return $input;
    }

    private function officialEnvironment(): bool
    {
        return in_array(
            strtoupper(trim((string) (getenv('SIF_ENV') ?: 'DEVELOPMENT'))),
            ['PREPROD', 'PREPRODUCTION', 'PROD', 'PRODUCTION'],
            true
        );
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
}
