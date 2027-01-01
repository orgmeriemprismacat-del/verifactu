<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Narrow read-only qualification of a historical signed refusal quarantined
 * solely by the old literal terminal comparison. The journal and incident
 * stay REVIEW_REQUIRED/immutable; no settlement, notification or bank call. */
final class RedsysQuarantinedTerminalRefusal
{
    public static function verifiedCode(array $intent,array $e,array $incident,string $key,string $merchant):?string
    {
        try {
            $order=$intent['DS_ORDER']??null;$hash=$e['PAYLOAD_HASH']??null;
            $code=$e['RESPONSE_CODE']??null;
            if(!is_string($order)||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
                ||($e['DS_ORDER']??null)!==$order||($e['STATUS']??null)!=='REVIEW_REQUIRED'
                ||!CourseLegacyNoticePolicy::isVerifiedFinalUnpaidResponseForRetry($code)
                ||($incident['SOURCE_TYPE']??null)!=='REDSYS'||($incident['SOURCE_ID']??null)!==$order
                ||($incident['TIPUS_INCIDENCIA']??null)!=='REDSYS_SIGNED_REVIEW'
                ||$key===''||$merchant==='')return null;
            $d=json_decode((string)($incident['DETAILS']??''),true,32,JSON_THROW_ON_ERROR);
            $s=json_decode((string)($e['SIGNED_PAYLOAD_JSON']??''),true,32,JSON_THROW_ON_ERROR);
            if(!is_array($d)||($d['reason_code']??null)!=='SIGNED_INTENT_MISMATCH'
                ||($d['ds_order']??null)!==$order||($d['evidence_hash']??null)!==$hash
                ||($d['action']??null)!=='FINANCE_RECONCILIATION_NO_AUTO_SETTLEMENT'
                ||!is_array($s)||($s['schema']??null)!=='REDSYS_SIGNED_CALLBACK/1'
                ||($s['signed_parameters_sha256']??null)!==$hash
                ||($s['signature_version']??null)!==($e['SIGNATURE_VERSION']??null)
                ||!is_string($s['merchant_parameters']??null)||!is_string($s['received_signature']??null)
                ||!hash_equals($hash,hash('sha256',$s['merchant_parameters'])))return null;
            // Only the active runtime key and exact merchant; never use retired key fallback.
            $v=(new RedsysSignatureValidator($key,$merchant))->decodeAndVerify([
                'Ds_SignatureVersion'=>$s['signature_version'],
                'Ds_MerchantParameters'=>$s['merchant_parameters'],
                'Ds_Signature'=>$s['received_signature'],
            ]);
            foreach(['ds_order','amount','response_code','currency','terminal','merchant_code','signature_version'] as $field)
                if(($s[$field]??null)!==($v[$field]??null))return null;
            $amount=CourseLegacyNoticePolicy::cents($intent['EXPECTED_AMOUNT']??null);
            if($v['ds_order']!==$order||$v['payload_hash']!==$hash||$v['response_code']!==$code
                ||$v['currency']!==($intent['CURRENCY']??null)||$amount<=0
                ||CourseLegacyNoticePolicy::cents($v['amount'])!==$amount
                ||CourseLegacyNoticePolicy::cents($e['IMPORT']??null)!==$amount
                ||!RedsysTerminalIdentity::matches($v['terminal'],$intent['TERMINAL']??null)
                ||$v['terminal']===$intent['TERMINAL'])return null;
            return $code;
        }catch(\Throwable){return null;}
    }
}
