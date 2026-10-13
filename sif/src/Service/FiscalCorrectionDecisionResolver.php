<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

final class FiscalCorrectionDecisionResolver
{
    public function __construct(
        private FiscalCorrectionDecisionRepository $decisions,
        private FiscalCorrectionDecisionGuard $guard,
        private ?RectificationDecisionFingerprint $correctionFingerprints = null,
        private ?string $expectedPolicyVersion = null,
        private ?string $expectedSourceEnvironment = null,
        private bool $requireSourceFingerprint = false,
        private ?ManualPaymentInvoiceRepository $invoices = null,
        private ?FiscalCorrectionSourceFingerprint $sourceFingerprints = null,
        private ?FiscalCorrectionSourceGuard $sourceGuard = null,
        private ?FiscalRectificationTypeCompatibility $typeCompatibility = null
    ) {
        $this->correctionFingerprints ??= new RectificationDecisionFingerprint();
        $this->invoices ??= new ManualPaymentInvoiceRepository();
        $this->sourceFingerprints ??= new FiscalCorrectionSourceFingerprint();
        $this->sourceGuard ??= new FiscalCorrectionSourceGuard();
        $this->typeCompatibility ??= new FiscalRectificationTypeCompatibility();
        if ($this->expectedPolicyVersion !== null) {
            $this->expectedPolicyVersion = trim($this->expectedPolicyVersion);
            if ($this->expectedPolicyVersion === '') {
                throw new \RuntimeException(
                    'UC-74 expected policy version must not be empty'
                );
            }
        }
        if ($this->expectedSourceEnvironment !== null) {
            $this->expectedSourceEnvironment = strtoupper(
                trim($this->expectedSourceEnvironment)
            );
            if ($this->expectedSourceEnvironment === '') {
                throw new \RuntimeException(
                    'UC-74 expected source environment must not be empty'
                );
            }
        }

        if ($this->requireSourceFingerprint
            && ($this->expectedPolicyVersion === null || $this->expectedSourceEnvironment === null)
        ) {
            throw new \RuntimeException(
                'UC-74 strict source verification requires fiscal policy and source environment'
            );
        }
    }

    public function resolve(
        \PDO $db,
        string $decisionEventUuid,
        string $uuidFactura,
        array $input
    ): array {
        $decisionEventUuid = trim($decisionEventUuid);
        $uuidFactura = trim($uuidFactura);

        if ($decisionEventUuid === '') {
            throw SifException::validation('UC-74 classification event UUID is required');
        }
        if ($uuidFactura === '') {
            throw SifException::validation('SIF invoice UUID is required for UC-74 classification');
        }

        $event = $this->decisions->findApprovedByUuid($db, $decisionEventUuid);
        if ($event === null) {
            throw SifException::validation('UC-74 classification event was not found');
        }

        if (
            strtoupper(trim((string) ($event['ACTION'] ?? ''))) !== 'FISCAL_CORRECTION_CLASSIFIED'
            || strtoupper(trim((string) ($event['RESULT'] ?? ''))) !== 'SUCCEEDED'
            || strtoupper(trim((string) ($event['RESOURCE_TYPE'] ?? ''))) !== 'FACTURA'
        ) {
            throw SifException::conflict('Referenced audit event is not an approved UC-74 classification');
        }

        $resourceId = trim((string) ($event['RESOURCE_ID'] ?? ''));
        if ($resourceId === '' || !hash_equals($uuidFactura, $resourceId)) {
            throw SifException::conflict('UC-74 classification belongs to a different invoice');
        }

        if ($this->expectedSourceEnvironment !== null
            && !hash_equals(
                $this->expectedSourceEnvironment,
                strtoupper(trim((string) ($event['SOURCE_ENVIRONMENT'] ?? '')))
            )
        ) {
            throw SifException::conflict(
                'UC-74 classification belongs to a different SIF environment'
            );
        }

        // Legacy audit fixtures have no immutable source evidence. They can be
        // resolved only by callers that explicitly keep the permissive constructor
        // default. The signed UC-005 endpoint MUST set requireSourceFingerprint=true.
        $currentInvoice = null;

        $changeset = $this->decodeChangeset($event['CHANGESET_JSON'] ?? null);
        $classification = $changeset['classification'] ?? null;
        if (!is_array($classification)) {
            throw SifException::conflict('UC-74 classification event has no immutable classification payload');
        }

        $expectedSourceFingerprint = strtolower(trim((string) (
            $changeset['source_fingerprint'] ?? ''
        )));
        if ($expectedSourceFingerprint === '') {
            if ($this->requireSourceFingerprint) {
                throw SifException::conflict(
                    'UC-74 classification event has no immutable source fingerprint'
                );
            }
        } else {
            $currentInvoice = $this->invoices->findByUuid($db, $uuidFactura);
            if ($currentInvoice === null) {
                throw SifException::conflict(
                    'UC-74 classification source invoice is no longer available'
                );
            }
            if (preg_match('/^[a-f0-9]{64}$/D', $expectedSourceFingerprint) !== 1) {
                throw SifException::conflict(
                    'UC-74 classification event has an invalid source fingerprint'
                );
            }

            $currentFiscalRecord = $this->invoices->findLatestFiscalRecordByUuid(
                $db,
                $uuidFactura
            );
            if ($currentFiscalRecord === null) {
                throw SifException::conflict(
                    'UC-74 classification source is no longer available'
                );
            }

            $this->sourceGuard->assertUsable(
                $currentInvoice,
                $currentFiscalRecord
            );
            $actualSourceFingerprint = $this->sourceFingerprints->calculate(
                $currentInvoice,
                $currentFiscalRecord
            );
            if (!hash_equals($expectedSourceFingerprint, $actualSourceFingerprint)) {
                throw SifException::conflict(
                    'Original invoice changed after UC-74 fiscal approval'
                );
            }
        }

        $expectedCorrectionFingerprint = strtolower(trim((string) (
            $changeset['correction_fingerprint'] ?? ''
        )));
        if (preg_match('/^[a-f0-9]{64}$/D', $expectedCorrectionFingerprint) !== 1) {
            throw SifException::conflict(
                'UC-74 classification event has no valid correction fingerprint'
            );
        }

        $actualCorrectionFingerprint = $this->correctionFingerprints->calculate($input);
        if (!hash_equals($expectedCorrectionFingerprint, $actualCorrectionFingerprint)) {
            throw SifException::conflict(
                'Rectification request differs from the correction classified by UC-74'
            );
        }

        $resolved = $this->guard->assertRectification($classification, $input);
        if ($currentInvoice !== null) {
            $this->typeCompatibility->assertCompatible(
                $currentInvoice,
                $resolved['invoice_type']
            );
        }

        if ($this->expectedPolicyVersion !== null
            && !hash_equals(
                $this->expectedPolicyVersion,
                trim((string) ($resolved['policy_version'] ?? ''))
            )
        ) {
            throw SifException::conflict(
                'UC-74 classification was approved under a stale fiscal policy version'
            );
        }

        $resolved['correction_fingerprint'] = $expectedCorrectionFingerprint;
        if ($expectedSourceFingerprint !== '') {
            $resolved['source_fingerprint'] = $expectedSourceFingerprint;
        }

        // Modern human UC-074 approvals also bind the immutable invoice
        // source. A changed ALTA/hash invalidates the approval before UC-005
        // preview/confirm; older evidence remains recognized only by legacy
        // callers until they migrate to this stronger contract.
        $sourceExpected = strtolower(trim((string) ($changeset['source_fingerprint'] ?? '')));
        if ($sourceExpected !== '') {
            if (preg_match('/^[a-f0-9]{64}$/D', $sourceExpected) !== 1) {
                throw SifException::conflict('UC-074 source fingerprint is malformed');
            }
            $invoices = new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository();
            $invoice = $invoices->findByUuid($db, $uuidFactura);
            $fiscalRecord = $invoices->findLatestFiscalRecordByUuid($db, $uuidFactura);
            if ($invoice === null || $fiscalRecord === null) {
                throw SifException::conflict('UC-074 source fiscal invoice is no longer available');
            }
            $currentSource = (new FiscalCorrectionSourceFingerprint())
                ->calculate($invoice, $fiscalRecord);
            if (!hash_equals($sourceExpected, $currentSource)) {
                throw SifException::conflict(
                    'UC-074 classification source invoice changed after fiscal approval'
                );
            }
            $resolved['source_fingerprint'] = $sourceExpected;
        }

        $eventReason = strtoupper(trim((string) ($event['REASON_CODE'] ?? '')));
        if ($eventReason === '' || !hash_equals($resolved['reason_code'], $eventReason)) {
            throw SifException::conflict('UC-74 classification reason does not match audit evidence');
        }

        $resolved['decision_event_uuid'] = strtolower($decisionEventUuid);
        $resolved['decision_recorded_at'] = (string) ($event['RECORDED_AT'] ?? '');

        return $resolved;
    }

    private function decodeChangeset(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || trim($value) === '') {
            throw SifException::conflict('UC-74 classification evidence is empty');
        }

        try {
            $decoded = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC-74 classification evidence is malformed');
        }

        if (!is_array($decoded)) {
            throw SifException::conflict('UC-74 classification evidence is malformed');
        }

        return $decoded;
    }
}
