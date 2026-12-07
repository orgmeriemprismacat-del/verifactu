<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/**
 * UC090 identity: reuse UC102/126 verified current principal only.
 * Document-access rights do not themselves grant the right to choose money.
 */
final class LateDiscountPayerIdentity
{
    private function __construct(private array $principal,private array $claims) {}

    public static function fromCampus(\PDO $db,array $claims):self
    {
        $keys=array_keys($claims);sort($keys,SORT_STRING);
        if ($keys!==['identity_binding_id','origin','provider','provider_subject_id']
            || ($claims['provider']??null)!=='MOODLE'
            || !is_string($claims['origin']??null)
            || !is_string($claims['provider_subject_id']??null)
            || !is_string($claims['identity_binding_id']??null)) {
            throw new \DomainException('UC090 authenticated campus identity malformed.');
        }
        $principal=(new ExternalDocumentPrincipalResolver())->resolve($db,
            $claims['provider'],$claims['origin'],$claims['provider_subject_id'],
            $claims['identity_binding_id']);
        return new self($principal,$claims);
    }

    public static function forAdministration(\PDO $db,string $binding):self
    {
        if ($db->inTransaction()) throw new \LogicException('UC090 identity preflight must be independent.');
        if (preg_match('/^[A-Za-z0-9._:-]{1,120}$/D',$binding)!==1) {
            throw new \InvalidArgumentException('UC090 invalid identity binding.');
        }
        $row=LateDiscountPayerContext::one($db,'SELECT IDENTITY_BINDING_ID,PROVIDER,'
            .'PROVIDER_ORIGIN,PROVIDER_SUBJECT_ID FROM fiscal_document_identity_binding '
            .'WHERE IDENTITY_BINDING_ID=? LIMIT 2',[$binding]);
        if ($row===null || ($row['IDENTITY_BINDING_ID']??null)!==$binding) {
            throw new \DomainException('UC090 identity binding unavailable.');
        }
        return self::fromCampus($db,['identity_binding_id'=>$binding,
            'provider'=>$row['PROVIDER'],'origin'=>$row['PROVIDER_ORIGIN'],
            'provider_subject_id'=>$row['PROVIDER_SUBJECT_ID']]);
    }

    /** Lock current identity/revocation through final consent. */
    public function lockCurrent(\PDO $db):array
    {
        LateDiscountPayerContext::transaction($db);
        $r=LateDiscountPayerContext::one($db,
            'SELECT IDENTITY_BINDING_ID,PROVIDER,PROVIDER_ORIGIN,PROVIDER_SUBJECT_ID,'
            .'SUBJECT_TYPE,SUBJECT_ID,VERIFIED_RECIPIENT_NIF,REPRESENTED_ENTITY_ID,'
            .'VERIFIED_REPRESENTED_ENTITY_NIF FROM fiscal_document_identity_binding '
            ."WHERE IDENTITY_BINDING_ID=? AND STATUS='VERIFIED' AND REVOKED_AT IS NULL "
            .'AND VALID_UNTIL>UTC_TIMESTAMP(6) LIMIT 2 FOR UPDATE',[$this->bindingId()]);
        if ($r===null || ($r['IDENTITY_BINDING_ID']??null)!==$this->bindingId()
            || ($r['PROVIDER']??null)!==$this->claims['provider']
            || ($r['PROVIDER_ORIGIN']??null)!==$this->claims['origin']
            || ($r['PROVIDER_SUBJECT_ID']??null)!==$this->claims['provider_subject_id']
            || ($r['SUBJECT_TYPE']??null)!==($this->principal['subject_type']??null)
            || ($r['SUBJECT_ID']??null)!==($this->principal['subject_id']??null)) {
            throw new \DomainException('UC090 responding identity changed, expired or revoked.');
        }
        $entity=$this->principal['subject_type']==='ENTITY_REPRESENTATIVE';
        if ($entity) {
            if (($r['REPRESENTED_ENTITY_ID']??null)!==($this->principal['represented_entity_id']??null)
                || ($r['VERIFIED_REPRESENTED_ENTITY_NIF']??null)!==($this->principal['verified_represented_entity_nif']??null)
                || ($this->principal['representation_verified']??null)!==true
                || ($this->principal['representation_current']??null)!==true) {
                throw new \DomainException('UC090 representative has no live company authority.');
            }
        } elseif ($this->principal['subject_type']!=='PERSON'
            || ($r['VERIFIED_RECIPIENT_NIF']??null)!==($this->principal['verified_recipient_nif']??null)
            || ($r['REPRESENTED_ENTITY_ID']??null)!==null) {
            throw new \DomainException('UC090 natural-person binding changed.');
        }
        return $this->principal;
    }

    /**
     * Strict ownership mapping: a fiscal-doc principal cannot be bound by
     * a staff assertion alone to some unrelated customer's bank receipt.
     * Only verified direct-person or verified represented-company identity
     * IDs/NIFs can match the actual receipt PAYER_TYPE/PAYER_REF fingerprint.
     * Other provider reference namespaces must await an explicit verified map.
     */
    public function assertControlsPayerKey(string $key):void
    {
        if (!preg_match('/^verified-receipt-[a-f0-9]{64}$/D',$key)) {
            throw new \DomainException('UC090 external receipt owner key invalid.');
        }
        $p=$this->principal;
        $kind=match($p['subject_type']??null) {
            'PERSON'=>'PERSON',
            'ENTITY_REPRESENTATIVE'=>'ENTITY',
            default=>throw new \DomainException('UC090 unsupported identity type.'),
        };
        if ($kind==='ENTITY' && (($p['representation_verified']??null)!==true
            || ($p['representation_current']??null)!==true)) {
            throw new \DomainException('UC090 external company representation not verified.');
        }
        $aliases=$kind==='PERSON'
            ? [$p['subject_id']??null,$p['verified_recipient_nif']??null]
            : [$p['represented_entity_id']??null,$p['verified_represented_entity_nif']??null];
        foreach ($aliases as $ref) {
            if (is_string($ref) && $ref!=='' && strlen($ref)<=120
                && hash_equals($key,'verified-receipt-'.hash('sha256',$kind.'|'.$ref))) {
                return;
            }
        }
        throw new \DomainException('UC090 respondent does not match verified bank receipt payer.');
    }

    public function bindingId():string {return $this->claims['identity_binding_id'];}
    public function actorId():string
    {
        return 'UC090.PAYER.'.hash('sha256',LateDiscountPayerContext::json($this->claims));
    }
    public function fingerprint():string
    {
        $a=$this->principal;$b=$this->claims;ksort($a,SORT_STRING);ksort($b,SORT_STRING);
        return hash('sha256',LateDiscountPayerContext::json(['principal'=>$a,'claims'=>$b]));
    }
    public function claims():array{return $this->claims;}
}
