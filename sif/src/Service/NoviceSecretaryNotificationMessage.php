<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** The exact pre-SMTP composition used by the private UC111 worker. */
final class NoviceSecretaryNotificationMessage
{
    public static function compose(\PDO $sif,\PDO $web,array $row,string $secretary,array $profile): array
    {
        $payload=json_decode((string)($row['PAYLOAD_JSON']??''),true);
        $id=is_array($payload)?($payload['inscription_id']??null):null;
        if (!is_int($id) || $id<1) throw SifException::conflict('UC111 message enrollment is invalid.');
        $context=DiscountValidationEnrollmentMailContext::load($web,$id);
        if (($payload['course_code']??null)!==$context['course_code']
            || ($payload['decision']??null)!==(($context['novice_status']??null)===1?'VALIDATED':
                (($context['novice_status']??null)===2?'REJECTED':''))) {
            throw SifException::conflict('UC111 message decision changed.');
        }
        $access=(new DiscountValidationPaymentAccess())->create($sif,$web,$id);
        $message=NoviceSecretaryNotificationTemplate::render($row['TEMPLATE_CODE'],$row['RECIPIENT_TYPE'],$context,[
            'secretary_sender_email'=>$profile['from_email'],'secretary_recipient_email'=>$secretary,
            'payment_url'=>($access['available']??false)===true?($access['url']??null):null,
            'original_discount_type'=>$context['discount_type'],
        ]);
        if (!hash_equals((string)$row['RECIPIENT_HASH'],hash('sha256',$message['to']))) {
            throw SifException::conflict('UC111 composed recipient differs from the durable intent.');
        }
        return $message;
    }
}
