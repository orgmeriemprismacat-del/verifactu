<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC116 notification intent: generic decision only. Never document bytes,
 * personal diagnosis, evidence path, URLs carrying bearer credentials, or NIF.
 */
final class DiscountEvidenceDecisionNotificationPlan
{
    public function build(int $idInsc,int $idpag,string $email,string $decision,
        string $projectionState,string $reviewRequestId): array
    {
        $mail=strtolower(trim($email));
        if ($idInsc<1 || $idpag<1 || filter_var($mail,FILTER_VALIDATE_EMAIL)===false
            || strpbrk($mail,"\r\n")!==false
            || !in_array($decision,['APPROVED','REJECTED'],true)
            || !preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$reviewRequestId)
            || ($decision==='APPROVED' && $projectionState!=='APPLIED')
            || ($decision==='REJECTED' && !in_array($projectionState,
                ['AWAITING_RECONFIRMATION','ACCEPTED'],true))) {
            throw SifException::conflict('UC116 notification is not backed by a committed commercial projection.');
        }
        return [
            'idempotency_key'=>'NOTIFY|UC116|DECISION|ID_INSC:'.$idInsc,
            'template_code'=>'UC116_DECISION_'.$decision.'_ALUMNE',
            'template_version'=>'v1',
            'recipient_type'=>'ALUMNE',
            'recipient_hash'=>hash('sha256',$mail),
            'correlation_id'=>'UC116|DECISION|ID_INSC:'.$idInsc,
            'payload'=>[
                'source_type'=>'UC116_DOCUMENTARY_REVIEW',
                'inscription_id'=>$idInsc,
                'idpag'=>$idpag,
                'decision'=>$decision,
                'projection_state'=>$projectionState,
                'review_request_id'=>$reviewRequestId,
                'recipient_resolution'=>'WEB_INSCRIPTION_EMAIL_HASH',
                'contains_secret_or_code'=>false,
                'document_attached'=>false,
                'page_hint'=>$decision==='REJECTED'?'MATRICULA_OFFER_REVIEW':'MATRICULA_STATUS',
            ],
        ];
    }
}