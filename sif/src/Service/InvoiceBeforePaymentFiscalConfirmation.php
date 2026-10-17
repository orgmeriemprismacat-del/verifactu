<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** UC-069: an explicit, server-verified acceptance of the UC-004 preview. */
final class InvoiceBeforePaymentFiscalConfirmation
{
    public static function fromPreview(
        array $prepared,
        string $expectedFingerprint,
        string $actorId,
        array $context = []
    ): array {
        $actorId = trim($actorId);
        $actorRole = strtoupper(trim((string) ($context['actor_role'] ?? '')));
        if ($actorId === '' || strlen($actorId) > 120
            || preg_match('/[\x00-\x1f\x7f]/D', $actorId) === 1
            || preg_match('//u', $actorId) !== 1
            || preg_match('/\p{Cf}/u', $actorId) === 1
            || $actorRole === '' || strlen($actorRole) > 80
            || preg_match('/[\x00-\x1f\x7f,]/D', $actorRole) === 1
            || preg_match('//u', $actorRole) !== 1
            || preg_match('/\p{Cf}/u', $actorRole) === 1) {
            throw SifException::forbidden('UC069 requires an identified, authorized INTRANET actor and role');
        }

        $payload = $prepared['payload'] ?? null;
        if (!is_array($payload)
            || !is_array($payload['billing'] ?? null)
            || !is_array($payload['totals'] ?? null)
            || !is_array($payload['lines'] ?? null)
            || ($payload['lines'] === [])
            || !is_array($payload['uc004_context'] ?? null)
            || strtoupper((string) ($payload['source_channel'] ?? '')) !== 'INTRANET'
            || ($payload['uc004_invoice_before_payment'] ?? null) !== 1) {
            throw SifException::validation('UC069 requires a complete server UC004 fiscal preview');
        }

        $billing = $payload['billing'];
        foreach (['name', 'nif', 'address', 'city', 'country'] as $field) {
            if (!self::meaningfulXmlText($billing[$field] ?? null)) {
                throw SifException::validation('UC069 missing required fiscal recipient field: ' . $field);
            }
        }

        // UC-128 / UC-087: for ES the province and postal code must be
        // explicitly present in the accepted recipient snapshot. The old
        // entitats reader has no proven province source; never infer it from
        // the student's address, city, or postcode. Leave that operation
        // pending until an authorized source and new preview are available.
        $country = strtoupper(trim($billing['country']));
        if (preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
            throw SifException::validation('UC069 invalid billing country');
        }
        if ($country === 'ES') {
            foreach (['cp', 'province'] as $field) {
                if (!self::meaningfulXmlText($billing[$field] ?? null)) {
                    throw SifException::validation(
                        'UC069 ES billing recipient requires confirmed ' . $field
                    );
                }
            }
            // A value copied or guessed from another person's address is
            // not evidence that the operator confirmed the fiscal province.
            // The current UC-004 legacy entity source has no verified province.
            if (($payload['uc004_context']['billing_province_source'] ?? null)
                !== 'OPERATOR_DECLARED') {
                throw SifException::validation(
                    'UC069 ES billing province requires explicit confirmation provenance'
                );
            }
        }

        // The current F1 issuance/PDF contract still requires CP for all
        // countries. Province is optional outside ES, but when declared it
        // must be safe to freeze/print. This does not decide whether future
        // foreign-address flows may omit CP.
        if ($country !== 'ES') {
            if (!self::meaningfulXmlText($billing['cp'] ?? null)) {
                throw SifException::validation('UC069 full invoice requires recipient postal code');
            }
            $province = $billing['province'] ?? null;
            if ($province !== null && $province !== ''
                && !self::meaningfulXmlText($province)) {
                throw SifException::validation('UC069 invalid optional foreign recipient province');
            }
        }

        InvoiceBeforePaymentRecipientInput::assertConfirmed($payload);

        $expectedFingerprint = strtolower(trim($expectedFingerprint));
        $storedFingerprint = $prepared['fingerprint'] ?? null;
        if (!preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint)
            || !is_string($storedFingerprint)
            || !hash_equals($expectedFingerprint, $storedFingerprint)
            || !hash_equals(
                $storedFingerprint,
                (new PayloadIdempotencyValidator())->calculateHash($payload)
            )) {
            throw SifException::conflict('UC069 fiscal preview is not the current server snapshot');
        }

        $key = $payload['idempotency_key'] ?? null;
        if (!is_string($key) || $key === '' || strlen($key) > 100) {
            throw SifException::validation('UC069 invalid invoice identity');
        }

        $requestId = $context['request_id'] ?? null;
        if (!is_string($requestId) || trim($requestId) === '' || strlen($requestId) > 120) {
            $requestId = $key;
        }

        return [
            'snapshot' => $payload,
            'snapshot_hash' => $storedFingerprint,
            'idempotency_key' => $key,
            'actor_id' => $actorId,
            'actor_role' => $actorRole,
            'request_id' => $requestId,
            'correlation_id' => 'UC004:' . hash('sha256', $key),
            'entity_id' => (int) ($payload['uc004_context']['billing_entity_id'] ?? 0),
            'inscription_ids' => $payload['uc004_context']['inscription_ids'] ?? [],
        ];
    }

    /**
     * Required recipient text must be meaningful Unicode and XML 1.0-safe.
     * Text is not escaped or changed here: that belongs to AEAT/PDF codecs.
     */
    private static function meaningfulXmlText(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/[^\p{Z}\p{C}]/u', $value) === 1
            && preg_match('/\p{Cf}/u', $value) !== 1
            && preg_match(
                '/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD',
                $value
            ) === 1;
    }

}
