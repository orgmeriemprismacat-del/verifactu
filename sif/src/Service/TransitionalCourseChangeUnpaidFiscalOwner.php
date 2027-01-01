<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;

/** Staged zero-paid UC071 with a real pre-issued new F1 and fee line.
 * Uses the existing order of CURS/checkout/WEB locks and durable journal.
 * No shared monetary writer, FLOW PREPARE, V5 or additional consent.
 * One durable state per transaction; SIF and WEB never assume a distributed
 * commit. An uncertain result is reconciled by the original operation key. */
final class TransitionalCourseChangeUnpaidFiscalOwner
{
    private static function check(bool $ok):void
    { if (!$ok) throw new \DomainException('REVIEW: unpaid fiscal execution requires reconciliation'); }
    private static function rows(PDO $db,string $sql,array $args=[]):array
    { $q=$db->prepare($sql);self::check($q!==false&&$q->execute($args));return $q->fetchAll(PDO::FETCH_ASSOC); }
    private static function one(PDO $db,string $sql,array $args=[]):?array
    { $r=self::rows($db,$sql,$args);self::check(count($r)<=1);return $r[0]??null; }
    private static function scalar(PDO $db,string $sql,array $args=[]):mixed
    { $q=$db->prepare($sql);self::check($q!==false&&$q->execute($args));return $q->fetchColumn(); }
    private static function digest(array $v):string
    { return TransitionalCourseChangeEventBinding::digest($v); }
    private static function eq(array $a,array $b):bool
    { return self::digest($a)===self::digest($b); }

    /** Existing authenticated transitional endpoint routes only a confirmed
     * zero-paid positive-fee intent here. The original signed authority is
     * reread at every checkpoint, not reconstructed from the modal. */
    public function advanceSigned(PDO $journal,int $origin,\Closure $open,array $audit,?\Closure $channel,
        \Closure $moodle,\Closure $deliver,array $payConfig):array
    {
        self::check(getenv('SIF_ENV')==='development'&&getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')==='1'
            &&!$journal->inTransaction()&&$journal->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&in_array($journal->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            &&self::scalar($journal,"SELECT DATABASE()='web_dev' AND @@autocommit=1")==1&&$origin>0);
        TransitionalCourseChangeNoticeCompletion::assertStorage($journal);
        $lock='intra-cc-command-2007:'.$origin;
        self::check((int)self::scalar($journal,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0)',[$lock])===0);
        self::check((int)self::scalar($journal,'SELECT GET_LOCK(?,0)',[$lock])===1);
        try {
            $r=self::one($journal,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=?',[$origin]);
            $j=self::one($journal,'SELECT * FROM intra_course_change_2007 WHERE source_id=?',[$origin]);
            self::check($r!==null&&$j!==null&&($audit['actor_id']??null)===$r['actor']&&(int)$j['target_id']>0);
            $intent=TransitionalCourseChangeEvidenceContext::intent($r,$origin,$r['operation_key'],$r['actor']);
            self::check($intent['amounts']['paid']===0&&$intent['amounts']['fee']>=0);
            $seen=new \WeakMap();$seen[$journal]=true;
            $fresh=static function()use($open,$seen):array {
                $pair=$open();
                foreach (['sif','web'] as $side) {
                    $db=$pair[$side]??null;
                    self::check($db instanceof PDO&&!isset($seen[$db])&&!$db->inTransaction()
                        &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
                        &&in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
                        &&self::scalar($db,'SELECT DATABASE()')===$side.'_dev');
                    $seen[$db]=true;
                }
                self::check($pair['sif']!==$pair['web']);return $pair;
            };
            return TransitionalCourseChangeOriginalApproval::withCurrent($r['operation_key'],$r['actor'],
                function(\Closure $read)use($fresh,$r,$j,$channel,$moodle,$deliver,$payConfig,$journal,$lock):array {
                    $started=hrtime(true);
                    for ($i=0;$i<9;++$i) {
                        self::check((int)self::scalar($journal,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0)',[$lock])===1);
                        $p=$fresh();$out=$this->step($p['sif'],$p['web'],$r,(int)$j['target_id'],$read,$channel,$moodle,null,$payConfig);
                        if (isset($out['notice_context'])) {
                            $c=$out['notice_context'];
                            $resolve=function(string $event,int $destination,int $idpag,string $email,int $due)use(
                                $fresh,$r,$j,$read,$channel,$moodle,$payConfig,$c):string {
                                self::check($event===$c['event']&&$destination===$c['destination']
                                    &&$idpag===$c['destination_idpag']&&$due===$c['price_cents']+$c['fee_cents']
                                    &&filter_var($email,FILTER_VALIDATE_EMAIL)!==false);
                                $p=$fresh();$payment=['event'=>$event,'destination'=>$destination,'idpag'=>$idpag,
                                    'due_cents'=>$due,'recipient_sha256'=>hash('sha256',strtolower(trim($email)))];
                                $out=$this->step($p['sif'],$p['web'],$r,(int)$j['target_id'],$read,$channel,$moodle,$payment,$payConfig);
                                self::check(($out['notice_context']??null)===$c&&is_string($out['payment_url']??null));
                                return $out['payment_url'];
                            };
                            $deliver($c,$r,$resolve);
                        }
                        if (in_array($out['status'],['COMPLETE','AWAITING_EVIDENCE'],true)
                            ||hrtime(true)-$started>=3000000000) break;
                    }
                    return ['status'=>$out['status']];
                });
        } finally { self::check((int)self::scalar($journal,'SELECT RELEASE_LOCK(?)',[$lock])===1); }
    }

    /** Zero history is real, not a balance calculation. Even offset or
     * reversed prior receipts exclude this path. */
    private static function noMoney(PDO $sif,array $ids,array $idpags):void
    {
        foreach ($ids as $i) {
            self::check((new PendingRefundCases($sif))->reservations($i)===[]
                &&self::one($sif,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement
                    WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$i,$i])===null);
        }
        foreach ($idpags as $idpag) self::check(self::one($sif,'SELECT UUID_PAYMENT FROM payment_transaction
            WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$idpag])===null);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,$ids);
    }

    private static function identities(PDO $web,array $a,bool $closed,bool $terminal):array
    {
        $o=$a['origin'];$d=$a['destination'];$rows=[];$ids=[$o,$d];sort($ids,SORT_NUMERIC);
        foreach ($ids as $i) {
            $r=self::one($web,'SELECT ID,IDPAG,DNI,ANY,MES,CURS,Grup,usuari,PERENNE,CERTIFICAT,
                `INSC CURS` AS state,DATA_BAIXA,QUI_BAIXA,MOTIU_BAIXA,FRACCIONAT,FRACCIO,
                FACTURA_RELACIONADA,`DATA PAG` AS paid_at FROM inscripcions WHERE ID=? FOR UPDATE',[$i]);
            self::check($r!==null&&is_string($r['DNI'])&&trim($r['DNI'])!==''
                &&(int)$r['IDPAG']===$a['baseline'][$i]['idpag']
                &&[(int)$r['ANY'],(string)$r['MES'],(string)$r['CURS']]===($i===$o?$a['source_edition']:$a['target_edition'])
                &&(int)(self::one($web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$r['IDPAG']])['ID']??0)===$i);
            if ($i===$o) TransitionalCourseChangeAcademicClosure::assertSource($a,$r,$closed);
            elseif (!$terminal) self::check($r['state']==='0'&&$r['DATA_BAIXA']===null
                &&(string)$r['FRACCIONAT']==='0'&&(string)$r['FRACCIO']==='0'
                &&TransitionalCourseChangeAcademicClosure::sourceIdentity($r)===$a['academic']['destination_identity_sha256']);
            $rows[$i]=$r;
        }
        self::check($rows[$o]['DNI']===$rows[$d]['DNI']);
        return $rows;
    }

    public static function closure(array $a,array $job,array $checkpoint):array
    {
        return ['event'=>$a['event'],'origin'=>$a['origin'],'destination'=>$a['destination'],
            'approval_sha256'=>self::digest($a),'checkpoint_sha256'=>TransitionalCourseChangeAcademicClosure::digest($checkpoint),
            'moodle_plan_sha256'=>$a['academic']['moodle_plan_sha256'],'request_hash'=>$job['request_hash'],
            'snapshot_hash'=>$job['snapshot_hash']];
    }

    public static function context(array $a,array $decision):array
    {
        $m=$a['amounts'];
        return ['schema'=>'UC071_UNPAID_FISCAL_NOTICE_CONTEXT_V1','event'=>$a['event'],
            'origin'=>$a['origin'],'destination'=>$a['destination'],'origin_idpag'=>$a['source_idpag'],
            'destination_idpag'=>$a['destination_idpag'],'approval_sha256'=>$decision['approval_sha256'],
            // Notice transport uses its existing digest slot. This is the
            // actual frozen zero obligation digest, not a FLOW projection.
            'projection_sha256'=>$decision['commercial_sha256'],'notice_data_sha256'=>$a['notice_data_sha256'],
            'source_state'=>$a['academic']['source_state'],'price_cents'=>$m['price'],'fee_cents'=>$m['fee'],
            'original_paid_cents'=>0,'destination_paid_cents'=>0,'reserved_at_origin_cents'=>0,
            'refund_cents'=>0,'treatment'=>'','surplus_case_id'=>null]+($m['fee']===0?[]:[
                'fee_prior_cents'=>$m['fee_prior'],'fee_increment_cents'=>$m['fee_increment']]);
    }

    /** A zero-money event may outlive the 15-minute signed packet (Moodle,
     * SMTP, crash). Renewal is evidence capture only. Check the original
     * independently signed bytes against the already committed event and
     * current durable WEB proofs under the existing owner locks. Never
     * execute using the historical/expired approval; re-sign exact bytes. */
    public static function renewalContext(PDO $sif,PDO $web,array $request,array $job,array $intent,
        array $row,array $historical):array
    {
        self::check(PHP_SAPI==='cli'&&getenv('SIF_ENV')==='development'&&$sif!==$web
            &&$sif->inTransaction()&&$web->inTransaction()
            &&is_array($historical['approval']??null)&&is_int($historical['issued']??null)
            &&is_int($historical['expires']??null)&&$historical['issued']<=$historical['expires']
            &&$historical['issued']<=time()
            &&in_array($job['phase']??null,['PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED'],true));
        $signed=$historical['approval'];$origin=(int)$request['source_id'];$destination=(int)$job['target_id'];
        self::check(($signed['origin']??null)===$origin&&($signed['destination']??null)===$destination
            &&($signed['operation_key']??null)===$request['operation_key']
            &&($signed['actor']??null)===$request['actor']&&($signed['request_input_hash']??null)===$request['input_hash']);
        PendingRefundRegistration::devSessionIdentity($sif,$web);
        foreach (array_merge([['web','intra-cc-command-2007:'.$origin]],TransitionalCourseChangeOwner::lockPlan($origin,$destination))
            as [$side,$name]) self::check((int)self::scalar($side==='sif'?$sif:$web,
                'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0)',[$name])===1);
        $a=TransitionalCourseChangeUnpaidFiscalPacket::bind($signed,$job);
        $scope=TransitionalCourseChangeAcademicClosure::assertJob($a,$job);
        TransitionalCourseChangeAcademicClosure::assertStageProof($a,$job);
        self::check(self::eq($a['amounts'],TransitionalCourseChangeUnpaidFiscalPacket::finalAmounts($intent['amounts'])));
        self::check($a['academic']['reason']===$intent['input']['draft']['reason']
            &&$scope['source_price_cents']===$intent['input']['draft']['expected'][2]);
        $a['event']=$row['UUID_EVENT'];
        $repo=new CourseChangeRepository(new UuidGenerator());
        $history=$repo->phases($sif,$a['event']);
        $decision=TransitionalCourseChangeUnpaidFiscalEvent::validate($row,$history,$destination,$a['destination_idpag'],$a,false);
        self::check($repo->movements($sif,$a['event'])===[]&&$repo->fiscalEffect($sif,$a['event'])===null);
        $status=$row['STATUS'];
        if ($status!=='COMPLETED') foreach ([$origin,$destination] as $id) {
            $active=$repo->activeForEnrollment($sif,$id);
            self::check($active===null||$active['UUID_EVENT']===$a['event']);
        }
        TransitionalCourseChangeNoticeCompletion::assertStorage($web);
        $notice=self::one($web,'SELECT event_id,scope_sha256,manifest,revision,progress
            FROM intra_dev.intra_course_change_notice_2007 WHERE event_id=? FOR UPDATE',[$a['event']]);
        $accepted=TransitionalCourseChangeNoticeCompletion::acceptedCandidate($a['event'],$notice);
        $terminal=$status==='COMPLETED'||($status==='COMMUNICATION_PENDING'&&$accepted);
        $closed=$job['phase']!=='PAID_DESTINATION_STAGED';
        $rows=self::identities($web,$a,$closed,$terminal);
        if (!$terminal) {
            $o=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$origin);
            $d=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$destination);
            self::check($o['payment_cents']===0&&$d['payment_cents']===0
                &&$o['price_cents']===$scope['source_price_cents']&&$d['price_cents']===$scope['destination_price_cents']
                &&$rows[$origin]['paid_at']===null&&$rows[$destination]['paid_at']===null
                &&TransitionalCourseChangeAcademicClosure::sourceFractionTerms($rows[$origin],0,$o['price_cents'],$scope['source_fraction_sha256']??null));
            if ($scope['source_invoice']===null)
                self::check(in_array((string)$rows[$origin]['FACTURA_RELACIONADA'],['','0'],true));
            self::noMoney($sif,[$origin,$destination],[$a['source_idpag'],$a['destination_idpag']]);
            $fiscal=TransitionalCourseChangeFiscalResolution::assertUnpaidLocked($sif,$scope,$destination,$a['unpaid_fiscal_resolution'],$a['destination_idpag']);
            self::check(self::eq($decision,TransitionalCourseChangeUnpaidFiscalEvent::decision($a,$fiscal))
                &&self::one($web,'SELECT enrollment_id FROM intra_course_cancellation_2008
                    WHERE enrollment_id IN (?,?) LIMIT 1 FOR UPDATE',[$origin,$destination])===null);
            if (!$closed) TransitionalCourseChangePaidNoticeRuntime::assertOriginalDigest($web,$request,$a);
        }
        $checkpoint=TransitionalCourseChangeUnpaidFiscalEvent::checkpoint($decision);
        $closure=self::closure($a,$job,$checkpoint);
        $moodle=null;
        if (!$closed) self::check($status==='ACADEMIC_PENDING'&&$job['paid_academic']===null&&$job['paid_moodle']===null);
        else {
            self::check(self::eq(json_decode((string)$job['paid_academic'],true,16,JSON_THROW_ON_ERROR),$closure));
            $plan=json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
            $expected=TransitionalCourseChangeMoodleCheckpoint::checkpoint($a,$closure,$plan,
                TransitionalCourseChangeMoodleCheckpoint::receipt($plan));
            if ($job['phase']==='PAID_MOODLE_PENDING')
                self::check($status==='ACADEMIC_PENDING'&&$job['paid_moodle']===null);
            else {
                TransitionalCourseChangeMoodleCheckpoint::assertStored($job,$expected,$status==='COMPLETED');
                $moodle=TransitionalCourseChangeAcademicClosure::digest($expected);
                if ($status!=='ACADEMIC_PENDING') {
                    $academic=['target_enrollment_id'=>$destination,'approval_sha256'=>$closure['approval_sha256'],
                        'economic_checkpoint_sha256'=>$closure['checkpoint_sha256'],
                        'web_closure_sha256'=>TransitionalCourseChangeAcademicClosure::digest($closure),'moodle_ack_sha256'=>$moodle];
                    TransitionalCourseChangeAcademicAck::assertPhase($history[3],$academic,$a['actor']);
                    if ($terminal) {
                        self::check($accepted&&$notice!==null);
                        $c=self::context($a,$decision);
                        $fingerprint=TransitionalCourseChangeNoticeCompletion::scopeDigest($a['event'],$c['approval_sha256'],
                            $c['projection_sha256'],$c['notice_data_sha256']);
                        $receipt=TransitionalCourseChangeNoticeCompletion::receipt($a['event'],$fingerprint,$notice);
                        TransitionalCourseChangeNoticeCompletion::assertSelection($a['event'],$a['academic']['source_state'],
                            $intent['input']['draft']['skip'],json_decode($notice['progress'],true,8,JSON_THROW_ON_ERROR));
                        if ($status==='COMPLETED') TransitionalCourseChangeNoticeCompletion::assertTerminal($history[4],
                            $receipt+['academic_ack_sha256'=>TransitionalCourseChangeAcademicClosure::digest($academic)],$a['actor']);
                    }
                }
            }
        }
        // The original approval is unchanged; the signer may only extend
        // its envelope lifetime. An expired file is not present authority.
        $unsigned=$signed;unset($unsigned['approved']);
        return ['schema'=>'UC071_EVIDENCE_CONTEXT_V1','status'=>'INDEPENDENT_RENEWAL_REQUIRED',
            'operation_key'=>$a['operation_key'],'actor'=>$a['actor'],'event'=>$a['event'],
            'preparation_phase'=>$job['phase'],'sif_status'=>$status,'previous_issued'=>$historical['issued'],
            'previous_expires'=>$historical['expires'],'original_approval_sha256'=>self::digest($signed),
            'event_approval_sha256'=>$decision['approval_sha256'],'commercial_sha256'=>$decision['commercial_sha256'],
            'academic_sha256'=>$closed?TransitionalCourseChangeAcademicClosure::digest($closure):null,
            'moodle_sha256'=>$moodle,'notice_sha256'=>$notice===null?null:self::digest($notice),
            'unpaid_fiscal_candidate'=>$unsigned];
    }

    private function step(PDO $sif,PDO $web,array $request,int $destination,\Closure $read,?\Closure $channel,
        \Closure $moodle,?array $payment,array $payConfig):array
    {
        $origin=(int)$request['source_id'];
        // Match the paid owner's edition -> enrollment lock order. A CUR010
        // cancellation must not race any zero-paid fiscal/academic checkpoint.
        return CourseCancellationIngressFence::withStagedCourseChange($sif,$web,$origin,$destination,
            fn(array $editionScope):array=>$this->stepLocked($sif,$web,$request,$destination,$read,
                $channel,$moodle,$payment,$payConfig,$editionScope));
    }

    private function stepLocked(PDO $sif,PDO $web,array $request,int $destination,\Closure $read,?\Closure $channel,
        \Closure $moodle,?array $payment,array $payConfig,array $editionScope):array
    {
        $origin=(int)$request['source_id'];$actor=$request['actor'];$key=$request['operation_key'];
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
        $sessions=PendingRefundRegistration::devSessionIdentity($sif,$web);$held=[];
        try {
            foreach (TransitionalCourseChangeOwner::lockPlan($origin,$destination) as [$side,$name]) {
                $db=$side==='sif'?$sif:$web;
                self::check(self::scalar($db,'SELECT IS_USED_LOCK(?)',[$name])===null
                    &&(int)self::scalar($db,'SELECT GET_LOCK(?,0)',[$name])===1);
                $held[]=[$db,$name];
            }
            self::check($sif->beginTransaction()&&$web->beginTransaction());
            $live=static function()use($sif,$web,$sessions,&$held,$editionScope):void {
                self::check($sif->inTransaction()&&$web->inTransaction());
                PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$sessions);
                foreach ($held as [$db,$name]) self::check((int)self::scalar($db,
                    'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0)',[$name])===1);
                foreach (array_unique(array_column($editionScope,'scope')) as $edition)
                    self::check((int)self::scalar($sif,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0)',
                        [\Prisma\Sif\Repository\EditionCancellationManifestRepository::editionLock($edition)])===1);
            };
            $live();
            $fresh=self::one($web,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=? FOR UPDATE',[$origin]);
            $job=self::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$origin]);
            self::check($fresh!==null&&$job!==null&&$fresh['input_hash']===$request['input_hash']
                &&$fresh['operation_key']===$key&&$fresh['actor']===$actor&&(int)$job['target_id']===$destination);
            $intent=TransitionalCourseChangeEvidenceContext::intent($fresh,$origin,$key,$actor);
            $a=$read($sif,$web,$key,$actor);$signed=$a;
            self::check(($a['origin']??null)===$origin&&($a['destination']??null)===$destination
                &&($a['request_input_hash']??null)===$fresh['input_hash']
                &&($a['actor']??null)===$actor&&($a['operation_key']??null)===$key);
            $a=TransitionalCourseChangeUnpaidFiscalPacket::bind($a,$job);
            CourseCancellationIngressFence::assertStagedCourseChangeApproval($sif,$editionScope,$a,$origin,$destination);
            $scope=TransitionalCourseChangeAcademicClosure::assertJob($a,$job,$job['phase']==='COMPLETE');
            TransitionalCourseChangeAcademicClosure::assertStageProof($a,$job);
            self::check(self::eq($a['amounts'],TransitionalCourseChangeUnpaidFiscalPacket::finalAmounts($intent['amounts'])));
            self::check($a['academic']['reason']===$intent['input']['draft']['reason']
                &&$scope['source_price_cents']===$intent['input']['draft']['expected'][2]);
            SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$ids);
            $repo=new CourseChangeRepository(new UuidGenerator());
            foreach ($ids as $id) $repo->lockEnrollment($sif,$id);
            $row=$repo->findByIdempotencyKey($sif,$key,true);
            if (($row['STATUS']??null)!=='COMPLETED') foreach ($ids as $id) {
                $active=$repo->activeForEnrollment($sif,$id);
                self::check($active===null||($row!==null&&$active['UUID_EVENT']===$row['UUID_EVENT']));
            }
            $decision=null;$history=[];$status=$row['STATUS']??null;
            if ($row!==null) {
                $a['event']=$row['UUID_EVENT'];$history=$repo->phases($sif,$a['event']);
                $decision=TransitionalCourseChangeUnpaidFiscalEvent::validate($row,$history,$destination,$a['destination_idpag'],$a,false);
                self::check($repo->movements($sif,$a['event'])===[]&&$repo->fiscalEffect($sif,$a['event'])===null);
            }
            TransitionalCourseChangeNoticeCompletion::assertStorage($web);
            $notice=$row===null?null:self::one($web,'SELECT event_id,scope_sha256,manifest,revision,progress
                FROM intra_dev.intra_course_change_notice_2007 WHERE event_id=? FOR UPDATE',[$a['event']]);
            $accepted=$row!==null&&TransitionalCourseChangeNoticeCompletion::acceptedCandidate($a['event'],$notice);
            $terminal=$status==='COMPLETED'||($status==='COMMUNICATION_PENDING'&&$accepted);
            $closed=$job['phase']!=='PAID_DESTINATION_STAGED';
            $rows=self::identities($web,$a,$closed,$terminal);
            self::check($terminal||self::one($web,'SELECT enrollment_id FROM intra_course_cancellation_2008
                WHERE enrollment_id IN (?,?) LIMIT 1 FOR UPDATE',[$origin,$destination])===null);
            if (!$terminal) {
                if ($channel===null) return ['status'=>'AWAITING_EVIDENCE'];
                $o=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$origin);
                $d=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$destination);
                self::check($o['payment_cents']===0&&$d['payment_cents']===0
                    &&$o['price_cents']===$scope['source_price_cents']&&$d['price_cents']===$scope['destination_price_cents']
                    &&$rows[$origin]['paid_at']===null&&$rows[$destination]['paid_at']===null
                    &&TransitionalCourseChangeAcademicClosure::sourceFractionTerms($rows[$origin],0,$o['price_cents'],$scope['source_fraction_sha256']??null));
                if ($scope['source_invoice']===null)
                    self::check(in_array((string)$rows[$origin]['FACTURA_RELACIONADA'],['','0'],true));
                self::noMoney($sif,$ids,[$a['source_idpag'],$a['destination_idpag']]);
                $fiscal=TransitionalCourseChangeFiscalResolution::assertUnpaidLocked($sif,$scope,$destination,$a['unpaid_fiscal_resolution'],$a['destination_idpag']);
                $current=TransitionalCourseChangeUnpaidFiscalEvent::decision($a,$fiscal);
                if (!$closed) TransitionalCourseChangePaidNoticeRuntime::assertOriginalDigest($web,$fresh,$a);
                if ($decision===null) {
                    self::check(!$closed&&$payment===null&&$job['paid_academic']===null&&$job['paid_moodle']===null);
                    $stage=TransitionalCourseChangeUnpaidFiscalPacket::staged($job,$fresh,$intent,$o,$d);
                    $plan=json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
                    $academic=['source_state'=>$o['state'],'source_perenne'=>(string)$rows[$origin]['PERENNE'],
                        'source_identity_sha256'=>TransitionalCourseChangeAcademicClosure::sourceIdentity($rows[$origin]),
                        'destination_identity_sha256'=>TransitionalCourseChangeAcademicClosure::sourceIdentity($rows[$destination]),
                        'moodle_plan_sha256'=>TransitionalCourseChangeAcademicClosure::digest($plan),
                        'preparation_request_hash'=>$job['request_hash'],'preparation_snapshot_hash'=>$job['snapshot_hash'],
                        'reason'=>$intent['input']['draft']['reason']];
                    TransitionalCourseChangeMoodleCheckpoint::assertRoomScope($a,$rows[$origin],
                        TransitionalCourseChangeMoodleCheckpoint::receipt($plan));
                    $packet=['schema'=>'UC071_EVIDENCE_CONTEXT_V1','status'=>'INDEPENDENT_APPROVAL_REQUIRED',
                        'preparation_phase'=>$job['phase'],'unpaid_no_money'=>true,'receipt_candidates'=>[],
                        'unresolved_lots'=>[],'reservations'=>[],'destination_reservations'=>[],
                        'origin'=>$o,'destination'=>$d,'intent'=>$intent,'actor'=>$actor,'operation_key'=>$key,
                        'input_hash'=>$fresh['input_hash'],'stage_sha256'=>self::digest($stage['unpaid_stage']),
                        'unpaid_academic'=>$academic,'notice_data_sha256'=>TransitionalCourseChangePaidNoticeRuntime::originalDigest($web,$fresh)]+$stage;
                    TransitionalCourseChangeUnpaidFiscalPacket::assertFinal($packet,$signed);
                    $row=TransitionalCourseChangeUnpaidFiscalEvent::register($sif,$a,$current);
                    $a['event']=$row['UUID_EVENT'];
                    TransitionalCourseChangeUnpaidFiscalEvent::validate($row,$repo->phases($sif,$a['event']),$destination,$a['destination_idpag'],$a,false);
                    TransitionalCourseChangePaymentGate::assertLocked($sif,$web,$a,$channel,true);
                    $live();self::check($sif->commit());
                    return ['status'=>'ACADEMIC_PENDING'];
                }
                self::check(self::eq($decision,$current));
                TransitionalCourseChangePaymentGate::assertLocked($sif,$web,$a,$channel,false);
            }
            self::check($decision!==null&&$row!==null);
            $checkpoint=TransitionalCourseChangeUnpaidFiscalEvent::checkpoint($decision);
            $closure=self::closure($a,$job,$checkpoint);
            $verified=['status'=>'ACADEMIC_PENDING','academic_handoff_reused'=>true,'academic_checkpoint'=>$checkpoint];
            if (!$closed) {
                self::check($status==='ACADEMIC_PENDING'&&$payment===null&&!$terminal
                    &&(int)self::scalar($web,"SELECT COUNT(*) FROM information_schema.tables
                        WHERE table_schema=DATABASE() AND ENGINE='InnoDB' AND table_name IN
                        ('inscripcions','intra_course_change_2007','intra_course_cancellation_2008')")===3);
                $q=$web->prepare("UPDATE inscripcions SET `INSC CURS`='C',PERENNE='X',DATA_BAIXA=NOW(),
                    QUI_BAIXA=?,MOTIU_BAIXA=CONCAT_WS(' ',MOTIU_BAIXA,?) WHERE ID=? AND IDPAG=?
                    AND `INSC CURS`=? AND DATA_BAIXA IS NULL AND PAGAMENT=0");
                self::check($q->execute([$actor,$a['academic']['reason'],$origin,$a['source_idpag'],$a['academic']['source_state']])&&$q->rowCount()===1);
                $q=$web->prepare("UPDATE intra_course_change_2007 SET phase='PAID_MOODLE_PENDING',paid_academic=?
                    WHERE source_id=? AND target_id=? AND phase='PAID_DESTINATION_STAGED' AND paid_academic IS NULL");
                self::check($q->execute([json_encode($closure,JSON_THROW_ON_ERROR),$origin,$destination])&&$q->rowCount()===1);
                self::identities($web,$a,true,false);
                $saved=self::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$origin]);
                self::check($saved!==null&&$saved['phase']==='PAID_MOODLE_PENDING'
                    &&self::eq(json_decode($saved['paid_academic'],true,16,JSON_THROW_ON_ERROR),$closure));
                TransitionalCourseChangeAcademicClosure::assertJob($a,$saved);
                $live();self::check($web->commit());
                return ['status'=>'PAID_MOODLE_PENDING'];
            }
            self::check(self::eq(json_decode((string)$job['paid_academic'],true,16,JSON_THROW_ON_ERROR),$closure));
            $plan=json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
            $expected=TransitionalCourseChangeMoodleCheckpoint::checkpoint($a,$closure,$plan,
                TransitionalCourseChangeMoodleCheckpoint::receipt($plan));
            if ($job['phase']==='PAID_MOODLE_PENDING') {
                self::check($status==='ACADEMIC_PENDING'&&$payment===null&&!$terminal);
                TransitionalCourseChangeMoodleCheckpoint::finish($sif,$web,$a,
                    array_replace($verified,['status'=>$job['phase'],'web_close_reused'=>true]),$moodle);
                $live();self::check($web->commit());return ['status'=>'PAID_MOODLE_ACKNOWLEDGED'];
            }
            TransitionalCourseChangeMoodleCheckpoint::assertStored($job,$expected,$status==='COMPLETED');
            $academic=['target_enrollment_id'=>$destination,'approval_sha256'=>$closure['approval_sha256'],
                'economic_checkpoint_sha256'=>$closure['checkpoint_sha256'],
                'web_closure_sha256'=>TransitionalCourseChangeAcademicClosure::digest($closure),
                'moodle_ack_sha256'=>TransitionalCourseChangeAcademicClosure::digest($expected)];
            if ($status==='ACADEMIC_PENDING') {
                self::check($payment===null&&!$terminal);
                $v=TransitionalCourseChangeMoodleCheckpoint::finish($sif,$web,$a,
                    array_replace($verified,['status'=>$job['phase'],'web_close_reused'=>true]),$moodle,true);
                self::check(self::eq(TransitionalCourseChangeAcademicAck::details($a,$v,$closure,$expected),$academic));
                $repo->appendPhase($sif,$a['event'],'ACADEMIC','COMPLETED',$academic,$actor);
                $repo->transition($sif,$a['event'],['ACADEMIC_PENDING'],'COMMUNICATION_PENDING',$destination);
                TransitionalCourseChangeUnpaidFiscalEvent::validate($repo->findByUuid($sif,$a['event'],true),$repo->phases($sif,$a['event']),
                    $destination,$a['destination_idpag'],$a);
                $live();self::check($sif->commit());return ['status'=>'COMMUNICATION_PENDING'];
            }
            TransitionalCourseChangeAcademicAck::assertPhase($history[3],$academic,$actor);
            $c=self::context($a,$decision);
            if (!$terminal) {
                self::check($status==='COMMUNICATION_PENDING'&&$job['phase']==='PAID_MOODLE_ACKNOWLEDGED');
                $out=['status'=>'COMMUNICATION_PENDING','notice_context'=>$c];
                if ($payment!==null) $out['payment_url']=TransitionalCourseChangeDestinationLink::issueLocked($sif,$web,$c,$payment,$payConfig);
                $live();return $out;
            }
            self::check($payment===null&&$accepted&&$notice!==null);
            $fingerprint=TransitionalCourseChangeNoticeCompletion::scopeDigest($a['event'],$c['approval_sha256'],
                $c['projection_sha256'],$c['notice_data_sha256']);
            $receipt=TransitionalCourseChangeNoticeCompletion::receipt($a['event'],$fingerprint,$notice);
            TransitionalCourseChangeNoticeCompletion::assertSelection($a['event'],$a['academic']['source_state'],
                $intent['input']['draft']['skip'],json_decode($notice['progress'],true,8,JSON_THROW_ON_ERROR));
            $details=$receipt+['academic_ack_sha256'=>TransitionalCourseChangeAcademicClosure::digest($academic)];
            if ($status==='COMMUNICATION_PENDING') {
                $repo->appendPhase($sif,$a['event'],'COMMUNICATIONS','COMPLETED',$details,$actor);
                $repo->transition($sif,$a['event'],['COMMUNICATION_PENDING'],'COMPLETED',$destination);
                TransitionalCourseChangeUnpaidFiscalEvent::validate($repo->findByUuid($sif,$a['event'],true),$repo->phases($sif,$a['event']),
                    $destination,$a['destination_idpag'],$a);
                $live();self::check($sif->commit());return ['status'=>'NOTICE_ACKNOWLEDGED'];
            }
            self::check($status==='COMPLETED');
            TransitionalCourseChangeNoticeCompletion::assertTerminal($history[4],$details,$actor);
            $ack=['schema'=>'UC071_UNPAID_FISCAL_TERMINAL_WEB_V1','event'=>$a['event'],
                'operation_key'=>$key,'request_input_hash'=>$fresh['input_hash'],'actor'=>$actor,'origin'=>$origin,
                'destination'=>$destination,'origin_idpag'=>$a['source_idpag'],'destination_idpag'=>$a['destination_idpag'],
                'projection_sha256'=>$c['projection_sha256'],'notice_data_sha256'=>$c['notice_data_sha256'],'proof'=>$details];
            if ($job['phase']!=='COMPLETE') {
                $q=$web->prepare("UPDATE intra_course_change_2007 SET phase='COMPLETE',paid_notice_ack=?
                    WHERE source_id=? AND target_id=? AND phase='PAID_MOODLE_ACKNOWLEDGED' AND paid_notice_ack IS NULL");
                self::check($q->execute([json_encode($ack,JSON_THROW_ON_ERROR),$origin,$destination])&&$q->rowCount()===1);
            }
            $saved=self::one($web,'SELECT phase,paid_notice_ack FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$origin]);
            self::check($saved['phase']==='COMPLETE'&&self::eq(json_decode($saved['paid_notice_ack'],true,16,JSON_THROW_ON_ERROR),$ack));
            $live();self::check($web->commit());return ['status'=>'COMPLETE'];
        } finally {
            $clean=true;
            foreach ([$web,$sif] as $db) try {if ($db->inTransaction()&&!$db->rollBack()) $clean=false;} catch (\Throwable) {$clean=false;}
            foreach (array_reverse($held) as [$db,$name]) try {if ((int)self::scalar($db,'SELECT RELEASE_LOCK(?)',[$name])!==1) $clean=false;} catch (\Throwable) {$clean=false;}
            if (!$clean) throw new \RuntimeException('Unpaid fiscal cleanup uncertain; discard sessions and reconcile original key');
        }
    }
}
