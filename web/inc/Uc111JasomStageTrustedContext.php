<?php

declare(strict_types=1);

/**
 * Strict consumer boundary: labels and hashes are necessary but insufficient;
 * the implementing resolver MUST query the approved persisted sources.
 * The complete enrollment DNI/NIE source is approved by DEC-UC111-IDENTITAT-
 * DOCUMENT-COMPLET-2026-10-26-01; a directory is not a prerequisite for it.
 * This class neither manufactures source authority nor fiscal figures.
 */
final class Uc111JasomStageTrustedContext
{
    /** @return array{party_key:string,price:array<string,mixed>,seal:string} */
    public static function validate(array $raw, int $idInsc, int $idpag, string $fingerprint): array
    {
        self::exactKeys($raw, ['enrollment_id','idpag','event_fingerprint','person','price'], 'CONTEXT');
        if ($idInsc <= 0 || $idpag <= 0 || $raw['enrollment_id'] !== $idInsc
            || $raw['idpag'] !== $idpag || !is_string($raw['event_fingerprint'])
            || !hash_equals($fingerprint, $raw['event_fingerprint'])
            || !is_array($raw['person']) || !is_array($raw['price'])) {
            self::deny();
        }
        $person = $raw['person'];
        self::exactKeys($person, ['party_key','authority','person_ref','verification_sha256'], 'PERSON');
        if (!in_array($person['authority'], [
                'VERIFIED_PERSON_DIRECTORY','PERSISTED_WEB_ENROLLMENT_DOCUMENT',
            ], true)
            || !is_string($person['party_key'])
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9:_-]{0,99}$/D', $person['party_key'])
            || !is_string($person['person_ref'])
            || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9:_-]{2,119}$/D', $person['person_ref'])
            || !self::hashFormat($person['verification_sha256'])) {
            self::deny();
        }
        if ($person['authority'] === 'PERSISTED_WEB_ENROLLMENT_DOCUMENT'
            && ($person['person_ref'] !== 'WEB:INSCRIPCIO:'.$idInsc
                || preg_match('/^legacy-dni-sha256:[a-f0-9]{64}$/D',$person['party_key']) !== 1)) {
            self::deny();
        }
        $price = $raw['price'];
        self::exactKeys($price, [
            'gross_amount','discount_amount','net_amount','price_rule_version',
            'tax_snapshot','price_source_ref','fiscal_verification_sha256',
            'frozen_snapshot_sha256',
        ], 'PRICE');
        foreach (['gross_amount','discount_amount','net_amount'] as $name) {
            if (!is_string($price[$name])
                || !preg_match('/^(0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $price[$name])) {
                self::deny();
            }
        }
        $gross=self::cents($price['gross_amount']);
        $discount=self::cents($price['discount_amount']);
        $net=self::cents($price['net_amount']);
        if ($gross <= 0 || $net <= 0 || $discount < 0 || $gross-$discount !== $net
            || !is_string($price['price_rule_version'])
            || !preg_match('/^[A-Za-z0-9._:-]{3,100}$/D', $price['price_rule_version'])
            || !is_array($price['tax_snapshot']) || $price['tax_snapshot'] === []
            || array_is_list($price['tax_snapshot'])
            || !is_string($price['price_source_ref'])
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9:_.-]{2,119}$/D', $price['price_source_ref'])
            || !self::hashFormat($price['fiscal_verification_sha256'])
            || !self::hashFormat($price['frozen_snapshot_sha256'])) {
            self::deny();
        }
        // Mandatory immutable fingerprint of the actual fiscal payload. Not
        // the event fingerprint stored in web_sif_integration_outbox.
        $snapshot=[
            'gross_amount'=>$price['gross_amount'],
            'discount_amount'=>$price['discount_amount'],
            'net_amount'=>$price['net_amount'],
            'price_rule_version'=>$price['price_rule_version'],
            'tax_snapshot'=>$price['tax_snapshot'],
            'price_source_ref'=>$price['price_source_ref'],
            'fiscal_verification_sha256'=>$price['fiscal_verification_sha256'],
        ];
        $encoded=json_encode(self::canonical($snapshot), JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        if (strlen($encoded)>4096
            || !hash_equals(hash('sha256', 'uc111:approved-fiscal-snapshot:v1|'.$encoded),
                $price['frozen_snapshot_sha256'])) {
            self::deny();
        }
        $snapshot['frozen_snapshot_sha256']=$price['frozen_snapshot_sha256'];
        $seal=hash('sha256',json_encode(self::canonical([
            'event_fingerprint'=>$fingerprint,
            'enrollment_id'=>$idInsc, 'idpag'=>$idpag, 'person'=>$person,
            'price'=>$price,
        ]),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        return ['party_key'=>$person['party_key'],'price'=>$snapshot,'seal'=>$seal];
    }

    /** @param array<string,mixed> $raw @param list<string> $expected */
    private static function exactKeys(array $raw,array $expected,string $part): void
    {
        $keys=array_keys($raw);sort($keys,SORT_STRING);sort($expected,SORT_STRING);
        if ($keys!==$expected) self::deny();
    }
    private static function hashFormat(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }
    private static function cents(string $v): int
    {
        [$major,$minor]=explode('.',$v);
        return (int)$major*100+(int)$minor;
    }
    private static function canonical(mixed $v): mixed
    {
        if (!is_array($v)) return $v;
        if (array_is_list($v)) return array_map([self::class,'canonical'],$v);
        ksort($v,SORT_STRING);
        foreach($v as $k=>$val) $v[$k]=self::canonical($val);
        return $v;
    }
    private static function deny(): never
    {
        throw new RuntimeException('UC111_STAGE_TRUSTED_CONTEXT_UNAVAILABLE',503);
    }
}
