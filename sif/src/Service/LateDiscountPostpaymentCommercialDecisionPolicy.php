<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Only trusted, server-owned locked sources may authorize a postpayment grant. */
final class LateDiscountPostpaymentCommercialDecisionPolicy
{
    public function __construct(private array $roles)
    {
        if ($roles === []) throw new \LogicException('UC090 approval roles are not configured.');
        foreach ($roles as $role) if (!is_string($role)
            || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)!==1) {
            throw new \InvalidArgumentException('UC090 invalid approved role.');
        }
    }
    /** These five arrays must be returned by independent authenticated backend readers. */
    public function decide(array $intake,array $rule,array $quote,array $proof,array $actor,
        string $approvalId,string $approvalRequestId,\DateTimeImmutable $now):array
    {
        $who=self::token($actor['actor_id']??null,100);
        $approvalId=self::token($approvalId,100);
        $approvalRequestId=self::token($approvalRequestId,120);
        if (!is_array($actor['roles']??null)
            || array_intersect($this->roles,$actor['roles'])===[]
            || ($actor['case_scope_verified']??null)!==true) {
            throw new \DomainException('UC090 approver has no live case permission.');
        }
        $request=self::token($intake['request_id']??null,36);
        $source=self::token($intake['source_ref']??null,120);
        $insc=$intake['id_insc']??null;
        $type=$intake['requested_discount_type']??null;
        $payment=self::uuid($intake['uuid_payment']??null);
        $sourceHash=self::sha($intake['source_fingerprint']??null);
        if (($intake['status']??null)!=='PENDING_COMMERCIAL_REVIEW'
            || ($intake['commercial_approval_granted']??null)!==false
            || ($intake['financial_effect_authorized']??null)!==false
            || !is_int($insc)||$insc<1
            || !is_int($type)||$type<1||$type>99
            || !is_int($intake['frozen_payment_cents']??null)
            || $intake['frozen_payment_cents']<1
            || !is_array($intake['snapshot']??null)
            || ($intake['snapshot']['uuid_payment']??null)!==$payment
            || ($intake['snapshot']['id_insc']??null)!==$insc
            || ($intake['snapshot']['requested_discount_type']??null)!==$type) {
            throw new \DomainException('UC090 immutable commercial intake invalid.');
        }
        $chargedAt=self::utc($intake['snapshot']['charge_at']??null);
        $approvedAt=$now->setTimezone(new \DateTimeZone('UTC'));
        if ($approvedAt<=$chargedAt)throw new \DomainException('UC090 approval must follow payment.');
        $ruleRef=self::token($rule['rule_ref']??null,80);
        $version=self::token($rule['rule_version']??null,80);
        $from=self::utc($rule['valid_from']??null);
        $to=self::utc($rule['valid_to']??null);
        $days=$rule['max_retroactive_days']??null;
        if (($rule['origin']??null)!=='AUTHORIZED_RULE_REGISTRY'
            || ($rule['enabled']??null)!==true
            || ($rule['discount_type']??null)!==$type
            || !is_int($days)||$days<1||$days>3650
            || !is_bool($rule['allows_stacking']??null)
            || $from>$chargedAt||$to<$chargedAt||$from>$to
            || $approvedAt->getTimestamp()-$chargedAt->getTimestamp()>$days*86400) {
            throw new \DomainException('UC090 retroactive commercial rule not verified.');
        }
        $before=self::cents($quote['before_net_cents']??null);
        $after=self::cents($quote['after_net_cents']??null);
        $line=self::token($quote['line_ref']??null,80);
        $quoteHash=self::sha($quote['original_quote_hash']??null);
        if (($quote['origin']??null)!=='LOCKED_PRICING_AUTHORITY'
            || ($quote['confirmed']??null)!==true||($quote['currency']??null)!=='EUR'
            || ($quote['id_insc']??null)!==$insc
            || ($quote['uuid_payment']??null)!==$payment
            || ($quote['intake_source_hash']??null)!==$sourceHash
            || ($quote['rule_ref']??null)!==$ruleRef
            || ($quote['rule_version']??null)!==$version
            || !is_array($quote['applied_discount_codes']??null)
            || ($quote['stacking_compatibility_verified']??null)!==true
            || $before<=0||$after>=$before) {
            throw new \DomainException('UC090 frozen commercial quote not verified.');
        }
        if (!$rule['allows_stacking'] && $quote['applied_discount_codes']!==[]) {
            throw new \DomainException('UC090 incompatible stacked discount.');
        }
        foreach ($quote['applied_discount_codes'] as $code) if(!is_int($code)
            ||$code<1||$code>99||$code===$type) {
            throw new \DomainException('UC090 ambiguous prior discounts.');
        }
        $proofRef=self::privateRef($proof['evidence_ref']??null);
        $proofHash=self::sha($proof['evidence_hash']??null);
        $reason=self::token($proof['reason_code']??null,80);
        if (($proof['origin']??null)!=='VERIFIED_PRIVATE_REVIEW'
            || ($proof['request_id']??null)!==$request
            || ($proof['id_insc']??null)!==$insc
            || ($proof['discount_type']??null)!==$type
            || ($proof['rule_ref']??null)!==$ruleRef
            || ($proof['rule_version']??null)!==$version
            || ($proof['original_quote_hash']??null)!==$quoteHash
            || ($proof['reviewer_id']??null)!==$who
            || ($proof['eligibility_verified']??null)!==true
            || ($proof['retroactivity_verified']??null)!==true
            || ($proof['subject_verified']??null)!==true) {
            throw new \DomainException('UC090 private proof/eligibility not verified.');
        }
        return [
            'approval_id'=>$approvalId,'request_id'=>$approvalRequestId,
            'source_ref'=>$source,'id_insc'=>$insc,'uuid_payment'=>$payment,
            'approval_stage'=>'AFTER_CONFIRMED_CHARGE',
            'commercial_permission_verified'=>true,'eligibility_verified'=>true,
            'retroactivity_verified'=>true,'stacking_verified'=>true,
            'idpag'=>$intake['idpag']??null,
            'approved_at'=>$approvedAt->format('Y-m-d H:i:s'),
            'before_net_cents'=>$before,'after_net_cents'=>$after,
            'line_ref'=>$line,'rule_ref'=>$ruleRef,'rule_version'=>$version,
            'reason_code'=>$reason,'approved_by'=>$who,
            'original_quote_hash'=>$quoteHash,
            'evidence_ref'=>$proofRef,'evidence_hash'=>$proofHash,
            'source_snapshot_hash'=>$sourceHash,
        ];
    }
    private static function utc(mixed $v):\DateTimeImmutable
    {
        if (!is_string($v)||preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$v)!==1)
            throw new \DomainException('UC090 noncanonical time.');
        $t=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$v,new \DateTimeZone('UTC'));
        if(!$t||$t->format('Y-m-d H:i:s')!==$v)throw new \DomainException('UC090 invalid time.');
        return $t;
    }
    private static function cents(mixed $v):int
    {
        if (!is_int($v)||$v<0||$v>99999999999)throw new \DomainException('UC090 exact cents required.');
        return $v;
    }
    private static function uuid(mixed $v):string
    {
        if(!is_string($v)||preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$v)!==1)
            throw new \DomainException('UC090 invalid payment UUID.');
        return strtolower($v);
    }
    private static function sha(mixed $v):string
    {
        if(!is_string($v)||preg_match('/^[a-f0-9]{64}$/D',$v)!==1)
            throw new \DomainException('UC090 invalid SHA-256.');
        return $v;
    }
    private static function token(mixed $v,int $max):string
    {
        if(!is_string($v)||strlen($v)<1||strlen($v)>$max
            ||preg_match('/^[A-Za-z0-9._:-]+$/D',$v)!==1)
            throw new \DomainException('UC090 invalid commercial token.');
        return $v;
    }
    private static function privateRef(mixed $v):string
    {
        if(!is_string($v)||strlen($v)<8||strlen($v)>200
            ||preg_match('~^[A-Za-z0-9/_.:-]+$~D',$v)!==1
            ||str_contains($v,'..')||str_contains($v,'://')||str_starts_with($v,'/'))
            throw new \DomainException('UC090 invalid private reference.');
        return $v;
    }
}
