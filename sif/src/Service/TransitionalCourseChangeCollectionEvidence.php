<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;

/**
 * Read-only evidence owned by UC071 for collecting only a destination
 * course's outstanding price. An incoming transfer is never a new receipt,
 * compensation, credit or opening LEGACY payment. Only a committed,
 * invoice-scoped ordinary change with monetary and academic ACK qualifies.
 * No general payment or fiscal writer is invoked here.
 */
final class TransitionalCourseChangeCollectionEvidence
{
    /** Null only for an enrollment with no incoming TRANSFER. An ambiguous,
     * unscoped, reversed or incompletely acknowledged transfer is REVIEW.
     * The caller owns the DEV CURS checkout/settlement lock and transaction.
     */
    public static function locked(PDO $db,int $destination,?int $idpag=null):?array
    {
        if (!$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$destination<1||($idpag!==null&&$idpag<1))
            throw new \LogicException('Locked course collection evidence required');
        $incoming=self::rows($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement
            WHERE ID_INSC_DESTI=? AND MOVEMENT_TYPE='INTERNAL_TRANSFER' ORDER BY UUID_MOVEMENT LIMIT 257",
            [$destination]);
        if ($incoming===[]) return null;
        if (getenv('SIF_ENV')!=='development'||getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')!=='1'
            ||$db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
            throw new \DomainException('REVIEW: transitional course collection not enabled');
        $locks=self::rows($db,'SELECT (IS_USED_LOCK(?)=CONNECTION_ID()) AS checkout,
            (IS_USED_LOCK(?)=CONNECTION_ID()) AS settlement',
            ['sif:uc014:course:'.$destination,'SIF.CURS.'.substr(hash('sha256',(string)$destination),0,40)]);
        if (count($locks)!==1||((int)$locks[0]['checkout']!==1&&(int)$locks[0]['settlement']!==1))
            throw new \DomainException('REVIEW: collection requires the existing enrollment mutex');
        $events=self::rows($db,'SELECT * FROM course_change_event WHERE TARGET_ENROLLMENT_ID=? LIMIT 2',
            [$destination]);
        if (count($events)!==1) throw new \DomainException('REVIEW: original course change unavailable');
        $candidate=$events[0];$key=$candidate['IDEMPOTENCY_KEY']??null;$origin=(int)($candidate['SOURCE_ENROLLMENT_ID']??0);
        if (!is_string($key)||!preg_match('/^cc2007:[a-f0-9]{48}$/D',$key)||$origin<1||$origin===$destination
            ||!CourseChangeRepository::isTransitional($candidate))
            throw new \DomainException('REVIEW: input transfer is not an ordinary transitional course change');
        // The canonical scope verifier takes the existing ordered FLOW
        // locks and checks every child, CONSUMES edge, reversal and seal.
        $batch=TransitionalEnrollmentFundTransferGuard::verifyDurableScopedBatchInTransaction($db,$key);
        $seal=TransitionalEnrollmentInvoiceScopeJournal::load($db,$key,true);
        $repo=new CourseChangeRepository(new UuidGenerator());
        $event=$repo->findByUuid($db,$candidate['UUID_EVENT'],true);
        if ($event===null||$seal===null||$event['IDEMPOTENCY_KEY']!==$key)
            throw new \DomainException('REVIEW: original collection evidence changed');
        $phases=$repo->phases($db,$event['UUID_EVENT']);
        $economic=json_decode((string)($phases[2]['DETAILS_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        $operation=$economic['projection_operation']??null;
        if (!self::sha($operation)) throw new \DomainException('REVIEW: missing original economic ACK');
        $journal=(new TransitionalEnrollmentPaymentProjection())->load($db,$operation);
        if ($journal===null||$repo->movements($db,$event['UUID_EVENT'])!==[]
            ||$repo->fiscalEffect($db,$event['UUID_EVENT'])!==null)
            throw new \DomainException('REVIEW: original transitional journal unavailable');
        // Re-read ALL current destination movements under FLOW after scope
        // verification. A reversal, onward transfer, refund or compensation
        // is not a collectible ordinary course under this deliberately narrow
        // handoff. New independent CHARGE receipts retain their own payment.
        $rows=self::rows($db,'SELECT UUID_MOVEMENT,MOVEMENT_TYPE,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT,
            SOURCE_UUID_FACTURA,DESTINATION_UUID_FACTURA FROM enrollment_fund_movement
            WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? ORDER BY UUID_MOVEMENT LIMIT 1001 FOR UPDATE',
            [$destination,$destination]);
        return self::validate($destination,$idpag,$event,$phases,$seal,$batch,$journal,$rows);
    }

    /** Pure validation of canonical locked rows. The caller must obtain
     * batch/seal/journal with the existing readers, never from HTTP input.
     */
    public static function validate(int $destination,?int $idpag,array $event,array $phases,array $seal,
        array $batch,array $journal,array $rows):array
    {
        $decision=json_decode((string)($event['DECISION_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        $origin=(int)($event['SOURCE_ENROLLMENT_ID']??0);$actor=$event['ACTOR_ID']??null;
        $eventId=$event['UUID_EVENT']??null;$key=$event['IDEMPOTENCY_KEY']??null;
        $digest=$decision['approval_sha256']??null;
        $terminal=($event['STATUS']??null)==='COMPLETED';
        $body=$seal['manifest']??null;$p=$body['proposal']['manifest']??null;
        if (!is_array($decision)||($decision['mode']??null)!=='TRANSITIONAL_2007'
            ||($decision['fiscal_action']??null)!=='NONE'||($decision['target_enrollment_id']??null)!==$destination
            ||!self::sha($digest)||!self::uuid($decision['uuid_operation']??null)
            ||($event['PREVIEW_FINGERPRINT']??null)!==$digest||!self::uuid($eventId)
            ||!is_string($actor)||trim($actor)===''||!is_string($key)||!preg_match('/^cc2007:[a-f0-9]{48}$/D',$key)
            ||($event['ECONOMIC_ACTION']??null)!=='TRANSITIONAL_FUNDS'||($event['FISCAL_ACTION']??null)!=='NONE'
            ||!in_array($event['STATUS']??null,['COMMUNICATION_PENDING','COMPLETED'],true)
            ||$origin<1||$origin===$destination||(int)($event['TARGET_ENROLLMENT_ID']??0)!==$destination
            ||!is_array($body)||($body['decision_event_uuid']??null)!==$eventId
            ||($body['decision_sha256']??null)!==$digest
            ||($body['payload']['uuid_operation']??null)!==$decision['uuid_operation']
            ||($body['payload']['idempotency_key']??null)!==$key
            ||($p['source_enrollment_id']??null)!==$origin||($p['target_enrollment_id']??null)!==$destination
            ||($p['operation_key']??null)!==$key||!self::uuid($p['source_invoice']??null)
            ||!self::uuid($p['destination_invoice']??null)||$p['source_invoice']===$p['destination_invoice']
            ||!is_int($p['amount_cents']??null)||$p['amount_cents']<=0
            ||!self::sha($seal['sha256']??null)||($batch['manifest_sha256']??null)!==$seal['sha256']
            ||!self::uuid($seal['event_uuid']??null)||($batch['audit_event_uuid']??null)!==$seal['event_uuid']
            ||($batch['movement_uuids']??null)!==($body['movement_uuids']??null)
            ||count($phases)!==($terminal?5:4)||count($rows)>1000)
            throw new \DomainException('REVIEW: collection transfer scope differs');
        $moves=$body['movement_uuids'];sort($moves,SORT_STRING);
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($journal['plan']??[]);
        if ($plan['kind']!=='TRANSFER'||$plan['movements']!==$moves||count($plan['rows'])!==2
            ||($journal['acknowledged']??null)!==true||!is_array($journal['ack_events']??null))
            throw new \DomainException('REVIEW: missing exact original projection ACK');
        $indexed=array_column($plan['rows'],null,'enrollment_id');
        if (!isset($indexed[$origin],$indexed[$destination])
            ||$indexed[$destination]['before_cents']!==0
            ||$indexed[$destination]['after_cents']!==$p['amount_cents']
            ||($idpag!==null&&$indexed[$destination]['idpag']!==$idpag)
            ||$indexed[$origin]['before_cents']-$indexed[$origin]['after_cents']!==$p['amount_cents'])
            throw new \DomainException('REVIEW: destination receipt baseline differs');
        $expect=[['CONFIRMATION','SUCCEEDED'],['EVENT','COMMITTED'],['ECONOMIC','ACKNOWLEDGED'],['ACADEMIC','COMPLETED']];
        if ($terminal) $expect[]=['COMMUNICATIONS','COMPLETED'];
        $details=[];
        foreach ($expect as $i=>[$phase,$result]) {
            $r=$phases[$i];
            if (($r['PHASE']??null)!==$phase||($r['RESULT']??null)!==$result||($r['ACTOR_ID']??null)!==$actor)
                throw new \DomainException('REVIEW: original course change phase differs');
            $details[]=json_decode((string)($r['DETAILS_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        }
        $economic=$details[2];$academic=$details[3];
        $acks=$journal['ack_events'];ksort($acks,SORT_NUMERIC);
        $savedAcks=$economic['ack_events']??null;
        if (!is_array($savedAcks)) throw new \DomainException('REVIEW: missing economic ACK identities');
        ksort($savedAcks,SORT_NUMERIC);
        if (($details[0]['approval_sha256']??null)!==$digest||($details[1]['target_enrollment_id']??null)!==$destination
            ||($economic['approval_sha256']??null)!==$digest||($economic['projection_operation']??null)!==$plan['operation']
            ||($economic['projection_sha256']??null)!==$plan['sha256']||$savedAcks!==$acks
            ||array_keys($acks)!==array_keys($indexed)
            ||($academic['approval_sha256']??null)!==$digest||($academic['target_enrollment_id']??null)!==$destination
            ||($academic['economic_checkpoint_sha256']??null)!==TransitionalCourseChangeAcademicClosure::digest($economic)
            ||!self::sha($academic['web_closure_sha256']??null)||!self::sha($academic['moodle_ack_sha256']??null)
            ||($terminal&&($details[4]['academic_ack_sha256']??null)!==TransitionalCourseChangeAcademicClosure::digest($academic)))
            throw new \DomainException('REVIEW: original academic or economic ACK differs');
        $seen=[];$total=0;
        foreach ($rows as $r) {
            $uuid=$r['UUID_MOVEMENT']??null;
            if (!self::uuid($uuid)||isset($seen[$uuid])||(string)($r['ID_INSC_DESTI']??'')!==(string)$destination)
                throw new \DomainException('REVIEW: destination movement differs');
            $seen[$uuid]=true;
            if (($r['MOVEMENT_TYPE']??null)==='EXTERNAL_ALLOCATION') {
                if ($r['ID_INSC_ORIGEN']!==null) throw new \DomainException('REVIEW: unknown receipt origin');
                continue;
            }
            if (($r['MOVEMENT_TYPE']??null)!=='INTERNAL_TRANSFER'||!in_array($uuid,$moves,true)
                ||(string)($r['ID_INSC_ORIGEN']??'')!==(string)$origin
                ||($r['SOURCE_UUID_FACTURA']??null)!==$p['source_invoice']
                ||($r['DESTINATION_UUID_FACTURA']??null)!==$p['destination_invoice'])
                throw new \DomainException('REVIEW: foreign or outgoing destination movement');
            $total+=self::cents($r['IMPORT']??null);
        }
        if (array_diff($moves,array_keys($seen))!==[]||$total!==$p['amount_cents'])
            throw new \DomainException('REVIEW: incomplete original transfer');
        return ['event'=>$eventId,'idpag'=>$indexed[$destination]['idpag'],'destination'=>$destination,
            'already_paid_cents'=>$total,'invoice_uuid'=>$p['destination_invoice'],'movement_uuids'=>$moves];
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q||!$q->execute($args)) throw new \RuntimeException('Course collection evidence unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function cents(mixed $v):int
    {
        if ((!is_string($v)&&!is_int($v))||!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m))
            throw new \DomainException('REVIEW: invalid transfer amount');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }
    private static function uuid(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1; }
    private static function sha(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1; }
}
