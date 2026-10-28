<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Live, case-specific payer mandate and independently verified private proof. */
final class LateDiscountPayerAuthority
{
    public function __construct(private LateDiscountPayerIdentity $identity,
        private DiscountEvidencePrivateStorage $storage) {}
    public function identity():LateDiscountPayerIdentity{return $this->identity;}

    public function assertCase(\PDO $db,string $case,array $intake):void
    {
        $context=(new LateDiscountPayerContext())->locked($db,$case);
        if (($intake['request_id']??null)!==$context['intake_request_id']
            || ($intake['id_insc']??null)!==$context['id_insc']) {
            throw new \DomainException('UC090 payer mandate belongs to another intake.');
        }
        $this->current($db,$context);
    }
    /** Caller already holds enrollment mutex and SIF transaction. */
    public function current(\PDO $db,array $context):array
    {
        LateDiscountPayerContext::transaction($db);
        $this->identity->lockCurrent($db);
        $this->identity->assertControlsPayerKey($context['payer_party_key']);
        $row=LateDiscountPayerContext::one($db,
            "SELECT * FROM uc090_payer_mandate WHERE CASE_ID=? AND IDENTITY_BINDING_ID=? "
            ."AND STATUS='ACTIVE' AND REVOKED_AT IS NULL AND EXPIRES_AT>UTC_TIMESTAMP(6) "
            .'LIMIT 2 FOR UPDATE',[$context['case_id'],$this->identity->bindingId()]);
        if ($row===null || ($row['IDENTITY_HASH']??null)!==$this->identity->fingerprint()) {
            throw new \DomainException('UC090 payer mandate is not current for this principal.');
        }
        self::assertBinding($row,$context);
        $this->storage->verifyPrivate($row['EVIDENCE_REF'],$row['EVIDENCE_HASH'],(int)$row['EVIDENCE_SIZE']);
        return $row;
    }

    public static function assertBinding(array $row,array $context):void
    {
        if (($row['CASE_ID']??null)!==$context['case_id']
            || ($row['PAYER_PARTY_KEY']??null)!==$context['payer_party_key']
            || ($row['SOURCE_FINGERPRINT']??null)!==$context['source_fingerprint']
            || (string)($row['AVAILABLE_SURPLUS_CENTS']??'')!==(string)$context['amount_cents']
            || !LateDiscountPayerContext::sha($row['SNAPSHOT_HASH']??null)
            || !hash_equals($row['SNAPSHOT_HASH'],self::snapshotHash($row))) {
            throw new \DomainException('UC090 payer mandate frozen amount/owner differs.');
        }
        $email=$row['RECIPIENT_EMAIL']??null;
        if (!is_string($email) || $email!==self::email($email)
            || ($row['RECIPIENT_HASH']??null)!==hash('sha256',$email)
            || !LateDiscountPayerContext::sha($row['IDENTITY_HASH']??null)
            || !LateDiscountPayerContext::sha($row['EVIDENCE_HASH']??null)
            || !is_string($row['EVIDENCE_REF']??null)
            || preg_match('/^discount-evidence\/[a-f0-9-]{36}\.bin$/D',$row['EVIDENCE_REF'])!==1
            || !ctype_digit((string)($row['EVIDENCE_SIZE']??''))
            || (int)$row['EVIDENCE_SIZE']<1 || (int)$row['EVIDENCE_SIZE']>2097152) {
            throw new \DomainException('UC090 verified payer private proof/contact invalid.');
        }
    }
    public static function snapshotHash(array $row):string
    {
        $p=[];
        foreach (['MANDATE_ID','CASE_ID','IDENTITY_BINDING_ID','IDENTITY_HASH','PAYER_PARTY_KEY',
            'SOURCE_FINGERPRINT','AVAILABLE_SURPLUS_CENTS','RECIPIENT_EMAIL','RECIPIENT_HASH',
            'EVIDENCE_REF','EVIDENCE_HASH','EVIDENCE_SIZE','REVIEWED_BY','REVIEW_STATEMENT',
            'TTL_SECONDS','AUTHORIZED_AT','EXPIRES_AT'] as $field) {
            if (!is_string($row[$field]??null) && !is_int($row[$field]??null)) {
                throw new \DomainException('UC090 immutable payer mandate is incomplete.');
            }
            $p[$field]=(string)$row[$field];
        }
        return hash('sha256',LateDiscountPayerContext::json($p));
    }
    public static function email(string $email):string
    {
        $email=strtolower(trim($email));
        if (strlen($email)>254 || preg_match('/[\x00-\x20\x7f]/D',$email)
            || filter_var($email,FILTER_VALIDATE_EMAIL)===false) {
            throw new \InvalidArgumentException('UC090 verified payer email malformed.');
        }
        return $email;
    }
}
