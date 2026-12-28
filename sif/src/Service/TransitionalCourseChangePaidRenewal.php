<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/** CLI discovery of an already committed paid change. This does not grant
 * authority to execute: only the same independently signed original can
 * be renewed, and the ordinary owner still verifies every live fence. */
final class TransitionalCourseChangePaidRenewal
{
    private static function check(bool $ok):void
    { if (!$ok) throw new \DomainException('REVIEW: committed paid renewal differs'); }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        self::check($q!==false&&$q->execute($args));
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function digest(array $a):string
    { return TransitionalCourseChangeEventBinding::digest($a); }

    private static function uuid(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1; }

    /** Only unfinished WEB jobs, including a committed SIF terminal whose
     * final WEB CAS was interrupted. Never renew a completed WEB job. */
    public static function assertPhasePair(string $status,string $phase):void
    {
        if ($status==='COMPLETED') self::check($phase==='PAID_MOODLE_ACKNOWLEDGED');
        else TransitionalCourseChangeOwner::resumeMode($status,$phase);
    }

    public static function assertRenewalCandidate(array $packet,array $a):void
    {
        self::check(($packet['schema']??null)==='UC071_PAID_RENEWAL_V1'
            &&($packet['status']??null)==='INDEPENDENT_RENEWAL_REQUIRED'
            &&self::uuid($packet['event']??null)
            &&!array_key_exists('event',$a)&&($a['origin_kind']??null)==='COURSE_CHANGE'
            &&($a['approved']??null)===true&&is_int($a['amounts']['paid']??null)&&$a['amounts']['paid']>0
            &&($a['operation_key']??null)===($packet['operation_key']??null)
            &&($a['actor']??null)===($packet['actor']??null)
            &&($packet['original_approval_sha256']??null)===self::digest($a)
            &&($packet['event_approval_sha256']??null)===$packet['original_approval_sha256']
            &&is_array($packet['paid_renewal_candidate']??null));
        $unsigned=$a;unset($unsigned['approved']);
        self::check(self::digest($unsigned)===self::digest($packet['paid_renewal_candidate']));
        self::assertPhasePair($packet['sif_status'],$packet['preparation_phase']);
    }

    /** Read exact unscoped batch and CONSUMES; don't call a transfer writer
     * to discover whether an expired approval ever committed. */
    private static function unscopedMovements(PDO $sif,array $p,array $payload):array
    {
        $key=$payload['idempotency_key'];
        $children=TransitionalEnrollmentFundTransferGuard::batchChildren($payload,$p['parts'],$p['roots']);
        $prefix='FUND|1986|BATCH|'.hash('sha256',strtolower($key)).'|';
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        $anchor=$repo->findByIdempotencyKey($sif,$key,true);
        self::check($anchor!==null);
        $keys=array_column(self::rows($sif,'SELECT IDEMPOTENCY_KEY FROM enrollment_fund_movement
            WHERE IDEMPOTENCY_KEY LIKE ? ORDER BY IDEMPOTENCY_KEY LIMIT 101 FOR UPDATE',[$prefix.'%']),'IDEMPOTENCY_KEY');
        $keys[]=$key;$expected=array_keys($children);
        sort($keys,SORT_STRING);sort($expected,SORT_STRING);
        self::check($keys===$expected);
        $moves=[];
        foreach ($children as $childKey=>$child) {
            $row=$childKey===$key?$anchor:$repo->findByIdempotencyKey($sif,$childKey,true);
            $input=(new EnrollmentFundTransferPayloadBuilder())->build($child['input']);
            self::check($row!==null&&($row['IDEMPOTENCY_KEY']??null)===$childKey
                &&self::uuid($row['UUID_MOVEMENT']??null)&&($row['MOVEMENT_TYPE']??null)==='INTERNAL_TRANSFER'
                &&(int)$row['ORDRE']===$input['order']&&(int)$row['ID_INSC_ORIGEN']===$input['id_insc_origin']
                &&(int)$row['ID_INSC_DESTI']===$input['id_insc_destination']
                &&(string)$row['IMPORT']===$input['amount']&&$row['CURRENCY']==='EUR'
                &&$row['UUID_OPERATION']===$input['uuid_operation']&&$row['CORRELATION_ID']===$input['correlation_id']);
            foreach (['UUID_PAYMENT','UUID_CREDIT','UUID_FACTURA','ID_FACTURA_LINIA','SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA'] as $f)
                self::check(array_key_exists($f,$row)&&$row[$f]===null);
            $uuid=$row['UUID_MOVEMENT'];
            self::check(self::rows($sif,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement
                WHERE MOVEMENT_TYPE='REVERSAL' AND REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE",[$uuid])===[]);
            $parts=[];
            foreach (self::rows($sif,"SELECT UUID_SOURCE_MOVEMENT,IMPORT FROM enrollment_fund_movement_provenance
                WHERE UUID_MOVEMENT=? AND RELATION_TYPE='CONSUMES' ORDER BY ID LIMIT 257 FOR UPDATE",[$uuid]) as $edge) {
                $lot=$edge['UUID_SOURCE_MOVEMENT'];$amount=(string)$edge['IMPORT'];
                self::check(self::uuid($lot)&&!isset($parts[$lot])&&preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$amount)===1);
                $parts[$lot]=(int)str_replace('.','',$amount);
            }
            TransitionalEnrollmentFundTransferGuard::assertSamePlan($child['parts'],$parts);
            $moves[]=$uuid;
        }
        return $moves;
    }

    /** Full original scope, journal and closure read under existing owner
     * locks and disposable transactions. The caller rolls back both sessions.
     * The shared projector's explicit replay=true branch only verifies an
     * existing PREPARE; even a missing projection cannot append one here. */
    public static function captureLocked(PDO $sif,PDO $web,array $request,array $job,array $intent,
        array $row,array $historical):array
    {
        self::check(PHP_SAPI==='cli'&&getenv('SIF_ENV')==='development'&&$sif!==$web
            &&$sif->inTransaction()&&$web->inTransaction()
            &&is_array($historical['approval']??null)&&is_int($historical['issued']??null)
            &&is_int($historical['expires']??null)&&$historical['issued']<=time()
            &&$historical['expires']>$historical['issued']);
        $signed=$historical['approval'];
        $origin=(int)$request['source_id'];$destination=(int)$job['target_id'];
        $actor=$request['actor'];$key=$request['operation_key'];$event=$row['UUID_EVENT'];
        $status=$row['STATUS'];$phase=$job['phase'];
        self::check(!array_key_exists('event',$signed)&&self::uuid($event)
            &&($signed['operation_key']??null)===$key&&($signed['request_input_hash']??null)===$request['input_hash']
            &&($signed['baseline'][$origin]['idpag']??null)===(int)$request['source_idpag']
            &&($intent['amounts']['paid']??0)>0&&is_string($request['sif_attempted_at']??null));
        PendingRefundRegistration::devSessionIdentity($sif,$web);
        foreach (array_merge([['web','intra-cc-command-2007:'.$origin]],TransitionalCourseChangeOwner::lockPlan($origin,$destination))
            as [$side,$name]) {
            $locks=self::rows($side==='sif'?$sif:$web,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0) AS ok',[$name]);
            self::check(count($locks)===1&&(int)$locks[0]['ok']===1);
        }
        self::assertPhasePair($status,$phase);
        $a=$signed+['event'=>$event];
        $p=TransitionalCourseChangeFunds::approvedPartition($a,$event,$actor,$origin,$destination);
        $scope=TransitionalCourseChangeAcademicClosure::assertJob($a,$job);
        TransitionalCourseChangeAcademicClosure::assertStageProof($a,$job);
        $t=$intent['input']['target'];$d=$intent['input']['draft'];
        self::check($a['target_edition']===[$t['year'],$t['month'],$t['course']]
            &&$a['academic']['reason']===$d['reason']&&$scope['source_price_cents']===$d['expected'][2]
            &&array_sum($p['parts'])===$intent['amounts']['destination_paid']
            &&array_sum($p['reserve_parts'])===$intent['amounts']['reserved_at_origin']);
        foreach (['price','fee','paid','due','refund','treatment'] as $f)
            self::check(array_key_exists($f,$a['amounts'])&&$a['amounts'][$f]===$intent['amounts'][$f]);

        $terminal=$status==='COMPLETED';$academic=$status!=='ECONOMIC_PENDING';
        $ack=$terminal||$status==='COMMUNICATION_PENDING';
        TransitionalCourseChangeEventBinding::assertLocked($sif,$a,$event,$actor,$origin,$destination,$academic,$ack,$terminal);
        $repo=new CourseChangeRepository(new UuidGenerator());
        $history=$repo->phases($sif,$event);
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($p['input']);
        if (isset($p['invoice_scope_proposal'])) {
            $seal=TransitionalEnrollmentInvoiceScopeJournal::load($sif,$key,true);
            self::check($seal!==null&&$seal['manifest']['proposal']===$p['invoice_scope_proposal']
                &&$seal['manifest']['payload']===$payload&&$seal['manifest']['decision_event_uuid']===$event
                &&$seal['manifest']['decision_sha256']===self::digest($signed));
            $moves=TransitionalEnrollmentFundTransferGuard::verifyDurableScopedBatchInTransaction($sif,$key)['movement_uuids'];
        } else $moves=self::unscopedMovements($sif,$p,$payload);

        // Explicit replay (existing journal required); no new projection.
        $projector=new TransitionalEnrollmentPaymentProjection();
        $plan=TransitionalCourseChangeFunds::assertRecoveryPlan($p,
            $projector->prepareTransfer($sif,$moves,$p['baseline'],[],true));
        $journal=$projector->load($sif,$plan['operation']);
        self::check($journal!==null&&$journal['plan']===$plan&&(!$academic||$journal['acknowledged']));
        $closed=$phase!=='PAID_DESTINATION_STAGED';
        TransitionalCourseChangeNoticeCompletion::assertStorage($web);
        $notice=self::rows($web,'SELECT event_id,scope_sha256,manifest,revision,progress
            FROM intra_dev.intra_course_change_notice_2007 WHERE event_id=? FOR UPDATE',[$event]);
        self::check(count($notice)<=1);
        $notice=$notice[0]??null;
        $accepted=$ack&&TransitionalCourseChangeNoticeCompletion::acceptedCandidate($event,$notice);
        // An accepted notice or terminal may precede a later legitimate PAY.
        // Leave the terminal identity checks to NoticeCompletion; do not
        // mistake current PAGAMENT/fraction flags for the original baseline.
        if (!$terminal&&!$accepted)
            TransitionalCourseChangeEventBinding::assertWebIdentity($sif,$web,$a,$origin,$destination,false,$closed);

        $closure=null;$moodle=null;
        if ($academic) {
            $economic=json_decode((string)$history[2]['DETAILS_JSON'],true,16,JSON_THROW_ON_ERROR);
            $acks=$journal['ack_events'];ksort($acks,SORT_NUMERIC);
            $expected=['approval_sha256'=>self::digest($signed),'projection_operation'=>$plan['operation'],
                'projection_sha256'=>$plan['sha256'],'ack_events'=>$acks];
            if ($p['reserve_parts']!==[]) {
                self::check(is_string($economic['surplus_case_sha256']??null)
                    &&preg_match('/^[a-f0-9]{64}$/D',$economic['surplus_case_sha256'])===1);
                $expected['surplus_case_sha256']=$economic['surplus_case_sha256'];
            }
            TransitionalCourseChangeAcademicHandoff::assertCheckpoint($history[2],$expected,$actor);
            if ($closed) {
                $closure=['event'=>$event,'origin'=>$origin,'destination'=>$destination,'approval_sha256'=>self::digest($signed),
                    'checkpoint_sha256'=>TransitionalCourseChangeAcademicClosure::digest($economic),
                    'moodle_plan_sha256'=>$a['academic']['moodle_plan_sha256'],'request_hash'=>$job['request_hash'],
                    'snapshot_hash'=>$job['snapshot_hash']];
                self::check(TransitionalCourseChangeAcademicClosure::digest($closure)===
                    TransitionalCourseChangeAcademicClosure::digest(json_decode((string)$job['paid_academic'],true,16,JSON_THROW_ON_ERROR)));
                $moodlePlan=json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
                $proof=TransitionalCourseChangeMoodleCheckpoint::checkpoint($a,$closure,$moodlePlan,
                    TransitionalCourseChangeMoodleCheckpoint::receipt($moodlePlan));
                if ($phase==='PAID_MOODLE_PENDING') self::check($job['paid_moodle']===null);
                else {
                    TransitionalCourseChangeMoodleCheckpoint::assertStored($job,$proof,$terminal);
                    $moodle=TransitionalCourseChangeAcademicClosure::digest($proof);
                    if ($ack) {
                        $details=['target_enrollment_id'=>$destination,'approval_sha256'=>$closure['approval_sha256'],
                            'economic_checkpoint_sha256'=>$closure['checkpoint_sha256'],
                            'web_closure_sha256'=>TransitionalCourseChangeAcademicClosure::digest($closure),'moodle_ack_sha256'=>$moodle];
                        TransitionalCourseChangeAcademicAck::assertPhase($history[3],$details,$actor);
                        if ($accepted) {
                            $fingerprint=TransitionalCourseChangeNoticeCompletion::scopeDigest($event,self::digest($signed),
                                $plan['sha256'],$a['notice_data_sha256']);
                            $receipt=TransitionalCourseChangeNoticeCompletion::receipt($event,$fingerprint,$notice);
                            TransitionalCourseChangeNoticeCompletion::assertSelection($event,$a['academic']['source_state'],$d['skip'],
                                json_decode($notice['progress'],true,8,JSON_THROW_ON_ERROR));
                            if ($terminal) TransitionalCourseChangeNoticeCompletion::assertTerminal($history[4],
                                $receipt+['academic_ack_sha256'=>TransitionalCourseChangeAcademicClosure::digest($details)],$actor);
                        }
                    }
                }
            }
        }
        self::check(!$terminal||$accepted);
        $unsigned=$signed;unset($unsigned['approved']);
        return ['schema'=>'UC071_PAID_RENEWAL_V1','status'=>'INDEPENDENT_RENEWAL_REQUIRED',
            'operation_key'=>$key,'actor'=>$actor,'event'=>$event,'sif_status'=>$status,'preparation_phase'=>$phase,
            'previous_issued'=>$historical['issued'],'previous_expires'=>$historical['expires'],
            'original_approval_sha256'=>self::digest($signed),'event_approval_sha256'=>$row['PREVIEW_FINGERPRINT'],
            'projection_sha256'=>$plan['sha256'],'projection_acknowledged'=>$journal['acknowledged'],
            'projection_journal_sha256'=>self::digest($journal),'web_job_sha256'=>self::digest($job),
            'event_history_sha256'=>self::digest($history),'moodle_sha256'=>$moodle,
            'notice_sha256'=>$notice===null?null:self::digest($notice),'paid_renewal_candidate'=>$unsigned];
    }
}
