<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * AEAT incident email projection. Reads ONLY committed fiscal alert events.
 * Does not issue invoices, mutate the fiscal queue, call AEAT, or resend records.
 *
 * SMTP is deliberately a separate, post-commit effect. Its uncertain outcome
 * remains SENDING for operator reconciliation, never an automatic second send.
 */
final class AeatIncidentMailNotifier
{
    private const TEMPLATE = 'AEAT_INCIDENT_ALERT';
    // Only the IT support mailbox receives AEAT incidents. Historical
    // Secretaria outbox rows are retained for audit but never selected for SMTP.
    private const RECIPIENTS = [
        'SUPORT' => 'suport.informatic@prisma.cat',
    ];

    public function __construct(
        private \PDO $db,
        private NotificationOutboxRepository $outbox,
        private NotificationOutboxDeliveryService $delivery,
        private ?NotificationMailTransportInterface $transport,
        private string $environment
    ) {
        if (!in_array($environment, ['development', 'test', 'preproduction', 'production'], true)) {
            throw new \InvalidArgumentException('Unsupported AEAT incident mail environment');
        }
    }

    /** Persist one immutable, idempotent SMTP outbox item per event and recipient. */
    public function planBatch(int $limit = 25, bool $dryRun = true): array
    {
        self::limit($limit);
        if ($this->db->inTransaction()) {
            throw new \LogicException('AEAT mail planning requires committed event evidence');
        }
        $stmt = $this->db->query(
            "SELECT e.UUID_OPERATIONAL_EVENT
             FROM operational_event e
             WHERE e.OPERATION_TYPE = 'AEAT_OPERATIONAL_ALERT'
               AND e.SOURCE_TYPE = 'FISCAL_QUEUE'
               AND e.STATUS = 'PENDING'
               AND NOT EXISTS (
                 SELECT 1 FROM notification_outbox n
                 WHERE n.IDEMPOTENCY_KEY =
                   CONCAT('AEAT_MAIL:', e.UUID_OPERATIONAL_EVENT, ':SUPORT')
               )
             ORDER BY e.ID LIMIT " . $limit
        );
        if (!$stmt instanceof \PDOStatement) {
            throw new \RuntimeException('AEAT mail event selection unavailable');
        }
        $eventUuids = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        self::assertFetch($stmt, $eventUuids);

        $results = [];
        foreach ($eventUuids as $uuid) {
            try {
                $event = $this->verifiedEvent((string) $uuid);
                if (!$dryRun && !$this->db->beginTransaction()) {
                    throw new \RuntimeException('AEAT mail transaction could not begin');
                }
                try {
                    $notifications = [];
                    foreach (self::RECIPIENTS as $role => $email) {
                        $message = $this->messageForOutbox($event, $role, $email);
                        $notifications[$role] = $dryRun
                            ? ['status' => 'READY']
                            : $this->outbox->enqueue($this->db, $message);
                    }
                    if (!$dryRun && !$this->db->commit()) {
                        throw new \RuntimeException('AEAT mail planning commit not acknowledged');
                    }
                    $results[] = [
                        'event_id' => (int) $event['ID'],
                        'status' => $dryRun ? 'READY' : 'QUEUED',
                        'recipients' => array_keys($notifications),
                    ];
                } catch (\Throwable $exception) {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                    throw $exception;
                }
            } catch (\Throwable) {
                // A bad event must never be silently skipped; the operator
                // needs to reconcile its immutable incident/event evidence.
                $results[] = ['status' => 'REVIEW_REQUIRED', 'event_uuid' => (string) $uuid];
                break;
            }
        }
        return ['ok' => !in_array('REVIEW_REQUIRED', array_column($results, 'status'), true),
            'dry_run' => $dryRun, 'results' => $results];
    }

    /** Send ONLY notifications owned by this template; no payment mail or fiscal I/O. */
    public function deliverBatch(int $limit = 25, bool $sendReal = false): array
    {
        self::limit($limit);
        if ($sendReal && $this->transport === null) {
            throw new \LogicException('AEAT incident SMTP transport is not configured');
        }
        $stmt = $this->db->query(
            "SELECT * FROM notification_outbox
             WHERE TEMPLATE_CODE IN ('AEAT_INCIDENT_ALERT', 'AEAT_INCIDENT_RESOLVED')
               AND STATUS = 'PENDING'
               AND JSON_UNQUOTE(JSON_EXTRACT(PAYLOAD_JSON, '$.role')) = 'SUPORT'
             ORDER BY ID LIMIT " . $limit
        );
        if (!$stmt instanceof \PDOStatement) {
            throw new \RuntimeException('AEAT mail delivery selection unavailable');
        }
        $items = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        self::assertFetch($stmt, $items);

        $results = [];
        foreach ($items as $row) {
            $uuid = (string) ($row['UUID_NOTIFICATION'] ?? '');
            try {
                $message = $this->renderVerified($row);
                if (!$sendReal) {
                    $results[] = ['uuid_notification' => $uuid, 'status' => 'SIMULATED_READY'];
                    continue;
                }
                $claim = $this->delivery->claim($this->db, $uuid);
                if (($claim['should_send'] ?? false) !== true) {
                    $results[] = ['uuid_notification' => $uuid,
                        'status' => (string) ($claim['reason'] ?? 'REVIEW_REQUIRED')];
                    continue;
                }
                $attempt = (string) $claim['uuid_delivery_attempt'];
                try {
                    $fresh = $this->db->prepare(
                        'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ?'
                    );
                    if (!$fresh instanceof \PDOStatement || !$fresh->execute([$uuid])) {
                        throw new \RuntimeException('AEAT claimed mail lookup failed');
                    }
                    $current = $fresh->fetch(\PDO::FETCH_ASSOC);
                    if (!is_array($current) || ($current['STATUS'] ?? null) !== 'SENDING') {
                        throw new \RuntimeException('AEAT claimed mail state changed');
                    }
                    // A different immutable source, recipient or content after
                    // claim is a PRE-SMTP conflict; no sending is authorized.
                    foreach (['IDEMPOTENCY_KEY', 'TEMPLATE_CODE', 'TEMPLATE_VERSION',
                        'RECIPIENT_TYPE', 'RECIPIENT_HASH', 'PAYLOAD_JSON',
                        'UUID_FACTURA', 'CORRELATION_ID'] as $field) {
                        if ((string) ($row[$field] ?? '') !== (string) ($current[$field] ?? '')) {
                            throw new \RuntimeException('AEAT mail mutated after claim');
                        }
                    }
                    if ($this->renderVerified($current) !== $message) {
                        throw new \RuntimeException('AEAT mail rendered content changed');
                    }
                } catch (\Throwable) {
                    try {
                        $this->delivery->complete($this->db, $uuid, $attempt, false, null,
                            'AEAT_PRE_SEND_CONFLICT');
                    } catch (\Throwable) {
                        // Ownership is uncertain: never attempt SMTP after this.
                    }
                    $results[] = ['uuid_notification' => $uuid, 'status' => 'FAILED_PRE_SEND'];
                    continue;
                }
                try {
                    $providerRef = $this->transport->send($message, (string) $row['IDEMPOTENCY_KEY']);
                } catch (\Throwable) {
                    // SMTP might have accepted the envelope before a timeout.
                    // Preserve SENDING: only manual evidence can reconcile it.
                    $results[] = ['uuid_notification' => $uuid, 'status' => 'AMBIGUOUS_REVIEW'];
                    continue;
                }
                try {
                    $this->delivery->complete($this->db, $uuid, $attempt, true, $providerRef);
                    $results[] = ['uuid_notification' => $uuid, 'status' => 'SENT'];
                } catch (\Throwable) {
                    $results[] = ['uuid_notification' => $uuid,
                        'status' => 'ACCEPTED_UNRECORDED_REVIEW'];
                }
            } catch (\Throwable) {
                $results[] = ['uuid_notification' => $uuid, 'status' => 'REVIEW_REQUIRED'];
                break;
            }
        }
        return ['ok' => !array_intersect(
            array_column($results, 'status'),
            ['REVIEW_REQUIRED', 'FAILED_PRE_SEND', 'AMBIGUOUS_REVIEW', 'ACCEPTED_UNRECORDED_REVIEW']
        ), 'results' => $results, 'send_real' => $sendReal];
    }


    /**
     * A real RESOLVE journal action is the source for a second, separately
     * idempotent notice. Never mistake the administrative closure of an
     * incident for an AEAT acceptance receipt.
     */
    public function planResolvedBatch(int $limit = 25, bool $dryRun = true): array
    {
        self::limit($limit);
        if ($this->db->inTransaction()) {
            throw new \LogicException('AEAT resolution mail requires committed journal evidence');
        }
        $stmt = $this->db->query(
            "SELECT a.UUID_ACTION
             FROM sif_incident_action a
             JOIN errors_verifactu i ON i.ID = a.INCIDENT_ID
             WHERE a.ACTION_TYPE = 'RESOLVE' AND a.NEW_STATUS = 'RESOLVED'
               AND i.ESTAT = 'RESOLVED'
               AND i.RESOURCE_TYPE = 'FISCAL_QUEUE'
               AND a.ID = (
                 SELECT MAX(last_action.ID) FROM sif_incident_action last_action
                 WHERE last_action.INCIDENT_ID = a.INCIDENT_ID
                   AND last_action.ACTION_TYPE IN ('RESOLVE', 'DISMISS', 'REOPEN')
               )
               AND EXISTS (
                 SELECT 1 FROM operational_event e
                 WHERE e.OPERATION_TYPE = 'AEAT_OPERATIONAL_ALERT'
                   AND e.SOURCE_TYPE = 'FISCAL_QUEUE' AND e.STATUS = 'PENDING'
                   AND e.SOURCE_ID = i.RESOURCE_ID
                   AND e.UUID_FACTURA = i.UUID_FACTURA
                   AND e.REASON_CODE = i.REASON_CODE
               )
               AND NOT EXISTS (
                 SELECT 1 FROM notification_outbox n
                 WHERE n.IDEMPOTENCY_KEY =
                   CONCAT('AEAT_MAIL_RESOLVED:', a.UUID_ACTION, ':SUPORT')
               )
             ORDER BY a.ID LIMIT " . $limit
        );
        if (!$stmt instanceof \PDOStatement) {
            throw new \RuntimeException('AEAT resolution selection unavailable');
        }
        $actionUuids = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        self::assertFetch($stmt, $actionUuids);
        $results = [];
        foreach ($actionUuids as $uuid) {
            try {
                $closure = $this->verifiedResolution((string) $uuid);
                if (!$dryRun && !$this->db->beginTransaction()) {
                    throw new \RuntimeException('AEAT resolution mail transaction could not begin');
                }
                try {
                    foreach (self::RECIPIENTS as $role => $email) {
                        if (!$dryRun) {
                            $this->outbox->enqueue(
                                $this->db, $this->resolutionOutbox($closure, $role, $email)
                            );
                        }
                    }
                    if (!$dryRun && !$this->db->commit()) {
                        throw new \RuntimeException('AEAT resolution mail commit not acknowledged');
                    }
                    $results[] = ['action_uuid' => (string) $uuid,
                        'status' => $dryRun ? 'READY' : 'QUEUED'];
                } catch (\Throwable $exception) {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                    throw $exception;
                }
            } catch (\Throwable) {
                $results[] = ['action_uuid' => (string) $uuid, 'status' => 'REVIEW_REQUIRED'];
                break;
            }
        }
        return ['ok' => !in_array('REVIEW_REQUIRED', array_column($results, 'status'), true),
            'dry_run' => $dryRun, 'results' => $results];
    }

    private function verifiedResolution(string $uuid): array
    {
        if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $uuid) !== 1) {
            throw new \RuntimeException('Invalid AEAT resolution identity');
        }
        $stmt = $this->db->prepare(
            "SELECT a.*, i.UUID_INCIDENT AS INCIDENT_UUID, i.UUID_FACTURA AS INCIDENT_INVOICE,
                    i.RESOURCE_TYPE, i.RESOURCE_ID, i.REASON_CODE AS INCIDENT_REASON,
                    i.ESTAT AS INCIDENT_STATUS, i.TIPUS_INCIDENCIA
             FROM sif_incident_action a
             JOIN errors_verifactu i ON i.ID = a.INCIDENT_ID
             WHERE a.UUID_ACTION = ? AND a.ACTION_TYPE = 'RESOLVE'
               AND a.NEW_STATUS = 'RESOLVED'
               AND a.ID = (
                 SELECT MAX(last_action.ID) FROM sif_incident_action last_action
                 WHERE last_action.INCIDENT_ID = a.INCIDENT_ID
                   AND last_action.ACTION_TYPE IN ('RESOLVE', 'DISMISS', 'REOPEN')
               )"
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$uuid])) {
            throw new \RuntimeException('AEAT resolution lookup failed');
        }
        $action = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($action) || $action['INCIDENT_STATUS'] !== 'RESOLVED'
            || $action['RESOURCE_TYPE'] !== 'FISCAL_QUEUE'
            || !\Prisma\Sif\Repository\IncidentActionRepository::hasIntactPayload($action)
            || preg_match('/^[1-9][0-9]*$/D', (string) $action['RESOURCE_ID']) !== 1) {
            throw new \RuntimeException('AEAT resolution journal is not intact or current');
        }
        $events = $this->db->prepare(
            "SELECT UUID_OPERATIONAL_EVENT FROM operational_event
             WHERE OPERATION_TYPE = 'AEAT_OPERATIONAL_ALERT'
               AND SOURCE_TYPE = 'FISCAL_QUEUE' AND STATUS = 'PENDING'
               AND SOURCE_ID = ? AND UUID_FACTURA = ? AND REASON_CODE = ?
             ORDER BY ID LIMIT 3"
        );
        if (!$events instanceof \PDOStatement
            || !$events->execute([
                (string) $action['RESOURCE_ID'],
                (string) $action['INCIDENT_INVOICE'],
                (string) $action['INCIDENT_REASON'],
            ])) {
            throw new \RuntimeException('AEAT resolution source event lookup failed');
        }
        $uuids = $events->fetchAll(\PDO::FETCH_COLUMN);
        self::assertFetch($events, $uuids);
        $match = null;
        foreach ($uuids as $eventUuid) {
            $event = $this->verifiedEvent((string) $eventUuid);
            if ($event['UUID_INCIDENT'] === $action['INCIDENT_UUID']) {
                if ($match !== null) {
                    throw new \RuntimeException('Multiple original AEAT incident events');
                }
                $match = $event;
            }
        }
        if ($match === null) {
            throw new \RuntimeException('Resolution is not tied to an original AEAT alert');
        }
        return ['action_uuid' => (string) $action['UUID_ACTION'],
            'incident_uuid' => (string) $action['INCIDENT_UUID'],
            'invoice_number' => (string) $match['NUM_VISIBLE'],
            'uuid_factura' => (string) $action['INCIDENT_INVOICE'],
            'resolved_at' => (string) $action['CREATED_AT'],
            'correlation_id' => (string) $action['CORRELATION_ID']];
    }

    private function resolutionOutbox(array $closure, string $role, string $email): array
    {
        if ($role !== 'SUPORT' || $email !== self::RECIPIENTS['SUPORT']) {
            throw new \LogicException('AEAT resolution email is support-only');
        }
        return [
            'idempotency_key' => 'AEAT_MAIL_RESOLVED:' . $closure['action_uuid'] . ':' . $role,
            'template_code' => 'AEAT_INCIDENT_RESOLVED',
            'template_version' => '1',
            'recipient_type' => 'INTERNAL_STAFF',
            'recipient_hash' => hash('sha256', $email),
            'payload' => [
                'action_uuid' => $closure['action_uuid'],
                'incident_uuid' => $closure['incident_uuid'],
                'invoice_number' => $closure['invoice_number'],
                'resolved_at' => $closure['resolved_at'],
                'role' => $role,
                'environment' => $this->environment,
            ],
            'uuid_factura' => $closure['uuid_factura'],
            'correlation_id' => $closure['correlation_id'],
        ];
    }

    private function renderResolutionVerified(array $row): array
    {
        if (($row['TEMPLATE_VERSION'] ?? null) !== '1'
            || ($row['RECIPIENT_TYPE'] ?? null) !== 'INTERNAL_STAFF') {
            throw new \RuntimeException('AEAT resolution mail template mismatch');
        }
        $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($payload)
            || !is_string($payload['action_uuid'] ?? null)
            || !is_string($payload['role'] ?? null)
            || !isset(self::RECIPIENTS[$payload['role']])) {
            throw new \RuntimeException('Invalid AEAT resolution payload');
        }
        $closure = $this->verifiedResolution($payload['action_uuid']);
        $email = self::RECIPIENTS[$payload['role']];
        $expected = $this->resolutionOutbox($closure, $payload['role'], $email);
        if ($payload != $expected['payload']
            || (string) ($row['IDEMPOTENCY_KEY'] ?? '') !== $expected['idempotency_key']
            || (string) ($row['RECIPIENT_HASH'] ?? '') !== $expected['recipient_hash']
            || (string) ($row['UUID_FACTURA'] ?? '') !== $expected['uuid_factura']
            || (string) ($row['CORRELATION_ID'] ?? '') !== $expected['correlation_id']) {
            throw new \RuntimeException('AEAT resolution mail does not match journal');
        }
        $environment = strtoupper($this->environment === 'development' ? 'DEV'
            : ($this->environment === 'preproduction' ? 'PRE'
            : ($this->environment === 'production' ? 'PROD' : 'TEST')));
        $body = implode("\n", [
            "La incidència AEAT consta RESOLTA al SIF.",
            '',
            'Entorn: ' . $environment,
            'Factura: ' . $closure['invoice_number'],
            'Incidència: ' . $closure['incident_uuid'],
            'Acció de resolució: ' . $closure['action_uuid'],
            'Data del tancament: ' . $closure['resolved_at'],
            '',
            "El tancament administratiu de la incidència no acredita per si sol",
            "l'acceptació del registre per l'AEAT; cal consultar-ne l'estat fiscal.",
        ]);
        $mail = self::withCorporateSignature($body);
        return [
            'to' => $email,
            'subject' => '[SIF][' . $environment . '] Incidència AEAT resolta — Factura '
                . $closure['invoice_number'],
            'text' => $mail['text'],
            'html' => $mail['html'],
            'attachments' => [],
            'reply_to' => self::RECIPIENTS['SUPORT'],
        ];
    }

    /**
     * Keep incident and resolution notifications identical to the established
     * WEB / payment-mail PrisMa signature, including social icons, legal notice
     * and the text-only equivalent. Never make an AEAT-only copy of the footer.
     *
     * @return array{text:string,html:string}
     */
    private static function withCorporateSignature(string $body): array
    {
        $salutation = 'Salutacions ben cordials,';
        return [
            'text' => $body . "\n\n" . $salutation . "\n"
                . OriginalPaymentMailTemplate::corporateSignatureText(),
            'html' => '<!doctype html><html lang="ca"><body>'
                . '<div style="font:15px/1.6 Arial,Helvetica,sans-serif;color:#30343b;">'
                . '<div style="margin:0 0 20px 0;">'
                . AeatIncidentMailTemplate::body($body)
                . '</div>'
                . '<p style="margin:0 0 4px 0;">' . $salutation . '</p>'
                . OriginalPaymentMailTemplate::corporateSignatureHtml()
                . '</div></body></html>',
        ];
    }

    private function messageForOutbox(array $event, string $role, string $email): array
    {
        if ($role !== 'SUPORT' || $email !== self::RECIPIENTS['SUPORT']) {
            throw new \LogicException('AEAT incident email is support-only');
        }
        return [
            'idempotency_key' => 'AEAT_MAIL:' . $event['UUID_OPERATIONAL_EVENT'] . ':' . $role,
            'template_code' => self::TEMPLATE,
            'template_version' => '1',
            'recipient_type' => 'INTERNAL_STAFF',
            'recipient_hash' => hash('sha256', $email),
            'payload' => $this->payload($event, $role),
            'uuid_factura' => (string) $event['UUID_FACTURA'],
            'correlation_id' => (string) $event['CORRELATION_ID'],
        ];
    }

    private function payload(array $event, string $role): array
    {
        return [
            'event_uuid' => (string) $event['UUID_OPERATIONAL_EVENT'],
            'incident_uuid' => (string) $event['UUID_INCIDENT'],
            'queue_id' => (int) $event['QUEUE_ID'],
            'invoice_number' => (string) $event['NUM_VISIBLE'],
            'type' => (string) $event['TIPUS_INCIDENCIA'],
            'reason_code' => (string) $event['REASON_CODE'],
            'recorded_at' => (string) $event['RECORDED_AT'],
            'role' => $role,
            'environment' => $this->environment,
        ];
    }

    private function renderVerified(array $row): array
    {
        if (($row['TEMPLATE_CODE'] ?? null) === 'AEAT_INCIDENT_RESOLVED') {
            return $this->renderResolutionVerified($row);
        }
        if (($row['TEMPLATE_CODE'] ?? null) !== self::TEMPLATE
            || ($row['TEMPLATE_VERSION'] ?? null) !== '1'
            || ($row['RECIPIENT_TYPE'] ?? null) !== 'INTERNAL_STAFF') {
            throw new \RuntimeException('AEAT mail template scope mismatch');
        }
        $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($payload)
            || !is_string($payload['event_uuid'] ?? null)
            || !is_string($payload['role'] ?? null)
            || !isset(self::RECIPIENTS[$payload['role']])) {
            throw new \RuntimeException('Invalid AEAT mail payload');
        }
        $event = $this->verifiedEvent($payload['event_uuid']);
        $email = self::RECIPIENTS[$payload['role']];
        $expected = $this->messageForOutbox($event, $payload['role'], $email);
        if ($payload != $expected['payload']
            || (string) ($row['IDEMPOTENCY_KEY'] ?? '') !== $expected['idempotency_key']
            || (string) ($row['RECIPIENT_HASH'] ?? '') !== $expected['recipient_hash']
            || (string) ($row['UUID_FACTURA'] ?? '') !== $expected['uuid_factura']
            || (string) ($row['CORRELATION_ID'] ?? '') !== $expected['correlation_id']) {
            throw new \RuntimeException('AEAT mail does not match committed incident');
        }

        $type = (string) $event['TIPUS_INCIDENCIA'];
        $state = match ($type) {
            'AEAT_REJECTED' => "L'AEAT ha rebutjat el registre.",
            'AEAT_ACCEPTED_WITH_ERRORS' => "L'AEAT ha acceptat el registre amb errors.",
            default => "S'ha registrat una incidència en la preparació, transmissió o validació AEAT."
        };
        $environment = strtoupper($this->environment === 'development' ? 'DEV'
            : ($this->environment === 'preproduction' ? 'PRE'
            : ($this->environment === 'production' ? 'PROD' : 'TEST')));
        $status = (string) $event['INCIDENT_STATUS'];
        $details = [
            $state,
            '',
            'Entorn: ' . $environment,
            'Factura: ' . $event['NUM_VISIBLE'],
            'Incidència: ' . $event['UUID_INCIDENT'],
            'Tipus: ' . $type,
            'Codi intern: ' . $event['REASON_CODE'],
            'Codi AEAT: ' . self::safeAeatCode($event['AEAT_ERROR_CODE'] ?? null),
            'Descripció de la incidència: ' . self::safeIncidentDescription(
                $type, (string) ($event['AEAT_ERROR_CODE'] ?? '')
            ),
            'Cua fiscal: #' . $event['QUEUE_ID'],
            'Estat actual de la incidència: ' . $status,
            'Data de registre al SIF: ' . $event['RECORDED_AT'],
            '',
            "Cal consultar el SIF i comprovar l'estat actual de la comunicació.",
            "No reenvieu manualment el registre sense comprovar abans si l'AEAT l'ha rebut.",
            'Aquest avís és operatiu i no constitueix justificant de recepció AEAT.',
        ];
        $body = implode("\n", $details);
        $mail = self::withCorporateSignature($body);
        return [
            'to' => $email,
            'subject' => '[SIF][' . $environment . '] Incidència AEAT — Factura ' . $event['NUM_VISIBLE'],
            'text' => $mail['text'],
            'html' => $mail['html'],
            'attachments' => [],
            'reply_to' => self::RECIPIENTS['SUPORT'],
        ];
    }

    /**
     * Human-readable, privacy-safe description based on a verified AEAT code.
     * Never interpolate the free-form AEAT message: it can contain NIFs,
     * names or other personal data. Extend this catalog after case review.
     */
    private static function safeIncidentDescription(string $type, string $code): string
    {
        if ($type === 'AEAT_REJECTED' && trim($code) === '1239') {
            return 'El NIF del destinatari no ha estat identificat al cens de l\'AEAT '
                . 'amb les dades del receptor enviades. Cal revisar el NIF i '
                . 'els cognoms i nom o la raó social abans de tramitar la correcció.';
        }
        return match ($type) {
            'AEAT_REJECTED' => 'L\'AEAT ha rebutjat el registre; consulteu la '
                . 'descripció completa dins l\'expedient SIF abans de corregir-lo.',
            'AEAT_ACCEPTED_WITH_ERRORS' => 'Registre acceptat amb errors; '
                . 'cal examinar la incidència i determinar-ne la subsanació.',
            default => 'Incidència de preparació, integritat o comunicació '
                . 'AEAT que requereix revisió al panell del SIF.',
        };
    }

    private static function safeAeatCode(mixed $code): string
    {
        $value = is_string($code) ? trim($code) : '';
        return preg_match('/^[A-Za-z0-9_.-]{1,20}$/D', $value) === 1
            ? $value : 'No disponible';
    }

    /** Verify both the event hash and its relational incident/queue/invoice identity. */
    private function verifiedEvent(string $uuid): array
    {
        if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $uuid) !== 1) {
            throw new \RuntimeException('Invalid AEAT event identity');
        }
        $stmt = $this->db->prepare(
            "SELECT * FROM operational_event
             WHERE UUID_OPERATIONAL_EVENT = ? AND OPERATION_TYPE = 'AEAT_OPERATIONAL_ALERT'
               AND SOURCE_TYPE = 'FISCAL_QUEUE' AND STATUS = 'PENDING'"
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$uuid])) {
            throw new \RuntimeException('AEAT event lookup failed');
        }
        $event = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($event)) {
            throw new \RuntimeException('AEAT alert event missing');
        }
        $snapshot = json_decode((string) $event['AFTER_SNAPSHOT_JSON'], true);
        if (!is_array($snapshot) || count($snapshot) !== 4
            || ($snapshot['delivery_status'] ?? null) !== 'PENDING'
            || !is_int($snapshot['incident_id'] ?? null)
            || $snapshot['incident_id'] < 1
            || !is_string($snapshot['uuid_incident'] ?? null)
            || !is_string($snapshot['type'] ?? null)
            || preg_match('/^(?:AEAT_[A-Z0-9_]+|FISCAL_PAYLOAD_CONFLICT|UC005_[A-Z0-9_]+)$/D',
                $snapshot['type']) !== 1
            || preg_match('/^[1-9][0-9]*$/D', (string) $event['SOURCE_ID']) !== 1) {
            throw new \RuntimeException('AEAT alert snapshot invalid');
        }
        $original = json_encode([
            'incident_id' => $snapshot['incident_id'],
            'uuid_incident' => $snapshot['uuid_incident'],
            'type' => $snapshot['type'],
            'delivery_status' => 'PENDING',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (!hash_equals((string) $event['AFTER_HASH'], hash('sha256', $original))) {
            throw new \RuntimeException('AEAT alert hash mismatch');
        }
        $related = $this->db->prepare(
            'SELECT i.ID AS INCIDENT_ID, i.UUID_INCIDENT, i.UUID_FACTURA AS INCIDENT_INVOICE,
                    i.TIPUS_INCIDENCIA, i.REASON_CODE
                    AS INCIDENT_REASON, i.ESTAT AS INCIDENT_STATUS,
                    q.ID AS QUEUE_ID, q.UUID_FACTURA AS QUEUE_UUID,
                    q.AEAT_ERROR_CODE, f.NUM_VISIBLE
             FROM errors_verifactu i
             JOIN fiscal_queue q ON q.ID = i.RESOURCE_ID
             JOIN factura f ON f.UUID_FACTURA = q.UUID_FACTURA
             WHERE i.ID = ? AND i.RESOURCE_TYPE = ? AND i.RESOURCE_ID = ?'
        );
        if (!$related instanceof \PDOStatement || !$related->execute([
            $snapshot['incident_id'], 'FISCAL_QUEUE', (string) $event['SOURCE_ID'],
        ])) {
            throw new \RuntimeException('AEAT incident relation lookup failed');
        }
        $relation = $related->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($relation)
            || (string) $relation['UUID_INCIDENT'] !== $snapshot['uuid_incident']
            || (string) $relation['TIPUS_INCIDENCIA'] !== $snapshot['type']
            || (string) $relation['INCIDENT_REASON'] !== (string) $event['REASON_CODE']
            || (string) $relation['QUEUE_UUID'] !== (string) $event['UUID_FACTURA']
            || (string) $relation['INCIDENT_INVOICE'] !== (string) $event['UUID_FACTURA']
            || (string) $event['UUID_FACTURA'] === ''
            || preg_match('/^[A-Za-z0-9._\/-]{1,30}$/D',
                (string) $relation['NUM_VISIBLE']) !== 1
            || preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D',
                (string) $event['REASON_CODE']) !== 1
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD',
                (string) $relation['UUID_INCIDENT']) !== 1) {
            throw new \RuntimeException('AEAT alert does not match its fiscal incident');
        }
        return array_merge($event, $relation);
    }

    private static function assertFetch(\PDOStatement $stmt, mixed $result): void
    {
        if (!is_array($result)
            || ($stmt->errorCode() !== null
                && !in_array($stmt->errorCode(), ['', '00000', '02000'], true))) {
            throw new \RuntimeException('AEAT notification query results unavailable');
        }
    }

    private static function limit(int $limit): void
    {
        if ($limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('AEAT incident email batch limit must be 1..100');
        }
    }
}
