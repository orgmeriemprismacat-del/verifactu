<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

final class DashboardNotificationService
{
    public function __construct(
        private \PDO $db,
        private DashboardAuthorizationPolicy $authorization,
        private array $readRoles,
        private array $publishRoles,
        private string $environment
    ) {}

    /** Queries only alerts explicitly addressed to the authenticated actor. */
    public function feed(array $actor, int $limit = 50): array
    {
        $this->authorization->assertAllowed($actor, $this->readRoles);
        $limit = max(1, min(100, $limit));
        [$visibility, $args] = $this->visibility($actor, 'n');
        $sql = 'SELECT n.UUID_NOTIFICATION, n.CATEGORY, n.SEVERITY, n.TITLE,
                       n.SUMMARY, n.ROUTE_CODE, n.PUBLISHED_AT, n.EXPIRES_AT,
                       us.READ_AT, us.ACKNOWLEDGED_AT, us.DISMISSED_AT
                FROM sif_panel_notification n
                LEFT JOIN sif_panel_notification_user_state us
                  ON us.UUID_NOTIFICATION = n.UUID_NOTIFICATION
                 AND us.CHANNEL = ? AND us.ACTOR_SOURCE = ? AND us.ACTOR_ID = ?
                WHERE n.STATUS = \'ACTIVE\'
                  AND (n.EXPIRES_AT IS NULL OR n.EXPIRES_AT > CURRENT_TIMESTAMP(6))
                  AND ' . $visibility . '
                ORDER BY n.PUBLISHED_AT DESC, n.UUID_NOTIFICATION DESC LIMIT ' . $limit;
        $stmt = $this->db->prepare($sql);
        $stmt->execute(array_merge(['INTRANET', 'INTRANET', (string) $actor['actor_id']], $args));
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        return ['ok' => true, 'notifications' => array_values(array_filter(
            $rows,
            static fn (array $row): bool => $row['DISMISSED_AT'] === null
        ))];
    }

    /** Individual read marker; never accepts an actor_id from the request body. */
    public function markRead(array $actor, string $uuid): array
    {
        $this->authorization->assertAllowed($actor, $this->readRoles);
        if (!$this->validUuid($uuid)) {
            throw SifException::validation('Invalid dashboard notification UUID');
        }
        [$visibility, $args] = $this->visibility($actor, 'n');
        $stmt = $this->db->prepare(
            'SELECT 1 FROM sif_panel_notification n WHERE n.UUID_NOTIFICATION = ?
              AND n.STATUS = \'ACTIVE\'
              AND (n.EXPIRES_AT IS NULL OR n.EXPIRES_AT > CURRENT_TIMESTAMP(6))
              AND ' . $visibility . ' LIMIT 1'
        );
        $stmt->execute(array_merge([$uuid], $args));
        if (!$stmt->fetchColumn()) {
            throw SifException::notFound('Dashboard notification not available');
        }
        $stmt = $this->db->prepare(
            'INSERT INTO sif_panel_notification_user_state
                (UUID_NOTIFICATION, CHANNEL, ACTOR_SOURCE, ACTOR_ID, READ_AT)
             VALUES (?, \'INTRANET\', \'INTRANET\', ?, CURRENT_TIMESTAMP(6))
             ON DUPLICATE KEY UPDATE READ_AT = COALESCE(READ_AT, VALUES(READ_AT))'
        );
        $stmt->execute([$uuid, (string) $actor['actor_id']]);
        return ['ok' => true, 'uuid_notification' => $uuid, 'read' => true];
    }

    /** Only signed trusted publishers with a dedicated role may project events. */
    public function publish(array $actor, array $input, bool $allowDuplicateRetry = true): array
    {
        $this->authorization->assertAllowed($actor, $this->publishRoles);
        $fields = [
            'event_key' => $this->text($input, 'event_key', 160),
            'source_component' => strtoupper($this->text($input, 'source_component', 60)),
            'category' => strtoupper($this->text($input, 'category', 50)),
            'severity' => strtoupper($this->text($input, 'severity', 20)),
            'title' => $this->text($input, 'title', 180),
            'summary' => $this->text($input, 'summary', 500),
        ];
        if (!in_array($fields['severity'], ['INFO', 'LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true)) {
            throw SifException::validation('Invalid notification severity');
        }
        $resourceType = $this->optional($input, 'resource_type', 50);
        $resourceId = $this->optional($input, 'resource_id', 120);
        if (($resourceType === null) !== ($resourceId === null)) {
            throw SifException::validation('Resource type and id must be paired');
        }
        $routeCode = $this->optional($input, 'route_code', 80);
        if ($routeCode !== null && preg_match('/^[A-Z][A-Z0-9_]*$/D', $routeCode) !== 1) {
            throw SifException::validation('Invalid route code');
        }
        $correlationId = $this->optional($input, 'correlation_id', 120);
        $targets = $input['targets'] ?? null;
        if (!is_array($targets) || count($targets) < 1 || count($targets) > 32) {
            throw SifException::validation('Notification targets required (1..32)');
        }
        $normalizedTargets = [];
        foreach ($targets as $target) {
            if (!is_array($target)) {
                throw SifException::validation('Invalid notification target');
            }
            $type = strtoupper($this->text($target, 'type', 20));
            $key = $this->text($target, 'key', 120);
            if (!in_array($type, ['USER', 'ROLE', 'ALL'], true)) {
                throw SifException::validation('Invalid target type');
            }
            if ($type === 'ROLE') {
                $key = strtoupper($key);
                if (preg_match('/^[A-Z0-9_:-]+$/D', $key) !== 1 || strlen($key) > 80) {
                    throw SifException::validation('Invalid target role');
                }
            }
            if ($type === 'ALL' && ($key !== '*' || $resourceType !== null)) {
                throw SifException::validation('ALL cannot refer to a sensitive resource');
            }
            $normalizedTargets[$type . ':' . $key] = [$type, $key];
        }
        ksort($normalizedTargets, SORT_STRING);
        $values = [
            $fields['source_component'], $fields['category'], $fields['severity'],
            $fields['title'], $fields['summary'], $resourceType,
            $resourceId, $routeCode, $correlationId
        ];
        $uuidGenerator = new UuidGenerator();
        $uuid = $uuidGenerator->generate();
        $this->db->beginTransaction();
        try {
            $existing = $this->db->prepare(
                'SELECT UUID_NOTIFICATION, SOURCE_COMPONENT, CATEGORY, SEVERITY, TITLE,
                        SUMMARY, RESOURCE_TYPE, RESOURCE_ID, ROUTE_CODE, CORRELATION_ID
                 FROM sif_panel_notification WHERE EVENT_KEY = ? FOR UPDATE'
            );
            $existing->execute([$fields['event_key']]);
            $row = $existing->fetch(\PDO::FETCH_ASSOC);
            if ($row !== false) {
                $uuid = (string) $row['UUID_NOTIFICATION'];
                $actual = array_map(static fn ($v) => $v === null ? null : (string) $v, [
                    $row['SOURCE_COMPONENT'], $row['CATEGORY'], $row['SEVERITY'],
                    $row['TITLE'], $row['SUMMARY'], $row['RESOURCE_TYPE'],
                    $row['RESOURCE_ID'], $row['ROUTE_CODE'], $row['CORRELATION_ID']
                ]);
                if ($actual !== $values || !$this->sameTargets($uuid, $normalizedTargets)) {
                    throw SifException::conflict('Notification event key reused with different payload');
                }
            } else {
                $insert = $this->db->prepare(
                    'INSERT INTO sif_panel_notification
                        (UUID_NOTIFICATION, EVENT_KEY, SOURCE_COMPONENT, CATEGORY,
                         SEVERITY, TITLE, SUMMARY, RESOURCE_TYPE, RESOURCE_ID,
                         ROUTE_CODE, CORRELATION_ID)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $insert->execute(array_merge([$uuid, $fields['event_key']], $values));
                $insertTarget = $this->db->prepare(
                    'INSERT INTO sif_panel_notification_target
                        (UUID_NOTIFICATION, CHANNEL, TARGET_TYPE, TARGET_KEY)
                     VALUES (?, \'INTRANET\', ?, ?)'
                );
                foreach ($normalizedTargets as [$type, $key]) {
                    $insertTarget->execute([$uuid, $type, $key]);
                }
                (new SifAuditEventRepository())->append($this->db, [
                    'request_id' => (string) ($actor['request_id'] ?? $uuid),
                    'correlation_id' => $correlationId ?? $fields['event_key'],
                    'action' => 'DASHBOARD_NOTIFICATION_PUBLISHED',
                    'result' => 'SUCCESS',
                    'resource_type' => 'PANEL_NOTIFICATION',
                    'resource_id' => $uuid,
                    'source_environment' => strtoupper($this->environment),
                    'source_channel' => 'INTERNAL_API',
                    'actor_type' => ($actor['actor_type'] ?? '') === 'SYSTEM' ? 'SYSTEM' : 'USER',
                    'actor_id' => (string) $actor['actor_id'],
                    'actor_role' => $this->authorization->roles((array) ($actor['roles'] ?? []))[0] ?? null,
                ]);
            }
            $this->db->commit();
            return ['ok' => true, 'uuid_notification' => $uuid, 'reused' => $row !== false];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            // Concurrent publishers may both miss the original row. A unique
            // EVENT_KEY race is retried once; the second pass compares payloads.
            if ($allowDuplicateRetry && $e instanceof \PDOException
                && (int) ($e->errorInfo[1] ?? 0) === 1062) {
                return $this->publish($actor, $input, false);
            }
            throw $e;
        }
    }

    private function sameTargets(string $uuid, array $requested): bool
    {
        $stmt = $this->db->prepare(
            'SELECT TARGET_TYPE, TARGET_KEY FROM sif_panel_notification_target
             WHERE UUID_NOTIFICATION = ? AND CHANNEL = \'INTRANET\'
             ORDER BY TARGET_TYPE, TARGET_KEY'
        );
        $stmt->execute([$uuid]);
        $actual = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $actual[(string) $row['TARGET_TYPE'] . ':' . (string) $row['TARGET_KEY']] = true;
        }
        return array_keys($actual) === array_keys($requested);
    }

    private function visibility(array $actor, string $alias): array
    {
        $roles = $this->authorization->roles((array) ($actor['roles'] ?? []));
        $roleSql = $roles === [] ? '1=0'
            : 't.TARGET_KEY IN (' . implode(',', array_fill(0, count($roles), '?')) . ')';
        $sql = 'EXISTS (SELECT 1 FROM sif_panel_notification_target t
                 WHERE t.UUID_NOTIFICATION = ' . $alias . '.UUID_NOTIFICATION
                   AND t.CHANNEL = \'INTRANET\'
                   AND ((t.TARGET_TYPE = \'USER\' AND t.TARGET_KEY = ?)
                     OR (t.TARGET_TYPE = \'ROLE\' AND ' . $roleSql . ')
                     OR (t.TARGET_TYPE = \'ALL\' AND t.TARGET_KEY = \'*\'
                         AND ' . $alias . '.RESOURCE_TYPE IS NULL)))';
        return [$sql, array_merge([(string) $actor['actor_id']], $roles)];
    }

    private function text(array $row, string $field, int $max): string
    {
        $value = $row[$field] ?? null;
        if (!is_string($value)) {
            throw SifException::validation('Invalid notification field ' . $field);
        }
        $value = trim($value);
        if ($value === '' || strlen($value) > $max) {
            throw SifException::validation('Invalid notification field ' . $field);
        }
        return $value;
    }

    private function optional(array $row, string $field, int $max): ?string
    {
        if (!isset($row[$field])) {
            return null;
        }
        return $this->text($row, $field, $max);
    }

    private function validUuid(string $value): bool
    {
        return preg_match(
            '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/iD',
            $value
        ) === 1;
    }
}
