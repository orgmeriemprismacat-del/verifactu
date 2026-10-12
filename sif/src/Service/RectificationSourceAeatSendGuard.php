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

        // A rectification may have several originals. LIMIT 1 is unsafe:
        // the first accepted source must not mask another rejected source.
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA_RECTIFICADA
             FROM factura_rectificacio
             WHERE UUID_FACTURA_RECTIFICATIVA = ?
             ORDER BY UUID_FACTURA_RECTIFICADA'
        );
        $stmt->execute([$uuidRectification]);
        $rows = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        if ($rows === []) {
            // A fiscal R1-R5 with no registered original is an orphan and
            // must never bypass the preflight. Keep main's F1/F2/F3 scope.
            $candidate = $this->invoices->findByUuid($db, $uuidRectification);
            $type = strtoupper(trim((string) ($candidate['TIPUS_FACTURA'] ?? '')));
            if (!in_array($type, ['F1', 'F2', 'F3'], true)) {
                throw SifException::conflict(
                    'Unlinked or unknown rectification cannot be sent to AEAT'
                );
            }
            return;
        }

        $originals = [];
        foreach ($rows as $row) {
            $uuid = strtolower(trim((string) $row));
            if ($uuid === '' || hash_equals($uuidRectification, $uuid)) {
                throw SifException::conflict(
                    'Rectification source invoice UUID is missing or self-referential'
                );
            }
            if (isset($originals[$uuid])) {
                throw SifException::conflict(
                    'Duplicate rectification source invoice UUID'
                );
            }
            $originals[$uuid] = true;
        }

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
            $changeset = json_decode($changesetJson, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict(
                'Rectification confirmation evidence is malformed'
            );
        }

        // Historical UC-005 confirmations carry one scalar source fingerprint.
        // Never re-use it for several originals. A multi-source confirmation
        // must carry a UUID-keyed fingerprint for EVERY original, with no extras.
        $expected = [];
        if (count($originals) === 1) {
            $onlyUuid = array_key_first($originals);
            $expected[$onlyUuid] = $changeset['classification']['source_fingerprint'] ?? null;
        } else {
            $fingerprints = $changeset['classification']['source_fingerprints'] ?? null;
            if (!is_array($fingerprints) || count($fingerprints) !== count($originals)) {
                throw SifException::conflict(
                    'Rectification has no complete per-original confirmation evidence'
                );
            }
            foreach ($fingerprints as $sourceUuid => $fingerprint) {
                $sourceUuid = strtolower(trim((string) $sourceUuid));
                if (!isset($originals[$sourceUuid]) || array_key_exists($sourceUuid, $expected)) {
                    throw SifException::conflict(
                        'Rectification confirmation sources differ from fiscal links'
                    );
                }
                $expected[$sourceUuid] = $fingerprint;
            }
        }

        foreach (array_keys($originals) as $originalUuid) {
            $expectedFingerprint = strtolower(trim((string) ($expected[$originalUuid] ?? '')));
            if (preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1) {
                throw SifException::conflict(
                    'Rectification confirmation has no valid source fingerprint'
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
}
