<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Evidence-owner process only. The PAY application receives public keys and
 * the resulting signed pair, never either private key. The approved digest
 * is the source owner's explicit review of the exact document and grant set,
 * not a browser field or an inferred approval from a matching amount.
 */
final class PendingRefundIntakeSourceIssuer
{
    private static function guard(bool $ok):void
    {
        if (!$ok) throw new \DomainException('FAC044 source evidence cannot be issued');
    }

    /** Reconstruct inputs exclusively from the draft, preserving typed lots
     * and the original issuance time. The production CLI re-reads both DBs
     * and never signs the supplied documents without exact reproduction. */
    public static function inputs(array $pair):array
    {
        self::guard(count($pair)===4 && is_string($pair['request']??null) && is_string($pair['ownership']??null)
            && array_key_exists('request_signature',$pair) && array_key_exists('ownership_signature',$pair));
        $r=json_decode($pair['request'],true,16,JSON_THROW_ON_ERROR);
        $o=json_decode($pair['ownership'],true,16,JSON_THROW_ON_ERROR);
        $a=$r['approval']??null;$p=$r['protection']??null;
        $issued=$r['issued']??null;
        self::guard(is_array($a) && is_array($p) && is_array($o)
            && in_array($r['schema']??null,['FAC044_DIRECT_SOURCE_V2','FAC044_DIRECT_SOURCE_V3'],true)
            && is_int($issued) && $issued<=time() && $issued>time()-900
            && ($r['expires']??null)===$issued+900 && ($o['issued']??null)===$issued && ($o['expires']??null)===$issued+900
            && ($o['request_sha256']??null)===hash('sha256',$pair['request']));
        $keys=['request_id','case_id','kind','intent','enrollment_id','uuid_payment','duplicate_of','lots','display','grants'];
        $decision=array_intersect_key($a,array_flip($keys));
        self::guard(count($decision)===count($keys) && is_array($decision['lots']));
        foreach ($decision['lots'] as $lot=>$part) {
            self::guard(is_array($part) && ($part['enrollment_id']??null)===$decision['enrollment_id']
                && is_int($part['cents']??null));
            $decision['lots'][$lot]=$part['cents'];
        }
        if ($decision['kind']==='PRICE_REDUCTION') {
            PendingRefundPriceReductionSource::assertRequest($a,$p);
            $p=$p['reduction']['source'];
        }
        return [$decision,$p,$issued];
    }

    private static function publicKey(string $purpose):array
    {
        $b64=getenv('SIF_FAC044_DIRECT_'.$purpose.'_PUBLIC_KEY_B64');
        $pem=is_string($b64)?base64_decode($b64,true):false;
        $key=is_string($pem)?openssl_pkey_get_public($pem):false;
        self::guard($key!==false);
        $d=openssl_pkey_get_details($key);
        self::guard(is_array($d) && $d['type']===OPENSSL_KEYTYPE_RSA && $d['bits']>=2048);
        return [$key,$d['rsa']['n']];
    }

    /** Run independently once per source. Only an explicit approved digest
     * of the re-read exact bytes can be signed. No publication or case write. */
    public static function signReviewed(array $pair,array $fresh,string $purpose,string $approvedSha,
        \OpenSSLAsymmetricKey $private):array
    {
        self::guard(in_array($purpose,['REQUEST','OWNERSHIP'],true)
            && CourseReceiptOwnershipJournal::sha($approvedSha)
            && ($fresh['status']??null)==='UNSIGNED_FOR_INDEPENDENT_REVIEW');
        self::inputs($pair);
        $expected=$fresh['pair']??[];
        foreach (['request','ownership'] as $field)
            self::guard(is_string($expected[$field]??null) && hash_equals($expected[$field],$pair[$field]));
        [$requestKey,$r]=self::publicKey('REQUEST');
        $request=json_decode($pair['request'],true,16,JSON_THROW_ON_ERROR);
        $originalTpv=($request['schema']??null)==='FAC044_DIRECT_SOURCE_V3';
        if($originalTpv){
            self::guard($purpose==='REQUEST'&&$pair['ownership_signature']===''&&$expected['ownership_signature']==='');
            $keys=['REQUEST'=>$requestKey];$o=null;
        }else{
            [$ownerKey,$o]=self::publicKey('OWNERSHIP');
            self::guard($r!==$o);
            $keys=['REQUEST'=>$requestKey,'OWNERSHIP'=>$ownerKey];
        }
        $details=openssl_pkey_get_details($private);
        self::guard(is_array($details) && $details['type']===OPENSSL_KEYTYPE_RSA
            && $details['rsa']['n']===($purpose==='REQUEST'?$r:$o));
        foreach ($keys as $source=>$public) {
            $field=strtolower($source);$sig=$pair[$field.'_signature'];
            if ($sig!==null) {
                $bytes=is_string($sig)?base64_decode($sig,true):false;
                self::guard($bytes!==false && openssl_verify("SIF/DEV/FAC044/DIRECT/1/$source\n".$pair[$field],$bytes,$public,OPENSSL_ALGO_SHA256)===1);
            }
        }
        $field=strtolower($purpose);
        self::guard(hash_equals($approvedSha,hash('sha256',$pair[$field])));
        if ($pair[$field.'_signature']===null) {
            self::guard(openssl_sign("SIF/DEV/FAC044/DIRECT/1/$purpose\n".$pair[$field],$signature,$private,OPENSSL_ALGO_SHA256));
            $pair[$field.'_signature']=base64_encode($signature);
        }
        return $pair;
    }
}
