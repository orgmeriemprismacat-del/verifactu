<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Immutable proof-binding guard for a decision verified by a trusted channel.
 * Never infer a payer's consent from a staff role, POST flag or email address.
 * The service that supplies this proof must authenticate the responding payer
 * or representative and verify the immutable private record and its hash.
 */
final class LateDiscountPayerConsentProofPolicy
{
    /**
     * @param array<string,mixed> $proof Verified result of a server-owned evidence reader.
     * @return array{evidence_ref:string,evidence_hash:string}
     */
    public function assertBound(array $proof, array $binding): array
    {
        if (($proof['verified'] ?? null) !== true) {
            throw new \DomainException('UC090 payer consent is not verified.');
        }
        foreach (['case_id', 'request_id', 'actor_id', 'payer_party_key', 'choice', 'source_fingerprint'] as $key) {
            if (!is_string($proof[$key] ?? null) || !is_string($binding[$key] ?? null)
                || !hash_equals($binding[$key], $proof[$key])) {
                throw new \DomainException('UC090 payer consent is not bound to the selected case.');
            }
        }
        if (!is_int($proof['available_surplus_cents'] ?? null)
            || !is_int($binding['available_surplus_cents'] ?? null)
            || $proof['available_surplus_cents'] !== $binding['available_surplus_cents']
            || $proof['available_surplus_cents'] <= 0) {
            throw new \DomainException('UC090 payer consent references a different amount.');
        }
        $ref = $proof['evidence_ref'] ?? null;
        $hash = $proof['evidence_hash'] ?? null;
        if (!is_string($ref) || preg_match('/^[A-Za-z0-9._:\/-]{8,200}$/D', $ref) !== 1
            || str_contains($ref, '..') || str_starts_with($ref, '/')
            || str_contains($ref, '://')
            || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) {
            throw new \DomainException('UC090 private consent proof reference is invalid.');
        }
        return ['evidence_ref' => $ref, 'evidence_hash' => $hash];
    }
}
