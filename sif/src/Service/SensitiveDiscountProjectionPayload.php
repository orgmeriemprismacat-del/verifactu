<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Canonical serialization for UC-020b's durable PRICE_PROJECTION work rows.
 *
 * MySQL JSON can reorder keys and spacing on read. Never compare the raw
 * selected JSON bytes against an insert-time hash; decode, validate the exact
 * allowlisted contract and re-encode in a stable agreed order first.
 *
 * The payload stores only digests/timestamps, no protected documentary cause,
 * original filename, untrusted price, URL, token or user-readable email.
 */
final class SensitiveDiscountProjectionPayload
{
    public const SCHEMA = 'UC020B_PRICE_PROJECTION_V1';
    public const REVIEW_SCHEMA = 'UC020B_DOCUMENTARY_REVIEW_V2';
    public const WAITING = 'WAITING_RECONFIRMATION';
    public const READY = 'READY_FOR_WEB';
    public const DONE = 'DONE';

    public static function pending(string $proposalHash, string $reviewHash, string $actorId): array
    {
        return self::canonical([
            'schema' => self::SCHEMA,
            'proposal_sha256' => $proposalHash,
            'review_sha256' => $reviewHash,
            'actor_sha256' => hash('sha256', $actorId),
            'requires_reconfirmation' => true,
        ], self::WAITING);
    }

    /** @return array<string,mixed> */
    public static function confirmed(array $pending, string $proofHash, \DateTimeImmutable $when): array
    {
        $pending = self::canonical($pending, self::WAITING);
        $pending['confirmation_sha256'] = $proofHash;
        $pending['confirmation_at_utc'] = $when->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        return self::canonical($pending, self::READY);
    }

    /** Administrative decision audit, not student consent (DEC-UC020B-2026-10-26-03). */
    public static function reviewed(string $proposalHash,string $reviewHash,string $actorId,string $reviewedAt):array
    {
        return self::canonical([
            'schema'=>self::REVIEW_SCHEMA,'proposal_sha256'=>$proposalHash,
            'review_sha256'=>$reviewHash,'actor_sha256'=>hash('sha256',$actorId),
            'requires_reconfirmation'=>false,'authorization_sha256'=>$reviewHash,
            'authorization_at_utc'=>$reviewedAt,
        ],self::READY);
    }

    /** Legacy receipt column CONFIRMATION_SHA256 stores this audit digest for V2. */
    public static function authorizationDigest(array $payload):string
    {
        $value=($payload['schema']??null)===self::REVIEW_SCHEMA
            ? ($payload['authorization_sha256']??null):($payload['confirmation_sha256']??null);
        if(!self::sha($value))throw SifException::conflict('UC020b projection authorization digest unavailable.');
        return $value;
    }

    /**
     * A future authorized reconciler may attach a verified WEB CAS receipt.
     * This helper cannot verify a receipt, change SIF/WEB state or mark DONE.
     * Its caller MUST verify a durable WEB receipt and payment fence first.
     */
    public static function withWebReceipt(array $ready, string $receiptHash, \DateTimeImmutable $when): array
    {
        $ready = self::canonical($ready, self::READY);
        $ready['web_receipt_sha256'] = $receiptHash;
        $ready['web_receipt_at_utc'] = $when->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        return self::canonical($ready, self::DONE);
    }

    /** @return array{json:string,hash:string} */
    public static function encode(array $payload, string $status): array
    {
        $canonical = self::canonical($payload, $status);
        $json = json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return ['json'=>$json, 'hash'=>hash('sha256', $json)];
    }

    /** @return array<string,mixed> */
    public static function decodeVerified(mixed $raw, mixed $hash, string $status): array
    {
        if (!is_string($raw) || !self::sha($hash)) {
            throw SifException::conflict('UC020b projection row has invalid serialized metadata.');
        }
        try { $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { $decoded = null; }
        if (!is_array($decoded)) {
            throw SifException::conflict('UC020b projection JSON is not a typed object.');
        }
        $canonical = self::canonical($decoded, $status);
        $serialized = json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (!hash_equals((string)$hash, hash('sha256', $serialized))) {
            throw SifException::conflict('UC020b projection row digest differs from canonical metadata.');
        }
        return $canonical;
    }

    /** @return array<string,mixed> */
    private static function canonical(array $data, string $status): array
    {
        if (!in_array($status, [self::WAITING, self::READY, self::DONE], true)) {
            throw SifException::conflict('UC020b unknown projection payload stage.');
        }
        $reviewed=($data['schema']??null)===self::REVIEW_SCHEMA;
        if($reviewed&&$status===self::WAITING)throw SifException::conflict('UC020b reviewed projection cannot wait for student consent.');
        $keys = ['schema','proposal_sha256','review_sha256','actor_sha256','requires_reconfirmation'];
        if ($status !== self::WAITING) {
            array_push($keys, ...($reviewed?['authorization_sha256','authorization_at_utc']:['confirmation_sha256','confirmation_at_utc']));
        }
        if ($status === self::DONE) {
            array_push($keys, 'web_receipt_sha256', 'web_receipt_at_utc');
        }
        $actual = array_keys($data);
        sort($actual);
        $sorted = $keys;
        sort($sorted);
        if ($actual !== $sorted
            || !in_array($data['schema']??null,[self::SCHEMA,self::REVIEW_SCHEMA],true)
            || !self::sha($data['proposal_sha256'] ?? null)
            || !self::sha($data['review_sha256'] ?? null)
            || !self::sha($data['actor_sha256'] ?? null)
            || ($data['requires_reconfirmation'] ?? null) !== !$reviewed
            || ($reviewed&&(!self::sha($data['authorization_sha256']??null)
                ||($data['authorization_sha256']??null)!==($data['review_sha256']??null)
                ||!self::utc($data['authorization_at_utc']??null)))
            || (!$reviewed&&$status !== self::WAITING
                && (!self::sha($data['confirmation_sha256'] ?? null)
                    || !self::utc($data['confirmation_at_utc'] ?? null)))
            || ($status === self::DONE
                && (!self::sha($data['web_receipt_sha256'] ?? null)
                    || !self::utc($data['web_receipt_at_utc'] ?? null)))) {
            throw SifException::conflict('UC020b projection payload contains invalid, missing or private fields.');
        }
        $result = [];
        foreach ($keys as $key) $result[$key] = $data[$key];
        return $result;
    }

    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }
    private static function utc(mixed $value): bool
    {
        if(!is_string($value)
            || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value) !== 1)return false;
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new \DateTimeZone('UTC'));
        return $date!==false&&$date->format('Y-m-d H:i:s')===$value;
    }
}
