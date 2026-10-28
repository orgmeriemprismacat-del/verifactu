<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090: private-reviewed, server-owned postpayment documentary decision.
 * Requires a real, intact private object (no document bytes in SQL/output).
 * Reviewing a file and its eligibility is a distinct human decision; no
 * documentary evidence by itself grants a refund or changes the issued F1.
 */
final class LateDiscountPostpaymentReviewedProofReader
{
    /** @param \Closure(string,string,int):array $verifyPrivateBytes Trusted private-store verifier. */
    public function __construct(private \Closure $verifyPrivateBytes) {}

    public function inspect(\PDO $db, array $intake, array $rule, array $quote, string $actor): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 reviewed evidence requires a SIF transaction.');
        }
        $request = $intake['request_id'] ?? null;
        $type = $intake['requested_discount_type'] ?? null;
        $ruleRef = $rule['rule_ref'] ?? null;
        $version = $rule['rule_version'] ?? null;
        $original = $quote['original_quote_hash'] ?? null;
        $approvedPriceHash = $quote['approved_price_fingerprint'] ?? null;
        $idInsc = $intake['id_insc'] ?? null;
        if (!is_string($request) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $request) !== 1
            || !is_int($idInsc) || $idInsc < 1
            || !is_int($type) || $type < 1 || $type > 99
            || ($intake['status'] ?? null) !== 'PENDING_COMMERCIAL_REVIEW'
            || ($rule['origin'] ?? null) !== 'AUTHORIZED_RULE_REGISTRY'
            || ($quote['origin'] ?? null) !== 'LOCKED_PRICING_AUTHORITY'
            || ($quote['id_insc'] ?? null) !== $idInsc
            || ($quote['intake_source_hash'] ?? null) !== ($intake['source_fingerprint'] ?? null)
            || !self::sha($original) || !self::sha($approvedPriceHash)
            || !is_string($ruleRef) || !is_string($version)
            || !is_string($actor) || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1) {
            throw new \DomainException('UC090 reviewed documentary evidence has incomplete binding.');
        }
        $stmt = $db->prepare('SELECT REQUEST_ID,ID_INSC,DISCOUNT_TYPE,RULE_REF,RULE_VERSION,'
            . 'ORIGINAL_QUOTE_HASH,APPROVED_PRICE_HASH,REVIEWER_ID,REVIEWED_AT,'
            . 'REASON_CODE,EVIDENCE_REF,EVIDENCE_HASH,EVIDENCE_SIZE_BYTES,'
            . 'EVIDENCE_MIME,ELIGIBILITY_CONFIRMED,RETROACTIVITY_CONFIRMED,'
            . 'SUBJECT_CONFIRMED,STATUS,SNAPSHOT_HASH '
            . 'FROM uc090_postpayment_reviewed_proof WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE');
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$request])) {
            throw new \RuntimeException('UC090 private commercial review source unavailable.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
            throw new \DomainException('UC090 private review absent or ambiguous.');
        }
        $row = $rows[0];
        $ref = $row['EVIDENCE_REF'] ?? null;
        $hash = $row['EVIDENCE_HASH'] ?? null;
        $mime = $row['EVIDENCE_MIME'] ?? null;
        $size = self::positive($row['EVIDENCE_SIZE_BYTES'] ?? null, 2097152);
        $reason = $row['REASON_CODE'] ?? null;
        $reviewedAt = self::utc($row['REVIEWED_AT'] ?? null);
        $chargeAt = self::utc($intake['snapshot']['charge_at'] ?? null);
        if (($row['REQUEST_ID'] ?? null) !== $request
            || (string)($row['ID_INSC'] ?? '') !== (string)$idInsc
            || (string)($row['DISCOUNT_TYPE'] ?? '') !== (string)$type
            || ($row['RULE_REF'] ?? null) !== $ruleRef
            || ($row['RULE_VERSION'] ?? null) !== $version
            || ($row['ORIGINAL_QUOTE_HASH'] ?? null) !== $original
            || ($row['APPROVED_PRICE_HASH'] ?? null) !== $approvedPriceHash
            || ($row['REVIEWER_ID'] ?? null) !== $actor
            || ($row['STATUS'] ?? null) !== 'APPROVED'
            || (string)($row['ELIGIBILITY_CONFIRMED'] ?? '') !== '1'
            || (string)($row['RETROACTIVITY_CONFIRMED'] ?? '') !== '1'
            || (string)($row['SUBJECT_CONFIRMED'] ?? '') !== '1'
            || !is_string($reason) || preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $reason) !== 1
            || !is_string($ref) || !preg_match('~^discount-evidence/[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\.bin$~D',$ref)
            || !self::sha($hash)
            || !in_array($mime, ['image/jpeg','image/png','application/pdf'], true)
            || $reviewedAt <= $chargeAt || $reviewedAt > new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
            throw new \DomainException('UC090 private review differs from the approved price or actor.');
        }
        $source = [
            'request_id'=>$request, 'id_insc'=>$idInsc, 'discount_type'=>$type,
            'rule_ref'=>$ruleRef, 'rule_version'=>$version,
            'original_quote_hash'=>$original, 'approved_price_hash'=>$approvedPriceHash,
            'reviewer_id'=>$actor, 'reviewed_at'=>$reviewedAt->format('Y-m-d H:i:s'),
            'reason_code'=>$reason, 'evidence_ref'=>$ref, 'evidence_hash'=>$hash,
            'evidence_size_bytes'=>$size, 'evidence_mime'=>$mime,
            'eligibility_confirmed'=>true, 'retroactivity_confirmed'=>true,
            'subject_confirmed'=>true, 'status'=>'APPROVED',
        ];
        if (!self::sha($row['SNAPSHOT_HASH'] ?? null)
            || !hash_equals($row['SNAPSHOT_HASH'], self::digest($source))) {
            throw new \DomainException('UC090 private review fingerprint is inconsistent.');
        }
        $file = ($this->verifyPrivateBytes)($ref, $hash, $size);
        if (($file['storage_ref'] ?? null) !== $ref
            || ($file['content_hash'] ?? null) !== $hash
            || ($file['size_bytes'] ?? null) !== $size
            || ($file['mime_type'] ?? null) !== $mime) {
            throw new \DomainException('UC090 private reviewed bytes are missing or altered.');
        }
        return [
            'origin'=>'VERIFIED_PRIVATE_REVIEW','request_id'=>$request,
            'id_insc'=>$idInsc, 'discount_type'=>$type,
            'rule_ref'=>$ruleRef, 'rule_version'=>$version,
            'original_quote_hash'=>$original, 'reviewer_id'=>$actor,
            'reason_code'=>$reason,'evidence_ref'=>$ref,'evidence_hash'=>$hash,
            'eligibility_verified'=>true,'retroactivity_verified'=>true,
            'subject_verified'=>true,'approved_price_fingerprint'=>$approvedPriceHash,
            'reviewed_at'=>$reviewedAt->format('Y-m-d H:i:s'),
            'financial_effect_authorized'=>false,'fiscal_effect_authorized'=>false,
        ];
    }

    /** Deterministic integrity digest, NOT authorization or proof by itself. */
    public static function digest(array $source): string
    {
        $keys = ['request_id','id_insc','discount_type','rule_ref','rule_version',
            'original_quote_hash','approved_price_hash','reviewer_id','reviewed_at',
            'reason_code','evidence_ref','evidence_hash','evidence_size_bytes',
            'evidence_mime','eligibility_confirmed','retroactivity_confirmed',
            'subject_confirmed','status'];
        $bound = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $source)) {
                throw new \DomainException('UC090 private review fingerprint incomplete.');
            }
            $bound[$key] = $source[$key];
        }
        return hash('sha256', json_encode($bound, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function positive(mixed $value, int $max): int
    {
        $v=is_int($value)?(string)$value:$value;
        if (!is_string($v) || preg_match('/^[1-9][0-9]{0,9}$/D',$v)!==1
            || (int)$v>$max) throw new \DomainException('UC090 invalid private evidence length.');
        return (int)$v;
    }

    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D',$value)===1;
    }

    private static function utc(mixed $value): \DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$value)!==1) {
            throw new \DomainException('UC090 private review time not UTC canonical.');
        }
        $t=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new \DateTimeZone('UTC'));
        if (!$t || $t->format('Y-m-d H:i:s')!==$value) {
            throw new \DomainException('UC090 private review timestamp malformed.');
        }
        return $t;
    }
}
