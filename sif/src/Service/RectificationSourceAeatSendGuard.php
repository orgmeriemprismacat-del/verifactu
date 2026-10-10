<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

final class RectificationSourceAeatSendGuard
{
    public function __construct(
        private ?ManualPaymentInvoiceRepository $invoices = null,
        private ?FiscalCorrectionSourceFingerprint $sourceFingerprints = null,
        private ?RectificationSourceAeatStatePolicy $statePolicy = null
    ) {
        $this->invoices ??= new ManualPaymentInvoiceRepository();
        $this->sourceFingerprints ??= new FiscalCorrectionSourceFingerprint();
        $this->statePolicy ??= new RectificationSourceAeatStatePolicy();
    }

    public function assertSendable(\PDO $db, string $uuidRectification): void
    {
        $uuidRectification = strtolower(trim($uuidRectification));
        if ($uuidRectification === '') {
            throw SifException::validation(
                'Rectification UUID is required for AEAT source validation'
            );
        }

        $stmt = $db->prepare(
            'SELECT UUID_FACTURA_RECTIFICADA
             FROM factura_rectificacio
             WHERE UUID_FACTURA_RECTIFICATIVA = ?
             LIMIT 1'
        );
        $stmt->execute([$uuidRectification]);
        $originalUuid = $stmt->fetchColumn();

        // Not every fiscal record belongs to UC-005. Only enforce this guard
        // when an explicit factura_rectificacio dependency exists.
        if ($originalUuid === false) {
            // Absence of a link must not silently authorize an orphan R1-R5.
            // Only ordinary types admitted by the SIF scope (F1/F2) may
            // bypass UC-005-specific confirmation checks. F3 is explicitly
            // outside the declared scope and must be held for review, not sent.
            // Missing/unknown invoice types fail closed.
            $candidate = $this->invoices->findByUuid($db, $uuidRectification);
            $type = strtoupper(trim((string) ($candidate['TIPUS_FACTURA'] ?? '')));
            if (!in_array($type, ['F1', 'F2'], true)) {
                throw SifException::conflict(
                    'Unlinked or unknown rectification cannot be sent to AEAT'
                );
            }

            return;
        }

        $originalUuid = strtolower(trim((string) $originalUuid));
        if ($originalUuid === '') {
            throw SifException::conflict(
                'Rectification source invoice UUID is unavailable'
            );
        }
        // A rectification cannot refer to itself as the fiscal source.
        // Reject corrupted lineage before reading AEAT state or attempts.
        if (hash_equals($uuidRectification, $originalUuid)) {
            throw SifException::conflict(
                'Rectification cannot reference itself as source invoice'
            );
        }

        $invoice = $this->invoices->findByUuid($db, $originalUuid);
        $fiscalRecord = $this->invoices->findLatestFiscalRecordByUuid(
            $db,
            $originalUuid
        );
        if ($invoice === null || $fiscalRecord === null) {
            throw SifException::conflict(
                'Rectification source fiscal evidence is unavailable'
            );
        }

        $this->statePolicy->assertAccepted($invoice, $fiscalRecord);

        $confirm = $db->prepare(
            "SELECT CHANGESET_JSON
             FROM sif_audit_event
             WHERE ACTION = 'RECTIFICATION_CONFIRM'
               AND RESULT IN ('SUCCEEDED', 'REUSED')
               AND RESOURCE_TYPE = 'FACTURA'
               AND RESOURCE_ID = ?
             ORDER BY ID DESC
             LIMIT 1"
        );
        $confirm->execute([$uuidRectification]);
        $changesetJson = $confirm->fetchColumn();
        if (!is_string($changesetJson) || trim($changesetJson) === '') {
            throw SifException::conflict(
                'Rectification confirmation evidence is unavailable before AEAT send'
            );
        }

        try {
            $changeset = json_decode(
                $changesetJson,
                true,
                64,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException) {
            throw SifException::conflict(
                'Rectification confirmation evidence is malformed'
            );
        }

        $expectedFingerprint = strtolower(trim((string) (
            $changeset['classification']['source_fingerprint'] ?? ''
        )));
        if (preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1) {
            throw SifException::conflict(
                'Rectification confirmation has no valid source fingerprint'
            );
        }

        $actualFingerprint = $this->sourceFingerprints->calculate(
            $invoice,
            $fiscalRecord
        );
        if (!hash_equals($expectedFingerprint, $actualFingerprint)) {
            throw SifException::conflict(
                'Rectification source changed after UC-005 confirmation'
            );
        }
    }
}
