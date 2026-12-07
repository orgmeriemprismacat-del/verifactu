<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalAuditGrantRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Minimal UC045/059 authority for UC035; no fiscal, document or payment writer. */
final class FiscalAuditGrantService
{
    private const MAX_INTEGER = '9223372036854775807';
    private FiscalAuditGrantRepository $repository;

    /** The verifier is supplied only after the trusted channel authenticated its identity attestation. */
    public function __construct(private ?\Closure $beneficiaryVerifier = null)
    {
        $this->repository = new FiscalAuditGrantRepository();
    }

    public function create(\PDO $db, array $actor, array $input, array $config, ?\DateTimeImmutable $now = null): array
    {
        return $this->manage($db, $actor, $input, $config, 'create', $now);
    }

    public function list(\PDO $db, array $actor, array $input, array $config, ?\DateTimeImmutable $now = null): array
    {
        return $this->manage($db, $actor, $input, $config, 'list', $now);
    }

    public function revoke(\PDO $db, array $actor, array $input, array $config, ?\DateTimeImmutable $now = null): array
    {
        return $this->manage($db, $actor, $input, $config, 'revoke', $now);
    }

    public function activity(\PDO $db, array $actor, array $input, array $config, ?\DateTimeImmutable $now = null): array
    {
        return $this->manage($db, $actor, $input, $config, 'activity', $now);
    }

    /** Shape errors are audited by the caller as 422; a wrong credential remains 403. */
    public function normalizeAccess(mixed $access): array
    {
        if (!is_array($access) || count($access) !== 2 || !array_key_exists('grant_id', $access)
            || !array_key_exists('token', $access) || $this->uuid($access['grant_id']) === null
            || strtolower($access['grant_id'])[14] !== '4' || !$this->token($access['token'])) {
            throw SifException::validation('Invalid fiscal audit grant credential shape');
        }
        return ['grant_id' => strtolower($access['grant_id']), 'token' => $access['token']];
    }

    /** The caller owns the read/audit transaction and retains this lock until commit. */
    public function authorize(\PDO $db, array $actor, array $access, array $config, ?\DateTimeImmutable $now = null): array
    {
        $this->enabled($config);
        $context = $this->actor($actor);
        $now = $this->now($now);
        if (!$db->inTransaction()) throw SifException::unavailable('Fiscal audit grant transaction required');
        $access = $this->normalizeAccess($access);
        $uuid = $access['grant_id'];
        $row = $this->repository->find($db, $uuid, 'share');
        if ($row === null || ($row['UUID_GRANT'] ?? null) !== $uuid) {
            throw SifException::forbidden('Fiscal audit grant access denied');
        }
        $grant = $this->project($db, $row, $now);
        if (!is_string($row['TOKEN_HASH']) || preg_match('/^[a-f0-9]{64}$/D', $row['TOKEN_HASH']) !== 1
            || !hash_equals($row['TOKEN_HASH'], hash('sha256', $access['token']))
            || !hash_equals($grant['beneficiary_actor_id'], $context['actor_id'])
            || $grant['status'] !== 'ACTIVE') {
            throw SifException::forbidden('Fiscal audit grant access denied');
        }
        return array_intersect_key($grant, array_flip(['grant_id', 'version', 'beneficiary_actor_id',
            'granted_by', 'invoice_uuids', 'can_export', 'valid_from', 'valid_until']));
    }

    private function manage(\PDO $db, array $actor, array $input, array $config,
        string $operation, ?\DateTimeImmutable $clock): array
    {
        $this->enabled($config);
        $context = $this->actor($actor);
        $now = $this->now($clock);
        if ($db->inTransaction()) throw SifException::unavailable('Fiscal audit grant management requires its own transaction');
        $environment = $this->text($config['env'] ?? null, 30);
        if ($environment === null) throw SifException::unavailable('Fiscal audit grant environment unavailable');
        $role = null;
        $denial = null;
        $data = null;
        $changes = ['operation' => $operation];
        $resource = null;
        try {
            if (!$db->beginTransaction() || !$db->inTransaction()) throw new \RuntimeException('Grant transaction failed');
            try {
                $role = $this->manager($context, $config);
                [$data, $changes, $resource] = match ($operation) {
                    'create' => $this->createGrant($db, $context, $input, $config, $now),
                    'list' => $this->listGrants($db, $input, $now),
                    'revoke' => $this->revokeGrant($db, $context, $input, $now),
                    'activity' => $this->grantActivity($db, $input),
                };
            } catch (SifException $error) {
                if (!in_array($error->getCode(), [403, 404, 409, 422], true)) throw $error;
                $denial = $error;
                $resource = $this->uuid($input['grant_id'] ?? null);
                $changes = ['operation' => $operation];
            }
            if ($resource !== null) $changes['fiscal_audit_grant'] = ['grant_id' => $resource];
            $action = match ($operation) {
                'create' => 'CREATE_FISCAL_AUDIT_GRANT', 'list' => 'LIST_FISCAL_AUDIT_GRANTS',
                'revoke' => 'REVOKE_FISCAL_AUDIT_GRANT', 'activity' => 'VIEW_FISCAL_GRANT_ACTIVITY',
            };
            $result = $denial === null ? ($operation === 'create' ? 'CREATED'
                : ($operation === 'revoke' ? ($data['changed'] ? 'REVOKED' : 'ALREADY_REVOKED') : 'READ'))
                : match ($denial->getCode()) { 403 => 'DENIED', 404 => 'NOT_FOUND', 409 => 'CONFLICT', default => 'INVALID_REQUEST' };
            $event = [
                'request_id' => $context['request_id'], 'correlation_id' => $context['request_id'],
                'action' => $action, 'result' => $result, 'resource_type' => 'FISCAL_AUDIT_GRANT',
                'resource_id' => $resource, 'source_environment' => strtoupper($environment),
                'source_channel' => 'INTERNAL_API', 'actor_type' => 'USER',
                'actor_id' => $context['actor_id'], 'actor_role' => $role,
                'reason_code' => 'UC035_GRANT_' . strtoupper($operation), 'changeset' => $changes,
                'occurred_at' => $now->format('Y-m-d H:i:s.u'),
            ];
            $eventUuid = (new SifAuditEventRepository())->append($db, $event);
            $this->auditAcknowledged($db, $eventUuid, $event);
            if (!$db->commit() || $db->inTransaction()) throw new \RuntimeException('Grant commit unconfirmed');
        } catch (\Throwable) {
            try { if ($db->inTransaction()) $db->rollBack(); } catch (\Throwable) {}
            throw SifException::unavailable('Fiscal audit grant operation unavailable; no result was released');
        }
        if ($denial !== null) throw $denial;
        return ['contract_version' => 'uc035.grant.v1', 'operation' => $operation]
            + $data + ['audit_event_uuid' => $eventUuid];
    }

    private function createGrant(\PDO $db, array $actor, array $input, array $config, \DateTimeImmutable $now): array
    {
        $this->keys($input, ['beneficiary_actor_id', 'invoice_uuids', 'valid_from', 'valid_until', 'can_export', 'reason']);
        $beneficiary = $this->text($input['beneficiary_actor_id'] ?? null, 120);
        $reason = $this->text($input['reason'] ?? null, 240);
        $invoices = $input['invoice_uuids'] ?? null;
        $from = $this->inputDate($input['valid_from'] ?? null);
        $until = $this->inputDate($input['valid_until'] ?? null);
        if ($beneficiary === null || $reason === null || !is_bool($input['can_export'] ?? null)
            || !is_array($invoices) || !array_is_list($invoices) || count($invoices) < 1 || count($invoices) > 100
            || $from === null || $until === null || $from >= $until || $until <= $now) {
            throw SifException::validation('Invalid fiscal audit grant request');
        }
        if ($beneficiary === $actor['actor_id']) throw SifException::forbidden('An auditor cannot grant access to itself');
        foreach ($invoices as $uuid) {
            if (!is_string($uuid) || $this->uuid($uuid) !== $uuid) {
                throw SifException::validation('Grant invoices must be canonical lowercase UUIDs');
            }
        }
        if (count($invoices) !== count(array_unique($invoices))) throw SifException::validation('Duplicate grant invoice');
        sort($invoices, SORT_STRING);
        $maximum = $config['uc035']['grant_max_ttl_seconds'] ?? getenv('SIF_UC035_GRANT_MAX_TTL_SECONDS');
        $maximum = $this->integer($maximum);
        if ($maximum === null) throw SifException::unavailable('Fiscal audit grant duration ceiling is not configured');
        $duration = (string) ($until->getTimestamp() - $from->getTimestamp());
        if ($this->compare($duration, $maximum) > 0) throw SifException::validation('Grant duration exceeds the configured ceiling');
        if ($this->beneficiaryVerifier === null) throw SifException::unavailable('Verified beneficiary authority unavailable');
        $verified = ($this->beneficiaryVerifier)($beneficiary, $actor, $config);
        if (!is_string($verified) || !hash_equals($beneficiary, $verified)) {
            throw SifException::forbidden('Verified beneficiary does not match the grant request');
        }
        if ($this->repository->findByRequest($db, $actor['request_id']) !== null) {
            throw SifException::conflict('Grant request already recorded; list or revoke it, the secret cannot be replayed');
        }
        $authorization = $this->authorizationDigest($beneficiary, $actor['actor_id'], $invoices,
            $from, $until, $input['can_export']);
        if ($this->repository->findEquivalent($db, $authorization) !== null) {
            throw SifException::conflict('Equivalent grant already recorded; list or revoke it, the secret cannot be replayed');
        }
        $existing = array_column($this->repository->existingInvoices($db, $invoices), 'UUID_FACTURA');
        sort($existing, SORT_STRING);
        if ($existing !== $invoices) throw SifException::notFound('A grant invoice is unavailable');
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $row = [
            'UUID_GRANT' => (new UuidGenerator())->generate(), 'TOKEN_HASH' => hash('sha256', $token),
            'BENEFICIARY_ACTOR_ID' => $beneficiary, 'GRANTED_BY' => $actor['actor_id'],
            'VALID_FROM' => $from->format('Y-m-d H:i:s.u'), 'VALID_UNTIL' => $until->format('Y-m-d H:i:s.u'),
            'CAN_EXPORT' => $input['can_export'] ? 1 : 0, 'REASON' => $reason, 'VERSION' => '1',
            'REVOKED_AT' => null, 'REVOKED_BY' => null, 'REVOKE_REASON' => null,
            'CREATED_AT' => $now->format('Y-m-d H:i:s.u'), 'CREATE_REQUEST_ID' => $actor['request_id'],
            'AUTHORIZATION_DIGEST' => $authorization,
        ];
        $this->repository->insert($db, $row, $invoices);
        $stored = $this->repository->find($db, $row['UUID_GRANT'], 'update');
        $this->sameRow($row, $stored);
        $grant = $this->project($db, $stored, $now);
        if ($grant['invoice_uuids'] !== $invoices) throw SifException::unavailable('Grant scope persistence unconfirmed');
        return [['grant' => $grant, 'token' => $token], [
            'operation' => 'create', 'beneficiary_actor_id' => $beneficiary, 'granted_by' => $actor['actor_id'],
            'valid_from' => $grant['valid_from'], 'valid_until' => $grant['valid_until'],
            'can_export' => $grant['can_export'], 'invoice_count' => (string) count($invoices),
            'version' => '1', 'reason' => $reason,
        ], $row['UUID_GRANT']];
    }

    private function listGrants(\PDO $db, array $input, \DateTimeImmutable $now): array
    {
        $this->keys($input, ['beneficiary_actor_id', 'after_grant_id', 'limit']);
        $limit = $this->limit($input);
        $beneficiary = array_key_exists('beneficiary_actor_id', $input) ? $this->text($input['beneficiary_actor_id'], 120) : null;
        $after = array_key_exists('after_grant_id', $input) ? $this->uuid($input['after_grant_id']) : null;
        if ((array_key_exists('beneficiary_actor_id', $input) && $beneficiary === null)
            || (array_key_exists('after_grant_id', $input) && $after === null)) {
            throw SifException::validation('Invalid grant list filter');
        }
        $rows = $this->repository->page($db, $beneficiary, $after, $limit + 1);
        $more = count($rows) > $limit;
        if ($more) array_pop($rows);
        $grants = [];
        foreach ($rows as $row) {
            if ($beneficiary !== null && ($row['BENEFICIARY_ACTOR_ID'] ?? null) !== $beneficiary) {
                throw SifException::unavailable('Grant beneficiary comparison is ambiguous');
            }
            $grants[] = $this->project($db, $row, $now);
        }
        $next = $more ? $grants[array_key_last($grants)]['grant_id'] : null;
        return [['grants' => $grants, 'page' => ['has_more' => $more, 'next_after_grant_id' => $next, 'limit' => $limit]],
            ['operation' => 'list', 'beneficiary_actor_id' => $beneficiary, 'after_grant_id' => $after,
                'limit' => $limit, 'grant_count' => (string) count($grants)], null];
    }

    private function revokeGrant(\PDO $db, array $actor, array $input, \DateTimeImmutable $now): array
    {
        $this->keys($input, ['grant_id', 'expected_version', 'reason']);
        $uuid = $this->uuid($input['grant_id'] ?? null);
        $version = $this->integer($input['expected_version'] ?? null);
        $reason = $this->text($input['reason'] ?? null, 240);
        if ($uuid === null || $version === null || $reason === null) throw SifException::validation('Invalid grant revocation');
        $row = $this->repository->find($db, $uuid, 'update') ?? throw SifException::notFound('Fiscal audit grant not found');
        $grant = $this->project($db, $row, $now);
        if ($grant['version'] !== $version) throw SifException::conflict('Grant version changed; read its current state');
        $changed = $row['REVOKED_AT'] === null;
        if ($changed) {
            if ($version === self::MAX_INTEGER) throw SifException::unavailable('Grant version cannot advance');
            $this->repository->revoke($db, $uuid, $version, $actor['actor_id'], $reason, $now->format('Y-m-d H:i:s.u'));
            $expected = $row;
            $expected['REVOKED_AT'] = $now->format('Y-m-d H:i:s.u');
            $expected['REVOKED_BY'] = $actor['actor_id'];
            $expected['REVOKE_REASON'] = $reason;
            $expected['VERSION'] = $this->increment($version);
            $row = $this->repository->find($db, $uuid, 'update');
            $this->sameRow($expected, $row);
            $grant = $this->project($db, $row, $now);
        }
        return [['grant' => $grant, 'changed' => $changed], ['operation' => 'revoke',
            'previous_version' => $version, 'version' => $grant['version'], 'changed' => $changed, 'reason' => $reason], $uuid];
    }

    private function grantActivity(\PDO $db, array $input): array
    {
        $this->keys($input, ['grant_id', 'after_event_id', 'limit']);
        $uuid = $this->uuid($input['grant_id'] ?? null);
        $after = array_key_exists('after_event_id', $input) ? $this->integer($input['after_event_id']) : '0';
        $limit = $this->limit($input);
        if ($uuid === null || $after === null) throw SifException::validation('Invalid grant activity request');
        $row = $this->repository->find($db, $uuid, 'share') ?? throw SifException::notFound('Fiscal audit grant not found');
        if ($row['UUID_GRANT'] !== $uuid) throw SifException::unavailable('Grant identity is ambiguous');
        $rows = $this->repository->activity($db, $uuid, $after, $limit + 1);
        $more = count($rows) > $limit;
        if ($more) array_pop($rows);
        $events = [];
        foreach ($rows as $event) {
            $changes = json_decode($event['CHANGESET_JSON'], true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            if (($changes['fiscal_audit_grant']['grant_id'] ?? null) !== $uuid) throw new \RuntimeException('Grant event mismatch');
            $id = $this->integer($event['ID']);
            if ($id === null) throw new \RuntimeException('Grant event key invalid');
            $recordIds = $changes['read_selection']['record_ids'] ?? $changes['export']['selection']['record_ids'] ?? [];
            if (!is_array($recordIds) || !array_is_list($recordIds) || count($recordIds) > 1000) $recordIds = [];
            $recordIds = array_values(array_filter(array_map(fn ($value) => $this->integer($value), $recordIds),
                static fn ($value): bool => $value !== null));
            $invoiceUuids = $changes['read_selection']['invoice_uuids'] ?? $changes['export']['selection']['invoice_uuids'] ?? [];
            if (!is_array($invoiceUuids) || !array_is_list($invoiceUuids) || count($invoiceUuids) > 1000) $invoiceUuids = [];
            $invoiceUuids = array_values(array_unique(array_filter(array_map(fn ($value) => $this->uuid($value), $invoiceUuids),
                static fn ($value): bool => $value !== null)));
            $events[] = ['event_id' => $id, 'uuid_event' => $this->uuid($event['UUID_EVENT']),
                'request_id' => $this->uuid($event['REQUEST_ID']),
                'actor_id' => $this->text($event['ACTOR_ID'] ?? null, 120),
                'actor_role' => $this->text($event['ACTOR_ROLE'] ?? null, 80),
                'action' => $this->enum($event['ACTION'], ['VIEW_FISCAL_HISTORY', 'SEARCH_FISCAL_RECORDS',
                    'VIEW_FISCAL_RECORD', 'VERIFY_FISCAL_CHAIN', 'EXPORT_FISCAL_QUERY',
                    'CREATE_FISCAL_AUDIT_GRANT', 'REVOKE_FISCAL_AUDIT_GRANT']),
                'result' => $this->enum($event['RESULT'], ['READ', 'CREATED', 'REVOKED', 'ALREADY_REVOKED',
                    'DENIED', 'NOT_FOUND', 'INVALID_REQUEST', 'CONFLICT', 'STALE_QUERY']),
                'resource_type' => $this->enum($event['RESOURCE_TYPE'], ['FISCAL_HISTORY', 'FISCAL_QUERY',
                    'FISCAL_QUERY_EXPORT', 'FISCAL_AUDIT_GRANT']),
                'resource_id' => $this->uuid($event['RESOURCE_ID']) ?? $this->integer($event['RESOURCE_ID']),
                'read_selection' => ['record_ids' => $recordIds, 'invoice_uuids' => $invoiceUuids],
                'occurred_at' => $this->storedDate($event['OCCURRED_AT']) === null ? null : $event['OCCURRED_AT']];
        }
        return [['grant_id' => $uuid, 'events' => $events, 'page' => ['has_more' => $more,
            'next_after_event_id' => $more ? $events[array_key_last($events)]['event_id'] : null,
            'limit' => $limit, 'consistency' => 'APPEND_ONLY_LIVE_JOURNAL', 'timezone' => 'STORED_DATETIME_NO_OFFSET']],
            ['operation' => 'activity', 'after_event_id' => $after, 'limit' => $limit,
                'event_count' => (string) count($events)], $uuid];
    }

    private function project(\PDO $db, array $row, \DateTimeImmutable $now): array
    {
        $uuid = $this->uuid($row['UUID_GRANT'] ?? null);
        $version = $this->integer($row['VERSION'] ?? null);
        $beneficiary = $this->text($row['BENEFICIARY_ACTOR_ID'] ?? null, 120);
        $grantedBy = $this->text($row['GRANTED_BY'] ?? null, 120);
        $from = $this->storedDate($row['VALID_FROM'] ?? null);
        $until = $this->storedDate($row['VALID_UNTIL'] ?? null);
        $created = $this->storedDate($row['CREATED_AT'] ?? null);
        $revoked = ($row['REVOKED_AT'] ?? null) === null ? null : $this->storedDate($row['REVOKED_AT']);
        $reason = $this->text($row['REASON'] ?? null, 240);
        $revokedBy = $this->text($row['REVOKED_BY'] ?? null, 120);
        $revokeReason = $this->text($row['REVOKE_REASON'] ?? null, 240);
        if ($uuid === null || $row['UUID_GRANT'] !== $uuid || $version === null || $beneficiary === null
            || $beneficiary !== ($row['BENEFICIARY_ACTOR_ID'] ?? null) || $grantedBy !== ($row['GRANTED_BY'] ?? null)
            || $grantedBy === null || $beneficiary === $grantedBy || $from === null || $until === null || $created === null
            || $from >= $until || $reason === null || !in_array($row['CAN_EXPORT'] ?? null, [0, 1, '0', '1'], true)
            || !is_string($row['TOKEN_HASH'] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $row['TOKEN_HASH']) !== 1
            || $this->uuid($row['CREATE_REQUEST_ID'] ?? null) === null
            || (($row['REVOKED_AT'] ?? null) !== null && ($revoked === null || $revokedBy === null || $revokeReason === null
                || $revokedBy !== ($row['REVOKED_BY'] ?? null)))
            || (($row['REVOKED_AT'] ?? null) === null && (($row['REVOKED_BY'] ?? null) !== null || ($row['REVOKE_REASON'] ?? null) !== null))) {
            throw SifException::unavailable('Fiscal audit grant stored metadata invalid');
        }
        $invoices = array_column($this->repository->invoices($db, $uuid), 'UUID_FACTURA');
        if ($invoices === [] || count($invoices) > 100 || count(array_unique($invoices)) !== count($invoices)) {
            throw SifException::unavailable('Fiscal audit grant stored scope invalid');
        }
        foreach ($invoices as $invoice) if ($this->uuid($invoice) !== $invoice) throw SifException::unavailable('Fiscal audit grant stored scope invalid');
        sort($invoices, SORT_STRING);
        $digest = $this->authorizationDigest($beneficiary, $grantedBy, $invoices, $from, $until,
            (string) $row['CAN_EXPORT'] === '1');
        if (!is_string($row['AUTHORIZATION_DIGEST'] ?? null)
            || !hash_equals($digest, $row['AUTHORIZATION_DIGEST'])) {
            throw SifException::unavailable('Fiscal audit grant stored authorization inconsistent');
        }
        return ['grant_id' => $uuid, 'version' => $version, 'beneficiary_actor_id' => $beneficiary,
            'granted_by' => $grantedBy, 'invoice_uuids' => $invoices, 'can_export' => (string) $row['CAN_EXPORT'] === '1',
            'valid_from' => $from->format('Y-m-d\TH:i:s\Z'), 'valid_until' => $until->format('Y-m-d\TH:i:s\Z'),
            'status' => $revoked !== null ? 'REVOKED' : ($now >= $until ? 'EXPIRED' : ($now < $from ? 'SCHEDULED' : 'ACTIVE')),
            'reason' => $reason, 'created_at' => $created->format('Y-m-d\TH:i:s.u\Z'),
            'revoked_at' => $revoked?->format('Y-m-d\TH:i:s.u\Z'), 'revoked_by' => $revokedBy, 'revoke_reason' => $revokeReason];
    }

    private function sameRow(array $expected, ?array $stored): void
    {
        if ($stored === null || array_keys($stored) !== array_keys($expected)) throw SifException::unavailable('Grant persistence unconfirmed');
        foreach (['CAN_EXPORT', 'VERSION'] as $key) { $expected[$key] = (string) $expected[$key]; $stored[$key] = (string) $stored[$key]; }
        if ($stored !== $expected) throw SifException::unavailable('Grant persistence attribution unconfirmed');
    }

    /** Equivalent authority cannot be silently duplicated after a lost response. */
    private function authorizationDigest(string $beneficiary, string $grantedBy, array $invoices,
        \DateTimeImmutable $from, \DateTimeImmutable $until, bool $canExport): string
    {
        return hash('sha256', json_encode(['beneficiary_actor_id' => $beneficiary, 'granted_by' => $grantedBy,
            'invoice_uuids' => $invoices, 'valid_from' => $from->format('Y-m-d\TH:i:s.u\Z'),
            'valid_until' => $until->format('Y-m-d\TH:i:s.u\Z'), 'can_export' => $canExport],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function auditAcknowledged(\PDO $db, string $uuid, array $event): void
    {
        $statement = $db->prepare('SELECT UUID_EVENT, REQUEST_ID, CORRELATION_ID, ACTION, RESULT,
            RESOURCE_TYPE, RESOURCE_ID, SOURCE_ENVIRONMENT, SOURCE_CHANNEL, ACTOR_TYPE, ACTOR_ID,
            ACTOR_ROLE, REASON_CODE, CHANGESET_JSON, OCCURRED_AT FROM sif_audit_event
            WHERE UUID_EVENT = ? AND REQUEST_ID = ?');
        if ($statement === false || !$statement->execute([$uuid, $event['request_id']])) throw new \RuntimeException('Grant audit missing');
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || (string) $statement->errorCode() !== '00000') throw new \RuntimeException('Grant audit unconfirmed');
        $row = $rows[0];
        $changes = json_decode($row['CHANGESET_JSON'], true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        unset($row['CHANGESET_JSON']);
        $expected = ['UUID_EVENT' => $uuid];
        foreach (['request_id', 'correlation_id', 'action', 'result', 'resource_type', 'resource_id',
            'source_environment', 'source_channel', 'actor_type', 'actor_id', 'actor_role', 'reason_code', 'occurred_at'] as $field) {
            $expected[strtoupper($field)] = $event[$field];
        }
        if ($row !== $expected || $this->canonical($changes) !== $this->canonical($event['changeset'])) {
            throw new \RuntimeException('Grant audit attribution unconfirmed');
        }
    }

    private function enabled(array $config): void
    {
        $environment = $config['env'] ?? null;
        if (!is_string($environment) || !in_array(strtolower(trim($environment)), ['dev', 'development', 'test'], true)) {
            throw SifException::unavailable('Fiscal audit grants are limited to development and test');
        }
        $enabled = $config['uc035']['grants_enabled'] ?? (getenv('SIF_UC035_GRANTS_ENABLED') === '1');
        if ($enabled !== true) throw SifException::unavailable('Fiscal audit grants are not enabled');
    }

    private function manager(array $actor, array $config): string
    {
        $manage = $config['uc035']['grant_manage_roles'] ?? explode(',', (string) (getenv('SIF_UC035_GRANT_MANAGE_ROLES') ?: ''));
        $internal = $config['uc035']['internal_read_roles'] ?? explode(',', (string) (getenv('SIF_UC035_INTERNAL_READ_ROLES') ?: ''));
        $read = $config['aeat']['read_roles'] ?? [];
        $allowed = array_values(array_intersect($actor['roles'], $this->roles($manage), $this->roles($internal), $this->roles($read)));
        if ($allowed === []) throw SifException::forbidden('Fiscal audit grant management denied');
        return $allowed[0];
    }

    private function actor(array $actor): array
    {
        $id = $this->text($actor['actor_id'] ?? null, 120);
        $request = $this->uuid($actor['request_id'] ?? null);
        if (($actor['source_channel'] ?? null) !== 'INTERNAL_API' || $id === null
            || $id !== ($actor['actor_id'] ?? null) || $request === null) {
            throw SifException::unauthorized('Authenticated fiscal audit grant actor required');
        }
        return ['actor_id' => $id, 'request_id' => $request, 'source_channel' => 'INTERNAL_API',
            'roles' => $this->roles($actor['roles'] ?? [])];
    }

    private function roles(mixed $roles): array
    {
        if (!is_array($roles)) return [];
        $result = [];
        foreach ($roles as $role) { $value = $this->text($role, 80); if ($value !== null) $result[] = strtoupper($value); }
        return array_values(array_unique($result));
    }

    private function keys(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $key) if (!is_string($key) || !in_array($key, $allowed, true)) throw SifException::validation('Unknown fiscal audit grant field');
    }

    private function limit(array $input): int
    {
        $limit = array_key_exists('limit', $input) ? $input['limit'] : 25;
        if (!is_int($limit) || $limit < 1 || $limit > 100) throw SifException::validation('Invalid fiscal audit grant page limit');
        return $limit;
    }

    private function uuid(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $value) === 1
            ? strtolower($value) : null;
    }

    private function token(mixed $value): bool
    {
        if (!is_string($value) || preg_match('/^[A-Za-z0-9_-]{43}$/D', $value) !== 1) return false;
        $bytes = base64_decode(strtr($value, '-_', '+/'), true);
        return is_string($bytes) && strlen($bytes) === 32
            && rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=') === $value;
    }

    private function text(mixed $value, int $maximum): ?string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1 || preg_match('/\p{Cc}/u', $value) === 1) return null;
        $value = trim($value);
        $length = preg_match_all('/./us', $value);
        return $length >= 1 && $length <= $maximum ? $value : null;
    }

    private function integer(mixed $value): ?string
    {
        if (is_int($value)) $value = (string) $value;
        return is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1
            && $this->compare($value, self::MAX_INTEGER) <= 0 ? $value : null;
    }

    private function compare(string $left, string $right): int
    {
        return strlen($left) <=> strlen($right) ?: strcmp($left, $right);
    }

    private function increment(string $value): string
    {
        for ($index = strlen($value) - 1; $index >= 0; --$index) {
            if ($value[$index] !== '9') { $value[$index] = chr(ord($value[$index]) + 1); return $value; }
            $value[$index] = '0';
        }
        return '1' . $value;
    }

    private function enum(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    private function now(?\DateTimeImmutable $now): \DateTimeImmutable
    {
        return ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'));
    }

    private function inputDate(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/D', $value) !== 1) return null;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new \DateTimeZone('UTC'));
        return $date !== false && $date->format('Y-m-d\TH:i:s\Z') === $value ? $date : null;
    }

    private function storedDate(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{6})?$/D', $value) !== 1) return null;
        $format = str_contains($value, '.') ? 'Y-m-d H:i:s.u' : 'Y-m-d H:i:s';
        $date = \DateTimeImmutable::createFromFormat('!' . $format, $value, new \DateTimeZone('UTC'));
        return $date !== false && $date->format($format) === $value ? $date : null;
    }

    private function canonical(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        foreach ($value as $key => $item) $value[$key] = $this->canonical($item);
        return $value;
    }
}
