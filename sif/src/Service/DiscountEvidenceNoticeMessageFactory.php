<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Load fresh original enrollment content and a gated CURS handoff at delivery time. */
final class DiscountEvidenceNoticeMessageFactory
{
    public function build(\PDO $sif,\PDO $web,array $verified,array $smtp,?\Closure $onStage=null):array
    {
        $plan=$verified['plan']??[];$payload=$plan['payload']??[];
        $id=$payload['inscription_id']??$payload['id_insc']??null;
        if(!is_int($id)||$id<1)throw SifException::conflict('Documentary mail enrollment unavailable.');
        $review=$verified['review_result']??null;
        if(!is_array($review)||!in_array($review['decision']??null,['APPROVED','REJECTED'],true))
            throw SifException::conflict('Documentary mail review unavailable.');
        $legacy=($plan['template_code']??null)==='UC116_REVIEW_COMPLETED_ALUMNE'&&($plan['template_version']??null)==='v1';
        if($legacy&&($review['projection_status']??null)==='AWAITING_RECONFIRMATION'){
            // Preserve that historical version's original no-payment notice.
            // Its pending acceptance is not a new administrative price and
            // cannot authorize a v2 payment link or a statement of final price.
            $message=DiscountEvidenceNoticeContent::build($verified['email']);
            if(!hash_equals((string)$plan['recipient_hash'],hash('sha256',$message['to'])))
                throw SifException::conflict('Historical documentary notice recipient changed.');
            return ['message'=>$message,'fingerprint'=>hash('sha256',json_encode([$review,$plan,$verified['email']],JSON_THROW_ON_ERROR))];
        }
        $onStage?->__invoke('MAIL_ENROLLMENT_CONTEXT');
        $context=DiscountValidationEnrollmentMailContext::load($web,$id);
        $onStage?->__invoke('MAIL_PAYMENT_ACCESS');
        $handoff=(new DiscountValidationPaymentAccess())->createForNotice($sif,$web,$id,$legacy,true);
        $access=$handoff['access'];$provenance=$handoff['documentary'];
        $event=['channel'=>'DOCUMENTARY','decision'=>$review['decision'],
            'recipient_type'=>$plan['recipient_type'],'secretary_sender_email'=>$smtp['from_email']??'',
            'secretary_recipient_email'=>SensitiveDiscountNeutralNotificationPlan::SECRETARY_EMAIL,
            'payment_url'=>$access['url']??null,'original_discount_type'=>$review['discount_type']??null];
        if($legacy&&$review['decision']==='REJECTED'){
            if(($provenance['provenance']??null)!=='UC116_VERIFIED'||($provenance['decision']??null)!=='REJECTED'
                ||!preg_match('/^[a-f0-9]{64}$/D',(string)($provenance['projection_sha256']??'')))
                throw SifException::conflict('Historical documentary tariff requires its verified administrative projection.');
            $event['legacy_documentary_projection']=true;
        }
        $onStage?->__invoke('MAIL_COMPOSER');
        $message=DiscountValidationEnrollmentMailComposer::compose($context,$event);
        $onStage?->__invoke('MAIL_RECIPIENT_CHECK');
        $to=strtolower(trim((string)($message['to']??'')));
        if($to!==$verified['email']||!hash_equals((string)$plan['recipient_hash'],hash('sha256',$to)))
            throw SifException::conflict('Documentary mail recipient differs from its outbox.');
        // Compare this fingerprint again after claim. Never persist contact data
        // or an expiring bearer in the outbox, logs, or delivery attempt.
        $onStage?->__invoke('MAIL_FINGERPRINT');
        $fingerprint=hash('sha256',json_encode([$context,$review,$plan,$provenance,$access['available']??false,$smtp['from_email']??null],JSON_THROW_ON_ERROR));
        return ['message'=>$message,'fingerprint'=>$fingerprint];
    }
}
