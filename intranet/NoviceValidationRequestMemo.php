<?php

declare(strict_types=1);

/**
 * UC-111 intranet session memo. A requestId is bound to the authenticated
 * actor, JASOM enrollment and secretary decision, not merely to a response.
 * No database calls, email delivery or SIF mutations occur in this helper.
 */
final class NoviceValidationRequestMemo
{
    private const MAX_ENTRIES = 50;

    /** Mirror the canonical SIF journal key at the independent INTRA boundary. */
    public static function canonicalRequestId(mixed $raw): string
    {
        if (!is_string($raw) || preg_match('/[\x00-\x1F\x7F]/', $raw) !== 0) {
            throw new InvalidArgumentException('Invalid UC-111 request ID.', 422);
        }
        $value = trim($raw);
        if (preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Invalid UC-111 request ID.', 422);
        }
        return $value;
    }

    public static function cachedResponse(
        array $entries,
        string $requestId,
        int $enrollmentId,
        int $decision,
        string $actorId
    ): ?string {
        $fingerprint = self::fingerprint($requestId, $enrollmentId, $decision, $actorId);
        if (!array_key_exists($requestId, $entries)) {
            return null;
        }

        $entry = $entries[$requestId];
        if (!is_array($entry)
            || !isset($entry['fingerprint'], $entry['response'])
            || !is_string($entry['fingerprint'])
            || !is_string($entry['response'])
            || !hash_equals($entry['fingerprint'], $fingerprint)
        ) {
            throw new DomainException('Error: requestId reutilitzat amb una inscripció, decisió o actor diferents.', 409);
        }

        return $entry['response'];
    }

    public static function rememberSuccess(
        array &$entries,
        string $requestId,
        int $enrollmentId,
        int $decision,
        string $actorId,
        string $response
    ): void {
        $fingerprint = self::fingerprint($requestId, $enrollmentId, $decision, $actorId);
        if (array_key_exists($requestId, $entries)) {
            $existing = self::cachedResponse($entries, $requestId, $enrollmentId, $decision, $actorId);
            if ($existing !== $response) {
                throw new DomainException('Error: requestId ja confirmat amb una resposta diferent.', 409);
            }
            return;
        }

        $entries[$requestId] = ['fingerprint' => $fingerprint, 'response' => $response];
        if (count($entries) > self::MAX_ENTRIES) {
            $entries = array_slice($entries, -self::MAX_ENTRIES, null, true);
        }
    }

    private static function fingerprint(
        string $requestId,
        int $enrollmentId,
        int $decision,
        string $actorId
    ): string {
        $actorId = trim($actorId);
        // The session key must be byte-for-byte identical to the value that
        // the signed SIF journal will persist. Only the HTTP edge may trim it.
        if ($requestId !== self::canonicalRequestId($requestId)
            || $enrollmentId < 1 || !in_array($decision, [0, 1], true) || $actorId === '') {
            throw new InvalidArgumentException('Invalid UC-111 idempotency context.');
        }

        return hash('sha256', json_encode(
            ['UC111_DECISION_V1', $actorId, $enrollmentId, $decision],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        ));
    }
}
