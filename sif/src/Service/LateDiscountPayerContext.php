<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Immutable customer-choice reconstruction after fiscal correction. No browser source. */
final class LateDiscountPayerContext
{
    public function record(\PDO $db,array $verified):array
    {
        self::transaction($db);
        $source=$verified['reconstruction_context']??null;
        if (($verified['status']??null)!=='POST_FISCAL_RECONCILED'
            || ($verified['reconciliation_complete']??null)!==true
            || ($verified['payer_ownership_verified']??null)!==true
            || ($verified['financial_effect_authorized']??null)!==false
            || !is_array($source)) {
            throw new \DomainException('UC090 requires verified locked post-fiscal case.');
        }
        $p=['version'=>'UC090_PAYER_CONTEXT_V1','case_id'=>$verified['case_id']??null,
            'id_insc'=>$verified['id_insc']??null,'source_ref'=>$verified['source_ref']??null,
            'source_fingerprint'=>$verified['source_fingerprint']??null,
            'payer_party_key'=>$verified['payer_party_key']??null,
            'amount_cents'=>$verified['available_surplus_cents']??null,
            'intake_request_id'=>$source['intake_request_id']??null,
            'invoice_uuid'=>$source['invoice_uuid']??null,
            'classification_event_uuid'=>$source['classification_event_uuid']??null,
            'correction'=>$source['correction']??null,
            'source_environment'=>$source['source_environment']??null];
        self::validate($p);
        $choice=self::one($db,'SELECT CASE_ID,SOURCE_REF,PAYER_PARTY_KEY,SOURCE_FINGERPRINT,'
            .'AVAILABLE_SURPLUS_CENTS,STATUS FROM uc090_late_discount_choice WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$p['case_id']]);
        self::boundChoice($p,$choice);
        $json=self::json($p); $hash=hash('sha256',$json);
        $row=self::one($db,'SELECT CASE_ID,ID_INSC,CONTEXT_JSON,CONTEXT_HASH FROM uc090_payer_context '
            .'WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$p['case_id']]);
        if ($row!==null) {
            if (($row['CONTEXT_HASH']??null)!==$hash || $this->decode($row)!==$p) {
                throw new \DomainException('UC090 frozen payer context replay differs.');
            }
            return $p;
        }
        if ($choice['STATUS']!=='AWAITING_CHOICE') {
            throw new \DomainException('UC090 missing context cannot be backfilled after customer consent.');
        }
        self::write($db,'INSERT INTO uc090_payer_context '
            .'(CASE_ID,ID_INSC,CONTEXT_JSON,CONTEXT_HASH) VALUES (?,?,?,?)',
            [$p['case_id'],$p['id_insc'],$json,$hash]);
        return $p;
    }
    public function locate(\PDO $db,string $case):array
    {
        self::token($case,100);
        $row=self::one($db,'SELECT CASE_ID,ID_INSC,CONTEXT_JSON,CONTEXT_HASH FROM uc090_payer_context '
            .'WHERE CASE_ID=? LIMIT 2',[$case]);
        if ($row===null) throw new \DomainException('UC090 customer case unavailable.');
        return $this->decode($row);
    }
    public function locked(\PDO $db,string $case):array
    {
        self::transaction($db);self::token($case,100);
        $row=self::one($db,'SELECT CASE_ID,ID_INSC,CONTEXT_JSON,CONTEXT_HASH FROM uc090_payer_context '
            .'WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
        if ($row===null) throw new \DomainException('UC090 customer case unavailable.');
        return $this->decode($row);
    }
    public static function command(array $p):array
    {
        self::validate($p);
        return ['action'=>'status','approval_id'=>$p['case_id'],
            'intake_request_id'=>$p['intake_request_id'],'invoice_uuid'=>$p['invoice_uuid'],
            'classification_event_uuid'=>$p['classification_event_uuid'],'correction'=>$p['correction']];
    }
    public static function boundChoice(array $p,?array $choice):void
    {
        if ($choice===null || ($choice['CASE_ID']??null)!==$p['case_id']
            || ($choice['SOURCE_REF']??null)!==$p['source_ref']
            || ($choice['PAYER_PARTY_KEY']??null)!==$p['payer_party_key']
            || ($choice['SOURCE_FINGERPRINT']??null)!==$p['source_fingerprint']
            || (string)($choice['AVAILABLE_SURPLUS_CENTS']??'')!==(string)$p['amount_cents']
            || !in_array($choice['STATUS']??null,['AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT'],true)) {
            throw new \DomainException('UC090 payer context differs from canonical choice.');
        }
    }
    private function decode(array $r):array
    {
        $json=$r['CONTEXT_JSON']??null;$hash=$r['CONTEXT_HASH']??null;
        if (!is_string($json) || strlen($json)>65536 || !self::sha($hash)
            || !hash_equals($hash,hash('sha256',$json))) {
            throw new \DomainException('UC090 payer context hash invalid.');
        }
        $p=json_decode($json,true,24,JSON_THROW_ON_ERROR);
        if (!is_array($p)) throw new \DomainException('UC090 payer context JSON invalid.');
        self::validate($p);
        if (($r['CASE_ID']??null)!==$p['case_id']
            || (string)($r['ID_INSC']??'')!==(string)$p['id_insc']) {
            throw new \DomainException('UC090 payer context identifier mismatch.');
        }
        return $p;
    }
    private static function validate(array $p):void
    {
        if (($p['version']??null)!=='UC090_PAYER_CONTEXT_V1'
            || !is_int($p['id_insc']??null) || $p['id_insc']<1
            || !is_int($p['amount_cents']??null) || $p['amount_cents']<1
            || $p['amount_cents']>99999999999 || !self::sha($p['source_fingerprint']??null)
            || !is_array($p['correction']??null) || $p['correction']===[]
            || array_is_list($p['correction'])
            || ($p['source_environment']??null)!=='DEVELOPMENT') {
            throw new \DomainException('UC090 payer scope is not a frozen DEV source.');
        }
        foreach (['case_id'=>100,'source_ref'=>120,'payer_party_key'=>100] as $k=>$max) {
            if (!is_string($p[$k]??null)) throw new \DomainException('UC090 payer source identifier absent.');
            self::token($p[$k],$max);
        }
        foreach (['intake_request_id','invoice_uuid','classification_event_uuid'] as $k) self::uuid($p[$k]??null);
    }
    public static function one(\PDO $db,string $sql,array $params):?array
    {
        $q=$db->prepare($sql);
        if (!$q instanceof \PDOStatement || !$q->execute($params)) {
            throw new \RuntimeException('UC090 protected read failed.');
        }
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>1) {
            throw new \DomainException('UC090 private source ambiguous.');
        }
        return $rows[0]??null;
    }
    public static function write(\PDO $db,string $sql,array $params):void
    {
        $q=$db->prepare($sql);
        if (!$q instanceof \PDOStatement || !$q->execute($params) || $q->rowCount()!==1) {
            throw new \RuntimeException('UC090 protected write unconfirmed.');
        }
    }
    public static function transaction(\PDO $db):void
    {
        if (!$db->inTransaction()) throw new \LogicException('UC090 private state requires SIF transaction.');
    }
    public static function json(array $p):string
    {
        $j=json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        if (strlen($j)>65536) throw new \DomainException('UC090 private document exceeds limit.');
        return $j;
    }
    public static function token(string $s,int $max=120):void
    {
        if (preg_match('/^[A-Za-z0-9._:-]{8,'.$max.'}$/D',$s)!==1) {
            throw new \InvalidArgumentException('UC090 invalid source token.');
        }
    }
    public static function uuid(mixed $v):string
    {
        if (!is_string($v) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$v)!==1) {
            throw new \InvalidArgumentException('UC090 canonical UUIDv4 required.');
        }
        return $v;
    }
    public static function sha(mixed $v):bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }
}
