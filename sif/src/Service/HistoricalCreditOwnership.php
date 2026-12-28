<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** Independent, signed legacy credit attribution for Consulta alumne ONLY.
 * No UC029 case, refund, compensation or new right is created by this reader. */
final class HistoricalCreditOwnership
{
    public const SCHEMA='HISTORICAL_CREDIT_OWNER_V1';
    public const DOMAIN="FAC044\0HISTORICAL_CREDIT_OWNER\0";

    /** Native producer and exact immutable money graph, not the current
     * available balance. Applications/refunds are still rechecked live by
     * inspectHistoricalCredit before this scope can be used. */
    public static function coverage(array $credit,array $graph):array
    {
        $uuid=$credit['UUID_CREDIT']??null;
        $type=$credit['SOURCE_TYPE']??null;
        $prefix=match($type){'COURSE_CHANGE'=>'UC071|','CANCELLATION'=>'CANCELLATION|',default=>null};
        if(!CourseReceiptOwnershipJournal::uuid($uuid)||$prefix===null||($credit['HOLDER_TYPE']??null)!=='BILLING_PARTY'
            ||!CourseReceiptOwnershipJournal::sha($graph['binding_hashes'][$prefix.'credit:'.$uuid]??null)
            ||($graph['historical_only']??null)!==true||!isset($graph['credits'][$uuid])
            ||!is_array($graph['original_receipts']??null)||$graph['original_receipts']===[])
            throw new \DomainException('REVIEW: unsupported legacy credit origin');
        $receipts=$graph['original_receipts'];sort($receipts,SORT_STRING);
        foreach($receipts as $pay)if(!CourseReceiptOwnershipJournal::uuid($pay)
            ||($graph['payments'][$pay]['TIPUS_MOVIMENT']??null)!=='CHARGE'
            ||($graph['payments'][$pay]['ESTAT']??null)!=='CONFIRMED')
                throw new \DomainException('REVIEW: unconfirmed historical credit receipt');
        if(count(array_unique($receipts))!==count($receipts))throw new \DomainException('REVIEW: duplicate legacy receipt');
        $creditFacts=[];$paymentFacts=[];
        foreach($graph['credits'] as $id=>$entry){
            $c=$entry['credit'];
            $creditFacts[$id]=array_intersect_key($c,array_flip(['UUID_CREDIT','IDEMPOTENCY_KEY','HOLDER_TYPE','HOLDER_ID',
                'HOLDER_NOM_RAO','HOLDER_NIF_CIF','IMPORT_ORIGINAL','SOURCE_TYPE','SOURCE_ID','UUID_FACTURA_ORIGEN','UUID_FACTURA_RECTIFICATIVA']));
        }
        foreach($graph['movements'] as $movement){
            $pay=$movement['UUID_PAYMENT']??null;
            if($pay!==null&&$pay!==''){
                $p=$graph['payments'][$pay]??null;
                if(!is_array($p))throw new \DomainException('REVIEW: missing legacy payment identity');
                $paymentFacts[$pay]=array_intersect_key($p,array_flip(['UUID_PAYMENT','TIPUS_MOVIMENT','ESTAT','METODE','SOURCE_CHANNEL',
                    'DS_ORDER','IDPAG','IMPORT','DATA_MOVIMENT','BANK_NAME','REFERENCIA_BANCARIA','PROVIDER_REF','IDEMPOTENCY_KEY']));
            }
        }
        foreach($receipts as $pay)if(!isset($paymentFacts[$pay]))throw new \DomainException('REVIEW: missing credit backing receipt');
        $canonical=RefundRegistrationEvidenceVerifier::canonicalJson([
            'credits'=>$creditFacts,'payments'=>$paymentFacts,'movements'=>$graph['movements'],
            'provenance'=>$graph['provenance'],'bindings'=>$graph['binding_hashes']]);
        return ['schema'=>self::SCHEMA,'uuid_credit'=>$uuid,'source_type'=>$type,
            'source_invoice'=>$credit['UUID_FACTURA_ORIGEN'],'original_cents'=>TransitionalCourseTerms::cents($credit['IMPORT_ORIGINAL']),
            'original_receipts'=>$receipts,'graph_sha256'=>hash('sha256',$canonical)];
    }

    public static function signingMessage(array $payload):string
    {return self::DOMAIN.RefundRegistrationEvidenceVerifier::canonicalJson($payload);}

    /** The existing independent attestor public-key policy, with a different
     * cryptographic domain (a refund signature is not a credit signature). */
    public static function attest(array $coverage,array $record,string $source,string $now,array $config):array
    {
        $keys=['schema','uuid_credit','coverage_sha256','environment','key_id','provider','method','status','owner_type','owner_ref',
            'ownership_basis','ownership_evidence_ref','consent_evidence_ref','source_evidence_sha256','verified_by','verified_at','valid_until','signature'];
        if(count($record)!==count($keys)||array_diff($keys,array_keys($record))!==[]
            ||($coverage['schema']??null)!==self::SCHEMA||$record['schema']!==self::SCHEMA
            ||$record['uuid_credit']!==$coverage['uuid_credit']||$record['environment']!=='development'
            ||$record['coverage_sha256']!==hash('sha256',RefundRegistrationEvidenceVerifier::canonicalJson($coverage))
            ||!self::reference($record['key_id'])||!self::reference($record['provider'])||!self::reference($record['method'])
            ||$record['status']!=='APPROVED'||!in_array($record['owner_type'],['PERSON','ENTITY'],true)
            ||!self::reference($record['owner_ref'])||strlen($record['owner_ref'])>120
            ||!in_array($record['ownership_basis'],['DIRECT','THIRD_PARTY','ASSIGNMENT'],true)
            ||!self::reference($record['ownership_evidence_ref'])
            ||($record['ownership_basis']!=='DIRECT'&&!self::reference($record['consent_evidence_ref']))
            ||($record['consent_evidence_ref']!==null&&!self::reference($record['consent_evidence_ref']))
            ||$source===''||$record['source_evidence_sha256']!==hash('sha256',$source)
            ||!CourseReceiptOwnershipJournal::actor($record['verified_by'])
            ||!CourseReceiptOwnershipJournal::date($record['verified_at'])||!CourseReceiptOwnershipJournal::date($record['valid_until'])
            ||!CourseReceiptOwnershipJournal::date($now)||$record['verified_at']>$now||$record['valid_until']<=$now)
            throw new \DomainException('REVIEW: historical credit approval does not cover this scope');
        $policy=['version'=>RefundRegistrationEvidenceVerifier::VERSION,
            'key_id'=>$record['key_id'],'environment'=>$record['environment'],'provider'=>$record['provider'],'method'=>$record['method']];
        $key=(new RefundRegistrationEvidenceVerifier($config))->authorizedPublicKey($policy);
        $signature=is_string($record['signature'])?base64_decode($record['signature'],true):false;
        $payload=$record;unset($payload['signature']);
        if(!function_exists('sodium_crypto_sign_verify_detached')||$signature===false||strlen($signature)!==64
            ||!sodium_crypto_sign_verify_detached($signature,self::signingMessage($payload),$key))
            throw new \DomainException('REVIEW: historical credit signature invalid');
        return ['owner_key'=>hash('sha256',$record['owner_type'].'|'.$record['owner_ref']),
            'basis'=>$record['ownership_basis'],'approval_hash'=>hash('sha256',RefundRegistrationEvidenceVerifier::canonicalJson($record))];
    }

    private static function reference(mixed $value):bool
    {return is_string($value)&&trim($value)===$value&&$value!==''&&strlen($value)<=160&&!preg_match('/[\x00-\x1f\x7f]/',$value);}

    public static function read(PDO $sif,array $credit,array $graph,array $config):?array
    {
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($sif);
        if(!ManualLinkedRuntime::fenceEnabled())return null;
        if(($credit['HOLDER_TYPE']??null)!=='BILLING_PARTY')return null;
        $coverage=self::coverage($credit,$graph);
        $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__,2).'/private/accounting-owners');
        $path=$directory.'/'.$coverage['uuid_credit'].'.credit';
        try{
            $raw=RefundRegistrationEvidenceSource::readPrivateFile($path.'.json',131072);
            $source=RefundRegistrationEvidenceSource::readPrivateFile($path.'.source',4194304);
            $record=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
            if(!is_array($record))return null;
            $proof=self::attest($coverage,$record,$source,CourseReceiptOwnershipJournal::clock($sif),$config);
            // The producer adapter accepts the claim only AFTER signature verification.
            $claim=array_intersect_key($record,array_flip(['uuid_credit','owner_type','owner_ref','ownership_basis','ownership_evidence_ref','consent_evidence_ref']));
            $binding=match($coverage['source_type']){
                'COURSE_CHANGE'=>(new RefundRegistrationCourseChangeBinding($sif))->resolveCredit($credit,$claim),
                'CANCELLATION'=>(new RefundRegistrationCancellationBinding($sif))->resolveCredit($credit,$claim)
            };
            if($binding['owner_type']!==$record['owner_type']||$binding['owner_ref']!==$record['owner_ref']
                ||$binding['source_invoice']!==$coverage['source_invoice']
                ||RefundRegistrationEvidenceSource::readPrivateFile($path.'.json',131072)!==$raw
                ||RefundRegistrationEvidenceSource::readPrivateFile($path.'.source',4194304)!==$source
                ||CourseReceiptOwnershipJournal::clock($sif)>=$record['valid_until'])return null;
            return $proof;
        }catch(\Prisma\Sif\Exception\SifException|\DomainException|\JsonException $e){return null;}
    }
}
