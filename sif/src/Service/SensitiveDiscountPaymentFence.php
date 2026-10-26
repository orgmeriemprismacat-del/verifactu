<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Shared SIF mutation fence. Projectors and financial writers use the same enrollment mutex. */
final class SensitiveDiscountPaymentFence
{
    private const ORIGIN="o.SOURCE_TYPE='INSCRIPCIO' AND (JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.schema'))='UC020B_WEB_PENDING_V1' OR EXISTS (SELECT 1 FROM discount_validation v WHERE v.UUID_OPERATION=o.UUID_OPERATION AND v.DISCOUNT_TYPE IN ('5','6','7','8')))";

    /** Before locking the operation: FLOW -> OPERATION -> CASE -> WORK -> WEB. */
    public static function lockProjection(\PDO $db,string $uuidOperation):int
    {
        self::transaction($db);
        $rows=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID FROM commercial_operation WHERE UUID_OPERATION=?',[$uuidOperation]);
        if(count($rows)!==1||($rows[0]['SOURCE_TYPE']??null)!=='INSCRIPCIO')throw SifException::conflict('UC020b projection source unavailable.');
        $id=self::id($rows[0]['SOURCE_ID']??null);
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        return $id;
    }

    public static function assertOpen(\PDO $db,int $sourceId,bool $locked=true):void
    {
        self::transaction($db);
        $suffix=$locked?' FOR UPDATE':'';
        $origins=self::rows($db,'SELECT o.* FROM commercial_operation o WHERE '.self::ORIGIN.' AND o.SOURCE_ID=? LIMIT 2'.$suffix,[(string)$sourceId]);
        if($origins===[])return;
        if(count($origins)!==1)throw SifException::conflict('UC020b payment origin ambiguous.');
        $op=$origins[0];
        $cases=self::rows($db,'SELECT * FROM discount_validation WHERE UUID_OPERATION=? LIMIT 2'.$suffix,[$op['UUID_OPERATION']]);
        if(count($cases)!==1||!in_array($cases[0]['STATUS']??null,['APPROVED','REJECTED'],true))throw SifException::conflict('UC020b payment waits for documentary review.');
        $case=$cases[0];$uuid=$case['UUID_VALIDATION'];
        $reviews=self::rows($db,"SELECT * FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='REVIEW' LIMIT 2".$suffix,[$uuid]);
        $works=self::rows($db,"SELECT * FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='PRICE_PROJECTION' LIMIT 2".$suffix,[$uuid]);
        if(count($reviews)!==1||count($works)!==1||($reviews[0]['STATUS']??null)!=='DONE'||($works[0]['STATUS']??null)!=='DONE'){
            throw SifException::conflict('UC020b payment waits for completed price projection.');
        }
        $review=$reviews[0];$work=$works[0];
        $payload=SensitiveDiscountProjectionPayload::decodeVerified($work['PAYLOAD_JSON']??null,$work['PAYLOAD_HASH']??null,SensitiveDiscountProjectionPayload::DONE);
        try{$reviewed=json_decode((string)($review['PAYLOAD_JSON']??''),true,32,JSON_THROW_ON_ERROR);}
        catch(\JsonException){$reviewed=null;}
        if(!is_array($reviewed)||($reviewed['validation']??null)!==$uuid
            ||($reviewed['operation']??null)!==($op['UUID_OPERATION']??null)
            ||($reviewed['subject']??null)!==($case['SUBJECT_PARTY_KEY']??null)
            ||($reviewed['actor']??null)!==($case['VALIDATED_BY']??null)
            ||($reviewed['decision']??null)!==$case['STATUS']
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)($reviewed['content_hash']??''))
            ||($review['UUID_EVIDENCE']??null)!==($work['UUID_EVIDENCE']??null)
            ||($payload['review_sha256']??null)!==($review['PAYLOAD_HASH']??null)
            ||($payload['actor_sha256']??null)!==hash('sha256',(string)($work['ACTOR_ID']??''))){
            throw SifException::conflict('UC020b payment review lineage changed.');
        }
        $canonical=json_encode(['actor'=>$reviewed['actor'],'validation'=>$uuid,'operation'=>$op['UUID_OPERATION'],
            'subject'=>$reviewed['subject'],'decision'=>$reviewed['decision'],'content_hash'=>$reviewed['content_hash']],JSON_THROW_ON_ERROR);
        if(!hash_equals((string)$review['PAYLOAD_HASH'],hash('sha256',$canonical)))throw SifException::conflict('UC020b payment review digest changed.');
        $evidence=self::rows($db,'SELECT * FROM discount_evidence WHERE UUID_VALIDATION=? AND UUID_EVIDENCE=? LIMIT 2'.$suffix,[$uuid,$review['UUID_EVIDENCE']]);
        if(count($evidence)!==1)throw SifException::conflict('UC020b payment evidence lineage missing or ambiguous.');
        DiscountEvidenceReviewedCustody::assertReviewed($db,$case,$evidence[0],$reviewed['content_hash'],$locked);
    }

    public static function lockAndAssertRelations(\PDO $db,array $relations):void
    {
        $ids=[];
        foreach($relations as $r){
            if(is_array($r)&&strtoupper((string)($r['source_type']??''))==='INSCRIPCIO'
                &&strtoupper((string)($r['relation_type']??'ORIGIN'))==='ORIGIN')$ids[]=self::id($r['source_id']??null);
        }
        self::lockAndAssertIds($db,$ids);
    }

    /** All bank entrypoints, including internal callers and group/pack snapshots. */
    public static function beforeIntent(\PDO $db,array $input):void
    {
        $ids=[];
        if(in_array($input['source_type']??null,['CURS','USOC_ALUMNE','WITHDRAWN_COURSE_DEBT'],true))$ids[]=self::id($input['source_id']??null);
        $relations=$input['snapshot']['invoice_payload']['relations']??[];
        foreach(is_array($relations)?$relations:[] as $r){
            if(is_array($r)&&strtoupper((string)($r['source_type']??''))==='INSCRIPCIO')$ids[]=self::id($r['source_id']??null);
        }
        self::lockRelevant($db,$ids,$input['idpag']??null);
    }

    /** Central CHARGE/COMPENSATION persistence, independent of UI or payment method. */
    public static function beforePayment(\PDO $db,array $payload):void
    {
        if(!in_array(strtoupper(trim((string)($payload['movement_type']??''))),['CHARGE','COMPENSATION'],true))return;
        $ids=[];$invoices=[];
        foreach((array)($payload['allocations']??[]) as $allocation){
            if(is_array($allocation)&&is_string($allocation['uuid_factura']??null))$invoices[]=$allocation['uuid_factura'];
        }
        if($invoices!==[]){
            $rows=self::rows($db,"SELECT DISTINCT SOURCE_ID FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN' AND UUID_FACTURA IN (".implode(',',array_fill(0,count($invoices),'?')).')',$invoices);
            foreach($rows as $r)$ids[]=self::id($r['SOURCE_ID']??null);
        }
        foreach((array)($payload['enrollment_allocations']??[]) as $allocation){
            if(is_array($allocation)&&isset($allocation['enrollment_id']))$ids[]=self::id($allocation['enrollment_id']);
            elseif(is_array($allocation)&&isset($allocation['id_insc']))$ids[]=self::id($allocation['id_insc']);
        }
        self::lockRelevant($db,$ids,$payload['idpag']??null);
    }

    public static function lockAndAssertIds(\PDO $db,array $ids):void
    {
        self::transaction($db);
        $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
        // Reject an already pending source without waiting behind its writer
        // while a caller may hold WEB read locks. Never authorizes a payment:
        // the authoritative locked check below is still mandatory.
        foreach($ids as $id)self::assertOpen($db,self::id($id),false);
        foreach($ids as $id){
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,self::id($id));
            self::assertOpen($db,$id);
        }
    }

    private static function lockRelevant(\PDO $db,array $ids,mixed $idpag):void
    {
        self::transaction($db);
        $conditions=[];$args=[];
        if($ids!==[]){$conditions[]='o.SOURCE_ID IN ('.implode(',',array_fill(0,count($ids),'?')).')';array_push($args,...array_map('strval',$ids));}
        if(!in_array($idpag,[null,'',0,'0'],true)){
            $payer=self::id($idpag);
            $conditions[]="JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.idpag'))=?";$args[]=(string)$payer;
        }
        if($conditions===[])return;
        // Discover first, then take the same ordered mutex and re-read under
        // locks. An unrelated payment does not create documentary lock rows.
        $rows=self::rows($db,'SELECT o.* FROM commercial_operation o WHERE '.self::ORIGIN.' AND ('.implode(' OR ',$conditions).')',$args);
        $scopes=[];foreach($rows as $row)$scopes[]=self::id($row['SOURCE_ID']??null);
        self::lockAndAssertIds($db,$scopes);
    }

    private static function id(mixed $id):int
    {
        if((!is_int($id)&&!is_string($id))||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)||(int)$id>2147483647)throw SifException::validation('UC020b payment scope is invalid.');
        return (int)$id;
    }
    private static function transaction(\PDO $db):void{if(!$db->inTransaction())throw new \LogicException('UC020b payment fence requires an owning transaction.');}
    private static function rows(\PDO $db,string $sql,array $args):array
    {
        try{
            $stmt=$db->prepare($sql);
            if($stmt===false||$stmt->execute($args)!==true)throw SifException::unavailable('UC020b payment fence lookup unavailable.');
            $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if(!is_array($rows)||!in_array($stmt->errorCode(),['00000','02000'],true))throw SifException::unavailable('UC020b payment fence lookup unavailable.');
            return $rows;
        }catch(\PDOException){throw SifException::unavailable('UC020b payment fence lookup unavailable.');}
    }
}
