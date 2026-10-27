<?php

declare(strict_types=1);

/**
 * Fail-closed verifier for signed SIF journal replies in UC-111.
 * No database access, SMTP or side effects.
 */
final class NoviceSecretaryCutoverGuard
{
    public static function requirePreclaim(array $reply, string $requestId, int $observed, int $desired): void
    {
        $journal = $reply['journal'] ?? null;
        if (!in_array($desired, [1, 2], true)
            || !in_array($observed, [0, 1, 2], true)
            || ($reply['_http_status'] ?? null) !== 200
            || ($reply['ok'] ?? null) !== true
            || !is_array($journal)
            || ($journal['request_id'] ?? null) !== $requestId
            || !is_bool($journal['idempotency_reused'] ?? null)
            || !in_array($journal['state'] ?? null, [
                'REQUESTED', 'LEGACY_COMMITTED', 'SIF_PROJECTED', 'OUTBOX_QUEUED',
            ], true)
            // A prior journal phase can only come from the same idempotent
            // request, not a new request that reports a progressed state.
            || (($journal['state'] ?? null) !== 'REQUESTED'
                && ($journal['idempotency_reused'] !== true || $observed !== $desired))
            || !in_array($observed, [0, $desired], true)
        ) {
            throw new DomainException('JASOM decision has no matching durable SIF preclaim.', 409);
        }

        // Never attribute a previously committed unjournaled decision to a
        // new actor/request. Historical discrepancies need manual recovery.
        if ($observed === $desired && ($journal['idempotency_reused'] ?? null) !== true) {
            throw new DomainException('Existing unjournaled JASOM decision requires review.', 409);
        }
    }

    public static function requireCompleted(array $reply, string $requestId, int $desired): void
    {
        $journal = $reply['journal'] ?? null;
        $decision = $reply['decision'] ?? null;
        if (!in_array($desired, [1, 2], true)
            || ($reply['_http_status'] ?? null) !== 200
            || ($reply['ok'] ?? null) !== true
            || !is_array($journal)
            || ($journal['request_id'] ?? null) !== $requestId
            || ($journal['state'] ?? null) !== 'OUTBOX_QUEUED'
            // The signed manage.php completion explicitly asserts that the
            // pair of UC-111 notices was committed. Do not infer it from a
            // journal label alone when the accompanying proof is missing.
            || ($reply['notification_outbox_queued'] ?? null) !== true
            || !is_array($decision)
            || ($decision['decision'] ?? null) !== ($desired === 1 ? 'VALIDATED' : 'REJECTED')
        ) {
            throw new DomainException('JASOM projection or notification checkpoint is incomplete.', 409);
        }
    }
}
