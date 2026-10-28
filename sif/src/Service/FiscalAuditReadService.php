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
        $context = $this->authenticatedContext($actor);
        if ($db->inTransaction()) {
            throw SifException::unavailable('Fiscal audit cannot use a caller transaction');
        }
        $environment = strtolower(trim((string) ($config['env'] ?? '')));
        if (!in_array($environment, ['dev', 'development', 'test'], true)) {
            throw SifException::unavailable('Fiscal audit environment is not enabled');
        }

        $invoiceUuid = null;
        $data = null;
        $denial = null;
        $effectiveRole = null;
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
                $readRoles = $this->roles((array) ($config['aeat']['read_roles'] ?? []));
                $allowed = array_values(array_intersect($context['roles'], $readRoles));
                if ($allowed === []) {
                    throw SifException::forbidden('Fiscal audit read access denied');
                }
                $effectiveRole = $allowed[0];
                if (array_keys($input) !== ['uuid_factura'] || !is_string($input['uuid_factura'])
                    || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',
                        $input['uuid_factura']) !== 1
                ) {
                    throw SifException::validation('A single canonical invoice UUID is required');
                }
                $invoiceUuid = strtolower($input['uuid_factura']);
                $data = $this->projector->project($this->repository->snapshot($db, $invoiceUuid));
            } catch (SifException $exception) {
                if (!in_array($exception->getCode(), [403, 404, 422], true)) {
                    throw $exception;
                }
                $denial = $exception;
            }

            $result = $denial === null ? 'READ' : match ($denial->getCode()) {
                403 => 'DENIED', 404 => 'NOT_FOUND', default => 'INVALID_REQUEST',
            };
            $event = [
                'request_id' => $context['request_id'],
                'correlation_id' => $context['request_id'],
                'action' => 'VIEW_FISCAL_HISTORY', 'result' => $result,
                'resource_type' => 'FISCAL_HISTORY', 'resource_id' => $invoiceUuid,
                'source_environment' => $environment, 'source_channel' => 'INTERNAL_API',
                'actor_type' => 'USER', 'actor_id' => $context['actor_id'],
                'actor_role' => $effectiveRole,
                'reason_code' => $denial === null ? 'UC035_READ_ONLY' : 'UC035_' . $result,
                'changeset' => $data === null ? null : [
                    'contract_version' => $data['contract_version'],
                    'record_count' => count($data['records']),
                    'integrity_status' => $data['chain']['status'],
                ],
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
            : json_decode($storedChanges, true, 8, JSON_THROW_ON_ERROR);
        $expectedChanges = $event['changeset'];
        // MySQL JSON storage can reorder object keys without changing content.
        if (is_array($changes)) ksort($changes);
        if (is_array($expectedChanges)) ksort($expectedChanges);
        if ($changes !== $expectedChanges) {
            throw SifException::unavailable('Fiscal audit access metadata is unconfirmed');
        }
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
        return ['actor_id' => trim($id), 'request_id' => strtolower($request),
            'roles' => $this->roles((array) ($actor['roles'] ?? []))];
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
