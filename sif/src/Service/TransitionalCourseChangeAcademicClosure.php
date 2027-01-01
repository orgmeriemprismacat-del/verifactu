<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

require_once __DIR__.'/TransitionalCourseChangeFiscalResolution.php';
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Domain\UuidGenerator;

/** Private WEB-only closure, after the separately committed UC071 ACK.
 * Caller owns CURS/FLOW/WEB locks and transactions. The staged destination
 * producer must already have persisted the original approved Moodle plan.
 * This class never writes money, releases reservations, or calls Moodle.
 */
final class TransitionalCourseChangeAcademicClosure
{
    public static function isClosed(PDO $web,array $approval):bool
    {
        return in_array(self::lockedPhase($web,$approval),['PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true);
    }

    /** Resume only from the same locked and validated original WEB job. */
    public static function lockedPhase(PDO $web,array $approval):string
    {
        return self::job($web,$approval)['phase'];
    }

    public static function close(PDO $sif,PDO $web,array $approval,array $verified,bool $replay,bool $academicAck=false):array
    {
        if (getenv('SIF_ENV')!=='development'||$sif===$web||!$sif->inTransaction()||!$web->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning DEV transactions required');
        $origin=$approval['origin'];$dest=$approval['destination'];$actor=$approval['actor'];$event=$approval['event'];
        $repo=new CourseChangeRepository(new UuidGenerator());
        $eventRow=$repo->findByUuid($sif,$event,true);
        $phases=$repo->phases($sif,$event);
        if (!in_array($eventRow['STATUS']??null,$academicAck?['ACADEMIC_PENDING','COMMUNICATION_PENDING']:['ACADEMIC_PENDING'],true)
            ||count($phases)!==($eventRow['STATUS']==='COMMUNICATION_PENDING'?4:3)
            ||($verified['status']??null)!=='ACADEMIC_PENDING'
            ||($verified['academic_handoff_reused']??null)!==true)
            throw new \DomainException('REVIEW: committed academic ACK required');
        TransitionalCourseChangeAcademicHandoff::assertCheckpoint($phases[2],$verified['academic_checkpoint'],$actor);
        $job=self::job($web,$approval);
        if (in_array($job['phase'],['PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true)!==$replay)
            throw new \DomainException('REVIEW: WEB closure phase changed');
        // Cancellation must not race the paid change. Absence of the
        // cancellation schema is a missing prerequisite, not clearance.
        $q=$web->prepare('SELECT enrollment_id FROM intra_course_cancellation_2008
            WHERE enrollment_id IN (?,?) LIMIT 1 FOR UPDATE');
        if (!$q->execute([$origin,$dest])||$q->fetchColumn()!==false)
            throw new \DomainException('REVIEW: conflicting cancellation');
        $q=$web->prepare("SELECT ID,IDPAG,ANY,MES,CURS,Grup,usuari,PERENNE,\x60INSC CURS\x60 AS state,
            DATA_BAIXA,QUI_BAIXA,MOTIU_BAIXA,CERTIFICAT FROM inscripcions WHERE ID=? FOR UPDATE");
        if (!$q->execute([$origin])) throw new \RuntimeException('WEB closure source unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new \DomainException('REVIEW: missing academic source');
        $source=$rows[0];
        $proof=self::proof($approval,$job,$verified['academic_checkpoint']);
        self::assertSource($approval,$source,$replay);
        if (!$replay) {
            $engines=$web->query("SELECT COUNT(*) FROM information_schema.tables
                WHERE table_schema=DATABASE() AND DATABASE()='web_dev' AND ENGINE='InnoDB'
                AND table_name IN ('inscripcions','intra_course_change_2007','intra_course_cancellation_2008')")->fetchColumn();
            if ((int)$engines!==3) throw new \LogicException('Transactional WEB closure schema required');
            $academic=$approval['academic'];
            // Legacy commercial status only, after the shared projector ACK.
            // Never copy the origin method, invoice, or collection date.
            self::destinationFractionation($web,$approval,$verified['projection'],false);
            // Keep PAGAMENT, invoice attribution, original price and payment
            // dates untouched. FAC044 retains any residual pending return.
            $q=$web->prepare("UPDATE inscripcions SET \x60INSC CURS\x60='C',PERENNE='X',
                DATA_BAIXA=NOW(),QUI_BAIXA=?,MOTIU_BAIXA=CONCAT_WS(' ',MOTIU_BAIXA,?)
                WHERE ID=? AND IDPAG=? AND \x60INSC CURS\x60=? AND DATA_BAIXA IS NULL");
            if (!$q->execute([$actor,$academic['reason'],$origin,$approval['baseline'][$origin]['idpag'],
                $academic['source_state']])||$q->rowCount()!==1)
                throw new \DomainException('REVIEW: WEB source close CAS failed');
            $q=$web->prepare("UPDATE intra_course_change_2007 SET phase='PAID_MOODLE_PENDING',paid_academic=?
                WHERE source_id=? AND target_id=? AND phase='PAID_DESTINATION_STAGED' AND paid_academic IS NULL");
            if (!$q->execute([json_encode($proof,JSON_THROW_ON_ERROR),$origin,$dest])||$q->rowCount()!==1)
                throw new \DomainException('REVIEW: WEB academic checkpoint CAS failed');
        }
        $saved=self::job($web,$approval);
        if (!in_array($saved['phase'],['PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true)
            ||self::digest(json_decode((string)$saved['paid_academic'],true,16,JSON_THROW_ON_ERROR))!==self::digest($proof))
            throw new \DomainException('REVIEW: WEB academic checkpoint changed');
        $q=$web->prepare("SELECT ID,IDPAG,ANY,MES,CURS,Grup,usuari,PERENNE,\x60INSC CURS\x60 AS state,
            DATA_BAIXA,QUI_BAIXA,MOTIU_BAIXA,CERTIFICAT FROM inscripcions WHERE ID=? FOR UPDATE");
        if (!$q->execute([$origin])) throw new \RuntimeException('WEB close readback unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new \DomainException('REVIEW: WEB close readback absent');
        self::assertSource($approval,$rows[0],true);
        self::destinationFractionation($web,$approval,$verified['projection'],true);
        if (in_array($saved['phase'],['PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true)) {
            $plan=json_decode((string)$saved['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
            $receipt=TransitionalCourseChangeMoodleCheckpoint::receipt($plan);
            TransitionalCourseChangeMoodleCheckpoint::assertStored($saved,
                TransitionalCourseChangeMoodleCheckpoint::checkpoint($approval,$proof,$plan,$receipt));
        }
        return array_replace($verified,['status'=>$saved['phase']==='COMPLETE'?'PAID_MOODLE_ACKNOWLEDGED':$saved['phase'],'web_close_reused'=>$replay]);
    }

    /** Legacy FRACCIO contains historical notes, including payment/date
     * entries appended by the original collection writer. It is not a ledger
     * or a fiscal allocation. Preserve it in the source row; attest exactly
     * the bytes, not a parsed/summed amount. No new payer consent. */
    public static function sourceFractionDigest(array $row):?string
    {
        if (!array_key_exists('FRACCIONAT',$row)||!array_key_exists('FRACCIO',$row)) return null;
        $flag=$row['FRACCIONAT'];$history=$row['FRACCIO'];
        if ((!is_string($flag)&&!is_int($flag)&&$flag!==null)
            ||(!is_string($history)&&!is_int($history)&&$history!==null)) return null;
        $flag=(string)$flag;$history=(string)$history;
        if (!in_array($flag,['','0','1'],true)||strlen($history)>8192
            ||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]|\p{Cs}/u',$history)!==0) return null;
        return hash('sha256',json_encode(['UC071_SOURCE_FRACTION_V1',$flag,$history],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    /** Existing empty-history cases still work. A historical schedule or a
     * completed source with FRACCIONAT=1 needs an independently signed hash
     * on BOTH the WEB preparation and original SIF approval. Never copy
     * FRACCIO to the destination or infer payment/coverage from this text. */
    public static function sourceFractionTerms(array $row,int $paid,int $price,?string $approvedHash=null):bool
    {
        $digest=self::sourceFractionDigest($row);
        if ($digest===null||$paid<0||$price<=0) return false;
        $flag=(string)$row['FRACCIONAT'];$history=(string)$row['FRACCIO'];
        if ($paid===0) return in_array($history,['','0'],true)
            &&($approvedHash===null||hash_equals($digest,$approvedHash));
        if ($approvedHash!==null) {
            return hash_equals($digest,$approvedHash)
                &&($flag==='1'||in_array($history,['','0'],true));
        }
        return in_array($history,['','0'],true)
            &&(in_array($flag,['','0'],true)||($flag==='1'&&$paid<$price));
    }

    /** Exact commercial flag from the committed, verified destination
     * projection. The original course used 1 only when paid > 0 and due > 0.
     * Retained surplus is not a new payment or a wallet. */
    public static function fractionFlag(int $price,int $paid):string
    {
        if ($price<=0||$paid<=0||$price>999999999999||$paid>999999999999)
            throw new \DomainException('REVIEW: invalid destination fraction amounts');
        return $paid<$price?'1':'0';
    }

    private static function cents(mixed $value):int
    {
        if ((!is_string($value)&&!is_int($value))
            ||preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',(string)$value,$m)!==1)
            throw new \DomainException('REVIEW: invalid WEB destination amount');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    private static function destinationFractionation(PDO $web,array $a,array $projection,bool $replay):void
    {
        $dest=$a['destination'];$idpag=$a['baseline'][$dest]['idpag'];$price=$a['amounts']['price']+($a['amounts']['fee']??0);
        $matches=array_values(array_filter($projection['rows']??[],
            static fn(array $r):bool=>($r['enrollment_id']??null)===$dest));
        if (count($matches)!==1||($matches[0]['idpag']??null)!==$idpag
            ||($matches[0]['before_cents']??null)!==0||!is_int($matches[0]['after_cents']??null)
            ||$matches[0]['after_cents']!==array_sum($a['parts']))
            throw new \DomainException('REVIEW: destination fraction projection differs');
        $paid=$matches[0]['after_cents'];$flag=self::fractionFlag($price,$paid);
        $q=$web->prepare("SELECT ID,IDPAG,A_PAGAR,PAGAMENT,FRACCIONAT,FRACCIO,\x60INSC CURS\x60 AS state
            FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE");
        if (!$q->execute([$idpag])) throw new \RuntimeException('Destination fraction read unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);$row=$rows[0]??[];
        if (count($rows)!==1||(string)$row['ID']!==(string)$dest||(string)$row['IDPAG']!==(string)$idpag
            ||self::cents($row['A_PAGAR'])!==$price||self::cents($row['PAGAMENT'])!==$paid
            ||$row['state']!=='0'||(string)$row['FRACCIO']!=='0'
            ||(string)$row['FRACCIONAT']!==($replay?$flag:'0'))
            throw new \DomainException('REVIEW: destination fraction scope differs');
        if (!$replay&&$flag==='1') {
            $update=$web->prepare("UPDATE inscripcions SET FRACCIONAT=1
                WHERE ID=? AND IDPAG=? AND FRACCIONAT=0 AND FRACCIO=0 AND \x60INSC CURS\x60='0'");
            if (!$update->execute([$dest,$idpag])||$update->rowCount()!==1)
                throw new \DomainException('REVIEW: destination fraction CAS failed');
        }
    }

    private static function job(PDO $web,array $a):array
    {
        if (!$web->inTransaction()) throw new \LogicException('Locked WEB journal required');
        $q=$web->prepare('SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE');
        if (!$q->execute([$a['origin']])) throw new \RuntimeException('WEB journal unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new \DomainException('REVIEW: original paid WEB journal required');
        self::assertJob($a,$rows[0]);
        return $rows[0];
    }

    public static function assertJob(array $a,array $job,bool $completed=false):array
    {
        $academic=$a['academic']??null;
        $origin=$a['origin'];$dest=$a['destination'];
        if (!is_array($academic)||!is_string($academic['reason']??null)||trim($academic['reason'])===''
            ||strlen($academic['reason'])>500||preg_match('/[<>\x00-\x1f\x7f]/',$academic['reason'])
            ||!in_array($academic['source_state']??null,['0','1'],true)
            ||!in_array($academic['source_perenne']??null,['0','1'],true)
            ||!self::sha($academic['source_identity_sha256']??null)
            ||(array_key_exists('destination_identity_sha256',$academic)&&!self::sha($academic['destination_identity_sha256']))
            ||!self::sha($academic['moodle_plan_sha256']??null)
            ||!self::sha($academic['preparation_request_hash']??null)||!self::sha($academic['preparation_snapshot_hash']??null)
            ||!in_array($job['phase']??null,['PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','COMPLETE'],true)
            ||(string)($job['source_id']??'')!==(string)$origin||(string)($job['target_id']??'')!==(string)$dest
            ||($job['actor']??null)!==$a['actor']
            ||(string)($job['old_idpag']??'')!==(string)$a['baseline'][$origin]['idpag']
            ||(string)($job['new_idpag']??'')!==(string)$a['baseline'][$dest]['idpag']
            ||($job['request_hash']??null)!==$academic['preparation_request_hash']
            ||($job['snapshot_hash']??null)!==$academic['preparation_snapshot_hash']
            ||($job['phase']==='COMPLETE'&&empty($job['paid_moodle']))
            ||!array_key_exists('paid_academic',$job)
            ||(($job['phase']==='PAID_DESTINATION_STAGED')!==($job['paid_academic']===null)))
            throw new \DomainException('REVIEW: original staged academic job differs');
        $scope=self::preparedScope($a,$job);
        $plan=json_decode((string)($job['moodle_plan']??''),true,16,JSON_THROW_ON_ERROR);
        if (!is_array($plan)||!array_is_list($plan)||self::digest($plan)!==$academic['moodle_plan_sha256']
            ||($academic['source_state']==='0'&&$plan!==[])
            ||($academic['source_state']==='1'&&count($plan)!==($academic['source_perenne']==='1'?2:1)))
            throw new \DomainException('REVIEW: approved original Moodle plan required');
        return $scope;
    }

    /** Reconcile the original WEB preparation with the final approved money
     * envelope. The preparation hash binds the original approval reference;
     * neither a staged row nor a caller-provided digest alone is sufficient.
     */
    public static function preparedScope(array $a,array $job):array
    {
        if (($a['schema']??null)==='UC071_UNPAID_FISCAL_FINAL_V1')
            return TransitionalCourseChangeUnpaidFiscalPacket::jobScope($a,$job);
        $origin=$a['origin'];$dest=$a['destination'];
        $prepared=json_decode((string)($job['paid_preparation']??''),true,16,JSON_THROW_ON_ERROR);
        $scope=$prepared['scope']??null;
        $fiscalIntent=array_key_exists('fiscal_issue_plan',$a);
        $expected=[
            'schema'=>$fiscalIntent?'PAID_COURSE_CHANGE_PREPARATION_V2':'PAID_COURSE_CHANGE_PREPARATION_V1','origin'=>$origin,'actor'=>$a['actor'],
            'operation_key'=>$a['operation_key'],'fiscal_evidence_ref'=>$a['fiscal_evidence_ref']??null,
            'source_edition'=>$a['source_edition'],'target_edition'=>$a['target_edition'],
            'source_idpag'=>$a['baseline'][$origin]['idpag'],
             'paid_cents'=>$a['amounts']['paid']??null,'destination_price_cents'=>is_int($a['amounts']['price']??null)
                ?$a['amounts']['price']+($a['amounts']['fee']??0):null,
        ];
        if($fiscalIntent){
            if(($a['fiscal_action']??null)!=='RECTIFY_AND_REISSUE'||($a['requires_invoice_scope']??null)!==true)
                throw new \DomainException('REVIEW: fiscal preparation intent changed');
            $expected+=['fiscal_action'=>'RECTIFY_AND_REISSUE','requires_invoice_scope'=>true];
        }
        if ($fiscalIntent && (array_key_exists('fiscal_plan',$a)||array_key_exists('manual_fiscal_resolution',$a)))
            throw new \DomainException('REVIEW: mixed native and manual fiscal preparation');
        if (($a['requires_invoice_scope']??null)===true) $expected['requires_invoice_scope']=true;
        if (array_key_exists('fiscal_plan',$a)) {
            if (!in_array($a['fiscal_plan'],['MANUAL_REPLACEMENT',TransitionalCourseChangeFiscalResolution::PARTIAL_MULTI_MODE,TransitionalCourseChangeFiscalResolution::PARTIAL_MIXED_MODE],true)||($a['requires_invoice_scope']??null)!==true
                ||($a['fiscal_resolved']??null)!==true)
                throw new \DomainException('REVIEW: manual fiscal preparation has not been resolved');
            $expected['fiscal_plan']=$a['fiscal_plan'];
            if(TransitionalCourseChangeFiscalResolution::isPartialMulti($a))
                $expected+=TransitionalCourseChangeFiscalResolution::partialMultiIdentity($a);
        }
        $fees=TransitionalCourseChangeFiscalResolution::feePlan($a);
        if ($fees!==null) {
            $expected['fee_prior_cents']=$fees['prior'];$expected['fee_increment_cents']=$fees['increment'];
        }
        if (array_key_exists('source_fraction_sha256',$a)) {
            if (!is_string($a['source_fraction_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$a['source_fraction_sha256']))
                throw new \DomainException('REVIEW: invalid original fraction history reference');
            $expected['source_fraction_sha256']=$a['source_fraction_sha256'];
        }
        if (!is_array($prepared)||count($prepared)!==2||!is_array($scope)
            ||count($scope)!==count($expected)+2
            ||($prepared['reserved_idpag']??null)!==$a['baseline'][$dest]['idpag']
            ||!is_int($scope['source_price_cents']??null)||$scope['source_price_cents']<=0
            ||$scope['source_price_cents']>999999999999)
            throw new \DomainException('REVIEW: prepared operation changed');
        foreach (['approval_ref','fiscal_evidence_ref'] as $field) {
            $v=$scope[$field]??null;
            if (!is_string($v)||trim($v)!==$v||$v===''||strlen($v)>160
                ||preg_match('/[\x00-\x1f\x7f]/',$v))
                throw new \DomainException('REVIEW: invalid original approval reference');
        }
        if(array_key_exists('approval_ref',$a)&&$scope['approval_ref']!==$a['approval_ref'])
            throw new \DomainException('REVIEW: independent preparation approval changed');
        foreach (['paid_cents','destination_price_cents'] as $field) {
            if (!is_int($expected[$field])||$expected[$field]<=0||$expected[$field]>999999999999)
                throw new \DomainException('REVIEW: invalid approved preparation amount');
        }
        foreach ($expected as $field=>$value) {
            if (!array_key_exists($field,$scope)||$scope[$field]!==$value)
                throw new \DomainException('REVIEW: prepared operation changed');
        }
        if (TransitionalCourseChangeEventBinding::digest($scope)!==($job['request_hash']??null))
            throw new \DomainException('REVIEW: original preparation digest differs');
        return $scope;
    }

    /** New staged rows require positive original fence evidence. Legacy
     * checkpoints without proof are REVIEW rather than implicitly trusted.
     * The owner also independently checks live all-channel exclusion.
     */
    public static function assertStageProof(array $a,array $job):void
    {
        $scope=self::preparedScope($a,$job);
        self::assertStageProofScope($scope,$job,$a['destination'],$a['baseline'][$a['destination']]['idpag'],
            $a['academic']['stage_sha256']??null);
    }

    /** Read-only validation of the persisted preparation reservation.
     * Used by evidence discovery before the monetary/fiscal signatures exist;
     * assertStageProof above still checks the entire approved scope at execution. */
    public static function assertStageProofScope(array $scope,array $job,int $destination,int $destinationIdpag,mixed $stageHash):void
    {
        if (!self::sha($job['request_hash']??null)||!self::sha($job['snapshot_hash']??null)
            ||TransitionalCourseChangeEventBinding::digest($scope)!==$job['request_hash']
            ||$destination<1||$destinationIdpag<1||$scope['origin']===$destination
            ||$scope['source_idpag']===$destinationIdpag)
            throw new \DomainException('REVIEW: original reservation differs');
        $reservation=['schema'=>'UC071_STAGE_RESERVATION_V1','operation_key'=>$scope['operation_key'],
            'origin'=>$scope['origin'],'actor'=>$scope['actor'],'source_idpag'=>$scope['source_idpag'],
            'reserved_idpag'=>$destinationIdpag,'request_hash'=>$job['request_hash'],
            'snapshot_hash'=>$job['snapshot_hash']];
        $proof=json_decode((string)($job['paid_stage']??''),true,16,JSON_THROW_ON_ERROR);
        if (!is_array($proof)||count($proof)!==5||($proof['schema']??null)!=='UC071_STAGE_PROOF_V1'
            ||($proof['reservation_sha256']??null)!==TransitionalCourseChangeEventBinding::digest($reservation)
            ||($proof['destination']??null)!==$destination
            ||($proof['destination_idpag']??null)!==$reservation['reserved_idpag']
            ||!is_string($proof['evidence_ref']??null)||trim($proof['evidence_ref'])!==$proof['evidence_ref']
            ||$proof['evidence_ref']===''||strlen($proof['evidence_ref'])>160
            ||preg_match('/[\x00-\x1f\x7f]/',$proof['evidence_ref'])
            ||$stageHash!==TransitionalCourseChangeEventBinding::digest($proof))
            throw new \DomainException('REVIEW: original fenced staging proof differs');
    }

    public static function sourceIdentity(array $row):string
    {
        return self::digest(['id'=>(int)$row['ID'],'idpag'=>(int)$row['IDPAG'],
            'edition'=>[(int)$row['ANY'],(string)$row['MES'],(string)$row['CURS']],
            'group'=>(string)$row['Grup'],'user'=>(string)$row['usuari']]);
    }

    public static function assertSource(array $a,array $row,bool $closed):void
    {
        $academic=$a['academic'];
        if (self::sourceIdentity($row)!==$academic['source_identity_sha256']
            ||!in_array((string)($row['CERTIFICAT']??''),['','0'],true)
            ||($row['state']??null)!==($closed?'C':$academic['source_state'])
            ||(string)($row['PERENNE']??'')!==($closed?'X':$academic['source_perenne'])
            ||($closed?($row['DATA_BAIXA']===null||$row['QUI_BAIXA']!==$a['actor']
                ||!str_ends_with((string)$row['MOTIU_BAIXA'],$academic['reason'])):($row['DATA_BAIXA']!==null)))
            throw new \DomainException('REVIEW: academic source changed');
    }

    private static function proof(array $a,array $job,array $checkpoint):array
    {
        return ['event'=>$a['event'],'origin'=>$a['origin'],'destination'=>$a['destination'],
            'approval_sha256'=>TransitionalCourseChangeEventBinding::digest($a),
            'checkpoint_sha256'=>self::digest($checkpoint),
            'moodle_plan_sha256'=>$a['academic']['moodle_plan_sha256'],
            'request_hash'=>$job['request_hash'],'snapshot_hash'=>$job['snapshot_hash']];
    }

    public static function digest(array $v):string
    {
        return TransitionalCourseChangeEventBinding::digest(['value'=>$v]);
    }

    private static function sha(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }
}


