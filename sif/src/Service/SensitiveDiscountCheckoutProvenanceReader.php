<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Qualifies the real UC020b origin for canonical checkout; never rewrites it as UC116_DOC. */
final class SensitiveDiscountCheckoutProvenanceReader
{
    public function verifyIfPresent(\PDO $sif,\PDO $web,array $enrollment):?array
    {
        if(!$sif->inTransaction())throw new \LogicException('UC020b checkout needs its owning SIF transaction.');
        $id=(int)($enrollment['ID']??0);
        $origins=$this->rows($sif,
            "SELECT o.* FROM commercial_operation o WHERE o.SOURCE_TYPE='INSCRIPCIO' AND o.SOURCE_ID=? "
            ."AND EXISTS (SELECT 1 FROM discount_validation v WHERE v.UUID_OPERATION=o.UUID_OPERATION "
            ."AND v.DISCOUNT_TYPE IN ('5','6','7','8')) LIMIT 2 FOR UPDATE",[(string)$id]);
        if($origins===[])return null;
        if(count($origins)!==1)throw SifException::conflict('UC020b checkout origin ambiguous.');
        $this->engines($sif,['commercial_operation','commercial_operation_party','discount_validation','discount_evidence','discount_evidence_work']);
        $this->engines($web,['inscripcions','uc020b_pending_enrollment_request','uc020b_web_projection_receipt']);
        $op=$origins[0];
        $cases=$this->rows($sif,'SELECT * FROM discount_validation WHERE UUID_OPERATION=? LIMIT 2 FOR UPDATE',[$op['UUID_OPERATION']]);
        if(count($cases)!==1)throw SifException::conflict('UC020b checkout case ambiguous.');
        $case=$cases[0];$uuid=(string)($case['UUID_VALIDATION']??'');
        try{$source=json_decode((string)($op['PRICE_SNAPSHOT_JSON']??''),true,32,JSON_THROW_ON_ERROR);}
        catch(\JsonException){$source=null;}
        $idpag=filter_var($enrollment['IDPAG']??null,FILTER_VALIDATE_INT);
        if(!is_int($idpag)||$idpag<1||$idpag>2147483647||!is_array($source)
            ||($source['schema']??null)!=='UC020B_WEB_PENDING_V1'||($source['idpag']??null)!==$idpag
            ||($source['source_id']??null)!==$id||($case['UUID_OPERATION']??null)!==($op['UUID_OPERATION']??null)
            ||!in_array($case['STATUS']??null,['APPROVED','REJECTED'],true)){
            throw SifException::conflict('UC020b checkout has no bound payer or completed documentary decision.');
        }
        $reviews=$this->rows($sif,"SELECT * FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='REVIEW' LIMIT 2 FOR UPDATE",[$uuid]);
        $works=$this->rows($sif,"SELECT * FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='PRICE_PROJECTION' LIMIT 2 FOR UPDATE",[$uuid]);
        if(count($reviews)!==1||count($works)!==1||($reviews[0]['STATUS']??null)!=='DONE'||($works[0]['STATUS']??null)!=='DONE'){
            throw SifException::conflict('UC020b checkout waits for both durable projection journals.');
        }
        $review=$reviews[0];$work=$works[0];
        $payload=SensitiveDiscountProjectionPayload::decodeVerified($work['PAYLOAD_JSON']??null,$work['PAYLOAD_HASH']??null,'DONE');
        try{$reviewed=json_decode((string)($review['PAYLOAD_JSON']??''),true,32,JSON_THROW_ON_ERROR);}
        catch(\JsonException){$reviewed=null;}
        if(!is_array($reviewed)||($reviewed['validation']??null)!==$uuid
            ||($reviewed['operation']??null)!==$op['UUID_OPERATION']
            ||($reviewed['subject']??null)!==($case['SUBJECT_PARTY_KEY']??null)
            ||($reviewed['actor']??null)!==($case['VALIDATED_BY']??null)
            ||($reviewed['decision']??null)!==$case['STATUS']
            ||($review['UUID_EVIDENCE']??null)!==($work['UUID_EVIDENCE']??null)
            ||($payload['review_sha256']??null)!==($review['PAYLOAD_HASH']??null)
            ||($payload['actor_sha256']??null)!==hash('sha256',(string)($work['ACTOR_ID']??''))){
            throw SifException::conflict('UC020b checkout review identity changed.');
        }
        $canonical=json_encode(['actor'=>$reviewed['actor'],'validation'=>$uuid,'operation'=>$op['UUID_OPERATION'],
            'subject'=>$reviewed['subject'],'decision'=>$reviewed['decision'],'content_hash'=>$reviewed['content_hash']??null],JSON_THROW_ON_ERROR);
        if(!hash_equals((string)$review['PAYLOAD_HASH'],hash('sha256',$canonical)))throw SifException::conflict('UC020b checkout review digest changed.');
        $evidence=$this->rows($sif,'SELECT * FROM discount_evidence WHERE UUID_EVIDENCE=? AND UUID_VALIDATION=? LIMIT 2 FOR UPDATE',[$work['UUID_EVIDENCE'],$uuid]);
        if(count($evidence)!==1||($evidence[0]['ACCESS_CLASSIFICATION']??null)!=='RESTRICTED'
            ||($evidence[0]['CONTENT_HASH']??null)!==($reviewed['content_hash']??null)){
            throw SifException::conflict('UC020b checkout documentary evidence changed.');
        }
        DiscountEvidenceReviewedCustody::assertReviewed($sif,$case,$evidence[0],(string)$reviewed['content_hash']);
        $parties=$this->rows($sif,'SELECT * FROM commercial_operation_party WHERE UUID_OPERATION=? AND PARTY_KEY=? LIMIT 2 FOR UPDATE',[$op['UUID_OPERATION'],$case['SUBJECT_PARTY_KEY']]);
        if(count($parties)!==1||strtoupper(trim((string)($parties[0]['NIF_CIF']??'')))!==strtoupper(trim((string)($enrollment['DNI']??'')))){
            throw SifException::conflict('UC020b checkout participant does not match enrollment.');
        }
        $ownsWeb=!$web->inTransaction();
        if($ownsWeb&&$web->beginTransaction()!==true)throw SifException::unavailable('UC020b checkout WEB read transaction unavailable.');
        try{
            $documentColumns=SensitiveDiscountPendingReceiptIntegrity::documentColumnSuffix($web);
            $current=$this->rows($web,'SELECT ID,IDPAG,DNI,CURS,`ANY`,MES,TIPUS_DESC,VALID_DESC,A_PAGAR,PAGAMENT'
                .$documentColumns.' FROM inscripcions WHERE ID=? LIMIT 2 FOR SHARE',[$id]);
            $receipts=$this->rows($web,'SELECT * FROM uc020b_web_projection_receipt WHERE ID_INSC=? LIMIT 2 FOR SHARE',[$id]);
            $pending=$this->rows($web,'SELECT * FROM uc020b_pending_enrollment_request WHERE ID_INSC=? LIMIT 2 FOR SHARE',[$id]);
            if(count($current)!==1||count($receipts)!==1||count($pending)!==1)throw SifException::conflict('UC020b checkout WEB receipt absent or ambiguous.');
            $original=$current[0];$original['TIPUS_DESC']=$case['DISCOUNT_TYPE'];
            SensitiveDiscountPendingReceiptIntegrity::assertMatches((string)($source['request_sha256']??''),$original,$pending[0],(string)($source['gross']??''),(string)($source['net']??''));
            foreach(['ID','IDPAG','DNI','CURS','ANY','MES','TIPUS_DESC','VALID_DESC','A_PAGAR','PAGAMENT'] as $field){
                if(!array_key_exists($field,$enrollment)||!array_key_exists($field,$current[0])||(string)$enrollment[$field]!==(string)$current[0][$field]){
                    throw SifException::conflict('UC020b checkout enrollment snapshot changed.');
                }
            }
            $raw=$receipts[0];$receipt=SensitiveDiscountWebReceipt::fromPersisted($raw);
            if(($op['CURRENCY']??null)!=='EUR'||(string)($op['SOURCE_ID']??'')!==(string)$id
                ||$raw['OLD_NET']!==(string)($op['NET_AMOUNT']??null)
                ||$raw['OLD_NET']!==($source['net']??null)
                ||$raw['REQUEST_ID']!==($work['REQUEST_ID']??null)||$receipt['uuid_validation']!==$uuid
                ||$receipt['uuid_operation']!==$op['UUID_OPERATION']||$receipt['id_insc']!==$id
                ||$raw['DECISION_CODE']!==$case['STATUS']||$receipt['proposal_sha256']!==$payload['proposal_sha256']
                ||$raw['CONFIRMATION_SHA256']!==SensitiveDiscountProjectionPayload::authorizationDigest($payload)
                ||$receipt['receipt_sha256']!==$payload['web_receipt_sha256']
                ||$receipt['net']!==(string)$enrollment['A_PAGAR']
                ||(string)$receipt['discount_type']!==(string)$enrollment['TIPUS_DESC']
                ||(string)$receipt['valid_desc']!==(string)$enrollment['VALID_DESC']
                ||(string)$enrollment['CURS']!==(string)$op['PRODUCT_CODE']||(string)$enrollment['MES']!==(string)$op['PRODUCT_EDITION']){
                throw SifException::conflict('UC020b checkout durable price lineage changed.');
            }
            try{$net=DecimalAmount::cents($enrollment['A_PAGAR']);$paid=DecimalAmount::cents($enrollment['PAGAMENT']);$gross=DecimalAmount::cents($source['gross']??null);}
            catch(\InvalidArgumentException){throw SifException::conflict('UC020b checkout amount malformed.');}
            if($net<=0||$paid<0||$paid>$net||$gross<$net)throw SifException::conflict('UC020b checkout balance malformed.');
            $qualified=['provenance'=>'UC020B_VERIFIED','decision'=>$case['STATUS'],'enrollment_id'=>$id,'idpag'=>$idpag,
                'payable_amount'=>DecimalAmount::format($net),'gross_amount'=>DecimalAmount::format($gross),
                'discount_amount'=>DecimalAmount::format($gross-$net),'quote_revision'=>$raw['QUOTE_REVISION'],
                'receipt_sha256'=>$receipt['receipt_sha256']];
            if($case['STATUS']==='APPROVED'){
                $qualified['public_discount']=(new SensitiveDiscountPublicLineFactory())->fromApprovedSnapshot($case,$op,$review,$work)
                    +['base'=>DecimalAmount::format($gross)];
            }
            return $qualified;
        }finally{if($ownsWeb&&$web->inTransaction())$web->rollBack();}
    }

    private function engines(\PDO $db,array $tables):void
    {
        $rows=$this->rows($db,'SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.implode(',',array_fill(0,count($tables),'?')).')',$tables);
        $seen=[];foreach($rows as $row)$seen[$row['TABLE_NAME']??'']=strtoupper((string)($row['ENGINE']??''));
        foreach($tables as $name)if(($seen[$name]??null)!=='INNODB')throw SifException::unavailable('UC020b checkout sources must be transactional.');
    }

    private function rows(\PDO $db,string $sql,array $args):array
    {
        try{
            $stmt=$db->prepare($sql);
            if($stmt===false||$stmt->execute($args)!==true)throw SifException::unavailable('UC020b checkout source lookup unavailable.');
            $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if(!is_array($rows)||!in_array($stmt->errorCode(),['00000','02000'],true))throw SifException::unavailable('UC020b checkout source lookup unavailable.');
            return $rows;
        }catch(\PDOException $error){throw SifException::unavailable('UC020b checkout source lookup unavailable.');}
    }
}
