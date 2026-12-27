<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;

/**
 * #2007 reuses the UC071 event and enrollment mutex, not the definitive
 * economic planner. Only an independently authorized, private server owner
 * with existing CURS/FLOW/WEB locks may register an approval. No HTTP entry,
 * fiscal operation, payment, academic transition or COMMIT here.
 */
final class TransitionalCourseChangeEventBinding
{
    /** Preserve list order and canonicalize maps for a stable approval digest.
     * No private receipt, name, notes or grant payload is stored in this event;
     * its independently authorized original must remain available to the owner.
     */
    public static function digest(array $approval):string
    {
        unset($approval['event']); // assigned by the existing event repository
        self::canonicalize($approval);
        return hash('sha256',json_encode($approval,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    private static function canonicalize(array &$value):void
    {
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        foreach ($value as &$item) {
            if (is_array($item)) self::canonicalize($item);
            elseif (!is_null($item) && !is_string($item) && !is_int($item) && !is_bool($item))
                throw new \DomainException('REVIEW: unsupported approval value');
        }
        unset($item);
    }

    /** First registration only, after the trusted owner stages a destination
     * and records the independently approved no-scope/no-fiscal-effect plan.
     * An already registered event can be reread with assertLocked; do not
     * reconstruct an approval from WEB or a browser preview.
     */
    public static function record(PDO $sif,PDO $web,array $approval,string $actor,
        int $origin,int $destination):array
    {
        self::locked($sif,$web);
        if (array_key_exists('event',$approval) || !is_string($approval['uuid_operation']??null))
            throw new \DomainException('REVIEW: event must be assigned by repository');
        // Validate the exact monetary partition before persisting its digest.
        // uuid_operation is the independent operation identity, not UUID_EVENT.
        $validation=$approval+['event'=>$approval['uuid_operation']];
        $p=TransitionalCourseChangeFunds::approvedPartition($validation,$validation['event'],$actor,$origin,$destination);
        self::assertFiscalEnvelope($approval);
        $sourceCourse=self::course($approval['source_edition']??null);
        $targetCourse=self::course($approval['target_edition']??null);
        if ($approval['source_edition']===$approval['target_edition'])
            throw new \DomainException('REVIEW: identical course edition');
        $repo=new CourseChangeRepository(new UuidGenerator());
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin,$destination]);
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
        foreach ($ids as $id) $repo->lockEnrollment($sif,$id);
        $digest=self::digest($approval);
        $key=$p['input']['idempotency_key'];
        $existing=$repo->findByIdempotencyKey($sif,$key,true);
        foreach ($ids as $id) {
            $active=$repo->activeForEnrollment($sif,$id);
            if ($active!==null && ($existing===null || $active['UUID_EVENT']!==$existing['UUID_EVENT']))
                throw new \DomainException('REVIEW: another course change is pending');
        }
        if ($existing!==null) {
            $a=$approval+['event'=>$existing['UUID_EVENT']];
            self::assertLocked($sif,$a,$existing['UUID_EVENT'],$actor,$origin,$destination);
            return ['event'=>$existing['UUID_EVENT'],'reused'=>true];
        }
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,$ids);
        self::assertWebIdentity($sif,$web,$approval,$origin,$destination,true);
        self::locked($sif,$web);
        $parent=$repo->latestForEnrollment($sif,$origin);
        $fiscal=$approval['fiscal_action'];$facts=null;
        if($fiscal==='RECTIFY_AND_REISSUE')$facts=TransitionalCourseChangeFiscalHandoff::facts($sif,
            TransitionalCourseChangeFiscalHandoff::envelope($approval),$origin,$destination,$approval['amounts']['price']);
        $sp='course2007_event_'.bin2hex(random_bytes(8));
        if ($sif->exec('SAVEPOINT '.$sp)===false) throw new \RuntimeException('Event savepoint unavailable');
        try {
            $decision=['mode'=>'TRANSITIONAL_2007','approval_sha256'=>$digest,'target_enrollment_id'=>$destination,
                'uuid_operation'=>$approval['uuid_operation'],'fiscal_action'=>$fiscal];
            if($facts!==null){$decision['fiscal_documents']=$facts;$decision['fiscal_target_cents']=$approval['amounts']['price'];}
            if ($approval['requires_invoice_scope']) $decision['invoice_scope']='UC071_EXISTING_INVOICE_SCOPE_V1';
            $created=$repo->createOrReuse($sif,[
                'idempotency_key'=>$key,'source_enrollment_id'=>$origin,'parent_uuid_event'=>$parent['UUID_EVENT']??null,
                'source_course'=>$sourceCourse,'target_course'=>$targetCourse,'preview_fingerprint'=>$digest,
                'preview'=>['mode'=>'TRANSITIONAL_2007','approval_sha256'=>$digest],
                'decision'=>$decision,'economic_action'=>'TRANSITIONAL_FUNDS','fiscal_action'=>$fiscal,
                'status'=>'ECONOMIC_PENDING','actor_id'=>$actor,'actor_role'=>$approval['actor_role'],
                'correlation_id'=>'UC071|TRANSITIONAL|'.substr($digest,0,40),'reason'=>'TRANSITIONAL_2007',
            ]);
            $event=$created['row']['UUID_EVENT'];
            if ($created['idempotency_reused']!==false)
                throw new \DomainException('REVIEW: unexpected event reuse');
            $repo->bindTransitionalTarget($sif,$event,$destination);
            if($facts!==null)TransitionalCourseChangeFiscalHandoff::record($sif,$event,$facts);
            $repo->appendPhase($sif,$event,'CONFIRMATION','SUCCEEDED',['approval_sha256'=>$digest],$actor);
            $repo->appendPhase($sif,$event,'EVENT','COMMITTED',['target_enrollment_id'=>$destination],$actor);
            self::assertLocked($sif,$approval+['event'=>$event],$event,$actor,$origin,$destination);
            self::locked($sif,$web);
            if ($sif->exec('RELEASE SAVEPOINT '.$sp)===false) throw new \RuntimeException('Event savepoint release failed');
            return ['event'=>$event,'reused'=>false];
        } catch (\Throwable $e) {
            try {
                if (!$sif->inTransaction()||$sif->exec('ROLLBACK TO SAVEPOINT '.$sp)===false
                    ||$sif->exec('RELEASE SAVEPOINT '.$sp)===false||!$sif->inTransaction())
                    throw new \RuntimeException('Event rollback uncertain');
            } catch (\Throwable $cleanup) {
                throw new \RuntimeException('Rollback owning SIF transaction required',0,$e);
            }
            throw $e;
        }
    }

    public static function assertLocked(PDO $sif,array $approval,string $event,string $actor,
        int $origin,int $destination,bool $academicHandoff=false,bool $academicAck=false):void
    {
        if (getenv('SIF_ENV')!=='development'||!$sif->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning DEV event transaction required');
        $repo=new CourseChangeRepository(new UuidGenerator());
        $row=$repo->findByUuid($sif,$event,true);
        self::assertRow($row,$approval,$event,$actor,$origin,$destination,$academicHandoff,$academicAck);
        // No definitive planned effects may coexist with the transitional writer.
        if ($repo->movements($sif,$event)!==[]||($approval['fiscal_action']==='NONE'&&$repo->fiscalEffect($sif,$event)!==null))
            throw new \DomainException('REVIEW: definitive economic plan present');
        if($approval['fiscal_action']==='RECTIFY_AND_REISSUE'){
            $decision=json_decode($row['DECISION_JSON'],true,32,JSON_THROW_ON_ERROR);
            TransitionalCourseChangeFiscalHandoff::verify($sif,$event,$decision['fiscal_documents'],$origin,$destination,$decision['fiscal_target_cents']);
        }
        $phases=$repo->phases($sif,$event);
        $expected=[['CONFIRMATION','SUCCEEDED',['approval_sha256'=>self::digest($approval)]],
            ['EVENT','COMMITTED',['target_enrollment_id'=>$destination]]];
        $ack=$academicHandoff&&$academicAck&&$row['STATUS']==='COMMUNICATION_PENDING';
        $academic=$academicHandoff&&($row['STATUS']==='ACADEMIC_PENDING'||$ack);
        if (count($phases)!==count($expected)+($academic?1:0)+($ack?1:0))
            throw new \DomainException('REVIEW: transitional event phase history differs');
        foreach ($expected as $i=>$phase) {
            $saved=$phases[$i];
            if (($saved['PHASE']??null)!==$phase[0]||($saved['RESULT']??null)!==$phase[1]
                ||($saved['ACTOR_ID']??null)!==$actor
                ||json_decode((string)($saved['DETAILS_JSON']??''),true,16,JSON_THROW_ON_ERROR)!==$phase[2])
                throw new \DomainException('REVIEW: transitional event phase history differs');
        }
        // The academic owner additionally compares the entire ACK payload
        // with the locked shared journal before allowing any continuation.
        if ($academic && (($phases[2]['PHASE']??null)!=='ECONOMIC'
            ||($phases[2]['RESULT']??null)!=='ACKNOWLEDGED'
            ||($phases[2]['ACTOR_ID']??null)!==$actor))
            throw new \DomainException('REVIEW: missing academic handoff checkpoint');
        if ($ack && (($phases[3]['PHASE']??null)!=='ACADEMIC'
            ||($phases[3]['RESULT']??null)!=='COMPLETED'||($phases[3]['ACTOR_ID']??null)!==$actor))
            throw new \DomainException('REVIEW: missing original academic ACK');
    }

    /** Recheck the staged academic identity at every monetary entry.
     * Same student is an academic condition only, never ownership proof.
     * On recovery PAGAMENT may already be projected: #2182 owns that check.
     */
    public static function assertWebIdentity(PDO $sif,PDO $web,array $approval,int $origin,int $destination,
        bool $beforeEffect=false,bool $closedOrigin=false):void
    {
        self::locked($sif,$web);
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);$documents=[];
        $q=$web->prepare('SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE');
        if (!$q->execute([$origin])) throw new \RuntimeException('Staged WEB preparation unavailable');
        $jobs=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($jobs)!==1) throw new \DomainException('REVIEW: original staged WEB preparation required');
        $scope=TransitionalCourseChangeAcademicClosure::assertJob($approval,$jobs[0]);
        if ($closedOrigin===($jobs[0]['phase']==='PAID_DESTINATION_STAGED'))
            throw new \DomainException('REVIEW: WEB preparation phase differs from academic state');
        foreach ($ids as $id) {
            $edition=$id===$origin?$approval['source_edition']:$approval['target_edition'];
            $row=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
            if ($row['idpag']!==$approval['baseline'][$id]['idpag']
                || ($beforeEffect && $row['payment_cents']!==$approval['baseline'][$id]['before_cents'])
                || ($id===$origin && ($row['price_cents']!==$scope['source_price_cents']
                    || !in_array($row['state'],$closedOrigin?['C']:['0','1'],true)))
                || ($id===$destination && ($row['state']!=='0'||$row['price_cents']!==$approval['amounts']['price'])))
                throw new \DomainException('REVIEW: staged WEB enrollment differs');
            $q=$web->prepare('SELECT ID,IDPAG,ANY,MES,CURS,DNI,Grup,usuari,PERENNE,`INSC CURS` AS state,
                DATA_BAIXA,QUI_BAIXA,MOTIU_BAIXA,CERTIFICAT FROM inscripcions WHERE ID=? FOR UPDATE');
            if (!$q->execute([$id])) throw new \RuntimeException('Course edition unavailable');
            $rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1 || [(int)$rows[0]['ANY'],(string)$rows[0]['MES'],(string)$rows[0]['CURS']]!==$edition
                || !is_string($rows[0]['DNI'])||trim($rows[0]['DNI'])==='')
                throw new \DomainException('REVIEW: course edition or student changed');
            if ($id===$origin) TransitionalCourseChangeAcademicClosure::assertSource($approval,$rows[0],$closedOrigin);
            $documents[$id]=$rows[0]['DNI'];
        }
        if ($documents[$origin]!==$documents[$destination])
            throw new \DomainException('REVIEW: different academic student');
        self::locked($sif,$web);
    }

    public static function assertRow(?array $row,array $approval,string $event,string $actor,
        int $origin,int $destination,bool $academicHandoff=false,bool $academicAck=false):void
    {
        self::assertFiscalEnvelope($approval);
        if ($row===null||($approval['event']??null)!==$event||($approval['actor']??null)!==$actor
            ||($approval['origin']??null)!==$origin||($approval['destination']??null)!==$destination
            ||($row['UUID_EVENT']??null)!==$event||($row['ACTOR_ID']??null)!==$actor
            ||!in_array($row['STATUS']??null,$academicHandoff?($academicAck?['ACADEMIC_PENDING','COMMUNICATION_PENDING']:['ECONOMIC_PENDING','ACADEMIC_PENDING']):['ECONOMIC_PENDING'],true)
            ||($row['ECONOMIC_ACTION']??null)!=='TRANSITIONAL_FUNDS'||($row['FISCAL_ACTION']??null)!==$approval['fiscal_action']
            ||(string)($row['SOURCE_ENROLLMENT_ID']??'')!==(string)$origin
            ||(string)($row['TARGET_ENROLLMENT_ID']??'')!==(string)$destination
            ||($row['IDEMPOTENCY_KEY']??null)!==($approval['operation_key']??null)
            ||($row['SOURCE_COURSE']??null)!==self::course($approval['source_edition']??null)
            ||($row['TARGET_COURSE']??null)!==self::course($approval['target_edition']??null)
            ||($row['ACTOR_ROLE']??null)!==$approval['actor_role'])
            throw new \DomainException('REVIEW: durable course change identity differs');
        $decision=json_decode((string)($row['DECISION_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        $digest=self::digest($approval);
        if (!is_array($decision)||($decision['mode']??null)!=='TRANSITIONAL_2007'
            ||($decision['approval_sha256']??null)!==$digest
            ||($decision['target_enrollment_id']??null)!==$destination
            ||($decision['uuid_operation']??null)!==($approval['uuid_operation']??null)
            ||($decision['invoice_scope']??null)!==($approval['requires_invoice_scope']?'UC071_EXISTING_INVOICE_SCOPE_V1':null)
            ||($decision['fiscal_action']??null)!==$approval['fiscal_action']
            ||($row['PREVIEW_FINGERPRINT']??null)!==$digest)
            throw new \DomainException('REVIEW: durable course change approval changed');
        if($approval['fiscal_action']==='RECTIFY_AND_REISSUE'){
            $d=TransitionalCourseChangeFiscalHandoff::envelope($approval);
            if(($decision['fiscal_target_cents']??null)!==$approval['amounts']['price']||!is_array($decision['fiscal_documents']??null))
                throw new \DomainException('REVIEW: missing fiscal handoff');
            if(TransitionalCourseChangeMultiFiscalHandoff::isMulti($d))
                TransitionalCourseChangeMultiFiscalHandoff::assertEnvelope($decision['fiscal_documents'],$d);
            else foreach($d as $k=>$v)if(($decision['fiscal_documents'][$k]??null)!==$v)throw new \DomainException('REVIEW: fiscal scope differs');
        } elseif(isset($decision['fiscal_documents'])||isset($decision['fiscal_target_cents']))throw new \DomainException('REVIEW: unexpected fiscal handoff');
    }

    /** Only an already independently approved no-effect decision enters this
     * narrow binding. Never infer it from the equal-price commercial quote. */
    private static function assertFiscalEnvelope(array $a):void
    {
        if (($a['approved']??null)!==true||($a['fiscal_resolved']??null)!==true
            ||!is_bool($a['requires_invoice_scope']??null)||!in_array($a['fiscal_action']??null,['NONE','RECTIFY_AND_REISSUE'],true)
            ||!is_string($a['fiscal_evidence_ref']??null)||trim($a['fiscal_evidence_ref'])===''
            ||strlen($a['fiscal_evidence_ref'])>160||!is_string($a['actor_role']??null)
            ||trim($a['actor_role'])===''||strlen($a['actor_role'])>100)
            throw new \DomainException('REVIEW: independent fiscal evidence required');
        if($a['fiscal_action']==='RECTIFY_AND_REISSUE')TransitionalCourseChangeFiscalHandoff::envelope($a);
        elseif(array_key_exists('fiscal_documents',$a))throw new \DomainException('REVIEW: unexpected fiscal handoff');
        if ($a['requires_invoice_scope']) {
            if (!is_array($a['invoice_scope']??null)) throw new \DomainException('REVIEW: missing invoice scope approval');
            TransitionalCourseChangeScopedTransfer::scope($a);
        } elseif (array_key_exists('invoice_scope',$a)) {
            throw new \DomainException('REVIEW: unexpected invoice scope approval');
        }
    }

    private static function course(mixed $edition):string
    {
        if (!is_array($edition)||!array_is_list($edition)||count($edition)!==3
            ||!is_int($edition[0])||$edition[0]<1900||$edition[0]>9999)
            throw new \DomainException('REVIEW: invalid course edition');
        foreach ([1=>32,2=>64] as $i=>$max) {
            if (!is_string($edition[$i])||trim($edition[$i])!==$edition[$i]||$edition[$i]===''
                ||strlen($edition[$i])>$max||preg_match('/[\x00-\x1f\x7f]/',$edition[$i]))
                throw new \DomainException('REVIEW: invalid course edition');
        }
        return $edition[2];
    }

    private static function locked(PDO $sif,PDO $web):void
    {
        if (getenv('SIF_ENV')!=='development'||$sif===$web||!$sif->inTransaction()||!$web->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning DEV SIF and WEB transactions required');
    }
}
