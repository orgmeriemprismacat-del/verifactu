<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Enforce UC-074 classification INSIDE the UC-075/076 locked transaction.
 * No caller-supplied classification, source hash, mode or policy is trusted.
 */
final class FiscalRecordUc074EvidenceGuard
{
    public function __construct(
        private string $environment,
        private string $policyVersion,
        private ?FiscalCorrectionSourceFingerprint $source = null,
        private ?FiscalRecordUc074Fingerprint $requests = null
    ) {
        $this->environment = strtoupper(trim($this->environment));
        $this->policyVersion = trim($this->policyVersion);
        $this->source ??= new FiscalCorrectionSourceFingerprint();
        $this->requests ??= new FiscalRecordUc074Fingerprint();
    }

    public function assertApproved(
        \PDO $db,
        string $eventUuid,
        array $invoice,
        array $originalFiscalRecord,
        string $recordType,
        array $input,
        array $payload
    ): void {
        if ($this->environment === '' || $this->environment === 'UNKNOWN'
            || $this->policyVersion === ''
        ) {
            throw SifException::unavailable('UC-074 record approval policy/environment unavailable');
        }

        $eventUuid = strtolower(trim($eventUuid));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $eventUuid
        ) !== 1) {
            throw SifException::validation('Invalid UC-074 record classification event UUID');
        }

        $stmt = $db->prepare(
            'SELECT UUID_EVENT, ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
                    SOURCE_ENVIRONMENT, ACTOR_TYPE, ACTOR_ID, ACTOR_ROLE, CHANGESET_JSON
             FROM sif_audit_event WHERE UUID_EVENT = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$eventUuid]);
        $event = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($event)) {
            throw SifException::conflict('UC-074 record approval not found');
        }

        $uuid = strtolower(trim((string) ($invoice['UUID_FACTURA'] ?? '')));
        if (strtoupper((string) ($event['ACTION'] ?? '')) !== 'FISCAL_CORRECTION_CLASSIFIED'
            || strtoupper((string) ($event['RESULT'] ?? '')) !== 'SUCCEEDED'
            || strtoupper((string) ($event['RESOURCE_TYPE'] ?? '')) !== 'FACTURA'
            || strtolower(trim((string) ($event['RESOURCE_ID'] ?? ''))) !== $uuid
            || strtoupper(trim((string) ($event['SOURCE_ENVIRONMENT'] ?? ''))) !== $this->environment
            || !in_array(strtoupper(trim((string) ($event['ACTOR_TYPE'] ?? ''))), ['HUMAN', 'INTERNAL_USER'], true)
            || trim((string) ($event['ACTOR_ID'] ?? '')) === ''
            || trim((string) ($event['ACTOR_ROLE'] ?? '')) === ''
        ) {
            throw SifException::conflict('UC-074 approval does not belong to this invoice and environment');
        }

        try {
            $data = json_decode((string) ($event['CHANGESET_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC-074 record approval evidence is malformed');
        }
        $classification = is_array($data) ? ($data['classification'] ?? null) : null;
        if (!is_array($classification)) {
            throw SifException::conflict('UC-074 record approval classification is absent');
        }

        $type = strtoupper(trim($recordType));
        $expectedDecision = $type === 'ANULACIO'
            ? 'REGISTER_CANCELLATION'
            : ($type === 'SUBSANACIO' ? 'REGISTER_SUBSANATION' : '');
        $mode = $type === 'ANULACIO'
            ? (string) ($payload['cancellation_mode'] ?? '')
            : (string) ($payload['subsanation_kind'] ?? '');
        if ($expectedDecision === ''
            || ($classification['decision'] ?? null) !== $expectedDecision
            || ($classification['source_uc'] ?? null) !== 'UC-74'
            || ($classification['record_type'] ?? null) !== $type
            || ($classification['record_mode'] ?? null) !== $mode
            || trim((string) ($classification['reason_code'] ?? '')) === ''
            || ($classification['policy_version'] ?? null) !== $this->policyVersion
            || (int) ($classification['source_fiscal_order'] ?? -1) !== (int) ($originalFiscalRecord['FISCAL_ORDER'] ?? -2)
            || ($classification['previous_aeat_state'] ?? null)
                !== strtoupper(trim((string) ($originalFiscalRecord['ESTAT_AEAT'] ?? '')))
            || ($classification['previous_queue_status'] ?? null)
                !== strtoupper(trim((string) ($originalFiscalRecord['QUEUE_STATUS'] ?? '')))
            || !array_key_exists('previous_queue_attempts', $classification)
            || $classification['previous_queue_attempts']
                !== (($originalFiscalRecord['QUEUE_ATTEMPTS'] ?? null) === null
                    ? null : (int) $originalFiscalRecord['QUEUE_ATTEMPTS'])
        ) {
            throw SifException::conflict('UC-074 record approval type, mode or policy does not match');
        }

        $approvedSource = strtolower(trim((string) ($data['source_fingerprint'] ?? '')));
        $approvedRequest = strtolower(trim((string) ($data['request_fingerprint'] ?? '')));
        if (preg_match('/^[a-f0-9]{64}$/D', $approvedSource) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $approvedRequest) !== 1
            || !hash_equals($approvedSource, $this->source->calculate($invoice, $originalFiscalRecord))
            || !hash_equals($approvedRequest, $this->requests->calculate($type, $input))
        ) {
            throw SifException::conflict('UC-074 record approval has stale original or command');
        }

        $evidence = $data['approval_evidence'] ?? null;
        if (!is_array($evidence)
            || strlen(trim((string) ($evidence['legal_basis'] ?? ''))) < 12
            || strlen(trim((string) ($evidence['business_facts'] ?? ''))) < 12
        ) {
            throw SifException::conflict('UC-074 record approval lacks a documented human reason');
        }
    }
}
