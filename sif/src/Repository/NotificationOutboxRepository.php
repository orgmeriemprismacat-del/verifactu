<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

final class NotificationOutboxRepository
{
    public function __construct(private UuidGenerator $uuidGenerator)
    {
    }

    /** Read-only receipt. Never return addresses, message bodies or transport errors. */
    public static function cancellationNoticeStates(\PDO $db, string $request, int $id): array
    {
        $env = getenv('SIF_ENV');
        if (!in_array($env, ['development','preproduction'], true) || $id < 1
            || !preg_match('/^(CANCEL|SPECIALIST)-[a-f0-9]{32}$/D', $request)) return [];

        $specialist = str_starts_with($request, 'SPECIALIST-');
        $types = ['ALUMNE'=>'ALUMNE','TUTOR'=>'TUTOR','RESGUARD'=>'SECRETARIA',
            'RESGUARD_TUTOR'=>'SECRETARIA','INSCRIPCIONS'=>'SECRETARIA'];
        $states = [];
        try {
            $query = $db->prepare('SELECT IDEMPOTENCY_KEY,TEMPLATE_CODE,TEMPLATE_VERSION,
                RECIPIENT_TYPE,PAYLOAD_JSON,STATUS FROM notification_outbox
                WHERE CORRELATION_ID=? AND UUID_FACTURA IS NULL AND UUID_PAYMENT IS NULL LIMIT 6');
            $query->execute(['CANCELLATION|'.$request]);
            foreach ($query->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $data = json_decode($row['PAYLOAD_JSON'], true, 32, JSON_THROW_ON_ERROR);
                $target = $data['destination'] ?? 'ALUMNE';
                $student = !$specialist && $target === 'ALUMNE';
                $tutor = in_array($target, ['TUTOR','RESGUARD_TUTOR'], true);
                $template = $student ? 'ENROLLMENT_CANCELLATION_RESULT'
                    : ($specialist ? 'INTRA_SPECIALIST_' : 'INTRA_').'BAIXA_'.($tutor ? 'TUTOR' : 'ALUMNE');
                if (!isset($types[$target]) || isset($states[$target])
                    || ($data['request_id'] ?? null) !== $request || ($data['enrollment_id'] ?? null) !== $id
                    || ($data['environment'] ?? 'development') !== $env
                    || (!$student && !isset($data['destination']))
                    || $row['RECIPIENT_TYPE'] !== $types[$target] || $row['TEMPLATE_CODE'] !== $template
                    || $row['TEMPLATE_VERSION'] !== 'v1'
                    || $row['IDEMPOTENCY_KEY'] !== 'NOTIFY|ENROLLMENT_CANCELLATION|'.$request.($student ? '' : '|'.$target))
                    return [];
                $states[$target] = match ($row['STATUS']) {
                    'SENT' => $env === 'development' ? 'SENT_QA' : 'SENT',
                    'PENDING','SENDING','FAILED','CANCELLED' => $row['STATUS'],
                    default => 'REVIEW',
                };
            }
        } catch (\Throwable) {
            return [];
        }
        return $states;
    }

    public function enqueue(\PDO $db, array $message): array
    {
        foreach ([
            'idempotency_key',
            'template_code',
            'template_version',
            'recipient_type',
            'recipient_hash',
            'payload',
            'correlation_id',
        ] as $field) {
            if (!array_key_exists($field, $message) || $message[$field] === '' || $message[$field] === null) {
                throw SifException::validation('Missing notification outbox field ' . $field);
            }
        }
        if (!is_array($message['payload'])) {
            throw SifException::validation('Invalid notification outbox payload');
        }

        $payloadJson = json_encode(
            $message['payload'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
        if ($payloadJson === false) {
            throw SifException::validation('Notification outbox payload is not serializable');
        }

        $normalized = [
            'uuid_notification' => $this->uuidGenerator->generate(),
            'idempotency_key' => trim((string) $message['idempotency_key']),
            'template_code' => trim((string) $message['template_code']),
            'template_version' => trim((string) $message['template_version']),
            'recipient_type' => strtoupper(trim((string) $message['recipient_type'])),
            'recipient_hash' => strtolower(trim((string) $message['recipient_hash'])),
            'payload_json' => $payloadJson,
            'uuid_factura' => $this->optionalString($message['uuid_factura'] ?? null),
            'uuid_payment' => $this->optionalString($message['uuid_payment'] ?? null),
            'correlation_id' => trim((string) $message['correlation_id']),
        ];

        // Whitespace-only required identifiers are not valid identities.
        foreach (['idempotency_key', 'template_code', 'template_version',
                  'recipient_type', 'correlation_id'] as $field) {
            if ($normalized[$field] === '') {
                throw SifException::validation('Empty notification outbox field ' . $field);
            }
        }
        if (!preg_match('/^[a-f0-9]{64}$/D', $normalized['recipient_hash'])) {
            throw SifException::validation('Invalid notification recipient hash');
        }

        $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key']);
        if ($existing !== null) {
            $this->assertSameMessage($existing, $normalized);
            return $this->result($existing, true);
        }

        try {
            $stmt = $db->prepare(
                'INSERT INTO notification_outbox
                    (UUID_NOTIFICATION, IDEMPOTENCY_KEY, TEMPLATE_CODE, TEMPLATE_VERSION,
                     RECIPIENT_TYPE, RECIPIENT_HASH, PAYLOAD_JSON, UUID_FACTURA,
                     UUID_PAYMENT, STATUS, CORRELATION_ID)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'PENDING\', ?)'
            );
            if (!$stmt instanceof \PDOStatement) {
                throw new \RuntimeException('Notification outbox INSERT prepare failed');
            }
            $inserted = $stmt->execute([
                $normalized['uuid_notification'],
                $normalized['idempotency_key'],
                $normalized['template_code'],
                $normalized['template_version'],
                $normalized['recipient_type'],
                $normalized['recipient_hash'],
                $normalized['payload_json'],
                $normalized['uuid_factura'],
                $normalized['uuid_payment'],
                $normalized['correlation_id'],
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key']);
            if ($existing === null) {
                throw $exception;
            }
            $this->assertSameMessage($existing, $normalized);
            return $this->result($existing, true);
        }

        // PDO may report a duplicate key by returning false rather than
        // throwing when ERRMODE_SILENT is configured. A different SQL error
        // is never evidence that a notification was persisted.
        if ($inserted !== true) {
            if ((string) $stmt->errorCode() !== '23000') {
                throw new \RuntimeException('Notification outbox INSERT not acknowledged');
            }
            $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key']);
            if ($existing === null) {
                throw new \RuntimeException('Duplicate notification outbox row could not be verified');
            }
            $this->assertSameMessage($existing, $normalized);
            return $this->result($existing, true);
        }
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('Notification outbox INSERT affected unexpected row count');
        }

        $created = $this->findByIdempotencyKey($db, $normalized['idempotency_key']);
        if ($created === null) {
            throw new \RuntimeException('Created notification outbox row could not be loaded');
        }
        $this->assertSameMessage($created, $normalized);
        if ((string) ($created['UUID_NOTIFICATION'] ?? '') !== $normalized['uuid_notification']) {
            throw new \RuntimeException('Created notification outbox UUID does not match INSERT');
        }
        return $this->result($created, false);
    }

    public function findByIdempotencyKey(\PDO $db, string $key): ?array
    {
        $stmt = $db->prepare(
            'SELECT UUID_NOTIFICATION, IDEMPOTENCY_KEY, TEMPLATE_CODE, TEMPLATE_VERSION,
                    RECIPIENT_TYPE, RECIPIENT_HASH, PAYLOAD_JSON, UUID_FACTURA,
                    UUID_PAYMENT, STATUS, CORRELATION_ID, CANCEL_REASON
             FROM notification_outbox
             WHERE IDEMPOTENCY_KEY = ?'
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$key])) {
            throw new \RuntimeException('Notification outbox idempotency lookup failed');
        }
        // Preserve the UC-111/main safeguard: even on a damaged schema a
        // duplicate idempotency key must never select one arbitrary message.
        // Validate SQLSTATE as well: ERRMODE_SILENT can return [] on error.
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $sqlState = $stmt->errorCode();
        if (!is_array($rows) || ($sqlState !== null && $sqlState !== ''
            && !in_array($sqlState, ['00000', '02000'], true))) {
            throw new \RuntimeException('Notification outbox idempotency fetch failed');
        }
        if (count($rows) > 1) {
            throw SifException::conflict('Ambiguous notification idempotency key');
        }
        if (isset($rows[0]) && !is_array($rows[0])) {
            throw new \RuntimeException('Notification outbox idempotency row malformed');
        }
        return $rows[0] ?? null;
    }

    private function assertSameMessage(array $existing, array $message): void
    {
        $matches =
            (string) $existing['TEMPLATE_CODE'] === $message['template_code']
            && (string) $existing['TEMPLATE_VERSION'] === $message['template_version']
            && (string) $existing['RECIPIENT_TYPE'] === $message['recipient_type']
            && strtolower((string) $existing['RECIPIENT_HASH']) === $message['recipient_hash']
            && $this->canonicalJson((string) $existing['PAYLOAD_JSON']) === $this->canonicalJson($message['payload_json'])
            && (string) ($existing['UUID_FACTURA'] ?? '') === (string) ($message['uuid_factura'] ?? '')
            && (string) ($existing['UUID_PAYMENT'] ?? '') === (string) ($message['uuid_payment'] ?? '')
            && (string) $existing['CORRELATION_ID'] === $message['correlation_id'];

        if (!$matches) {
            throw SifException::conflict('Notification idempotency key already exists with different payload');
        }
    }

    private function canonicalJson(string $json): string
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return $json;
        }
        $this->sortRecursive($decoded);

        return (string) json_encode(
            $decoded,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
    }

    private function sortRecursive(array &$value): void
    {
        foreach ($value as &$item) {
            if (is_array($item)) {
                $this->sortRecursive($item);
            }
        }
        unset($item);

        if (!array_is_list($value)) {
            ksort($value);
        }
    }

    private function result(array $row, bool $reused): array
    {
        return [
            'uuid_notification' => (string) $row['UUID_NOTIFICATION'],
            'status' => (string) $row['STATUS'],
            'idempotency_reused' => $reused,
        ];
    }

    private function optionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }
}
