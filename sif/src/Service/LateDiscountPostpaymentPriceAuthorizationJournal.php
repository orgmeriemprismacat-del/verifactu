<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * UC090 explicit human price decision for an already paid, isolated F1.
 * The amount is an APPROVER PROPOSAL until the server revalidates the actor's
 * live UC090_AUTHORIZE_PRICE case grant, rule and unchanged issued F1.
 * No catalogue fallback, payment, invoice mutation or financial entitlement.
 */
final class LateDiscountPostpaymentPriceAuthorizationJournal
{
    /** @param list<string> $priceRoles Explicit server policy; no default. */
    public function __construct(private array $priceRoles)
    {
        if ($priceRoles === []) {
            throw new \LogicException('UC090 price authorizer role policy is unavailable.');
        }
    }

    /**
     * Transaction is owned by caller. Replays require EXACT same business data.
     * @param array{actor_id:string,roles:list<string>} $actor Authenticated HMAC identity.
     */
    public function authorize(\PDO $db,array $actor,string $request,int $idInsc,
        string $payment,int $afterCents,string $expectedOriginalHash,
        \DateTimeImmutable $when): array
    {
        if (!$db->inTransaction()) throw new \LogicException('UC090 price needs a SIF transaction.');
        if ($afterCents < 0 || $afterCents > 999999999999 || !self::sha($expectedOriginalHash)) {
            throw new \InvalidArgumentException('UC090 malformed amount or F1 fingerprint.');
        }
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$idInsc);
        $intake=(new LateDiscountPostpaymentRequestEvidenceReader())
            ->inspect($db,$request,$idInsc,$payment);
        $who=$actor['actor_id']??null;
        if (!is_string($who) || !is_array($actor['roles']??null)
            || !array_is_list($actor['roles'])) throw new \DomainException('UC090 untrusted price actor.');
        (new LateDiscountPostpaymentCaseAccess($this->priceRoles,'UC090_AUTHORIZE_PRICE'))
            ->allowed($db,$who,$actor['roles'],$intake);
        $rule=(new LateDiscountPostpaymentRuleRegistryReader())->inspect($db,$intake);
        $original=(new LateDiscountPostpaymentOriginalInvoiceQuoteReader())->inspect($db,$intake);
        // The original net can already contain an earlier discount even in
        // one F1 line. Until frozen historical discount scope is available,
        // only an explicitly stackable commercial rule may authorize a price.
        if (($rule['allows_stacking'] ?? null) !== true) {
            throw new \DomainException('UC090 nonstackable rule needs verified historical discount scope.');
        }
        if (!hash_equals($original['original_quote_hash'],$expectedOriginalHash)
            || $original['after_net_cents'] !== null
            || $afterCents >= $original['before_net_cents']) {
            throw new \DomainException('UC090 stale F1 or non-reducing authorized proposal.');
        }
        $time=$when->setTimezone(new \DateTimeZone('UTC'));
        $charged=self::utc($intake['snapshot']['charge_at']);
        $today=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
        $days=$rule['max_retroactive_days']??null;
        if ($time<=$charged || $time>$today || !is_int($days) || $days<1
            || $time->getTimestamp()-$charged->getTimestamp()>$days*86400) {
            throw new \DomainException('UC090 manual price decision outside commercial rule.');
        }
        $proposal=[
            'request_id'=>$intake['request_id'],
            'id_insc'=>$idInsc,
            'uuid_payment'=>$intake['uuid_payment'],
            'intake_source_hash'=>$intake['source_fingerprint'],
            'discount_type'=>$intake['requested_discount_type'],
            'rule_ref'=>$rule['rule_ref'],
            'rule_version'=>$rule['rule_version'],
            'original_quote_hash'=>$original['original_quote_hash'],
            'before_net_cents'=>$original['before_net_cents'],
            'after_net_cents'=>$afterCents,
            'approved_by'=>$who,
            'approved_at'=>$time->format('Y-m-d H:i:s'),
            'status'=>'AUTHORIZED',
        ];
        $row=self::one($db,
            'SELECT * FROM uc090_postpayment_price_authority WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$request]);
        if ($row!==null) {
            // The first decision timestamp is immutable. Never reinterpret a
            // retry with the current wall-clock as another commercial grant.
            $frozen=$this->verifiedRow($row,$intake,$rule,$original,$who);
            if ($frozen['after_net_cents']!==$afterCents) {
                throw new \DomainException('UC090 price business replay changes the approved amount.');
            }
            return $this->response($frozen,true);
        }
        $sha=self::digest($proposal);
        self::insert($db,'INSERT INTO uc090_postpayment_price_authority '
            . '(REQUEST_ID,ID_INSC,UUID_PAYMENT,INTAKE_SOURCE_HASH,DISCOUNT_TYPE,'
            . 'RULE_REF,RULE_VERSION,ORIGINAL_QUOTE_HASH,BEFORE_NET_CENTS,AFTER_NET_CENTS,'
            . 'APPROVED_BY,APPROVED_AT,STATUS,SNAPSHOT_HASH) '
            . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$request,$idInsc,$payment,$intake['source_fingerprint'],
                $intake['requested_discount_type'],$rule['rule_ref'],$rule['rule_version'],
                $original['original_quote_hash'],$original['before_net_cents'],$afterCents,
                $who,$proposal['approved_at'],'AUTHORIZED',$sha]);
        return $this->response($proposal,false);
    }

    /**
     * Reader passed to EvidencePreparationService as its independently
     * authorized price source. No HTTP input is ever trusted as a price.
     */
    public function readForPreparation(\PDO $db,array $intake,array $rule,
        array $original,string $actor):array
    {
        if (!$db->inTransaction()) throw new \LogicException('UC090 pricing source needs transaction.');
        $row=self::one($db,
            'SELECT * FROM uc090_postpayment_price_authority WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$intake['request_id']??null]);
        if ($row===null) throw new \DomainException('UC090 no authorized price decision exists.');
        return $this->verifiedRow($row,$intake,$rule,$original,$actor);
    }

    /** @return array<string,mixed> */
    private function verifiedRow(array $row,array $intake,array $rule,array $original,string $actor):array
    {
        if (($rule['allows_stacking'] ?? null) !== true) {
            throw new \DomainException('UC090 authorized price cannot bypass historical stacking verification.');
        }
        $after=self::cents($row['AFTER_NET_CENTS']??null);
        $before=self::cents($row['BEFORE_NET_CENTS']??null);
        $rawTime=$row['APPROVED_AT']??null;
        $time=self::utc($rawTime);
        $charged=self::utc($intake['snapshot']['charge_at']??null);
        $days=$rule['max_retroactive_days']??null;
        if (($row['REQUEST_ID']??null)!==($intake['request_id']??null)
            || (string)($row['ID_INSC']??'')!==(string)($intake['id_insc']??'')
            || strtolower((string)($row['UUID_PAYMENT']??''))!==($intake['uuid_payment']??null)
            || ($row['INTAKE_SOURCE_HASH']??null)!==($intake['source_fingerprint']??null)
            || (string)($row['DISCOUNT_TYPE']??'')!==(string)($intake['requested_discount_type']??'')
            || ($row['RULE_REF']??null)!==($rule['rule_ref']??null)
            || ($row['RULE_VERSION']??null)!==($rule['rule_version']??null)
            || ($row['ORIGINAL_QUOTE_HASH']??null)!==($original['original_quote_hash']??null)
            || $before!==($original['before_net_cents']??null)
            || $after>=$before || ($row['APPROVED_BY']??null)!==$actor
            || ($row['STATUS']??null)!=='AUTHORIZED'
            || $time<=$charged || $time>new \DateTimeImmutable('now',new \DateTimeZone('UTC'))
            || !is_int($days) || $days<1
            || $time->getTimestamp()-$charged->getTimestamp()>$days*86400) {
            throw new \DomainException('UC090 authorized human price lineage diverges.');
        }
        $decision=[
            'request_id'=>$intake['request_id'],
            'id_insc'=>$intake['id_insc'],
            'uuid_payment'=>$intake['uuid_payment'],
            'intake_source_hash'=>$intake['source_fingerprint'],
            'discount_type'=>$intake['requested_discount_type'],
            'rule_ref'=>$rule['rule_ref'],
            'rule_version'=>$rule['rule_version'],
            'original_quote_hash'=>$original['original_quote_hash'],
            'before_net_cents'=>$before,
            'after_net_cents'=>$after,
            'approved_by'=>$actor,
            'approved_at'=>$time->format('Y-m-d H:i:s'),
            'status'=>'AUTHORIZED',
        ];
        if (!self::sha($row['SNAPSHOT_HASH']??null)
            || !hash_equals($row['SNAPSHOT_HASH'],self::digest($decision))) {
            throw new \DomainException('UC090 frozen human price checksum inconsistent.');
        }
        return ['origin'=>'AUTHORIZED_CASE_PRICE_DECISION']+$decision;
    }

    private function response(array $decision,bool $reused):array
    {
        return [
            'request_id'=>$decision['request_id'],
            'status'=>'PRICE_AUTHORIZED_REVIEW_PENDING',
            'after_net_cents'=>$decision['after_net_cents'],
            'original_quote_hash'=>$decision['original_quote_hash'],
            'rule_ref'=>$decision['rule_ref'],
            'rule_version'=>$decision['rule_version'],
            'price_source_hash'=>self::digest($decision),
            'reused'=>$reused,
            'commercial_grant_recorded'=>false,
            'fiscal_effect_authorized'=>false,
            'financial_effect_authorized'=>false,
        ];
    }

    private static function digest(array $row):string
    {
        $keys=['request_id','id_insc','uuid_payment','intake_source_hash','discount_type',
            'rule_ref','rule_version','original_quote_hash','before_net_cents',
            'after_net_cents','approved_by','approved_at','status'];
        $record=[];
        foreach($keys as $key){
            if(!array_key_exists($key,$row))throw new \DomainException('UC090 price decision hash incomplete.');
            $record[$key]=$row[$key];
        }
        return hash('sha256',json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    }
    private static function cents(mixed $value):int
    {
        $literal=is_int($value)?(string)$value:$value;
        if(!is_string($literal)||preg_match('/^(0|[1-9][0-9]{0,11})$/D',$literal)!==1)
            throw new \DomainException('UC090 human price must be exact integer cents.');
        return (int)$literal;
    }
    private static function sha(mixed $hash):bool
    {
        return is_string($hash)&&preg_match('/^[a-f0-9]{64}$/D',$hash)===1;
    }
    private static function utc(mixed $timestamp):\DateTimeImmutable
    {
        if(!is_string($timestamp)||preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$timestamp)!==1)
            throw new \DomainException('UC090 price approval time invalid.');
        $time=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$timestamp,new \DateTimeZone('UTC'));
        if(!$time||$time->format('Y-m-d H:i:s')!==$timestamp)
            throw new \DomainException('UC090 price approval timestamp malformed.');
        return $time;
    }
    private static function one(\PDO $db,string $sql,array $params):?array
    {
        $stmt=$db->prepare($sql);
        if(!$stmt instanceof \PDOStatement||!$stmt->execute($params))
            throw new \RuntimeException('UC090 price authority query unavailable.');
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||count($rows)>1)throw new \DomainException('UC090 duplicate price authorization.');
        return $rows[0]??null;
    }
    private static function insert(\PDO $db,string $sql,array $params):void
    {
        $stmt=$db->prepare($sql);
        if(!$stmt instanceof \PDOStatement||!$stmt->execute($params)||$stmt->rowCount()!==1)
            throw new \RuntimeException('UC090 price human approval not stored.');
    }
}
