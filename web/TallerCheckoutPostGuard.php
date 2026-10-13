<?php

declare(strict_types=1);

/**
 * UC-014 browser -> payment bridge boundary. No HTTP endpoint is activated by this class.
 * The callback must reread the enrollment and authorize its amount from the database.
 * Session/CSRF, rate limiting, host policy and SIF authorization remain caller duties.
 */
final class TallerCheckoutPostGuard
{
    /**
     * @param array<string,mixed> $post Untrusted form input.
     * @param callable(array):array $authorizeFromDatabase Authoritative checkout gate.
     * @return array<string,mixed> Database-approved checkout, never the browser snapshot.
     */
    public static function authorize(string $method, array $post, callable $authorizeFromDatabase): array
    {
        if ($method !== 'POST' || !is_string($post['checkout_token'] ?? null)) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }
        // Verify integrity before calling the database. Never cast a forged ID to int.
        $identity = TallerCheckoutToken::verify($post['checkout_token']);
        $postedId = self::positiveCanonicalId($post['idPag'] ?? null);
        if ($postedId === null || $postedId !== (string) $identity['idpag']) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }

        $approved = $authorizeFromDatabase($post);
        if (!is_array($approved)) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }
        $approvedId = self::positiveCanonicalId($approved['idpag'] ?? null);
        $enrollment = self::positiveCanonicalId($approved['enrollment_id'] ?? null);
        $amount = $approved['payment_amount'] ?? null;
        if ($approvedId !== $postedId
            || $enrollment !== (string) $identity['enrollment_id']
            || !is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1
            || $amount === '0.00'
        ) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }
        return $approved;
    }

    private static function positiveCanonicalId(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $string = (string) $value;
        if (preg_match('/^[1-9][0-9]*$/D', $string) !== 1) {
            return null;
        }
        $int = (int) $string;
        return $int > 0 && (string) $int === $string ? $string : null;
    }
}
