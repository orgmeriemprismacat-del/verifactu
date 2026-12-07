<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Projects committed worker events into the existing private panel feed.
 * EVENT_KEY is the delivery receipt; no cursor can skip an unpublished event.
 * Never sends SMTP, invokes AEAT or changes an invoice/queue/event payload.
 */
final class AeatOperationalAlertPublisher
{
    private DashboardNotificationService $notifications;
    private DashboardAuthorizationPolicy $authorization;
    private array $targets;
    private array $publishRoles;

    public function __construct(
        private \PDO $db,
        array $dashboard,
        array $targetRoles,
        string $environment
    ) {
        $this->authorization = new DashboardAuthorizationPolicy();
        $this->publishRoles = (array) ($dashboard['publish_roles'] ?? []);
        $readRoles = $this->authorization->roles((array) ($dashboard['read_roles'] ?? []));
        if ($targetRoles === [] || count($targetRoles) > 32) {
            throw SifException::validation('AEAT alert target roles must be explicitly configured');
        }
        $this->targets = [];
        foreach ($targetRoles as $role) {
            if (!is_string($role)
                || $this->authorization->roles([$role]) !== [strtoupper(trim($role))]
                || !in_array(strtoupper(trim($role)), $readRoles, true)
            ) {
                throw SifException::validation('AEAT alert target must be an authorized dashboard reader role');
            }
            $this->targets[strtoupper(trim($role))] = ['type' => 'ROLE', 'key' => strtoupper(trim($role))];
        }
        ksort($this->targets);
        $this->notifications = new DashboardNotificationService(
            $db, $this->authorization, $readRoles, $this->publishRoles, $environment
        );
    }

    public function processBatch(array $actor, int $limit = 20, bool $dryRun = true): array
    {
        $this->authorization->assertAllowed($actor, $this->publishRoles);
        if ($limit < 1 || $limit > 100) {
            throw SifException::validation('AEAT alert batch limit must be between 1 and 100');
        }
        if ($this->db->inTransaction()) {
            throw new \LogicException('Alert publisher must run after the fiscal transaction commits');
        }
        $events = $this->db->query(
            "SELECT e.ID, e.UUID_OPERATIONAL_EVENT, e.SOURCE_ID, e.UUID_FACTURA,
                    e.CORRELATION_ID, e.REASON_CODE, e.AFTER_SNAPSHOT_JSON, e.AFTER_HASH
             FROM operational_event e
             WHERE e.OPERATION_TYPE = 'AEAT_OPERATIONAL_ALERT'
               AND e.SOURCE_TYPE = 'FISCAL_QUEUE' AND e.STATUS = 'PENDING'
               AND NOT EXISTS (
                   SELECT 1 FROM sif_panel_notification n
                   WHERE n.EVENT_KEY = CONCAT('AEAT_ALERT:', e.UUID_OPERATIONAL_EVENT)
               )
             ORDER BY e.ID LIMIT " . $limit
        )->fetchAll(\PDO::FETCH_ASSOC);

        $results = [];
        foreach ($events as $event) {
            try {
                $notice = $this->notice($event);
                $published = $dryRun ? null : $this->notifications->publish($actor, $notice);
                $results[] = [
                    'ok' => true,
                    'event_id' => (int) $event['ID'],
                    'status' => $dryRun ? 'READY' : 'PUBLISHED',
                    'channel' => 'INTRANET_PANEL',
                    'uuid_notification' => $published['uuid_notification'] ?? null,
                    'reused' => $published['reused'] ?? false,
                ];
            } catch (\Throwable $error) {
                // Keep the event selectable on restart. Do not advance a cursor,
                // modify its original evidence or disguise a partial batch as OK.
                $results[] = [
                    'ok' => false,
                    'event_id' => (int) $event['ID'],
                    'status' => 'PENDING',
                    'error_code' => $error instanceof SifException ? $error->getCode() : 500,
                ];
                break;
            }
        }
        return [
            'ok' => !array_filter($results, static fn (array $result): bool => !$result['ok']),
            'dry_run' => $dryRun,
            'processed' => count($results),
            'results' => $results,
        ];
    }

    private function notice(array $event): array
    {
        $json = (string) $event['AFTER_SNAPSHOT_JSON'];
        $snapshot = json_decode($json, true);
        if (!is_array($snapshot)
            || count($snapshot) !== 4
            || ($snapshot['delivery_status'] ?? null) !== 'PENDING'
            || !is_int($snapshot['incident_id'] ?? null)
            || $snapshot['incident_id'] < 1
            || !is_string($snapshot['uuid_incident'] ?? null)
            || !is_string($snapshot['type'] ?? null)
            || preg_match('/^(?:AEAT_[A-Z0-9_]+|FISCAL_PAYLOAD_CONFLICT|UC005_[A-Z0-9_]+)$/D', $snapshot['type']) !== 1
            || preg_match('/^[1-9][0-9]*$/D', (string) $event['SOURCE_ID']) !== 1
        ) {
            throw SifException::conflict('AEAT alert event integrity is invalid');
        }
        // MySQL JSON changes whitespace and object-key order on storage. The
        // producer has a fixed four-field serialization; rebuild those exact
        // bytes before checking its original hash, never replace the stored hash.
        $originalSnapshot = json_encode([
            'incident_id' => $snapshot['incident_id'],
            'uuid_incident' => $snapshot['uuid_incident'],
            'type' => $snapshot['type'],
            'delivery_status' => 'PENDING',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (!hash_equals((string) $event['AFTER_HASH'], hash('sha256', $originalSnapshot))) {
            throw SifException::conflict('AEAT alert event snapshot hash does not match');
        }
        $incident = $this->db->prepare(
            "SELECT i.UUID_INCIDENT, i.UUID_FACTURA, i.RESOURCE_TYPE, i.RESOURCE_ID,
                    i.TIPUS_INCIDENCIA, i.REASON_CODE, q.UUID_FACTURA AS QUEUE_UUID
             FROM errors_verifactu i
             LEFT JOIN fiscal_queue q ON q.ID = i.RESOURCE_ID
             WHERE i.ID = ?"
        );
        $incident->execute([$snapshot['incident_id']]);
        $row = $incident->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)
            || $row['UUID_INCIDENT'] !== $snapshot['uuid_incident']
            || $row['TIPUS_INCIDENCIA'] !== $snapshot['type']
            || $row['REASON_CODE'] !== $event['REASON_CODE']
            || $row['RESOURCE_TYPE'] !== 'FISCAL_QUEUE'
            || (string) $row['RESOURCE_ID'] !== (string) $event['SOURCE_ID']
            || $row['UUID_FACTURA'] !== $event['UUID_FACTURA']
            || $row['QUEUE_UUID'] !== $event['UUID_FACTURA']
        ) {
            throw SifException::conflict('AEAT alert does not match its incident and fiscal queue');
        }
        $type = $snapshot['type'];
        $severity = $type === 'FISCAL_PAYLOAD_CONFLICT' ? 'CRITICAL'
            : (in_array($type, ['AEAT_ACCEPTED_WITH_ERRORS', 'AEAT_RESPONSE_REVIEW'], true) ? 'MEDIUM' : 'HIGH');
        return [
            'event_key' => 'AEAT_ALERT:' . $event['UUID_OPERATIONAL_EVENT'],
            'source_component' => 'AEAT_WORKER',
            'category' => 'AEAT',
            'severity' => $severity,
            'title' => 'Incidència AEAT registrada',
            'summary' => 'Cua fiscal #' . $event['SOURCE_ID'] . '. Tipus: ' . $type . '.',
            'resource_type' => 'FISCAL_QUEUE',
            'resource_id' => (string) $event['SOURCE_ID'],
            'correlation_id' => (string) $event['CORRELATION_ID'],
            'targets' => array_values($this->targets),
        ];
    }
}
