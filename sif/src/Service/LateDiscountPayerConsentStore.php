<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Confidential consent record from an authenticated payer, never staff confirmation. */
final class LateDiscountPayerConsentStore
{
    public const TERMS_VERSION='UC090_PAYER_CHOICE_V1';
    public const TERMS='Escullo expressament el destí de l’import a favor indicat. La devolució s’ha de fer al pagador original per una via verificada; el saldo queda a favor del titular legítim per a una compra posterior. Aquesta elecció no acredita que ja s’hagin retornat els diners ni que ja s’hagi creat el saldo.';

    public function __construct(private DiscountEvidencePrivateStorage $storage) {}

    public function record(\PDO $db,array $context,LateDiscountPayerIdentity $identity,
        array $mandate,string $request,string $choice,string $transportRequest):array
    {
        LateDiscountPayerContext::transaction($db);
        LateDiscountPayerContext::uuid($request);
        LateDiscountPayerContext::uuid($transportRequest);
        self::option($choice);
        if (($mandate['IDENTITY_BINDING_ID']??null)!==$identity->bindingId()
            || ($mandate['IDENTITY_HASH']??null)!==$identity->fingerprint()
            || ($mandate['STATUS']??null)!=='ACTIVE'
            || ($mandate['REVOKED_AT']??null)!==null) {
            throw new \DomainException('UC090 consent cannot be claimed by a different principal.');
        }
        $identity->assertControlsPayerKey($context['payer_party_key']);
        LateDiscountPayerAuthority::assertBinding($mandate,$context);
        $stored=$this->row($db,$context['case_id']);
        if ($stored!==null) return $this->proof($db,$context,$identity,$request,$choice);
        $clock=LateDiscountPayerContext::one($db,'SELECT UTC_TIMESTAMP(6) AS NOW_UTC',[]);
        $now=$clock['NOW_UTC']??null;
        self::date($now);
        if (strcmp($now,(string)$mandate['AUTHORIZED_AT'])<0
            || strcmp($now,(string)$mandate['EXPIRES_AT'])>=0) {
            throw new \DomainException('UC090 mandate expired before the private choice.');
        }
        $e=[
            'version'=>'UC090_PRIVATE_CONSENT_V1','case_id'=>$context['case_id'],
            'request_id'=>$request,'actor_id'=>$identity->actorId(),
            'identity_binding_id'=>$identity->bindingId(),
            'identity_hash'=>$identity->fingerprint(),
            'payer_party_key'=>$context['payer_party_key'],
            'choice'=>$choice,'source_fingerprint'=>$context['source_fingerprint'],
            'available_surplus_cents'=>$context['amount_cents'],'currency'=>'EUR',
            'terms_version'=>self::TERMS_VERSION,'terms_hash'=>hash('sha256',self::TERMS),
            'mandate_id'=>$mandate['MANDATE_ID'],
            'mandate_hash'=>$mandate['SNAPSHOT_HASH'],
            'authenticated_transport_request_id'=>$transportRequest,'captured_at'=>$now,
        ];
        $json=LateDiscountPayerContext::json($e);
        if (strlen($json)>16384) throw new \DomainException('UC090 private consent exceeds retention limit.');
        $hash=hash('sha256',$json);
        LateDiscountPayerContext::write($db,
            'INSERT INTO uc090_payer_consent '
            .'(CASE_ID,REQUEST_ID,MANDATE_ID,IDENTITY_BINDING_ID,ACTOR_ID,CHOICE_OPTION,'
            .'SOURCE_FINGERPRINT,AMOUNT_CENTS,TERMS_VERSION,EVIDENCE_JSON,EVIDENCE_HASH) '
            .'VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$context['case_id'],$request,$mandate['MANDATE_ID'],$identity->bindingId(),
             $identity->actorId(),$choice,$context['source_fingerprint'],
             $context['amount_cents'],self::TERMS_VERSION,$json,$hash]);
        return $this->proof($db,$context,$identity,$request,$choice);
    }

    /** Strict replay uses original private bytes and authentic principal binding. */
    public function proof(\PDO $db,array $context,LateDiscountPayerIdentity $identity,
        string $request,string $choice):array
    {
        LateDiscountPayerContext::transaction($db);
        LateDiscountPayerContext::uuid($request);self::option($choice);
        $identity->assertControlsPayerKey($context['payer_party_key']);
        $r=$this->row($db,$context['case_id']);
        if ($r===null || ($r['REQUEST_ID']??null)!==$request
            || ($r['IDENTITY_BINDING_ID']??null)!==$identity->bindingId()
            || ($r['ACTOR_ID']??null)!==$identity->actorId()
            || ($r['CHOICE_OPTION']??null)!==$choice
            || ($r['SOURCE_FINGERPRINT']??null)!==$context['source_fingerprint']
            || (string)($r['AMOUNT_CENTS']??'')!==(string)$context['amount_cents']
            || ($r['TERMS_VERSION']??null)!==self::TERMS_VERSION
            || !is_string($r['EVIDENCE_JSON']??null) || strlen($r['EVIDENCE_JSON'])>16384
            || !LateDiscountPayerContext::sha($r['EVIDENCE_HASH']??null)
            || !hash_equals($r['EVIDENCE_HASH'],hash('sha256',$r['EVIDENCE_JSON']))) {
            throw new \DomainException('UC090 private consent replay changed.');
        }
        $e=json_decode($r['EVIDENCE_JSON'],true,16,JSON_THROW_ON_ERROR);
        $expected=['version'=>'UC090_PRIVATE_CONSENT_V1','case_id'=>$context['case_id'],
            'request_id'=>$request,'actor_id'=>$identity->actorId(),
            'identity_binding_id'=>$identity->bindingId(),
            'identity_hash'=>$identity->fingerprint(),
            'payer_party_key'=>$context['payer_party_key'],'choice'=>$choice,
            'source_fingerprint'=>$context['source_fingerprint'],
            'available_surplus_cents'=>$context['amount_cents'],'currency'=>'EUR',
            'terms_version'=>self::TERMS_VERSION,'terms_hash'=>hash('sha256',self::TERMS)];
        if (!is_array($e)) throw new \DomainException('UC090 consent proof malformed.');
        foreach($expected as $key=>$value) {
            if (($e[$key]??null)!==$value) {
                throw new \DomainException('UC090 consent evidence does not match authenticated choice.');
            }
        }
        LateDiscountPayerContext::uuid($e['authenticated_transport_request_id']??null);
        self::date($e['captured_at']??null);
        $mandate=LateDiscountPayerContext::one($db,
            'SELECT * FROM uc090_payer_mandate WHERE MANDATE_ID=? LIMIT 2 FOR UPDATE',[$r['MANDATE_ID']]);
        if ($mandate===null || ($e['mandate_id']??null)!==$r['MANDATE_ID']
            || ($e['mandate_hash']??null)!==($mandate['SNAPSHOT_HASH']??null)
            || ($mandate['IDENTITY_HASH']??null)!==$identity->fingerprint()
            || strcmp($e['captured_at'],(string)$mandate['AUTHORIZED_AT'])<0
            || strcmp($e['captured_at'],(string)$mandate['EXPIRES_AT'])>=0) {
            throw new \DomainException('UC090 original mandate was not valid at consent time.');
        }
        LateDiscountPayerAuthority::assertBinding($mandate,$context);
        $this->storage->verifyPrivate($mandate['EVIDENCE_REF'],$mandate['EVIDENCE_HASH'],
            (int)$mandate['EVIDENCE_SIZE']);
        return ['verified'=>true,'case_id'=>$context['case_id'],'request_id'=>$request,
            'actor_id'=>$identity->actorId(),'payer_party_key'=>$context['payer_party_key'],
            'choice'=>$choice,'source_fingerprint'=>$context['source_fingerprint'],
            'available_surplus_cents'=>$context['amount_cents'],
            'evidence_ref'=>'uc090-consent/'.$request,'evidence_hash'=>$r['EVIDENCE_HASH']];
    }
    public function row(\PDO $db,string $case):?array
    {
        LateDiscountPayerContext::transaction($db);
        return LateDiscountPayerContext::one($db,
            'SELECT * FROM uc090_payer_consent WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
    }
    private static function option(string $choice):void
    {
        if (!in_array($choice,['REFUND','CREDIT_BALANCE'],true)) {
            throw new \InvalidArgumentException('UC090 requires an explicit supported payer choice.');
        }
    }
    private static function date(mixed $time):void
    {
        if (!is_string($time)
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}$/D',$time)!==1) {
            throw new \DomainException('UC090 consent timestamp invalid.');
        }
        $t=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u',$time,new \DateTimeZone('UTC'));
        if (!$t || $t->format('Y-m-d H:i:s.u')!==$time) {
            throw new \DomainException('UC090 impossible consent timestamp.');
        }
    }
}
