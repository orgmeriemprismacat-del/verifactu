<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/** Recover a missing coordinator only from the already approved WEB origin. */
final class NoviceSecretaryJasomPreparation
{
    public function __construct(private UuidGenerator $uuids) {}

    public function prepare(\PDO $sif,\PDO $web,int $id,int $idpag):array
    {
        if($sif->inTransaction()||$web->inTransaction()||$id<1||$idpag<1)
            throw SifException::conflict('UC111_JASOM_STAGE_CONTEXT_INVALID');
        self::loadCanonicalSources();
        $fingerprint=hash('sha256','uc111:stage-intent:v1|'.$id.'|'.$idpag);
        if(!$web->beginTransaction())throw SifException::unavailable('UC111_JASOM_STAGE_SOURCE_READ_FAILED');
        try{
            $rows=self::rows($web,'SELECT i.ID,i.IDPAG,i.DNI,i.CURS,i.`INSC CURS`,r.VALIDAT,
                receipt.CHANNEL,receipt.STATUS,receipt.IDPAG AS RECEIPT_IDPAG,i.TIPUS_DOCUMENT,i.PAIS_EMISSOR_DOCUMENT
                FROM inscripcions i JOIN recent_titulat r ON r.ID_INSC=i.ID
                JOIN uc107_enrollment_receipt receipt ON receipt.ID_INSC=i.ID
                WHERE i.ID=? AND i.IDPAG=? AND (SELECT COUNT(*) FROM information_schema.TABLES t
                    WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME IN
                    (\'inscripcions\',\'recent_titulat\',\'uc107_enrollment_receipt\') AND UPPER(t.ENGINE)=\'INNODB\')=3
                LIMIT 2 FOR SHARE',[$id,$idpag]);
            if(count($rows)!==1)throw SifException::conflict('UC111_JASOM_ORIGINAL_ENROLLMENT_RECEIPT_MISSING');
            $row=$rows[0];
            try{$person=\Uc111JasomEnrollmentPersonSource::fromPersistedRow([
                'id'=>$row['ID'],'idpag'=>$row['IDPAG'],'document'=>$row['DNI'],'course'=>$row['CURS'],
                'state'=>$row['INSC CURS'],'novice'=>$row['VALIDAT'],'receipt_channel'=>$row['CHANNEL'],
                'receipt_status'=>$row['STATUS'],'receipt_idpag'=>$row['RECEIPT_IDPAG'],
                'document_type'=>$row['TIPUS_DOCUMENT'],'document_country'=>$row['PAIS_EMISSOR_DOCUMENT'],
            ],$id,$idpag,$fingerprint);}
            catch(\Throwable){throw SifException::conflict('UC111_JASOM_ORIGINAL_PERSON_SOURCE_UNVERIFIED');}
            $rows=self::rows($web,'SELECT o.SOURCE_ID,o.SNAPSHOT_SHA256,o.SOURCE_SNAPSHOT_JSON,
                    i.IDPAG,i.CURS,i.A_PAGAR,i.TIPUS_DESC,i.`ANY`,i.MES
                FROM web_sif_integration_outbox o JOIN inscripcions i ON i.ID=?
                WHERE o.IDEMPOTENCY_KEY=? AND o.SOURCE_KIND=\'INSCRIPCIO\'
                  AND o.EVENT_KIND=\'NOVICE_JASOM_STAGE_REQUESTED\'
                  AND (SELECT COUNT(*) FROM information_schema.TABLES t WHERE t.TABLE_SCHEMA=DATABASE()
                    AND t.TABLE_NAME IN (\'inscripcions\',\'web_sif_integration_outbox\') AND UPPER(t.ENGINE)=\'INNODB\')=2
                LIMIT 2 FOR SHARE',[$id,'UC111|JASOM|INSCRIPCIO:'.$id]);
            if(count($rows)!==1)throw SifException::conflict('UC111_JASOM_ORIGINAL_PRICE_SNAPSHOT_MISSING');
            $source=$rows[0];$json=$source['SOURCE_SNAPSHOT_JSON']??null;
            if((string)($source['SOURCE_ID']??'')!==(string)$id||($source['SNAPSHOT_SHA256']??null)!==$fingerprint
                ||(int)($source['IDPAG']??0)!==$idpag||($source['CURS']??null)!=='JASOM'||!is_string($json))
                throw SifException::conflict('UC111_JASOM_ORIGINAL_PRICE_SOURCE_MISMATCH');
            try{$quote=\Uc111JasomCommercialPriceSnapshot::read($json,$id,$idpag);}
            catch(\Throwable){throw SifException::conflict('UC111_JASOM_ORIGINAL_PRICE_SNAPSHOT_UNVERIFIED');}
            if(($source['A_PAGAR']??null)!==$quote['net_amount']
                ||!in_array($source['TIPUS_DESC']??null,[$quote['discount_type'],(string)$quote['discount_type']],true)
                ||!in_array($source['ANY']??null,[$quote['course_year'],(string)$quote['course_year']],true)
                ||($source['MES']??null)!==$quote['edition'])
                throw SifException::conflict('UC111_JASOM_ORIGINAL_CONTRACT_REQUIRES_RECONCILIATION');
            try{
                if(!is_array($quote['fiscal_policy']??null))throw new \RuntimeException('Missing fiscal authority');
                $fiscal=\Uc111JasomFiscalPolicy::validate($quote['fiscal_policy']);
                $price=['gross_amount'=>$quote['gross_amount'],'discount_amount'=>$quote['discount_amount'],
                    'net_amount'=>$quote['net_amount'],'price_rule_version'=>'UC111_WEB_FROZEN_QUOTE_V1',
                    'tax_snapshot'=>\Uc111JasomFiscalPolicy::taxSnapshot($fiscal),
                    'price_source_ref'=>\Uc111JasomCommercialPriceSnapshot::sourceRef($json,$id,$idpag),
                    'fiscal_verification_sha256'=>\Uc111JasomFiscalPolicy::verificationHash($fiscal)];
                $price['frozen_snapshot_sha256']=hash('sha256','uc111:approved-fiscal-snapshot:v1|'
                    .json_encode(self::canonical($price),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
                \Uc111JasomStageTrustedContext::validate([
                    'enrollment_id'=>$id,'idpag'=>$idpag,'event_fingerprint'=>$fingerprint,'person'=>$person,'price'=>$price,
                ],$id,$idpag,$fingerprint);
            }catch(\Throwable){throw SifException::conflict('UC111_JASOM_ORIGINAL_FISCAL_SOURCE_UNVERIFIED');}
            if(!$web->commit())throw SifException::unavailable('UC111_JASOM_STAGE_SOURCE_COMMIT_UNCERTAIN');
        }catch(\Throwable $error){if($web->inTransaction())$web->rollBack();throw $error;}
        // The canonical writer re-reads pending WEB state, identity and money,
        // owns its SIF transaction and resolves its existing idempotency key.
        return (new NovicePromotionEnrollmentStager($this->uuids))->stage(
            $sif,$web,$id,$person['party_key'],$price,'INTRANET');
    }

    private static function loadCanonicalSources():void
    {
        $configured=(string)getenv('SIF_PAY_WEB_ROOT');$root=$configured===''?false:realpath($configured);
        $public=realpath(dirname(__DIR__,2).'/public');
        if($root===false||$public===false||is_link($configured)||$root===$public
            ||str_starts_with($root.DIRECTORY_SEPARATOR,$public.DIRECTORY_SEPARATOR))
            throw SifException::unavailable('UC111_JASOM_CANONICAL_PRIVATE_RUNTIME_UNAVAILABLE');
        foreach(['inc/Uc111JasomEnrollmentPersonSource.php','inc/Uc111JasomCommercialPriceSnapshot.php',
            'inc/Uc111JasomStageTrustedContext.php'] as $relative){
            $file=realpath($root.'/'.$relative);
            if($file===false||!str_starts_with($file,$root.DIRECTORY_SEPARATOR))
                throw SifException::unavailable('UC111_JASOM_CANONICAL_PRIVATE_RUNTIME_UNAVAILABLE');
            require_once $file;
        }
    }
    private static function canonical(mixed $value):mixed
    {
        if(!is_array($value))return $value;
        if(!array_is_list($value))ksort($value,SORT_STRING);
        foreach($value as $key=>$part)$value[$key]=self::canonical($part);
        return $value;
    }
    private static function rows(\PDO $db,string $sql,array $args):array
    {
        try{
            $q=$db->prepare($sql);
            if($q===false||$q->execute($args)!==true)throw SifException::unavailable('UC111_JASOM_STAGE_SOURCE_READ_FAILED');
            $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
            if(!is_array($rows)||!in_array($q->errorCode(),['00000','02000'],true))
                throw SifException::unavailable('UC111_JASOM_STAGE_SOURCE_READ_FAILED');
            return $rows;
        }catch(\PDOException){throw SifException::unavailable('UC111_JASOM_STAGE_SOURCE_READ_FAILED');}
    }
}
