<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-058: strictly read-only diagnosis of one persisted notification.
 *
 * This is an operational observation, not a claim, a delivery authorisation,
 * evidence of recipient reception, or permission to replay an SMTP attempt.
 * Never retrieve payloads, recipient hashes or provider references here.
 */
final class NotificationOutboxStatusInspector
{
    public function inspect(\PDO $db, string $uuidNotification): ?array
    {
        $uuidNotification = strtolower(trim($uuidNotification));
        if (!self::validUuid($uuidNotification)) {
            throw new \InvalidArgumentException('Invalid notification UUID');
        }

        $statement = $db->prepare(
            'SELECT UUID_NOTIFICATION, TEMPLATE_CODE, TEMPLATE_VERSION,
                    STATUS, CREATED_AT, NEXT_ATTEMPT_AT, SENT_AT,
                    CANCELLED_AT, CANCEL_REASON
             FROM notification_outbox
             WHERE UUID_NOTIFICATION = ?'
        );
        $statement->execute([$uuidNotification]);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        // At most five recent attempts, with no message body, recipient,
        // error details or provider identifiers. Separate reads can race with
        // a concurrent claim/complete; the result is informational only.
        $statement = $db->prepare(
            "SELECT UUID_DELIVERY_ATTEMPT, ATTEMPT_NO, CHANNEL, STATUS,
                    ERROR_CODE, STARTED_AT, FINISHED_AT,
                    CASE WHEN PROVIDER_REF IS NOT NULL
                              AND PROVIDER_REF <> '' THEN 1 ELSE 0 END
                        AS PROVIDER_REF_PRESENT
             FROM notification_delivery_attempt
             WHERE UUID_NOTIFICATION = ?
             ORDER BY ATTEMPT_NO DESC
             LIMIT 5"
        );
        $statement->execute([$uuidNotification]);
        $attempts = [];
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $attempt) {
            $attempts[] = [
                'uuid_delivery_attempt' => (string) $attempt['UUID_DELIVERY_ATTEMPT'],
                'attempt_no' => (int) $attempt['ATTEMPT_NO'],
                'channel' => (string) $attempt['CHANNEL'],
                'status' => strtoupper(trim((string) $attempt['STATUS'])),
                'error_code' => self::safeCode($attempt['ERROR_CODE'] ?? null),
                'provider_reference_present' => (int) $attempt['PROVIDER_REF_PRESENT'] === 1,
                'started_at' => (string) $attempt['STARTED_AT'],
                'finished_at' => $attempt['FINISHED_AT'] ?? null,
            ];
        }

        $status = strtoupper(trim((string) $row['STATUS']));
        return [
            'uuid_notification' => (string) $row['UUID_NOTIFICATION'],
            'template_code' => (string) $row['TEMPLATE_CODE'],
            'template_version' => (string) $row['TEMPLATE_VERSION'],
            'status' => $status,
            'disposition' => self::disposition($status),
            'requires_manual_review' => self::requiresManualReview($status),
            'created_at' => (string) $row['CREATED_AT'],
            'next_attempt_at' => $row['NEXT_ATTEMPT_AT'] ?? null,
            'sent_at' => $row['SENT_AT'] ?? null,
            'cancelled_at' => $row['CANCELLED_AT'] ?? null,
            'cancel_reason' => self::safeCode($row['CANCEL_REASON'] ?? null),
            'recent_attempts' => $attempts,
            'read_only' => true,
            'consistent_snapshot' => false,
            'recipient_delivery_verified' => false,
        ];
    }

    public static function validUuid(string $value): bool
    {
        return preg_match(
            '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
            trim($value)
        ) === 1;
    }

    public static function disposition(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'PENDING' => 'PENDING_NOT_YET_DELIVERED',
            'SENT' => 'CHANNEL_ACCEPTED_NOT_RECIPIENT_CONFIRMED',
            'SENDING' => 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
            'FAILED' => 'FAILED_REQUIRES_REVIEW',
            'CANCELLED' => 'CANCELLED_OBSOLETE',
            default => 'UNKNOWN_STATUS_REQUIRES_REVIEW',
        };
    }

    public static function requiresManualReview(string $status): bool
    {
        return !in_array(
            strtoupper(trim($status)),
            ['PENDING', 'SENT', 'CANCELLED'],
            true
        );
    }

    private static function safeCode(mixed $raw): ?string
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $value = strtoupper(trim($raw));
        return strlen($value) <= 120
            && preg_match('/^[A-Z0-9._:-]+$/D', $value) === 1
            ? $value : null;
    }
}
