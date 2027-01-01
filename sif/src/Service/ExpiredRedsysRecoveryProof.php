<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** A normalized attestation authenticated by the private reconciliation producer.
 * This is NOT a Redsys protocol or authentication of an arbitrary bank response.
 * The producer must have verified actual, definitive, non-payable bank closure.
 */
final class ExpiredRedsysRecoveryProof
{
    public const SOURCES = ['CURS','PACK','GRUP','USOC_ALUMNE','REGAL'];
    public const MAX_BATCH = 20;
    public const MAX_AGE = 86400;
    public const DOMAIN = "PRISMA-SIF-REDSYS-EXPIRED-V1\n";

    private function __construct(private readonly array $row, private readonly string $environment) {}

    public static function utc(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value)) return null;
        $now = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
        return $now && $now->format('Y-m-d H:i:s') === $value ? $now : null;
    }

    /** Preserve the bank-assigned literal identity; never pad or coerce a FUC. */
    public static function merchantCode(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9]{8,9}$/D', $value) === 1;
    }

    public static function order(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $value) === 1;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $value) === 1;
    }

    private static function amount(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value) === 1 && $value !== '0.00';
    }

    /** Strict, bounded envelope. Verify exact bytes before decoding any statements.
     * $evidenceDigest reads an actual private evidence object, not a declared digest.
     * Invalid, ambiguous or stale batches fail as a whole; no subset is applied.
     * @return list<self>
     */
    public static function authenticate(string $envelope, string $keyHex, string $merchant, callable $evidenceDigest, ?int $now = null, string $environment = 'development'): array
    {
        $now ??= time();
        if (!in_array($environment, ['development','production'], true) || strlen($envelope) > 262144 || !preg_match('/^[a-f0-9]{64}$/D', $keyHex)
            || !self::merchantCode($merchant)) throw new \RuntimeException('RECOVERY_TRUST_CONFIG_INVALID');
        $outer = json_decode($envelope, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($outer) || count($outer) !== 2 || !is_string($outer['payload_b64'] ?? null)
            || !is_string($outer['hmac_sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $outer['hmac_sha256'])) {
            throw new \RuntimeException('RECOVERY_ENVELOPE_INVALID');
        }
        $payload = base64_decode($outer['payload_b64'], true);
        if ($payload === false || base64_encode($payload) !== $outer['payload_b64']
            || !hash_equals(hash_hmac('sha256', self::DOMAIN . $payload, hex2bin($keyHex)), $outer['hmac_sha256'])) {
            throw new \RuntimeException('RECOVERY_AUTHENTICATION_FAILED');
        }
        $batch = json_decode($payload, true, 24, JSON_THROW_ON_ERROR);
        $generated = self::utc($batch['generated_at'] ?? null);
        if (!is_array($batch) || ($batch['version'] ?? null) !== 1 || ($batch['environment'] ?? null) !== $environment
            || ($batch['merchant_code'] ?? null) !== $merchant || !$generated || $generated->getTimestamp() > $now
            || $generated->getTimestamp() < $now-self::MAX_AGE || !is_array($batch['orders'] ?? null)
            || !array_is_list($batch['orders']) || count($batch['orders']) > self::MAX_BATCH) {
            throw new \RuntimeException('RECOVERY_BATCH_SCOPE_INVALID');
        }
        $proofs = []; $seen = [];
        foreach ($batch['orders'] as $row) {
            $verified = self::utc($row['verified_at'] ?? null);
            $reference = $row['bank_reference'] ?? null;
            $digest = $row['evidence_sha256'] ?? null;
            if (!is_array($row) || !self::order($row['ds_order'] ?? null) || !self::uuid($row['uuid_intent'] ?? null)
                || !in_array($row['source_type'] ?? null, self::SOURCES, true)
                || !is_string($row['terminal'] ?? null) || !preg_match('/^[0-9]{1,3}$/D', $row['terminal'])
                || ($row['currency'] ?? null) !== 'EUR' || !self::amount($row['amount'] ?? null)
                || !$verified || $verified > $generated || $verified->getTimestamp() < $now-self::MAX_AGE
                || ($row['outcome'] ?? null) !== 'FINAL_UNPAID' || ($row['bank_final_closed'] ?? null) !== true
                || ($row['bank_verified_unpaid'] ?? null) !== true || ($row['bank_non_payable'] ?? null) !== true
                || !is_string($reference) || $reference !== trim($reference) || $reference === '' || strlen($reference)>180
                || preg_match('/[\x00-\x1f\x7f]/', $reference) || str_starts_with($reference, SignedDeniedCourseIntentProof::REFERENCE_PREFIX)
                || !is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D', $digest)) {
                throw new \RuntimeException('RECOVERY_PROOF_NOT_FINAL');
            }
            // Reject even case variants of one order, or duplicate intent UUIDs.
            $orderKey = 'order:'.strtolower($row['ds_order']); $uuidKey='uuid:'.$row['uuid_intent'];
            if (isset($seen[$orderKey]) || isset($seen[$uuidKey])) throw new \RuntimeException('RECOVERY_DUPLICATE_PROOF');
            $seen[$orderKey] = $seen[$uuidKey] = true;
            $actual = $evidenceDigest($digest);
            if (!is_string($actual) || !hash_equals($digest, $actual)) throw new \RuntimeException('RECOVERY_EVIDENCE_UNAVAILABLE');
            $proofs[] = new self($row,$environment);
        }
        return $proofs;
    }

    public function assertEnvironment(string $environment): void
    {
        if ($this->environment !== $environment) {
            throw new \RuntimeException('RECOVERY_PROOF_ENVIRONMENT_MISMATCH');
        }
    }

    public function dsOrder(): string { return $this->row['ds_order']; }
    public function sourceType(): string { return $this->row['source_type']; }

    public function canonical(): array
    {
        return array_intersect_key($this->row, array_flip(['ds_order','bank_final_closed','bank_verified_unpaid','bank_reference','evidence_sha256','verified_at']));
    }

    /** Repeated on authoritative rows inside canonical source and order locks. */
    public function assertMatches(array $intent, ?int $now = null): void
    {
        $now ??= time();
        $expiry = self::utc($intent['EXPIRES_AT'] ?? null);
        $verified = self::utc($this->row['verified_at']);
        if (($intent['DS_ORDER'] ?? null) !== $this->dsOrder() || ($intent['UUID_INTENT'] ?? null) !== $this->row['uuid_intent']
            || ($intent['SOURCE_TYPE'] ?? null) !== $this->sourceType() || ($intent['STATUS'] ?? null) !== 'PENDING'
            || ($intent['TERMINAL'] ?? null) !== $this->row['terminal'] || ($intent['CURRENCY'] ?? null) !== $this->row['currency']
            || ($intent['EXPECTED_AMOUNT'] ?? null) !== $this->row['amount'] || !$expiry || !$verified
            || $expiry > $verified || $verified->getTimestamp() > $now || $verified->getTimestamp() < $now-self::MAX_AGE) {
            throw \Prisma\Sif\Exception\SifException::conflict('Authenticated recovery proof does not match pending expired intent');
        }
    }
}
