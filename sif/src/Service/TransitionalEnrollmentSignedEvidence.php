<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use DomainException;
use PDO;

/**
 * DEV only. Two independent attestations for one cancellation. The trusted
 * caller supplies the current documents, never a key or an HTTP approval.
 * #2113 retains the authorization, fiscal checks, locks and idempotency.
 */
final class TransitionalEnrollmentSignedEvidence
{
    private function __construct(
        private readonly array $context,
        private readonly array $quote,
        private readonly array $lots,
        private readonly int $expires
    ) {}

    private static function guard(bool $valid): void
    {
        if (!$valid) {
            throw new DomainException('REVIEW: missing or invalid signed enrollment evidence');
        }
    }

    private static function key(string $role): array
    {
        $pem = getenv('SIF_DEV_ENROLLMENT_'.$role.'_PUBLIC_KEY');
        self::guard(is_string($pem) && str_starts_with($pem, '-----BEGIN PUBLIC KEY-----'));
        $key = @openssl_pkey_get_public($pem);
        self::guard($key !== false);
        $details = openssl_pkey_get_details($key);
        self::guard($details && $details['type'] === OPENSSL_KEYTYPE_RSA && $details['bits'] >= 2048);
        return [$key, $details['rsa']['n']];
    }

    private static function read(string $role, \OpenSSLAsymmetricKey $key, string $json, string $signature): array
    {
        $bytes = base64_decode($signature, true);
        self::guard(strlen($json) <= 1048576 && $bytes !== false
            && openssl_verify("SIF/DEV/CANCELLATION/1/$role\n".$json, $bytes, $key, OPENSSL_ALGO_SHA256) === 1);
        $data = json_decode($json, true, 16);
        self::guard(is_array($data) && is_array($data['context'] ?? null)
            && is_array($data['proof'] ?? null) && is_int($data['issued'] ?? null)
            && is_int($data['expires'] ?? null) && $data['issued'] <= time()
            && $data['expires'] > time() && $data['expires'] - $data['issued'] <= 900);
        return $data;
    }

    public static function forCancellation(
        string $quoteJson, string $quoteSignature, string $ownersJson, string $ownersSignature
    ): self {
        self::guard(getenv('SIF_ENV') === 'development' && extension_loaded('openssl'));
        [$commercial, $n] = self::key('OBLIGATION');
        [$accounting, $other] = self::key('OWNERSHIP');
        self::guard($n !== $other);
        $quote = self::read('OBLIGATION', $commercial, $quoteJson, $quoteSignature);
        $owners = self::read('OWNERSHIP', $accounting, $ownersJson, $ownersSignature);
        $context = $quote['context'];
        foreach (['request_id','actor_id','input_hash','source_hash','snapshot_hash'] as $field) {
            self::guard(is_string($context[$field] ?? null) && $context[$field] !== ''
                && ($owners['context'][$field] ?? null) === $context[$field]);
        }
        foreach (['input_hash','source_hash','snapshot_hash'] as $field) {
            self::guard(preg_match('/^[a-f0-9]{64}$/D', $context[$field]) === 1);
        }
        foreach (['enrollment_id','idpag','state','price_cents','payment_cents'] as $field) {
            self::guard(isset($context[$field]) && ($owners['context'][$field] ?? null) === $context[$field]);
        }
        self::guard($owners['proof'] !== []);
        return new self($context, $quote['proof'], $owners['proof'], min($quote['expires'], $owners['expires']));
    }

    private function checkSource(PDO $sif, PDO $web, array $source): void
    {
        self::guard(getenv('SIF_ENV') === 'development' && time() < $this->expires
            && $sif !== $web && $sif->inTransaction() && $web->inTransaction());
        foreach (['enrollment_id','idpag','state','price_cents','payment_cents'] as $field) {
            self::guard(($source[$field] ?? null) === $this->context[$field]);
        }
    }

    public function applyCancellation(
        EnrollmentCancellationExecutionService $executor, string $request, string $actor,
        string $actorName, PDO $web, int $enrollment, \Closure $approval
    ): array {
        self::guard(getenv('SIF_ENV') === 'development' && time() < $this->expires
            && $request === $this->context['request_id'] && $actor === $this->context['actor_id']
            && $enrollment === $this->context['enrollment_id']);
        return $executor->applyTransitional($request, $actor, $actorName, $web, $enrollment,
            function (PDO $sif, string $id, int $number, string $operator) use ($approval): array {
                $plan = $approval($sif, $id, $number, $operator);
                foreach (['input_hash','source_hash','snapshot_hash'] as $field) {
                    self::guard(($plan['decision'][$field] ?? null) === $this->context[$field]);
                }
                return $plan;
            },
            function (PDO $sif, PDO $web, array $source): array {
                $this->checkSource($sif, $web, $source);
                self::guard(TransitionalEnrollmentCommercialEvidence::protectedAmount($source, $this->quote) !== null);
                return $this->quote;
            },
            function (PDO $sif, PDO $web, string $lot, array $root, array $source, ?array $target): array {
                $this->checkSource($sif, $web, $source);
                $proof = $this->lots[$lot] ?? null;
                self::guard($target === null && is_array($proof) && isset($root['remaining_cents'])
                    && ($proof['remaining_cents'] ?? null) === $root['remaining_cents']
                    && TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot, $root, $source, null, $proof) !== null);
                return $proof;
            }
        );
    }
}
