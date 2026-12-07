<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 N:M family REFUND: the external bank/PSP collector confirms payment
 * before signing with a private key that MUST NOT reside in PAY/WEB/Intranet.
 * The signer covers the entire immutable per-payer fiscal/lot plan hash.
 * A signed document is bank evidence only, never an instruction to pay.
 */
final class LateDiscountFamilyExternalRefundAttestation
{
    private const FIELDS=[
        'version','environment','evidence_id','case_id','settlement_request_id',
        'payer_party_key','plan_hash','amount','movement_date',
        'external_source','external_reference','bank_name',
        'payer_account_proof_sha256','bank_receipt_sha256','verified_by','verified_at',
    ];
    private const DOMAIN="UC090\0FAMILY_EXTERNAL_REFUND\0";

    public static function verify(array $v,string $signature,array $config):array
    {
        if(array_keys($v)!==self::FIELDS
            ||($v['version']??null)!=='UC090-FAMILY-EXTERNAL-REFUND-V1'
            ||($v['environment']??null)!== (getenv('SIF_ENV') === 'preproduction' ? 'preproduction' : 'development')
            ||($config['environment']??null)!== (getenv('SIF_ENV') === 'preproduction' ? 'preproduction' : 'development')
            ||!function_exists('sodium_crypto_sign_verify_detached')
            ||!self::hex($config['public_key_hex']??null,64)
            ||!self::hex($signature,128)
            ||!is_string($config['key_id']??null)
            ||preg_match('/^[A-Za-z0-9._:-]{1,40}$/D',$config['key_id'])!==1
            ||!is_array($config['approved_verifiers']??null)
            ||$config['approved_verifiers']===[]){
            throw new \DomainException('UC090 independent family bank signer unavailable.');
        }
        foreach(['evidence_id','settlement_request_id'] as $field){
            LateDiscountFamilyData::uuid($v[$field]??null);
        }
        if(!is_string($v['case_id']??null)
            ||preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$v['case_id'])!==1
            ||!is_string($v['payer_party_key']??null)
            ||preg_match('/^verified-receipt-[a-f0-9]{64}$/D',$v['payer_party_key'])!==1
            ||!self::hex($v['plan_hash']??null,64)
            ||!is_string($v['amount']??null)
            ||preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$v['amount'])!==1
            ||$v['amount']==='0.00'
            ||!in_array($v['external_source']??null,
                ['BANK_STATEMENT_VERIFIED','REDSYS_PROVIDER_VERIFIED'],true)
            ||!is_string($v['external_reference']??null)
            ||preg_match('~^[A-Za-z0-9._:/-]{8,120}$~D',$v['external_reference'])!==1
            ||str_contains($v['external_reference'],'..')
            ||!is_string($v['bank_name']??null)
            ||preg_match('/^[A-Za-z0-9 ._-]{2,120}$/D',$v['bank_name'])!==1
            ||!self::hex($v['bank_receipt_sha256']??null,64)
            ||!self::hex($v['payer_account_proof_sha256']??null,64)
            ||!is_string($v['verified_by']??null)
            ||!in_array($v['verified_by'],$config['approved_verifiers'],true)
            ||!self::utc($v['movement_date']??null)
            ||!self::utc($v['verified_at']??null)
            ||strcmp($v['movement_date'],$v['verified_at'])>0
            ||strcmp($v['verified_at'],gmdate('Y-m-d H:i:s'))>0){
            throw new \DomainException('UC090 family independent refund evidence invalid.');
        }
        $json=LateDiscountFamilyData::json($v);
        if(strlen($json)>8192)throw new \DomainException('UC090 bank statement too large.');
        $message=self::DOMAIN.$json;
        if(!sodium_crypto_sign_verify_detached(
            hex2bin($signature),$message,hex2bin($config['public_key_hex']))){
            throw new \DomainException('UC090 bank refund signature mismatch.');
        }
        return ['values'=>$v,'canonical_json'=>$json,'hash'=>hash('sha256',$message),
            'signature'=>$signature,'key_id'=>$config['key_id']];
    }

    public function locked(\PDO $db,string $case,string $request,array $settings):array
    {
        LateDiscountFamilyData::transaction($db);
        LateDiscountFamilyData::uuid($request);
        if(!is_string($case)||preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$case)!==1){
            throw new \InvalidArgumentException('UC090 refund case invalid.');
        }
        $row=LateDiscountFamilyData::one($db,
            'SELECT * FROM uc090_family_refund_attestation WHERE CASE_ID=? LIMIT 2 FOR UPDATE',
            [$case]);
        if($row===null||($row['CASE_ID']??null)!==$case
            ||($row['SETTLEMENT_REQUEST_ID']??null)!==$request
            ||($row['STATUS']??null)!=='CONFIRMED'
            ||($row['ENVIRONMENT']??null)!== (getenv('SIF_ENV') === 'preproduction' ? 'preproduction' : 'development')
            ||($row['KEY_ID']??null)!==($settings['key_id']??null)
            ||!is_string($row['EVIDENCE_JSON']??null)
            ||!hash_equals(LateDiscountFamilyData::hash($row['EVIDENCE_HASH']??null),
                hash('sha256',self::DOMAIN.$row['EVIDENCE_JSON']))){
            throw new \DomainException('UC090 original independent bank refund evidence unavailable.');
        }
        $v=LateDiscountFamilyData::decode($row['EVIDENCE_JSON'],8192);
        $checked=self::verify($v,(string)($row['EXTERNAL_SIGNATURE']??''),$settings);
        if($checked['canonical_json']!==$row['EVIDENCE_JSON']
            ||$checked['hash']!==$row['EVIDENCE_HASH']
            ||$v['case_id']!==$case
            ||$v['settlement_request_id']!==$request
            ||$v['evidence_id']!==$row['EVIDENCE_ID']
            ||$v['external_reference']!==$row['EXTERNAL_REFERENCE']){
            throw new \DomainException('UC090 external family refund evidence custody modified.');
        }
        return $checked;
    }

    private static function hex(mixed $v,int $size):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{'.$size.'}$/D',$v)===1;
    }
    private static function utc(mixed $v):bool
    {
        if(!is_string($v)||preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$v)!==1)return false;
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$v,new \DateTimeZone('UTC'));
        return $d instanceof \DateTimeImmutable && $d->format('Y-m-d H:i:s')===$v;
    }
}
