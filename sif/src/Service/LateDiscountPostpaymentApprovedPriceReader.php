<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090: reads one independently AUTHORIZED late commercial price for the
 * isolated issued-F1 invoice supported by the original-price reader. This
 * never guesses a rate from a mutable WEB catalogue or accepts browser money.
 * The existence of an approved price is NOT consent, fiscal authority, or
 * proof of bank payout / credit entitlement.
 */
final class LateDiscountPostpaymentApprovedPriceReader
{
    public function inspect(\PDO $db, array $intake, array $rule, string $actor): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 approved price requires a SIF transaction.');
        }
        if (!is_string($actor) || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1) {
            throw new \DomainException('UC090 pricing approver identity is invalid.');
        }
        if (($intake['status'] ?? null) !== 'PENDING_COMMERCIAL_REVIEW'
            || !is_int($intake['id_insc'] ?? null) || $intake['id_insc'] < 1
            || !is_string($intake['request_id'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $intake['request_id']) !== 1
            || !is_string($intake['uuid_payment'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $intake['uuid_payment']) !== 1
            || !self::sha($intake['source_fingerprint'] ?? null)
            || !is_array($intake['snapshot'] ?? null)
            || ($rule['origin'] ?? null) !== 'AUTHORIZED_RULE_REGISTRY'
            || ($rule['enabled'] ?? null) !== true
            || ($rule['discount_type'] ?? null) !== ($intake['requested_discount_type'] ?? null)
            || !self::token($rule['rule_ref'] ?? null, 80)
            || !self::token($rule['rule_version'] ?? null, 80)) {
            throw new \DomainException('UC090 approved quote requires a frozen intake and authorized rule.');
        }
        // The original invoice reader rejects shared invoices, discounts,
        // already-rectified F1, F2 and unbound fiscal lines before this query.
        $original = (new LateDiscountPostpaymentOriginalInvoiceQuoteReader())->inspect($db, $intake);
        if (($original['status'] ?? null) !== 'ORIGINAL_PRICE_FROZEN_ONLY'
            || ($original['after_net_cents'] ?? null) !== null
            || ($original['intake_source_hash'] ?? null) !== $intake['source_fingerprint']) {
            throw new \DomainException('UC090 original price is not a frozen uncorrected F1.');
        }
        $stmt = $db->prepare('SELECT REQUEST_ID,ID_INSC,UUID_PAYMENT,INTAKE_SOURCE_HASH,'
            . 'DISCOUNT_TYPE,RULE_REF,RULE_VERSION,ORIGINAL_QUOTE_HASH,BEFORE_NET_CENTS,'
            . 'REDUCTION_CENTS,AFTER_NET_CENTS,APPROVED_BY,APPROVED_AT,CURRENCY,'
            . 'STATUS,SNAPSHOT_HASH FROM uc090_postpayment_approved_price '
            . 'WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE');
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$intake['request_id']])) {
            throw new \RuntimeException('UC090 frozen approved commercial price unavailable.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
            throw new \DomainException('UC090 approved price absent or ambiguous.');
        }
        $row = $rows[0];
        $before = self::cents($row['BEFORE_NET_CENTS'] ?? null);
        $reduction = self::cents($row['REDUCTION_CENTS'] ?? null);
        $after = self::cents($row['AFTER_NET_CENTS'] ?? null);
        $approvedAt = self::utc($row['APPROVED_AT'] ?? null);
        $chargeAt = self::utc($intake['snapshot']['charge_at'] ?? null);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if (($row['REQUEST_ID'] ?? null) !== $intake['request_id']
            || (string)($row['ID_INSC'] ?? '') !== (string)$intake['id_insc']
            || strtolower((string)($row['UUID_PAYMENT'] ?? '')) !== strtolower($intake['uuid_payment'])
            || ($row['INTAKE_SOURCE_HASH'] ?? null) !== $intake['source_fingerprint']
            || (string)($row['DISCOUNT_TYPE'] ?? '') !== (string)$rule['discount_type']
            || ($row['RULE_REF'] ?? null) !== $rule['rule_ref']
            || ($row['RULE_VERSION'] ?? null) !== $rule['rule_version']
            || ($row['ORIGINAL_QUOTE_HASH'] ?? null) !== $original['original_quote_hash']
            || ($row['APPROVED_BY'] ?? null) !== $actor
            || ($row['STATUS'] ?? null) !== 'APPROVED'
            || ($row['CURRENCY'] ?? null) !== 'EUR'
            || $before !== $original['before_net_cents']
            || $reduction < 1 || $reduction > $before || $after >= $before
            || $before - $reduction !== $after
            || $approvedAt <= $chargeAt || $approvedAt > $now) {
            throw new \DomainException('UC090 approved quote differs from immutable rule/receipt/actor.');
        }
        $payload = self::binding([
            'request_id' => $intake['request_id'],
            'id_insc' => $intake['id_insc'],
            'uuid_payment' => strtolower($intake['uuid_payment']),
            'intake_source_hash' => $intake['source_fingerprint'],
            'discount_type' => $rule['discount_type'],
            'rule_ref' => $rule['rule_ref'],
            'rule_version' => $rule['rule_version'],
            'original_quote_hash' => $original['original_quote_hash'],
            'before_net_cents' => $before,
            'reduction_cents' => $reduction,
            'after_net_cents' => $after,
            'approved_by' => $actor,
            'approved_at' => $approvedAt->format('Y-m-d H:i:s'),
            'currency' => 'EUR',
            'status' => 'APPROVED',
        ]);
        $hash = self::digest($payload);
        if (!self::sha($row['SNAPSHOT_HASH'] ?? null)
            || !hash_equals($hash, $row['SNAPSHOT_HASH'])) {
            throw new \DomainException('UC090 approved price fingerprint was altered.');
        }
        // A one-line issued F1 is not evidence that no discount was already
        // included in its NET. Without a separately frozen prior-discount
        // provenance reader, only an explicitly stacking-permissive rule can
        // enter this simple-F1 path. Nonstackable cases require review.
        if (($rule['allows_stacking'] ?? null) !== true) {
            throw new \DomainException(
                'UC090 nonstackable price needs verified historic discount provenance.'
            );
        }
        return [
            'origin' => 'LOCKED_PRICING_AUTHORITY',
            'confirmed' => true,
            'currency' => 'EUR',
            'id_insc' => $intake['id_insc'],
            'uuid_payment' => strtolower($intake['uuid_payment']),
            'intake_source_hash' => $intake['source_fingerprint'],
            'rule_ref' => $rule['rule_ref'],
            'rule_version' => $rule['rule_version'],
            'line_ref' => $original['line_ref'],
            'original_quote_hash' => $original['original_quote_hash'],
            'before_net_cents' => $before,
            'after_net_cents' => $after,
            'applied_discount_codes' => [],
            'stacking_compatibility_verified' => true,
            'historical_discount_codes_verified' => false,
            'approved_price_fingerprint' => $hash,
            'approved_at' => $approvedAt->format('Y-m-d H:i:s'),
            'fiscal_effect_authorized' => false,
            'financial_effect_authorized' => false,
        ];
    }

    /** Immutable canonical representation; produces no permission on its own. */
    public static function binding(array $row): array
    {
        $keys = ['request_id','id_insc','uuid_payment','intake_source_hash','discount_type','rule_ref',
            'rule_version','original_quote_hash','before_net_cents','reduction_cents',
            'after_net_cents','approved_by','approved_at','currency','status'];
        $binding = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $row)) {
                throw new \DomainException('UC090 approved price digest is incomplete.');
            }
            $binding[$key] = $row[$key];
        }
        return $binding;
    }

    public static function digest(array $binding): string
    {
        return hash('sha256', json_encode(self::binding($binding),
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function sha(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{64}$/D', $v) === 1;
    }

    private static function token(mixed $v, int $max): bool
    {
        return is_string($v) && preg_match('/^[A-Za-z0-9._:-]{1,' . $max . '}$/D', $v) === 1;
    }

    private static function cents(mixed $value): int
    {
        $v = is_int($value) ? (string)$value : $value;
        if (!is_string($v) || preg_match('/^(0|[1-9][0-9]{0,11})$/D', $v) !== 1) {
            throw new \DomainException('UC090 amount must be exact integer cents.');
        }
        return (int)$v;
    }

    private static function utc(mixed $raw): \DateTimeImmutable
    {
        if (!is_string($raw)
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $raw) !== 1) {
            throw new \DomainException('UC090 invalid UTC price-approval time.');
        }
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw,
            new \DateTimeZone('UTC'));
        if (!$dt || $dt->format('Y-m-d H:i:s') !== $raw) {
            throw new \DomainException('UC090 price-approval timestamp malformed.');
        }
        return $dt;
    }
}
