<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Private, default-OFF provisioner. No browser/controller may call this
 * directly. The caller must be an authenticated internal fiscal operator
 * AND must bring a fresh verified UC-102/126 recipient binding.
 */
final class ExternalDocumentGrantIssuer
{
    public function __construct(
        private \PDO $db,
        private DocumentAccessRepository $documents,
        private InvoiceReadRepository $invoices,
        private ExternalDocumentGrantPolicy $policy,
        private ExternalDocumentPrincipalResolver $principals,
        private SifAuditEventRepository $audit,
        private UuidGenerator $uuid,
        private array $issuerRoles,
        private string $environment,
        private bool $enabled = false
    ) {
    }

    /**
     * @return array{uuid_grant:string,token:string,expires_at:string}
     */
    public function issue(
        array $operator,
        string $campusOrigin,
        string $authenticatedMoodleUserId,
        string $identityBindingId,
        int $documentId,
        int $ttlSeconds,
        string $evidenceId
    ): array {
        if (!$this->enabled) {
            throw SifException::unavailable('External document grants are disabled');
        }
        $auditEnvironment = strtoupper(trim($this->environment));
        if (!in_array($auditEnvironment, ['LOCAL', 'DEVELOPMENT', 'TEST', 'PREPRODUCTION', 'PRODUCTION'], true)) {
            throw SifException::unavailable('External document grants require explicit environment');
        }
        $operatorId = $operator['actor_id'] ?? null;
        $roles = $operator['roles'] ?? null;
        if (($operator['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($operatorId) || !$this->safeId($operatorId)
            || !is_array($roles) || $this->issuerRoles === []
            || array_intersect($roles, $this->issuerRoles) === []
            || !$this->safeId($evidenceId)
            || $ttlSeconds < 60 || $ttlSeconds > 86400
            || $documentId <= 0) {
            throw SifException::forbidden('Document grant issue denied');
        }
        if ($this->db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $this->db->inTransaction()) {
            throw SifException::unavailable('Document grant issue requires durable PDO');
        }

        $document = $this->documents->findById($this->db, $documentId);
        if ($document === null || !is_string($document['UUID_FACTURA'] ?? null)
            || ($document['TIPUS'] ?? null) !== 'PDF'
            || !in_array(($document['ESTAT'] ?? null), ['READY', 'ARCHIVED'], true)) {
            throw SifException::forbidden('Document grant issue denied');
        }
        $uuidFactura = $document['UUID_FACTURA'];
        $invoice = $this->invoices->findByUuid($this->db, $uuidFactura);
        if ($invoice === null
            || !is_string($invoice['UUID_FACTURA'] ?? null)
            || !hash_equals(strtolower($uuidFactura), strtolower($invoice['UUID_FACTURA']))) {
            throw SifException::forbidden('Document grant issue denied');
        }

        // The fiscal identity is always reloaded from private approved
        // UC102/126 binding data; caller-supplied verification flags are NEVER accepted.
        $verifiedRecipient = $this->principals->resolve(
            $this->db, 'MOODLE', $campusOrigin, $authenticatedMoodleUserId,
            $identityBindingId
        );

        // Validate against the FROZEN fiscal recipient. Company payment,
        // matching email or enrollment participation is never ownership.
        $billingNif = $invoice['BILLING_NIF_CIF'] ?? null;
        $recipientNif = ($verifiedRecipient['subject_type'] ?? null) === 'PERSON'
            ? ($verifiedRecipient['verified_recipient_nif'] ?? null)
            : ($verifiedRecipient['verified_represented_entity_nif'] ?? null);
        if (!is_string($billingNif) || !is_string($recipientNif)
            || $billingNif === '' || $recipientNif === ''
            || !hash_equals(strtoupper(trim($billingNif)), strtoupper(trim($recipientNif)))) {
            throw SifException::forbidden('Document grant issue denied');
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $expires = $now->modify('+' . $ttlSeconds . ' seconds');
        $expiresAt = $expires->format('Y-m-d H:i:s.u');
        $grantUuid = $this->uuid->generate();
        $token = bin2hex(random_bytes(32));
        $grant = [
            'STATUS' => 'ACTIVE',
            'REVOKED_AT' => null,
            'SUBJECT_TYPE' => $verifiedRecipient['subject_type'] ?? null,
            'SUBJECT_ID' => $verifiedRecipient['subject_id'] ?? null,
            'IDENTITY_BINDING_ID' => $verifiedRecipient['identity_binding_id'] ?? null,
            'FACTURA_DOCUMENT_ID' => $documentId,
            'UUID_FACTURA' => $uuidFactura,
            'RECIPIENT_NIF_HASH' => hash('sha256', strtoupper(trim($billingNif))),
            'REPRESENTED_ENTITY_ID' => ($verifiedRecipient['subject_type'] ?? null) === 'ENTITY_REPRESENTATIVE'
                ? ($verifiedRecipient['represented_entity_id'] ?? null) : null,
            'EXPIRES_AT' => $expiresAt,
        ];
        // This is the same policy checked on each later download.
        $this->policy->authorize($verifiedRecipient, $grant, $documentId, $uuidFactura, $now);

        $requestId = $this->uuid->generate();
        if (!$this->db->beginTransaction()) {
            throw SifException::unavailable('Document grant issue transaction unavailable');
        }
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO fiscal_document_access_grant (
                    UUID_GRANT, TOKEN_HASH, FACTURA_DOCUMENT_ID, UUID_FACTURA,
                    RECIPIENT_NIF_HASH, SUBJECT_TYPE, SUBJECT_ID, IDENTITY_BINDING_ID, REPRESENTED_ENTITY_ID,
                    STATUS, EXPIRES_AT, ISSUED_BY, ISSUANCE_EVIDENCE_ID
                  ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            if ($stmt === false || !$stmt->execute([
                $grantUuid, hash('sha256', $token), $documentId, $uuidFactura,
                $grant['RECIPIENT_NIF_HASH'], $grant['SUBJECT_TYPE'], $grant['SUBJECT_ID'], $grant['IDENTITY_BINDING_ID'],
                $grant['REPRESENTED_ENTITY_ID'], 'ACTIVE', $expiresAt, $operatorId, $evidenceId,
            ])) {
                throw SifException::unavailable('Document grant issue persistence failed');
            }
            $this->audit->append($this->db, [
                'request_id' => $requestId,
                'correlation_id' => $requestId,
                'action' => 'DOCUMENT_GRANT_ISSUED',
                'result' => 'SUCCEEDED',
                'resource_type' => 'FISCAL_DOCUMENT',
                'resource_id' => (string) $documentId,
                'source_environment' => $auditEnvironment,
                'source_channel' => 'INTERNAL_API',
                'actor_type' => 'INTERNAL_USER',
                'actor_id' => $operatorId,
                'actor_role' => null,
                'reason_code' => 'VERIFIED_FISCAL_RECIPIENT',
            ]);
            if (!$this->db->commit()) {
                throw SifException::unavailable('Document grant issue commit failed');
            }
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        // Secret leaves the server only after durable grant + audit commit.
        return ['uuid_grant' => $grantUuid, 'token' => $token, 'expires_at' => $expiresAt];
    }

    private function safeId(string $id): bool
    {
        return $id !== '' && strlen($id) <= 120
            && preg_match('/^[A-Za-z0-9._:-]+$/D', $id) === 1;
    }
}
