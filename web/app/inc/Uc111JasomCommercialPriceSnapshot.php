<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/CourseRegistrationPriceGuard.php');
if (!class_exists('Uc111JasomFiscalPolicy',false)) require_once PrismaWebLayout::path('inc/Uc111JasomFiscalPolicy.php');

/**
 * Freeze the actual server-validated quote in the existing WEB outbox.
 * Commercial provenance and optional explicitly approved fiscal rule.
 * Never assumes VAT or a fiscal approval.
 * SHA256 is continuity evidence, not a signature or an authority by itself.
 */
final class Uc111JasomCommercialPriceSnapshot
{
    public static function freeze(array $approved,int $id,int $idpag,int $year,string $edition,?array $fiscalPolicy=null): string
    {
        $source=$approved['quote_source']??null;
        if ($id<1 || $idpag<1 || $year<2000 || preg_match('/^[A-Za-z0-9]{1,2}$/D',$edition)!==1 || !is_array($source)
            || ($source['authority']??null)!=='WEB_COURSE_PRICE_GUARD_V1'
            || ($source['course']??null)!=='JASOM' || ($source['edition']??null)!==$edition
            || !is_int($source['price_id']??null) || $source['price_id']<1
            || !is_string($source['hours']??null) || preg_match('/^[1-9][0-9]*$/D',$source['hours'])!==1
            || !is_string($source['valid_from']??null)
            || !array_key_exists('valid_until',$source)
            || !is_string($approved['base']??null) || !is_string($approved['net']??null)
            || preg_match('/^(0|[1-9][0-9]{0,8})\.[0-9]{2}$/D',$approved['base'])!==1
            || preg_match('/^(0|[1-9][0-9]{0,7})\.[0-9]{2}$/D',$approved['net'])!==1
            || !is_int($approved['discount_type']??null)
            || $approved['discount_type']<0 || $approved['discount_type']>99) self::deny();
        $keys=array_keys($source);sort($keys,SORT_STRING);
        $wanted=['authority','base_amount','base_tariff_sha256','course','discount_type','edition','hours',
            'net_amount','price_id','valid_from','valid_until'];
        sort($wanted,SORT_STRING);if ($keys!==$wanted) self::deny();
        $gross=CourseRegistrationPriceGuard::cents($approved['base']);
        $net=CourseRegistrationPriceGuard::cents($approved['net']);
        if ($gross<=0 || $net<0 || $net>$gross
            || ($source['base_amount']??null)!==CourseRegistrationPriceGuard::amount($gross)
            || ($source['net_amount']??null)!==CourseRegistrationPriceGuard::amount($net)
            || ($source['discount_type']??null)!==$approved['discount_type']
            || !is_string($source['base_tariff_sha256']??null)
            || !hash_equals(CourseRegistrationPriceGuard::baseTariffProof(
                $source['price_id'],$source['base_amount'],$source['valid_from'],$source['valid_until']
            ),$source['base_tariff_sha256'])) self::deny();
        $promotion=$approved['promotion']??null;
        if ($promotion!==null && !is_array($promotion)) self::deny();
        $promotionProof=null;
        if (is_array($promotion)) {
            $proofKey=($promotion['kind']??null)==='MEETING'?'meeting_row_fingerprint':'row_fingerprint';
            if (!in_array($promotion['kind']??null,['UNIQUE','MEETING'],true)
                || !is_int($promotion['net_cents']??null) || $promotion['net_cents']!==$net
                || !is_string($promotion[$proofKey]??null)
                || preg_match('/^[a-f0-9]{64}$/D',$promotion[$proofKey])!==1) self::deny();
            // Persist no reusable coupon code or other customer capability.
            $promotionProof=['kind'=>$promotion['kind'],'row_sha256'=>$promotion[$proofKey]];
        }
        if ($fiscalPolicy!==null) $fiscalPolicy=Uc111JasomFiscalPolicy::validate($fiscalPolicy);
        return self::encode([
            'schema'=>'UC111_JASOM_COMMERCIAL_V1','enrollment_id'=>$id,'idpag'=>$idpag,
            'course_year'=>$year,'edition'=>$edition,'course'=>'JASOM',
            'gross_amount'=>CourseRegistrationPriceGuard::amount($gross),
            'discount_amount'=>CourseRegistrationPriceGuard::amount($gross-$net),
            'net_amount'=>CourseRegistrationPriceGuard::amount($net),
            'discount_type'=>$approved['discount_type'],'quote_source'=>$source,
            'promotion_proof'=>$promotionProof,
            'fiscal_policy'=>$fiscalPolicy,
        ]);
    }

    /** @return array<string,mixed> Exact stored envelope, not a live tariff. */
    public static function read(string $json,int $id,int $idpag): array
    {
        try {
            if (strlen($json)>8192) self::deny();
            $row=json_decode($json,true,32,JSON_THROW_ON_ERROR);
            if (!is_array($row) || self::encode($row)!==$json
                || ($row['schema']??null)!=='UC111_JASOM_COMMERCIAL_V1'
                || ($row['enrollment_id']??null)!==$id || ($row['idpag']??null)!==$idpag
                || ($row['course']??null)!=='JASOM' || !is_int($row['course_year']??null)
                || !is_string($row['edition']??null)) self::deny();
            $promotion=$row['promotion_proof']??null;
            $quote=['base'=>$row['gross_amount']??null,'net'=>$row['net_amount']??null,
                'discount_type'=>$row['discount_type']??null,'quote_source'=>$row['quote_source']??null,
                'promotion'=>$promotion===null?null:[
                    'kind'=>$promotion['kind']??null,
                    (($promotion['kind']??null)==='MEETING'?'meeting_row_fingerprint':'row_fingerprint')=>$promotion['row_sha256']??null,
                    'net_cents'=>CourseRegistrationPriceGuard::cents($row['net_amount']??null),
                ]];
            // Rebuild all bytes, including exact arithmetical discount and
            // permitted fields; extra fields cannot smuggle fiscal approval.
            $fiscal=$row['fiscal_policy']??null;
            if ($fiscal!==null && !is_array($fiscal)) self::deny();
            if (self::freeze($quote,$id,$idpag,$row['course_year'],$row['edition'],$fiscal)!==$json) self::deny();
            return $row;
        } catch (Throwable $ignored) { self::deny(); }
    }

    public static function sourceRef(string $json,int $id,int $idpag): string
    {
        self::read($json,$id,$idpag);
        return 'WEB:JASOM:'.$id.':'.hash('sha256',$json);
    }

    private static function encode(array $row): string
    {
        $canonical=static function(mixed $value) use (&$canonical): mixed {
            if (!is_array($value)) return $value;
            if (!array_is_list($value)) ksort($value,SORT_STRING);
            foreach($value as $key=>$part)$value[$key]=$canonical($part);
            return $value;
        };
        return json_encode($canonical($row),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    }
    private static function deny(): never
    {
        throw new RuntimeException('UC111_STAGE_COMMERCIAL_PRICE_UNAVAILABLE',503);
    }
}
