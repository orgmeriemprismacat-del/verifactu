<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalAuditReadRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Business data are read-only. Only the access audit is appended. */
final class FiscalAuditReadService
{
    public function __construct(
        private ?FiscalAuditReadRepository $repository = null,
        private ?FiscalAuditReadProjector $projector = null,
        private ?SifAuditEventRepository $audit = null
    ) {
        $this->repository ??= new FiscalAuditReadRepository();
        $this->projector ??= new FiscalAuditReadProjector();
        $this->audit ??= new SifAuditEventRepository();
    }

    public function history(\PDO $db, array $actor, array $input, array $config): array
    {
        return $this->read($db, $actor, $config, 'history', function (array $context) use ($db, $input): array {
            if (array_keys($input) !== ['uuid_factura'] || !is_string($input['uuid_factura'])
                || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',
                    $input['uuid_factura']) !== 1) {
                throw SifException::validation('A single canonical invoice UUID is required');
            }
            $uuid = strtolower($input['uuid_factura']);
            $scopePolicy = new FiscalAuditScope();
            $scopePolicy->restrictFilters(['uuid_factura' => $uuid], $context['scope']);
            $data = $this->projector->project($this->repository->snapshot($db, $uuid));
            $data['chain'] = $scopePolicy->redactChain($data['chain'], $context['scope']);
            if ($scopePolicy->invoiceUuids($context['scope']) !== null) $data['scope'] = $context['scope'];
            return ['data' => $data, 'audit' => ['resource_id' => $uuid, 'resource_type' => 'FISCAL_HISTORY',
                'changeset' => ['contract_version' => $data['contract_version'],
                    'record_count' => count($data['records']), 'integrity_status' => $data['chain']['status'],
                    'read_selection' => [
                        'record_ids' => array_values(array_filter(array_column($data['records'], 'ID'),
                            fn ($id): bool => $this->safeResourceId($id) !== null)),
                        'invoice_uuids' => [$uuid],
                    ]]
                    + (isset($data['scope']) ? ['scope' => $data['scope']] : [])]];
        }, $input['uuid_factura'] ?? null);
    }

    /** All UC035 operations share authorization, one snapshot and durable audit acknowledgement. */
    public function read(\PDO $db, array $actor, array $config, string $operation, callable $reader,
        mixed $requestedResource = null): array
    {
        $actions = ['history' => 'VIEW_FISCAL_HISTORY', 'search' => 'SEARCH_FISCAL_RECORDS',
            'record' => 'VIEW_FISCAL_RECORD', 'chain' => 'VERIFY_FISCAL_CHAIN', 'export' => 'EXPORT_FISCAL_QUERY'];
        if (!isset($actions[$operation])) throw SifException::validation('Unsupported fiscal audit operation');
        $context = $this->authenticatedContext($actor);
        if ($db->inTransaction()) {
            throw SifException::unavailable('Fiscal audit cannot use a caller transaction');
        }
        $environment = strtolower(trim((string) ($config['env'] ?? '')));
        if (!in_array($environment, ['dev', 'development', 'test'], true)) {
            throw SifException::unavailable('Fiscal audit environment is not enabled');
        }

        $invoiceUuid = $this->safeResourceId($requestedResource);
        $data = null;
        $denial = null;
        $effectiveRole = null;
        $eventDetails = [];
        try {
            $driver = $db->getAttribute(\PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                if ($db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false) {
                    throw SifException::unavailable('Fiscal audit snapshot is unavailable');
                }
            } elseif ($driver !== 'sqlite') {
                throw SifException::unavailable('Unsupported fiscal audit database');
            }
            if (!$db->beginTransaction() || !$db->inTransaction()) {
                throw SifException::unavailable('Fiscal audit snapshot could not start');
            }
            $queriedAt = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
                ->format(\DateTimeInterface::ATOM);

            try {
                $context['environment'] = $environment;
                $context['queried_at'] = $queriedAt;
                $context['scope'] = (new FiscalAuditScope())->resolve($context, $config, $db);
                $effectiveRole = $context['scope']['role'];
                $context['effective_role'] = $effectiveRole;
                $read = $reader($context);
                $data = $read['data'];
                $eventDetails = $read['audit'] ?? [];
                $invoiceUuid = $eventDetails['resource_id'] ?? null;
                if (array_key_exists('fiscal_audit_access', $context)
                    && (new FiscalAuditScope())->resolve($context, $config, $db) !== $context['scope']) {
                    // A shared grant lock is held until the access-audit commit.
                    // The second check also catches wall-clock expiry during a read.
                    throw SifException::forbidden('Fiscal auditor authorization changed');
                }
            } catch (SifException $exception) {
                if (!in_array($exception->getCode(), [403, 404, 409, 422], true)) {
                    throw $exception;
                }
                $denial = $exception;
                $data = null;
                if (array_key_exists('fiscal_audit_access', $context)) {
                    $eventDetails['changeset'] = $this->deniedGrantMetadata($context, $operation);
                }
            }

            $result = $denial === null ? 'READ' : match ($denial->getCode()) {
                403 => 'DENIED', 404 => 'NOT_FOUND', 409 => 'STALE_QUERY', default => 'INVALID_REQUEST',
            };
            $changeset = $eventDetails['changeset'] ?? null;
            $grantReference = $this->grantAuditReference($context);
            if ($grantReference !== null) {
                $changeset = ($changeset ?? []) + ['fiscal_audit_grant' => $grantReference];
            }
            $event = [
                'request_id' => $context['request_id'],
                'correlation_id' => $context['request_id'],
                'action' => $actions[$operation], 'result' => $result,
                'resource_type' => $eventDetails['resource_type'] ?? ($operation === 'history' ? 'FISCAL_HISTORY' : 'FISCAL_QUERY'),
                'resource_id' => $invoiceUuid,
                'source_environment' => $environment, 'source_channel' => 'INTERNAL_API',
                'actor_type' => 'USER', 'actor_id' => $context['actor_id'],
                'actor_role' => $effectiveRole,
                'reason_code' => $denial === null ? 'UC035_READ_ONLY' : 'UC035_' . $result,
                'changeset' => $changeset,
            ];
            $eventUuid = $this->audit->append($db, $event);
            $this->assertAccessAudit($db, $eventUuid, $event);
            if (!$db->commit() || $db->inTransaction()) {
                throw SifException::unavailable('Fiscal audit access trace was not committed');
            }
        } catch (\Throwable $exception) {
            try {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            } catch (\Throwable $rollbackError) {
                // No data leave the service when snapshot/audit outcome is uncertain.
            }
            throw SifException::unavailable('Fiscal audit unavailable; no result was released');
        }
        if ($denial !== null) {
            throw $denial;
        }
        $data['queried_at'] = $queriedAt;
        $data['audit_event_uuid'] = $eventUuid;
        return $data;
    }

    private function assertAccessAudit(\PDO $db, string $uuid, array $event): void
    {
        // A successful INSERT/UUID alone does not prove who read which invoice.
        // Verify the complete access attribution, including a trigger-altered row.
        $check = $db->prepare('SELECT UUID_EVENT, REQUEST_ID, CORRELATION_ID, ACTION, RESULT,
            RESOURCE_TYPE, RESOURCE_ID, SOURCE_ENVIRONMENT, SOURCE_CHANNEL,
            ACTOR_TYPE, ACTOR_ID, ACTOR_ROLE, REASON_CODE, CHANGESET_JSON
            FROM sif_audit_event WHERE UUID_EVENT = ? AND REQUEST_ID = ?');
        if ($check === false || !$check->execute([$uuid, $event['request_id']])) {
            throw SifException::unavailable('Fiscal audit access trace is unavailable');
        }
        $rows = $check->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || (string) $check->errorCode() !== '00000') {
            throw SifException::unavailable('Fiscal audit access trace is unconfirmed');
        }
        $storedChanges = $rows[0]['CHANGESET_JSON'];
        unset($rows[0]['CHANGESET_JSON']);
        $expected = [
            'UUID_EVENT' => $uuid, 'REQUEST_ID' => $event['request_id'],
            'CORRELATION_ID' => $event['correlation_id'], 'ACTION' => $event['action'],
            'RESULT' => $event['result'], 'RESOURCE_TYPE' => $event['resource_type'],
            'RESOURCE_ID' => $event['resource_id'],
            'SOURCE_ENVIRONMENT' => strtoupper($event['source_environment']),
            'SOURCE_CHANNEL' => $event['source_channel'], 'ACTOR_TYPE' => $event['actor_type'],
            'ACTOR_ID' => $event['actor_id'], 'ACTOR_ROLE' => $event['actor_role'],
            'REASON_CODE' => $event['reason_code'],
        ];
        if ($rows[0] !== $expected) {
            throw SifException::unavailable('Fiscal audit access attribution is unconfirmed');
        }
        $changes = $storedChanges === null ? null
            : json_decode($storedChanges, true, 32, JSON_THROW_ON_ERROR);
        $expectedChanges = $event['changeset'];
        // MySQL JSON storage can reorder object keys without changing content.
        $changes = $this->canonicalMetadata($changes);
        $expectedChanges = $this->canonicalMetadata($expectedChanges);
        if ($changes !== $expectedChanges) {
            throw SifException::unavailable('Fiscal audit access metadata is unconfirmed');
        }
    }

    private function canonicalMetadata(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value);
        foreach ($value as $key => $item) $value[$key] = $this->canonicalMetadata($item);
        return $value;
    }

    private function authenticatedContext(array $actor): array
    {
        $id = $actor['actor_id'] ?? null;
        $request = $actor['request_id'] ?? null;
        if (($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($id) || trim($id) === '' || strlen($id) > 480
            || preg_match('//u', $id) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $id)
            || !is_string($request)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $request) !== 1
        ) {
            throw SifException::unauthorized('Authenticated fiscal audit context is required');
        }
        $context = ['actor_id' => trim($id), 'request_id' => strtolower($request),
            'source_channel' => 'INTERNAL_API', 'roles' => $this->roles((array) ($actor['roles'] ?? []))];
        if (array_key_exists('fiscal_audit_access', $actor)) {
            $context['fiscal_audit_access'] = $actor['fiscal_audit_access'];
        }
        return $context;
    }

    private function deniedGrantMetadata(array $context, string $operation): array
    {
        $metadata = ['operation' => $operation, 'authorization_basis' => 'TEMPORARY_AUDITOR_GRANT'];
        if (isset($context['scope'])) $metadata['scope'] = $context['scope'];
        // Never log submitted credentials or arbitrary client fields, even on denial.
        return $metadata;
    }

    private function safeResourceId(mixed $value): ?string
    {
        if (!is_string($value)) return null;
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $value)) return strtolower($value);
        if (preg_match('/^[1-9][0-9]{0,18}$/D', $value)
            && (strlen($value) < 19 || strcmp($value, '9223372036854775807') <= 0)) return $value;
        return null;
    }

    private function grantAuditReference(array $context): ?array
    {
        $access = $context['fiscal_audit_access'] ?? null;
        $id = is_array($access) ? ($access['grant_id'] ?? null) : null;
        if (!is_string($id) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $id)) return null;
        $reference = ['grant_id' => strtolower($id)];
        if (($context['scope']['kind'] ?? null) === 'AUDITOR_GRANT') {
            $reference['version'] = $context['scope']['grant_version'];
            $reference['scope_digest'] = hash('sha256', json_encode([
                'invoice_uuids' => $context['scope']['invoice_uuids'],
                'can_export' => $context['scope']['can_export'],
            ], JSON_THROW_ON_ERROR));
        }
        return $reference;
    }

    private function roles(array $roles): array
    {
        $result = [];
        foreach ($roles as $role) {
            if (!is_string($role) || strlen($role) > 80 || preg_match('/[\x00-\x1f\x7f]/', $role)) {
                continue;
            }
            $role = strtoupper(trim($role));
            if ($role !== '') {
                $result[$role] = true;
            }
        }
        return array_keys($result);
    }
}
