<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ExternalDocumentGrantRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Server-only external-document adapter. This is NOT an anonymous endpoint.
 * A UC-102 identity bridge must authenticate the person and UC-126 must
 * recheck current representation BEFORE calling this service.
 */
final class ExternalDocumentAccessService
{
    public function __construct(
        private \PDO $db,
        private ExternalDocumentGrantRepository $grants,
        private ExternalDocumentGrantPolicy $policy,
        private ExternalDocumentPrincipalResolver $principals,
        private InvoiceDocumentAccessService $documents,
        private SifAuditEventRepository $audit,
        private UuidGenerator $uuid,
        private string $environment
    ) {
    }

    /** @return array<string,mixed> */
    public function download(
        string $campusOrigin,
        string $authenticatedMoodleUserId,
        string $token,
        int $documentId
    ): array {
        $requestId = $this->uuid->generate();
        $phase = 'GRANT';
        try {
            $grant = $this->grants->findForDocument($this->db, $token, $documentId);
            if ($grant === null) {
                throw SifException::forbidden('Fiscal document access denied');
            }
            // A campus account can represent both an individual and companies.
            // The grant selects ONE previously approved fiscal identity binding.
            // Token possession never authenticates that binding: the signed
            // Moodle principal must still match the SIF-side current record.
            $phase = 'IDENTITY';
            $verifiedPrincipal = $this->principals->resolve(
                $this->db, 'MOODLE', $campusOrigin, $authenticatedMoodleUserId,
                (string) ($grant['IDENTITY_BINDING_ID'] ?? '')
            );
            $actor = $this->policy->authorize(
                $verifiedPrincipal,
                $grant,
                $documentId,
                (string) ($grant['UUID_FACTURA'] ?? ''),
                new \DateTimeImmutable('now', new \DateTimeZone('UTC'))
            );
            // The durable CAS claim serializes authorization with revocation
            // and expiry. A stale SELECT cannot by itself release PDF bytes.
            $this->grants->claimDownload(
                $this->db, $grant, (string) $verifiedPrincipal['identity_binding_id'], $requestId
            );
            $actor['request_id'] = $requestId;
            $actor['correlation_id'] = $requestId;
            $actor['roles'] = []; // Never promote an external user to staff.
            $phase = 'DOCUMENT';
            // Existing UC-080 service remains the one and only custody and
            // known-document audit owner. This cannot bypass PDF/UUID policy.
            return $this->documents->download($actor, $documentId);
        } catch (SifException $e) {
            // A known document denial belongs to fiscal_document_access.
            // Do not log the opaque token, signature, email, fiscal identifiers
            // or private filename in the pre-document denial journal.
            if (in_array($phase, ['IDENTITY', 'GRANT'], true) && $e->getCode() === 403) {
                $this->auditUnresolved($requestId);
            } elseif ($phase === 'DOCUMENT' && $e->getCode() === 404) {
                $this->auditUnresolved($requestId);
            }
            throw $e;
        }
    }

    private function auditUnresolved(string $requestId): void
    {
        $env = strtoupper(trim($this->environment));
        if (!in_array($env, ['LOCAL', 'DEVELOPMENT', 'TEST', 'PREPRODUCTION', 'PRODUCTION'], true)) {
            $env = 'UNKNOWN';
        }
        if ($this->db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $this->db->inTransaction()) {
            throw SifException::unavailable('External document audit unavailable');
        }
        $this->audit->append($this->db, [
            'request_id' => $requestId,
            'correlation_id' => $requestId,
            'action' => 'DOCUMENT_DOWNLOAD_ATTEMPT',
            'result' => 'DENIED',
            'resource_type' => 'FISCAL_DOCUMENT',
            'resource_id' => null,
            'source_environment' => $env,
            'source_channel' => 'EXTERNAL_PORTAL',
            'actor_type' => 'UNAUTHENTICATED',
            'actor_id' => null,
            'actor_role' => null,
            'reason_code' => 'EXTERNAL_GRANT_REJECTED',
        ]);
        if ($this->db->inTransaction()) {
            throw SifException::unavailable('External document audit was not committed');
        }
    }
}
