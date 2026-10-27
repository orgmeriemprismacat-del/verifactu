<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 fiscal boundary: reuse UC-074 human classification and UC-005's
 * canonical preview/confirm command. This NEVER decides R1/R3/R4, correction
 * mode, or fiscal validity from a late commercial discount or surplus.
 *
 * The server-owned reader must atomically re-read the grant and explicit
 * HUMAN fiscal approval for this invoice (NOT client-supplied JSON).
 * No payer identity, refund instruction, customer choice, or credit follows.
 */
final class LateDiscountFiscalRectificationHandoff
{
    /** @param \Closure(string,string):array $readVerifiedFiscalDecision */
    public function __construct(
        private RectificationCommandService $commands,
        private InternalRectificationScopeResolver $scopes,
        private \Closure $readVerifiedFiscalDecision
    ) {}

    public function preview(array $actor,string $caseId,string $invoiceUuid):array
    {
        $context=$this->verified($actor,$caseId,$invoiceUuid);
        $result=$this->commands->preview(
            $context['actor'],$invoiceUuid,$context['correction'],
            $context['classification'],['correlation_id'=>$context['correlation']]
        );
        return $this->safeResult($result,$caseId,'FISCAL_PREVIEW_PENDING_REVIEW');
    }

    public function confirm(array $actor,string $caseId,string $invoiceUuid,
        string $expectedPreviewFingerprint):array
    {
        if (preg_match('/^[a-f0-9]{64}$/D',$expectedPreviewFingerprint)!==1) {
            throw new \InvalidArgumentException('UC090 fiscal preview fingerprint missing.');
        }
        $context=$this->verified($actor,$caseId,$invoiceUuid);
        $result=$this->commands->confirm(
            $context['actor'],$invoiceUuid,$context['correction'],
            $context['classification'],$expectedPreviewFingerprint,
            [
                'correlation_id'=>$context['correlation'],
                'reject_previously_rectified_original'=>true,
            ]
        );
        return $this->safeResult($result,$caseId,'FISCAL_CONFIRMATION_NEEDS_SEPARATE_SETTLEMENT');
    }

    private function verified(array $actor,string $case,string $invoice):array
    {
        if (!is_string($actor['actor_id']??null) || !is_array($actor['roles']??null)
            || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor['actor_id'])!==1
            || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$case)!==1
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$invoice)!==1) {
            throw new \DomainException('UC090 fiscal actor/case/invoice source malformed.');
        }
        $sealed=($this->readVerifiedFiscalDecision)($case,strtolower($invoice));
        if (!is_array($sealed)
            || ($sealed['status']??null)!=='HUMAN_FISCAL_CLASSIFICATION_APPROVED'
            || ($sealed['case_id']??null)!==$case
            || strtolower((string)($sealed['invoice_uuid']??''))!==strtolower($invoice)
            || ($sealed['commercial_grant_status']??null)!=='COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            || !is_int($sealed['approved_reduction_cents']??null)
            || $sealed['approved_reduction_cents']<=0
            || !self::hash($sealed['grant_fingerprint']??null)
            || !self::hash($sealed['fiscal_approval_fingerprint']??null)
            || ($sealed['human_fiscal_approval_verified']??null)!==true
            || ($sealed['fiscal_effect_authorized']??null)!==true
            || ($sealed['financial_effect_authorized']??null)!==false
            || !is_array($sealed['correction']??null)
            || !is_array($sealed['classification']??null)) {
            throw new \DomainException('UC090 cannot infer fiscal classification from commercial reduction.');
        }
        $classification=$sealed['classification'];
        $input=$sealed['correction'];
        if (($classification['source_uc']??null)!=='UC-74'
            || ($classification['decision']??null)!=='RECTIFICATION'
            || !in_array($classification['invoice_type']??null,['R1','R3','R4'],true)
            || !in_array($classification['rectification_mode']??null,['DIFERENCIES','SUBSTITUCIO'],true)
            || ($input['mode']??null)!==$classification['rectification_mode']
            || !is_string($classification['reason_code']??null)
            || $classification['reason_code']===''
            || !is_string($classification['policy_version']??null)
            || $classification['policy_version']===''
            || !is_string($classification['decision_event_uuid']??null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
                $classification['decision_event_uuid'])!==1) {
            throw new \DomainException('UC090 missing genuine UC-074 fiscal human decision.');
        }
        $scoped=$this->scopes->resolve([
            'actor_id'=>$actor['actor_id'],'roles'=>$actor['roles'],
            'request_id'=>'UC090|'.substr(hash('sha256',$case),0,32).'|UC005',
            'source_channel'=>'INTERNAL_API',
        ]);
        return [
            'actor'=>$scoped,
            'classification'=>$classification,
            'correction'=>$input,
            'correlation'=>'UC090|'.substr(hash('sha256',$case.'|'.strtolower($invoice)),0,32).'|FISCAL',
        ];
    }

    private function safeResult(array $result,string $case,string $state):array
    {
        if (($result['ok']??null)!==true) {
            throw new \DomainException('UC090 canonical rectification did not acknowledge the command.');
        }
        // Preserve the native UC005 response for fiscal reviewers, not payer
        // endpoints. A successful fiscal command never signals a refund.
        $result['uc090_case_id']=$case;
        $result['uc090_followup_status']=$state;
        $result['bank_refund_authorized']=false;
        $result['credit_balance_authorized']=false;
        $result['financial_effect_authorized']=false;
        return $result;
    }

    private static function hash(mixed $value):bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D',$value)===1;
    }
}
