<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Exact, purpose-scoped HMAC portal input, never payment facts. */
final class LateDiscountPayerHttpPolicy
{
    public static function parse(string $raw):array
    {
        if (strlen($raw)>8192) throw new \InvalidArgumentException('UC090 payer payload too large.');
        $p=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($p) || array_is_list($p)
            || !in_array($p['action']??null,['view','choose'],true)) {
            throw new \InvalidArgumentException('UC090 unsupported customer action.');
        }
        $allowed=['action','case_id','identity'];
        if ($p['action']==='choose') array_push($allowed,'request_id','choice','expected_fingerprint','terms_version');
        $keys=array_keys($p);sort($keys,SORT_STRING);sort($allowed,SORT_STRING);
        if ($keys!==$allowed || !is_string($p['case_id']??null)
            || !is_array($p['identity']??null) || array_is_list($p['identity'])) {
            throw new \InvalidArgumentException('UC090 unexpected customer fields.');
        }
        LateDiscountPayerContext::token($p['case_id'],100);
        $id=$p['identity'];$idKeys=array_keys($id);sort($idKeys,SORT_STRING);
        if ($idKeys!==['origin','provider','provider_subject_id']
            || ($id['provider']??null)!=='MOODLE'
            || !is_string($id['origin']??null)
            || preg_match('/^https:\/\/[a-z0-9.-]{3,150}$/D',$id['origin'])!==1
            || !is_string($id['provider_subject_id']??null)
            || preg_match('/^[1-9][0-9]{0,18}$/D',$id['provider_subject_id'])!==1) {
            throw new \InvalidArgumentException('UC090 authenticated portal principal missing.');
        }
        if ($p['action']==='choose') {
            LateDiscountPayerContext::uuid($p['request_id']??null);
            if (!in_array($p['choice']??null,['REFUND','CREDIT_BALANCE'],true)
                || !LateDiscountPayerContext::sha($p['expected_fingerprint']??null)
                || ($p['terms_version']??null)!==LateDiscountPayerConsentStore::TERMS_VERSION) {
                throw new \InvalidArgumentException('UC090 invalid consent or stale terms.');
            }
        }
        return $p;
    }
}
