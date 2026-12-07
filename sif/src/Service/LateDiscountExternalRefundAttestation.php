<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 independent bank-return attestation. PAY holds ONLY the signer's
 * Ed25519 public key. This is bank/accounting evidence, not a refund sender.
 * The collector must independently confirm and custody its bank/provider
 * statement; no browser or staff flag is accepted as bank confirmation.
 */
final class LateDiscountExternalRefundAttestation
{
    private const VERSION = 'UC090-EXTERNAL-REFUND-V1';
    private const FIELDS = [
        'version', 'environment', 'evidence_id', 'case_id',
        'settlement_request_id', 'payer_party_key', 'source_fingerprint',
        'choice_payload_hash', 'invoice_uuid', 'source_enrollment_id',
        'external_source', 'external_reference', 'amount', 'movement_date',
        'bank_name', 'payer_account_proof_sha256', 'bank_receipt_sha256',
        'verified_by', 'verified_at',
    ];

    /** @return array{values:array,canonical_json:string,signature:string,hash:string,key_id:string} */
    public static function verify(array $values, string $signature, array $settings): array
    {
        $keys = array_keys($values);
        if ($keys !== self::FIELDS || !function_exists('sodium_crypto_sign_verify_detached')
            || ($settings['environment'] ?? null) !== (getenv('SIF_ENV') === 'preproduction' ? 'preproduction' : 'development')
            || ($values['version'] ?? null) !== self::VERSION
            || ($values['environment'] ?? null) !== (getenv('SIF_ENV') === 'preproduction' ? 'preproduction' : 'development')
            || !self::token($settings['key_id'] ?? null, 40)
            || !self::hex($settings['public_key_hex'] ?? null, 64)
            || !self::hex($signature, 128)
            || !is_array($settings['approved_verifiers'] ?? null)
            || $settings['approved_verifiers'] === []
        ) {
            throw new \DomainException('UC090 external refund signer configuration is unavailable.');
        }
        if (!self::uuid($values['evidence_id'] ?? null)
            || !self::token($values['case_id'] ?? null, 100)
            || !self::uuid($values['settlement_request_id'] ?? null)
            || !self::token($values['payer_party_key'] ?? null, 100)
            || !self::hex($values['source_fingerprint'] ?? null, 64)
            || !self::hex($values['choice_payload_hash'] ?? null, 64)
            || !self::uuid($values['invoice_uuid'] ?? null)
            || !is_int($values['source_enrollment_id'] ?? null)
            || $values['source_enrollment_id'] < 1
            || $values['source_enrollment_id'] > 2147483647
            || !in_array($values['external_source'] ?? null,
                ['BANK_STATEMENT_VERIFIED','REDSYS_PROVIDER_VERIFIED'], true)
            || !self::reference($values['external_reference'] ?? null)
            || !self::amount($values['amount'] ?? null)
            || !self::bankName($values['bank_name'] ?? null)
            || !self::hex($values['payer_account_proof_sha256'] ?? null, 64)
            || !self::hex($values['bank_receipt_sha256'] ?? null, 64)
            || !self::token($values['verified_by'] ?? null, 120)
            || !in_array($values['verified_by'], $settings['approved_verifiers'], true)
            || !self::timestamp($values['movement_date'] ?? null)
            || !self::timestamp($values['verified_at'] ?? null)
        ) {
            throw new \DomainException('UC090 independent bank refund fields are invalid.');
        }
        if ($values['movement_date'] > $values['verified_at']
            || $values['verified_at'] > gmdate('Y-m-d H:i:s')) {
            throw new \DomainException('UC090 refund attestation is dated outside confirmed bank evidence.');
        }

        $json = json_encode($values, JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($json) > 8192) {
            throw new \DomainException('UC090 refund attestation is too large.');
        }
        // Domain separation prohibits a signed UC023 receipt or an unrelated
        // bank document from authorizing a UC090 REFUND.
        $message = "UC090\0EXTERNAL_REFUND\0" . $json;
        if (!sodium_crypto_sign_verify_detached(
            hex2bin($signature), $message, hex2bin($settings['public_key_hex'])
        )) {
            throw new \DomainException('UC090 independent bank signature did not verify.');
        }
        return [
            'values'=>$values, 'canonical_json'=>$json, 'signature'=>$signature,
            'hash'=>hash('sha256',$message), 'key_id'=>$settings['key_id'],
        ];
    }

    /** Read immutable, independently signed evidence under the caller's lock. */
    public function locked(\PDO $db, string $caseId, string $requestId, array $settings): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 refund evidence must remain inside settlement locks.');
        }
        if (!self::token($caseId,100) || !self::uuid($requestId)) {
            throw new \InvalidArgumentException('UC090 refund settlement identifiers malformed.');
        }
        $stmt=$db->prepare('SELECT * FROM uc090_refund_attested_confirmation '
            . 'WHERE CASE_ID=? LIMIT 2 FOR UPDATE');
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$caseId])) {
            throw new \RuntimeException('UC090 bank confirmation read failed.');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)!==1) {
            throw new \DomainException('UC090 one independently confirmed refund is required.');
        }
        $row=$rows[0];
        $json=$row['EVIDENCE_JSON']??null;
        if (!is_string($json) || strlen($json)>8192
            || ($row['CASE_ID']??null)!==$caseId
            || ($row['SETTLEMENT_REQUEST_ID']??null)!==$requestId
            || ($row['STATUS']??null)!=='CONFIRMED'
            || ($row['ENVIRONMENT']??null)!== (getenv('SIF_ENV') === 'preproduction' ? 'preproduction' : 'development')
            || ($row['KEY_ID']??null)!==($settings['key_id']??null)
            || !self::hex($row['EVIDENCE_HASH']??null,64)
            || !hash_equals($row['EVIDENCE_HASH'],hash('sha256',"UC090\0EXTERNAL_REFUND\0".$json))) {
            throw new \DomainException('UC090 stored independent refund evidence changed.');
        }
        $values=json_decode($json,true,24,JSON_THROW_ON_ERROR);
        if (!is_array($values)) throw new \DomainException('UC090 attested refund JSON invalid.');
        $validated=self::verify($values,(string)($row['EXTERNAL_SIGNATURE']??''),$settings);
        if (!hash_equals($row['EVIDENCE_HASH'],$validated['hash'])
            || ($row['EVIDENCE_JSON']??null)!==$validated['canonical_json']
            || ($row['EVIDENCE_ID']??null)!==$values['evidence_id']
            || ($row['EXTERNAL_REFERENCE']??null)!==$values['external_reference']
            || ($row['BANK_RECEIPT_SHA256']??null)!==$values['bank_receipt_sha256']
            || ($row['PAYER_ACCOUNT_PROOF_SHA256']??null)!==$values['payer_account_proof_sha256']) {
            throw new \DomainException('UC090 independent bank confirmation is not immutable.');
        }
        return $validated;
    }

    public static function configuration(): array
    {
        return [
            'environment'=>(string)(getenv('SIF_ENV')?:''),
            'key_id'=>(string)(getenv('SIF_UC090_REFUND_EXTERNAL_KEY_ID')?:''),
            'public_key_hex'=>(string)(getenv('SIF_UC090_REFUND_EXTERNAL_PUBLIC_KEY_HEX')?:''),
            'approved_verifiers'=>array_values(array_filter(array_map('trim',
                explode(',',(string)(getenv('SIF_UC090_REFUND_APPROVED_EXTERNAL_VERIFIERS')?:''))))),
        ];
    }

    public static function amount(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$value)===1
            && $value!=='0.00';
    }

    private static function timestamp(mixed $value): bool
    {
        if (!is_string($value)
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$value)!==1) {
            return false;
        }
        $t=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new \DateTimeZone('UTC'));
        return $t!==false && $t->format('Y-m-d H:i:s')===$value;
    }

    private static function bankName(mixed $value): bool
    {
        return is_string($value) && strlen($value)>=2 && strlen($value)<=120
            && $value===trim($value)
            && preg_match('/^[A-Za-z0-9 ._-]+$/D',$value)===1;
    }

    private static function reference(mixed $value): bool
    {
        return is_string($value) && strlen($value)>=8 && strlen($value)<=120
            && preg_match('/^[A-Za-z0-9._:\/-]+$/D',$value)===1
            && !str_contains($value,'..') && !str_contains($value,'://');
    }

    private static function token(mixed $value,int $max):bool
    {
        return is_string($value) && strlen($value)>=1 && strlen($value)<=$max
            && preg_match('/^[A-Za-z0-9._:-]+$/D',$value)===1;
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v)
            && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$v)===1;
    }

    private static function hex(mixed $value,int $length):bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{'.$length.'}$/D',$value)===1;
    }
}
