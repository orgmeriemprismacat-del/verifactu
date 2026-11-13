<?php
declare(strict_types=1);

/**
 * Presentation only. Never changes an outbox or a confirmed decision.
 * A reported SENT means SMTP acceptance recorded by the worker, not delivery
 * to an inbox. RECORDED proves a durable notice exists, not its current state.
 */
final class DiscountValidationNotificationStatus
{
    private const RECIPIENTS = ['ALUMNE', 'SECRETARIA'];
    private const REPORTED_STATES = ['NOT_QUEUED', 'PENDING', 'SENDING', 'SENT', 'FAILED', 'CANCELLED'];

    /** Strip IDs, destinations and payloads; incomplete display data is UNKNOWN. */
    public static function fromReported(mixed $reported): array
    {
        $safe = self::unknown();
        if (!is_array($reported)) return $safe;
        foreach (self::RECIPIENTS as $recipient) {
            $delivery = $reported[$recipient] ?? null;
            $state = is_array($delivery) ? ($delivery['status'] ?? null) : null;
            if (is_string($state) && in_array($state, self::REPORTED_STATES, true)) {
                $safe[$recipient] = $state;
            }
        }
        return $safe;
    }

    /** Call only after the existing guard has verified both committed notices. */
    public static function recorded(): array
    {
        return ['ALUMNE' => 'RECORDED', 'SECRETARIA' => 'RECORDED'];
    }

    public static function unknown(): array
    {
        return ['ALUMNE' => 'UNKNOWN', 'SECRETARIA' => 'UNKNOWN'];
    }

    /** Keep the legacy USOC aggregate conservative and derived from both rows. */
    public static function aggregate(array $deliveries): string
    {
        $states = [];
        foreach (self::RECIPIENTS as $recipient) {
            $state = $deliveries[$recipient] ?? null;
            if (!is_string($state) || !in_array($state, self::REPORTED_STATES, true)) return 'UNKNOWN';
            $states[] = $state;
        }
        if ($states === ['SENT', 'SENT']) return 'SENT';
        if ($states === ['NOT_QUEUED', 'NOT_QUEUED']) return 'NOT_QUEUED';
        foreach (['SENDING', 'FAILED', 'CANCELLED'] as $priority) {
            if (in_array($priority, $states, true)) return $priority;
        }
        return 'PENDING';
    }
}
