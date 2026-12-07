<?php
declare(strict_types=1);
/** Explicit lifecycle response, including strictly identical replay after projection. */
final class UC116SecretaryResolutionResult
{
    public static function confirmed(array $result,string $validation,string $decision):array
    {
        $state=$result['projection_status']??null;
        $reused=($result['idempotency_reused']??false)===true;
        if(($result['uuid_validation']??null)!==$validation
            ||($result['status']??null)!==$decision
            ||!in_array($state,['PENDING_PROJECTION','PROJECTED','AWAITING_RECONFIRMATION'],true)
            ||($state!=='PENDING_PROJECTION'&&!$reused)){
            throw new RuntimeException('UC116_DECISION_PROJECTION_NOT_CONFIRMED',409);
        }
        return ['status'=>$decision,'projection_status'=>$state,'idempotency_reused'=>$reused];
    }
}
