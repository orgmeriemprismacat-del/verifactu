<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Private UC080 administrative mutations; no public recipient route. */
final class ExternalDocumentGrantAdministrationService
{
    public function __construct(
        private \PDO $db,
        private SifAuditEventRepository $audit,
        private UuidGenerator $uuid,
        private array $adminRoles,
        private string $environment
    ) {}

    public function verifyBinding(array $operator, array $data): string
    {
        $operatorId = $this->operator($operator);
        if (($data['provider'] ?? null) !== 'MOODLE'
            || !$this->safe((string) ($data['provider_user_id'] ?? ''))
            || preg_match('/^[1-9][0-9]{0,18}$/D', (string) ($data['provider_user_id'] ?? '')) !== 1
            || !$this->safe((string) ($data['subject_id'] ?? ''))
            || !in_array(($data['subject_type'] ?? null), ['PERSON','ENTITY_REPRESENTATIVE'], true)
            || !$this->safe((string) ($data['evidence_id'] ?? ''))
            || !is_string($data['origin'] ?? null)
            || ($data['origin'] ?? '') !== getenv('SIF_UC080_CAMPUS_ORIGIN')) {
            throw SifException::validation('Invalid verified fiscal binding');
        }
        $type = $data['subject_type'];
        $representing = $type === 'ENTITY_REPRESENTATIVE';
        $entityId = $representing ? ($data['represented_entity_id'] ?? null) : null;
        $nif = $representing
            ? ($data['represented_entity_nif'] ?? null)
            : ($data['recipient_nif'] ?? null);
        $expires = $data['valid_until'] ?? null;
        if (!is_string($nif) || preg_match('/^[A-Za-z0-9-]{5,20}$/D', $nif) !== 1
            || ($representing && (!is_string($entityId) || !$this->safe($entityId)))
            || (!$representing && $entityId !== null)
            || !is_string($expires)
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $expires) !== 1) {
            throw SifException::validation('Invalid fiscal recipient evidence');
        }
        $limit = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        try {
            $expiration = new \DateTimeImmutable($expires, new \DateTimeZone('UTC'));
        } catch (\Exception $e) {
            throw SifException::validation('Invalid verification expiry');
        }
        if ($expiration->format('Y-m-d H:i:s') !== $expires
            || $expiration <= $limit || $expiration > $limit->modify('+30 days')) {
            throw SifException::validation('Invalid verification expiry');
        }
        $bindingId = $this->uuid->generate();
        $this->atomic(function () use ($operatorId, $data, $type, $entityId, $nif, $expires, $bindingId): void {
            $this->exec(
                'INSERT INTO fiscal_document_identity_binding (
                  IDENTITY_BINDING_ID, PROVIDER, PROVIDER_ORIGIN, PROVIDER_SUBJECT_ID,
                  SUBJECT_TYPE, SUBJECT_ID, VERIFIED_RECIPIENT_NIF,
                  REPRESENTED_ENTITY_ID, VERIFIED_REPRESENTED_ENTITY_NIF,
                  STATUS, EVIDENCE_ID, VERIFIED_BY, VALID_UNTIL
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$bindingId, 'MOODLE', $data['origin'], $data['provider_user_id'],
                    $type, $data['subject_id'], $type === 'PERSON' ? strtoupper($nif) : null,
                    $entityId, $type === 'ENTITY_REPRESENTATIVE' ? strtoupper($nif) : null,
                    'VERIFIED', $data['evidence_id'], $operatorId, $expires]
            );
            $this->event($operatorId, 'DOCUMENT_IDENTITY_VERIFIED', 'SUCCEEDED', $bindingId);
        });
        return $bindingId;
    }

    public function revokeBinding(array $operator, string $bindingId): bool
    {
        $actorId = $this->operator($operator);
        if (!$this->safe($bindingId)) throw SifException::validation('Invalid fiscal binding');
        return $this->atomic(function () use ($actorId, $bindingId): bool {
            $n = $this->exec(
                "UPDATE fiscal_document_identity_binding
                 SET STATUS='REVOKED', REVOKED_AT=UTC_TIMESTAMP(6)
                 WHERE IDENTITY_BINDING_ID=? AND STATUS='VERIFIED' AND REVOKED_AT IS NULL",
                [$bindingId]
            );
            if ($n === 1) $this->event($actorId, 'DOCUMENT_IDENTITY_REVOKED', 'SUCCEEDED', $bindingId);
            return $n === 1;
        });
    }

    public function revokeGrant(array $operator, string $grantUuid): bool
    {
        $actorId = $this->operator($operator);
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', strtolower($grantUuid)) !== 1) {
            throw SifException::validation('Invalid fiscal grant');
        }
        return $this->atomic(function () use ($actorId, $grantUuid): bool {
            $n = $this->exec(
                "UPDATE fiscal_document_access_grant
                 SET STATUS='REVOKED', REVOKED_AT=UTC_TIMESTAMP(6), REVOKED_BY=?
                 WHERE UUID_GRANT=? AND STATUS='ACTIVE' AND REVOKED_AT IS NULL",
                [$actorId, strtolower($grantUuid)]
            );
            if ($n === 1) $this->event($actorId, 'DOCUMENT_GRANT_REVOKED', 'SUCCEEDED', strtolower($grantUuid));
            return $n === 1;
        });
    }

    private function operator(array $actor): string
    {
        $id = $actor['actor_id'] ?? null;
        $roles = $actor['roles'] ?? null;
        if (($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($id) || !$this->safe($id)
            || !is_array($roles) || $this->adminRoles === []
            || array_intersect($roles, $this->adminRoles) === []) {
            throw SifException::forbidden('Fiscal document administration denied');
        }
        return $id;
    }

    private function atomic(callable $action): mixed
    {
        if ($this->db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $this->db->inTransaction() || !$this->db->beginTransaction()) {
            throw SifException::unavailable('Fiscal document administration requires transaction');
        }
        try {
            $value = $action();
            if (!$this->db->commit()) throw SifException::unavailable('Fiscal document audit not committed');
            return $value;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function exec(string $sql, array $params): int
    {
        $stmt = $this->db->prepare($sql);
        if ($stmt === false || !$stmt->execute($params)) {
            throw SifException::unavailable('Fiscal document administrative write failed');
        }
        return $stmt->rowCount();
    }

    private function event(string $actorId, string $action, string $result, string $resource): void
    {
        $environment = strtoupper(trim($this->environment));
        if (!in_array($environment, ['LOCAL', 'DEVELOPMENT', 'TEST', 'PREPRODUCTION', 'PRODUCTION'], true)) {
            throw SifException::unavailable('Fiscal environment invalid');
        }
        $requestId = $this->uuid->generate();
        $this->audit->append($this->db, [
            'request_id'=>$requestId, 'correlation_id'=>$requestId,
            'action'=>$action, 'result'=>$result,
            'resource_type'=>'FISCAL_DOCUMENT', 'resource_id'=>$resource,
            'source_environment'=>$environment, 'source_channel'=>'INTERNAL_API',
            'actor_type'=>'INTERNAL_USER', 'actor_id'=>$actorId,
            'actor_role'=>null, 'reason_code'=>'VERIFIED_FISCAL_ACCESS'
        ]);
    }

    private function safe(string $id): bool
    {
        return $id !== '' && strlen($id) <= 120
            && preg_match('/^[A-Za-z0-9._:-]+$/D', $id) === 1;
    }
}
