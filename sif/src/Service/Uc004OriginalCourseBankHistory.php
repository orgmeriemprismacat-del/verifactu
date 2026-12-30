<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/**
 * Read-only bank custody for the native ordinary UC004 journal. This does
 * not retire, revive, create or pay an intent, and does not infer a final
 * refusal from expiration, ERROR alone, or a status of CANCELLED.
 */
final class Uc004OriginalCourseBankHistory
{
    private const UUID='/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D';

    public static function isProvenUnpaid(PDO $db,array $intent,int $id,int $idpag):bool
    {
        if(getenv('SIF_ENV')!=='development'||!$db->inTransaction()
            ||$id<1||$idpag<1||($intent['SOURCE_TYPE']??null)!=='CURS'
            ||(string)($intent['SOURCE_ID']??'')!==(string)$id
            ||(string)($intent['IDPAG']??'')!==(string)$idpag
            ||($intent['CURRENCY']??null)!=='EUR'
            ||!in_array($intent['STATUS']??null,['PENDING','CANCELLED'],true)
            ||!is_string($intent['UUID_INTENT']??null)||!preg_match(self::UUID,$intent['UUID_INTENT'])
            ||!is_string($intent['DS_ORDER']??null)||!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$intent['DS_ORDER'])
            ||!is_string($intent['SNAPSHOT_JSON']??null)
            ||!CourseLegacyNoticePolicy::isValidMoney($intent['EXPECTED_AMOUNT']??null)
            ||CourseLegacyNoticePolicy::cents($intent['EXPECTED_AMOUNT'])<=0)return false;

        try{$s=json_decode($intent['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);}
        catch(\JsonException){return false;}
        if(!is_array($s))return false;
        $op=$s['operation']['uuid']??null;
        if(!is_string($op)||!preg_match(self::UUID,$op)
            ||(string)($s['inscription']['ID']??'')!==(string)$id
            ||(string)($s['inscription']['IDPAG']??'')!==(string)$idpag
            ||(string)($s['payment']['idpag']??'')!==(string)$idpag
            ||!CourseLegacyNoticePolicy::isValidMoney($s['payment']['amount']??null)
            ||CourseLegacyNoticePolicy::cents($s['payment']['amount'])!==CourseLegacyNoticePolicy::cents($intent['EXPECTED_AMOUNT']))return false;

        // A CANCELLED row is admissible exclusively via the exact immutable
        // UC112 retirement and its native revalidator (including all siblings).
        $retirement=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_verified_intent_retirement WHERE UUID_INTENT=? LIMIT 2 FOR UPDATE',[$intent['UUID_INTENT']]);
        if($intent['STATUS']==='CANCELLED'){
            if(!$retirement||($retirement['UUID_INTENT']??null)!==$intent['UUID_INTENT']
                ||($retirement['UUID_OPERATION']??null)!==$op||($retirement['DS_ORDER']??null)!==$intent['DS_ORDER']
                ||($retirement['SOURCE_TYPE']??null)!=='CURS'||(string)($retirement['SOURCE_ID']??'')!==(string)$id
                ||(string)($retirement['IDPAG']??'')!==(string)$idpag
                ||InvoicePaymentLinkService::rows($db,'SELECT DS_ORDER FROM course_payment_fiscal_link WHERE DS_ORDER=? LIMIT 1 FOR UPDATE',[$intent['DS_ORDER']])!==[])return false;
            (new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()))
                ->assertVerifiedIndividualRetirementStillUnpaid($db,['UUID_OPERATION'=>$op],$idpag,$id,'CURS');
            return !SignedDeniedCourseIntentProof::isSignedRetirement($retirement)||self::noticeMatches($db,$intent,$idpag);
        }
        if($retirement!==null)return false;

        // Same immutable commercial ownership predicate as the native
        // signed-denial retirement, but do not mutate its operation or order.
        $owner=InvoicePaymentLinkService::one($db,'SELECT * FROM commercial_operation WHERE UUID_OPERATION=? LIMIT 2 FOR UPDATE',[$op]);
        if(!$owner||($owner['UUID_INTENT']??null)!==$intent['UUID_INTENT']
            ||($owner['STATUS']??null)!=='INTENT_CREATED'||($owner['PRODUCT_TYPE']??null)!=='CURS'
            ||($owner['CLASSIFICATION']??null)!=='BILLABLE'||($owner['CURRENCY']??null)!=='EUR'
            ||($owner['SOURCE_CHANNEL']??null)!=='WEB'
            ||(string)($owner['PRODUCT_CODE']??'')!==(string)($s['inscription']['CURS']??'')
            ||!array_key_exists('UUID_FACTURA',$owner)||$owner['UUID_FACTURA']!==null
            ||!array_key_exists('UUID_PAYMENT',$owner)||$owner['UUID_PAYMENT']!==null
            ||!SignedDeniedCourseIntentRetirement::matchesCommercialOwner($owner,$intent,$s,$idpag,$id))return false;
        $owners=InvoicePaymentLinkService::rows($db,'SELECT UUID_OPERATION FROM commercial_operation WHERE UUID_INTENT=? LIMIT 2 FOR UPDATE',[$intent['UUID_INTENT']]);
        if(count($owners)!==1||($owners[0]['UUID_OPERATION']??null)!==$op)return false;
        // The canonical proof checks the sole signed bank envelope, amount,
        // terminal, currency, final refusal, and absence of money/queue/claim.
        (new SignedDeniedCourseIntentProof())->verify($db,$intent);
        return self::noticeMatches($db,$intent,$idpag);
    }

    private static function noticeMatches(PDO $db,array $intent,int $idpag):bool
    {
        $notice=InvoicePaymentLinkService::one($db,'SELECT ID,IDPAG FROM redsys_notifications WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? LIMIT 2 FOR UPDATE',[$intent['DS_ORDER'],$intent['DS_ORDER']]);
        // CURS historical callbacks may omit IDPAG; a contradictory present
        // IDPAG or queue on the original notification is never accepted.
        if(!$notice||(int)($notice['ID']??0)<1
            ||!array_key_exists('IDPAG',$notice)
            ||($notice['IDPAG']!==null&&(string)$notice['IDPAG']!==(string)$idpag)
            ||InvoicePaymentLinkService::rows($db,'SELECT UUID_INTENT FROM redsys_callback_queue WHERE NOTIFICATION_ID=? LIMIT 1 FOR UPDATE',[$notice['ID']])!==[])return false;
        return true;
    }
}
