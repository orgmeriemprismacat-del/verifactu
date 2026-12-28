<?php
declare(strict_types=1);

namespace Prisma\ExternalAttestor;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier as Verifier;
use Prisma\Sif\Service\RefundRegistrationSourceResolver as Resolver;

/** An independent attestor's representation of one already settled receipt.
 * Input is a reviewed manifest, NOT an instruction to execute a transfer.
 * Never looks up or guesses owners, lot IDs, case IDs, application IDs,
 * settled status, evidence references or refund/provider identity. */
final class ReviewedRefundEvidence
{
    public const REVIEW_VERSION='UC028-REVIEWED-REFUND-v1';

    private static function require(bool $valid):void
    {
        if(!$valid)throw SifException::validation('Incomplete or ambiguous reviewed refund selector manifest');
    }

    private static function keys(array $value,array $keys):void
    {
        $actual=array_keys($value);sort($actual);sort($keys);
        self::require($actual===$keys);
    }

    /** Build the exact unsigned UC028 payload for external review/signing. */
    public static function build(array $manifest,string $source):array
    {
        self::keys($manifest,['review_version','receipt','parts']);
        self::require($manifest['review_version']===self::REVIEW_VERSION&&is_array($manifest['receipt'])
            &&is_array($manifest['parts'])&&array_is_list($manifest['parts'])&&count($manifest['parts'])>=1&&count($manifest['parts'])<=50);
        $receipt=$manifest['receipt'];
        $keys=['version','key_id','environment','external_refund_id','provider','method','reference','bank','status',
            'amount','currency','settled_at','source_evidence_sha256','verified_by','verified_at','beneficiary','notification'];
        if(($receipt['method']??null)==='REDSYS')$keys[]='redsys_origin';
        self::keys($receipt,$keys);
        self::require(($receipt['environment']??null)==='development'
            &&in_array($receipt['method'],['TRANSFERENCIA','REDSYS'],true));
        $parts=[];
        foreach($manifest['parts'] as $entry){
            self::require(is_array($entry)&&is_array($entry['allocation']??null));
            $part=$entry['allocation'];$kind=$entry['kind']??null;
            self::require(in_array($kind,['MEMBER','NATIVE','FREE','USOC'],true));
            // An allocation and its selectors are one reviewed record. No
            // positional join to a different file, overwriting or fallback.
            $baseKeys=['uuid_factura','source_enrollment_id','amount','origin_payment_uuids','owner_type','owner_ref',
                'ownership_basis','ownership_evidence_ref','consent_evidence_ref','uuid_credit'];
            if(array_key_exists('credit_ownership_bindings',$part))$baseKeys[]='credit_ownership_bindings';
            self::keys($part,$baseKeys);
            self::require($part['uuid_credit']===null);
            $entryKeys=['kind','allocation'];
            $indirect=array_key_exists('credit_ownership_bindings',$part);
            if($kind==='MEMBER'){
                $entryKeys[]='pending_refund_reservations';
                $part['pending_refund_reservations']=$entry['pending_refund_reservations']??null;
            }elseif($kind==='USOC'){
                $part['usoc_entity_account']=true;
            }else{
                $entryKeys[]='uc004_entity_line';
                $part['uc004_entity_line']=$entry['uc004_entity_line']??null;
                self::require($indirect===($kind==='FREE'));
            }
            if($indirect&&in_array($kind,['FREE','USOC'],true)){
                $entryKeys[]='uuid_application';
                $part['uuid_application']=$entry['uuid_application']??null;
            }
            self::keys($entry,$entryKeys);
            self::require(Resolver::kind($part)===$kind);
            $parts[]=$part;
        }
        $payload=$receipt+['allocations'=>$parts];
        self::assertNewEmission($payload,$source);
        return $payload;
    }

    /** New emissions cannot use legacy implicit single-case/application
     * selection. Historical signed documents remain readable by PAY. */
    private static function assertNewEmission(array $payload,string $source):void
    {
        Verifier::validatePayload($payload,$source);
        self::require($payload['environment']==='development'
            &&in_array($payload['method'],['TRANSFERENCIA','REDSYS'],true)
            &&(($payload['method']==='REDSYS')===array_key_exists('redsys_origin',$payload)));
        foreach($payload['allocations'] as $part){
            $kind=Resolver::kind($part);
            self::require($part['uuid_credit']===null);
            if($kind==='MEMBER')self::require(array_key_exists('pending_refund_reservations',$part));
            elseif(isset($part['credit_ownership_bindings']))self::require(isset($part['uuid_application']));
        }
        (new Resolver())->receiptPlan($payload);
        // Full envelope size including the detached Ed25519 signature.
        self::require(strlen(Verifier::canonicalJson($payload+['signature'=>str_repeat('A',88)])) + 1 <= 131072);
    }

    /** A local signer's key file is never accepted on the PAY side. */
    public static function sign(array $payload,string $source,Verifier $verifier,string &$secret):array
    {
        self::assertNewEmission($payload,$source);
        if(!function_exists('sodium_crypto_sign_detached'))throw SifException::unavailable('Independent Ed25519 signing requires Sodium');
        self::require(strlen($secret)===SODIUM_CRYPTO_SIGN_SECRETKEYBYTES
            &&hash_equals($verifier->authorizedPublicKey($payload),sodium_crypto_sign_publickey_from_secretkey($secret)));
        $signature=sodium_crypto_sign_detached(Verifier::signingMessage($payload),$secret);
        return self::attach($payload,$source,$verifier,base64_encode($signature));
    }

    /** Attach a signature from a different authorized signer/HSM. Only a
     * signature over these exact canonical bytes and the pinned public key
     * passes the same cryptographic verifier used by the PAY import. */
    public static function attach(array $payload,string $source,Verifier $verifier,string $signature):array
    {
        self::assertNewEmission($payload,$source);
        self::require(!array_key_exists('signature',$payload));
        $raw=base64_decode($signature,true);
        self::require($raw!==false&&strlen($raw)===64&&base64_encode($raw)===$signature);
        $document=$payload+['signature'=>$signature];
        $verified=$verifier->verify($document,$source);
        return ['document'=>$document,'evidence_id'=>$verified['evidence_id']];
    }
}
