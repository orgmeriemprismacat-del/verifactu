<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetCourseChangeWebScope.php';

require_once __DIR__.'/LegacyConnexioWeb.php';
require_once __DIR__.'/IntranetStudentConsultationAccess.php';
require_once __DIR__.'/IntranetCourseChangeProgress.php';
require_once __DIR__.'/IntranetCourseChangeMoodle.php';
require_once __DIR__.'/SifPaymentLinkAdminService.php';

/** Private #2007 WEB preparation. Only the dedicated, fenced stage may publish a destination.
 * The independent server authorization must be reread, not generated from
 * a commercial estimate or browser fields. Use the existing WEB journal
 * and IDPAG allocator. A reserved IDPAG is not a payment capability.
 */
final class IntranetPaidCourseChangePreparation
{
    /** Exact, non-PII scope for a durable preparation. The independent
     * authorization reader is responsible for current commercial/fiscal
     * evidence; none of these fields are inferred from the target price.
     */
    public static function scope(array $a,string $actor,int $id,array $edition):array
    {
        // A signed manual replacement plan can reserve/stage a fenced
        // destination before the fiscal operator has its enrollment ID.
        // This is NOT a resolved fiscal decision or authority to debit.
        $manual=array_key_exists('fiscal_plan',$a);
        $unpaid=($a['paid_cents']??null)===0;
        $mode=$a['fiscal_plan']??null;
        $fiscalIntent=!$manual&&!$unpaid&&($a['fiscal_resolved']??null)===false
            &&($a['requires_invoice_scope']??null)===true
            &&($a['fiscal_action']??null)==='RECTIFY_AND_REISSUE';
        $validUnpaid=$unpaid&&in_array($mode,['MANUAL_UNPAID_NEW','MANUAL_UNPAID_REPLACEMENT'],true)
            &&array_key_exists('source_invoice',$a)
            &&($mode==='MANUAL_UNPAID_NEW'?$a['source_invoice']===null:
                (is_string($a['source_invoice'])&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$a['source_invoice'])===1));
        $fiscalReady=$manual
            ? ($unpaid?$validUnpaid:$mode==='MANUAL_REPLACEMENT')&&($a['fiscal_resolved']??null)===false
                &&($a['requires_invoice_scope']??null)===true&&!array_key_exists('manual_fiscal_resolution',$a)
            : ($fiscalIntent||($a['fiscal_resolved']??null)===true)&&!array_key_exists('manual_fiscal_resolution',$a);
        if ($id<1||$id>2147483647||trim($actor)===''||strlen($actor)>100
            ||($a['origin']??null)!==$id||($a['actor']??null)!==$actor
            ||($a['origin_kind']??null)!=='COURSE_CHANGE'
            ||($a['approved']??null)!==true||!$fiscalReady
            ||!is_bool($a['requires_invoice_scope']??null)||($a['fiscal_action']??null)!==($fiscalIntent?'RECTIFY_AND_REISSUE':'NONE')
            ||($a['target_edition']??null)!==$edition
            ||($unpaid&&!$validUnpaid))
            throw new DomainException('REVIEW: independent preparation approval required');
        foreach (['operation_key','approval_ref','fiscal_evidence_ref'] as $k) {
            if (!is_string($a[$k]??null)||trim($a[$k])!==$a[$k]||$a[$k]===''||strlen($a[$k])>160
                ||preg_match('/[\x00-\x1f\x7f]/',$a[$k]))
                throw new DomainException('REVIEW: invalid preparation reference');
        }
        foreach (['source_idpag','paid_cents','source_price_cents','destination_price_cents'] as $k) {
            if (!is_int($a[$k]??null)||$a[$k]<($k==='paid_cents'&&$validUnpaid?0:1)||$a[$k]>999999999999)
                throw new DomainException('REVIEW: invalid preparation amount or identity');
        }
        if ($a['source_idpag']>2147483647||!self::edition($edition)
            ||!self::edition($a['source_edition']??null)||$a['source_edition']===$edition)
            throw new DomainException('REVIEW: invalid preparation edition');
        $scope=['schema'=>$unpaid?'UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1':($fiscalIntent?'PAID_COURSE_CHANGE_PREPARATION_V2':'PAID_COURSE_CHANGE_PREPARATION_V1'),'origin'=>$id,'actor'=>$actor,
            'operation_key'=>$a['operation_key'],'approval_ref'=>$a['approval_ref'],
            'fiscal_evidence_ref'=>$a['fiscal_evidence_ref'],'source_edition'=>$a['source_edition'],
            'target_edition'=>$edition,'source_idpag'=>$a['source_idpag'],'paid_cents'=>$a['paid_cents'],
            'source_price_cents'=>$a['source_price_cents'],'destination_price_cents'=>$a['destination_price_cents']];
        if ($a['requires_invoice_scope']) $scope['requires_invoice_scope']=true;
        if ($fiscalIntent) $scope['fiscal_action']='RECTIFY_AND_REISSUE';
        $hasFees=array_key_exists('fee_prior_cents',$a)||array_key_exists('fee_increment_cents',$a);
        if ($hasFees) {
            $prior=$a['fee_prior_cents']??null;$increment=$a['fee_increment_cents']??null;
            if (!$manual||!is_int($prior)||$prior<0||!is_int($increment)||$increment<0
                ||$prior+$increment<=0||$prior+$increment>=$a['destination_price_cents']
                ||$prior>=$a['source_price_cents']
                ||($prior>0&&$a['paid_cents']>$a['source_price_cents']))
                throw new DomainException('REVIEW: independently documented management fees required');
            $scope['fee_prior_cents']=$prior;$scope['fee_increment_cents']=$increment;
        }
        if ($manual) $scope['fiscal_plan']=$mode;
        if ($unpaid) {
            // Reserve and stage only. No positive monetary approval, no
            // payment/transfer and no implicit fiscal resolution.
            if (!$hasFees&&$mode!=='MANUAL_UNPAID_REPLACEMENT')
                throw new DomainException('REVIEW: unpaid fiscal obligation requires fees or prior invoice');
            $scope['source_invoice']=$a['source_invoice'];
        }
        // Optional independent attestation of the immutable original legacy
        // fraction history. Never include the raw text in a public receipt.
        if (array_key_exists('source_fraction_sha256',$a)) {
            if (!is_string($a['source_fraction_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$a['source_fraction_sha256']))
                throw new DomainException('REVIEW: invalid original fraction history reference');
            $scope['source_fraction_sha256']=$a['source_fraction_sha256'];
        }
        return $scope;
    }

    private static function edition(mixed $v):bool
    {
        if (!is_array($v)||!array_is_list($v)||count($v)!==3||!is_int($v[0])
            ||$v[0]<1900||$v[0]>9999) return false;
        foreach ([1=>32,2=>64] as $i=>$max) {
            if (!is_string($v[$i])||trim($v[$i])!==$v[$i]||$v[$i]===''||strlen($v[$i])>$max
                ||preg_match('/[\x00-\x1f\x7f]/',$v[$i])) return false;
        }
        return true;
    }

    public static function digest(array $scope):string
    {
        ksort($scope,SORT_STRING);
        return hash('sha256',json_encode($scope,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    /** Bind the independent sequence reservation to the source snapshot. */
    public static function checkpointDigest(string $snapshot,int $reserved):string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$snapshot)||$reserved<1||$reserved>2147483647)
            throw new DomainException('REVIEW: invalid preparation checkpoint');
        return hash('sha256',json_encode([$snapshot,$reserved],JSON_THROW_ON_ERROR));
    }

    public static function assertPrepared(array $job,array $scope,string $snapshot,bool $allowStaged=false):void
    {
        $staged=$allowStaged&&($job['phase']??null)==='PAID_DESTINATION_STAGED';
        if (!in_array($job['phase']??null,$allowStaged?['PAID_PREPARED','PAID_PAY_BLOCKED','PAID_DESTINATION_STAGED']:['PAID_PREPARED','PAID_PAY_BLOCKED'],true)
            ||(string)($job['source_id']??'')!==(string)$scope['origin']
            ||($job['actor']??null)!==$scope['actor']
            ||(string)($job['old_idpag']??'')!==(string)$scope['source_idpag']
            ||!array_key_exists('target_id',$job)
            ||($staged?(!self::positiveId($job['target_id'])||(int)$job['target_id']===$scope['origin']):$job['target_id']!==null)
            ||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)($job['new_idpag']??''))
            ||(int)$job['new_idpag']>2147483647||(int)$job['new_idpag']===$scope['source_idpag']
            ||($job['request_hash']??null)!==self::digest($scope)
            ||($job['snapshot_hash']??null)!==self::checkpointDigest($snapshot,(int)$job['new_idpag']))
            throw new DomainException('REVIEW: original WEB preparation differs');
        $stored=json_decode((string)($job['paid_preparation']??''),true,16,JSON_THROW_ON_ERROR);
        // JSON object keys are not stored in PHP insertion order by MySQL.
        if (!is_array($stored)||count($stored)!==2||($stored['reserved_idpag']??null)!==(int)$job['new_idpag']
            ||!is_array($stored['scope']??null)||self::digest($stored['scope'])!==self::digest($scope))
            throw new DomainException('REVIEW: original preparation scope changed');
    }

    /** No new active enrollment, financial effect, academic change or link.
     * An independently reserved sequence value may be lost on rollback; it
     * must never be recycled. Existing prepared jobs keep their original IDPAG.
     */
    public function prepare(int $id,string $dni,array $edition,Closure $readApproval):array
    {
        return $this->run($id,$dni,$edition,$readApproval,null);
    }

    /** Explicit next phase, not an automatic consequence of viewing V9.
     * $sourceFence must independently hold the existing all-channel exclusion
     * throughout the supplied operation, including the remote SIF commit.
     * It must not be a browser boolean. No destination is inserted here.
     */
    public function blockPrepared(int $id,string $dni,array $edition,Closure $readApproval,Closure $sourceFence):array
    {
        return $this->run($id,$dni,$edition,$readApproval,$sourceFence);
    }

    /** Native private preparation through guarded destination publication.
     * The caller supplies the same independent all-channel source fence as
     * blockPrepared; it must also exclude the approved target edition and
     * guarantee admission checks on staged destinations before allowing this
     * callback. No amount is collected and no fiscal document is created. */
    public function prepareAndStage(int $id,string $dni,array $edition,Closure $readApproval,Closure $sourceFence,string $actor,Closure $block):array
    {
        if(PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='development'||!\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled())
            throw new LogicException('Qualified private DEV preparation required');
        return $this->run($id,$dni,$edition,$readApproval,$sourceFence,true,$actor,$block);
    }

    /** The external fence must already block the original source and keep the
     * reserved IDPAG inaccessible to every writer before it can become a row.
     * It must persist through monetary/academic ACK, not merely this call.
     * Neither a preview nor the reservation itself is evidence of this fence.
     */
    public function stageDestination(int $id,string $dni,array $edition,Closure $readApproval,
        Closure $stageFence,Closure $assertLease):array
    {
        return $this->run($id,$dni,$edition,$readApproval,null,false,null,null,$stageFence,$assertLease);
    }

    /** Evidence must be bound to the exact reserved IDPAG and operation.
     * The independent owner additionally rereads the live lease, twice.
     */
    public static function stageReservation(array $scope,array $job):array
    {
        if (!in_array($job['phase']??null,['PAID_PAY_BLOCKED','PAID_DESTINATION_STAGED'],true)
            ||!self::positiveId($job['new_idpag']??null)||(int)$job['new_idpag']===$scope['source_idpag']
            ||($job['request_hash']??null)!==self::digest($scope)
            ||!is_string($job['snapshot_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$job['snapshot_hash']))
            throw new DomainException('REVIEW: blocked preparation required before staging');
        return ['schema'=>'UC071_STAGE_RESERVATION_V1','operation_key'=>$scope['operation_key'],
            'origin'=>$scope['origin'],'actor'=>$scope['actor'],'source_idpag'=>$scope['source_idpag'],
            'reserved_idpag'=>(int)$job['new_idpag'],'request_hash'=>$job['request_hash'],
            'snapshot_hash'=>$job['snapshot_hash']];
    }

    public static function assertStageLease(array $reservation,array $lease):void
    {
        if (($lease['reservation']??null)!==$reservation
            ||!is_string($lease['evidence_ref']??null)||trim($lease['evidence_ref'])!==$lease['evidence_ref']
            ||$lease['evidence_ref']===''||strlen($lease['evidence_ref'])>160
            ||preg_match('/[\x00-\x1f\x7f]/',$lease['evidence_ref'])
            ||($lease['source_revoked']??null)!==true
            ||($lease['reserved_idpag_fenced']??null)!==true
            ||($lease['all_writers_excluded']??null)!==true
            ||($lease['hold_until_ack']??null)!==true)
            throw new DomainException('REVIEW: independent durable staging fence required');
    }

    public static function stageProof(array $reservation,array $lease,int $destination):array
    {
        self::assertStageLease($reservation,$lease);
        if (!self::positiveId($destination)||$destination===$reservation['origin'])
            throw new DomainException('REVIEW: invalid staged destination');
        return ['schema'=>'UC071_STAGE_PROOF_V1','reservation_sha256'=>self::digest($reservation),
            'evidence_ref'=>$lease['evidence_ref'],'destination'=>$destination,
            'destination_idpag'=>$reservation['reserved_idpag']];
    }

    private static function positiveId(mixed $v):bool
    {
        return (is_int($v)||is_string($v))&&preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v)
            &&(int)$v<=2147483647;
    }

    private function run(int $id,string $dni,array $edition,Closure $readApproval,?Closure $sourceFence,
        bool $stage=false,?string $privateActor=null,?Closure $block=null,
        ?Closure $stageFence=null,?Closure $assertLease=null):array
    {
        if ((!$stage&&($_SERVER['REQUEST_METHOD']??'')!=='POST')||!self::edition($edition)
            ||$id<=0||$id>2147483647||trim($dni)!==$dni||$dni===''||strlen($dni)>32
            ||(($stageFence!==null)!==($assertLease!==null))||($stageFence!==null&&$sourceFence!==null))
            throw new DomainException('REVIEW: invalid preparation request');
        if($stage){
            if($privateActor===null||$block===null)throw new LogicException('Private preparation composition missing');
            $actor=$privateActor;$user=null;
        }else [$user,$actor]=IntranetStudentConsultationAccess::open(true);
        mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
        $web=new LegacyConnexioWeb('COURSE_CHANGE_INTRA');
        if ($web->nomBD!=='web_dev') throw new LogicException('WEB DEV required');
        $web->connectarBD();$db=$web->connexio;
        $lock='intra-cancel-2008:'.$id;$held=false;$targetLock=null;
        try {
            $db->set_charset('utf8mb4');
            $schema=self::one($db,"SELECT COUNT(*) AS n FROM information_schema.tables
                WHERE table_schema=DATABASE() AND DATABASE()='web_dev' AND ENGINE='InnoDB'
                AND table_name IN ('inscripcions','curs','intra_course_change_2007','regal','intra_course_cancellation_2008')",[]);
            if ((int)($schema['n']??0)!==5) throw new LogicException('Transactional WEB preparation schema required');
            $strict=self::one($db,"SELECT (FIND_IN_SET('STRICT_ALL_TABLES',@@SESSION.sql_mode)
                OR FIND_IN_SET('STRICT_TRANS_TABLES',@@SESSION.sql_mode)) AS ok",[]);
            if ((int)($strict['ok']??0)!==1) throw new LogicException('Strict WEB SQL mode required');
            $acquired=self::one($db,'SELECT GET_LOCK(?,0) AS ok',[$lock]);
            if ((int)($acquired['ok']??0)!==1) throw new DomainException('REVIEW: enrollment busy');
            $held=true;
            $read=function() use ($db,$web,$id,$dni,$edition,$actor,$readApproval,$stageFence,$stage):array {
                $db->query('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
                $db->begin_transaction();
                $a=$readApproval($db,$id,$actor,$edition);
                if (!is_array($a)) throw new DomainException('REVIEW: missing independent approval');
                $scope=self::scope($a,$actor,$id,$edition);
                $job=self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$id]);
                $staged=($stage||$stageFence!==null)&&($job['phase']??null)==='PAID_DESTINATION_STAGED';
                $dest=$staged?(int)$job['target_id']:null;
                [$snapshot,$moodlePlan]=self::lockedSnapshot($db,$id,$dni,$scope,$dest);
                if ($job!==null) {
                    self::assertPrepared($job,$scope,$snapshot,$staged);
                    if (json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR)!=$moodlePlan)
                        throw new DomainException('REVIEW: original Moodle plan changed');
                    if ($staged) {
                        if ($stage) self::assertStaged($db,$job,$scope,$snapshot);
                        else self::assertStagedRow($db,$scope,$job,$dni);
                    } elseif (self::one($db,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$job['new_idpag']])) {
                        throw new DomainException('REVIEW: reserved IDPAG already published');
                    }
                }
                return [$scope,$snapshot,$job,$moodlePlan,$a];
            };
            [$scope,$snapshot,$job,$moodlePlan]=$read();
            if ($job===null) {
                if (($sourceFence!==null&&!$stage)||$stageFence!==null) throw new DomainException('REVIEW: prepare original request first');
                $new=$web->reserveIdPag();
                if ($new<1||$new>2147483647||$new===$scope['source_idpag']
                    ||self::one($db,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$new]))
                    throw new DomainException('REVIEW: invalid reserved IDPAG');
                self::write($db,"INSERT INTO intra_course_change_2007
                    (source_id,request_hash,snapshot_hash,actor,old_idpag,new_idpag,phase,moodle_plan,paid_preparation)
                    VALUES (?,?,?,?,?,?,'PAID_PREPARED',?,?)",
                    [$id,self::digest($scope),self::checkpointDigest($snapshot,$new),$actor,$scope['source_idpag'],$new,
                        json_encode($moodlePlan,JSON_THROW_ON_ERROR),json_encode(['scope'=>$scope,'reserved_idpag'=>$new],JSON_THROW_ON_ERROR)]);
                $job=self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$id]);
                self::assertPrepared($job??[],$scope,$snapshot);
                if (json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR)!=$moodlePlan)
                    throw new DomainException('REVIEW: Moodle plan persistence differs');
                $reused=false;
            } else $reused=true;
            if (!$db->commit()) throw new RuntimeException('WEB preparation commit uncertain');
            if ($stageFence!==null) {
                $reservation=self::stageReservation($scope,$job);
                $invoked=false;$committed=null;
                $result=$stageFence($reservation,function(array $lease)use($read,$db,$scope,$snapshot,$reservation,$user,$id,$dni,$lock,$assertLease,&$invoked,&$committed):array {
                    if ($invoked) throw new DomainException('REVIEW: duplicate stage invocation');
                    $invoked=true;
                    // Independent source revocation and active fence before any row writes.
                    $pay=(new SifPaymentLinkAdminService())->previewOriginalCourseLink($user,$id,$scope['source_idpag']);
                    if (($pay['link_blocked']??null)!==true)
                        throw new DomainException('REVIEW: original PAY block not verified');
                    $ownership=self::one($db,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0) AS ok',[$lock]);
                    if ((int)($ownership['ok']??0)!==1) throw new DomainException('REVIEW: WEB exclusion lost');
                    [$current,$hash,$job,$plan,$approval]=$read();
                    if ($current!==$scope||$hash!==$snapshot||$job===null||self::stageReservation($scope,$job)!==$reservation)
                        throw new DomainException('REVIEW: reserved preparation changed');
                    // The callback must independently attest current exclusion, not echo the HTTP request.
                    if ($assertLease($reservation,$lease)!==true)
                        throw new DomainException('REVIEW: staging fence not current');
                    // Validate lease shape before insertion; actual destination is assigned below.
                    self::assertStageLease($reservation,$lease);
                    $reused=$job['phase']==='PAID_DESTINATION_STAGED';
                    if (!$reused) {
                        $terms=self::one($db,'SELECT FRACCIONAT,FRACCIO FROM inscripcions WHERE ID=? FOR UPDATE',[$id]);
                        if (!$terms||!self::sourceFractionTerms($terms,$scope['paid_cents'],$scope['source_price_cents'],$scope['source_fraction_sha256']??null))
                            throw new DomainException('REVIEW: fractional destination terms need independent approval');
                        $notes=$approval['destination_notes']??null;
                        if (!is_string($notes)||mb_strlen($notes,'UTF-8')>1500||preg_match('/[<>\x00-\x08\x0b\x0c\x0e-\x1f\x7f]|\[SIF_/i',$notes))
                            throw new DomainException('REVIEW: approved destination notes unavailable');
                        $price=intdiv($scope['destination_price_cents'],100).'.'.str_pad((string)($scope['destination_price_cents']%100),2,'0',STR_PAD_LEFT);
                        // Staged row has no paid funds, attached invoice, academic access or payment date.
                        // Existing individual data is copied with its original discount classification.
                        self::write($db,"INSERT INTO inscripcions
                            (ANY,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                             Titulacio,TELEFON,A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,
                             `INSC CURS`,TIPUS_INSC,OBSERVACIONS,COMENTARIS,pag_observacions,FRACCIONAT,
                             usuari,INSC_MAILING,CONEGUT,IDPAG,TIPUS_DESC,VALID_DESC,PERENNE)
                            SELECT ?,?,?,NOW(),NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                             Titulacio,TELEFON,?,0,0,NULL,'0',TIPUS_INSC,
                             CONCAT_WS(' ',OBSERVACIONS,?),COMENTARIS,pag_observacions,0,
                             usuari,INSC_MAILING,CONEGUT,?,TIPUS_DESC,VALID_DESC,'0'
                            FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? AND IDPAG=? AND PAGAMENT=?",
                            [...$scope['target_edition'],$price,'(Canvi de curs des de la inscripció '.$id.'). '.$notes,
                                $reservation['reserved_idpag'],$id,$dni,$scope['source_idpag'],
                                intdiv($scope['paid_cents'],100).'.'.str_pad((string)($scope['paid_cents']%100),2,'0',STR_PAD_LEFT)]);
                        $dest=(int)$db->insert_id;
                        $proof=self::stageProof($reservation,$lease,$dest);
                        self::write($db,"UPDATE intra_course_change_2007 SET target_id=?,paid_stage=?,phase='PAID_DESTINATION_STAGED'
                            WHERE source_id=? AND phase='PAID_PAY_BLOCKED' AND target_id IS NULL AND paid_stage IS NULL AND request_hash=?",
                            [$dest,json_encode($proof,JSON_THROW_ON_ERROR),$id,$reservation['request_hash']]);
                    } else {
                        $dest=(int)$job['target_id'];$proof=self::stageProof($reservation,$lease,$dest);
                    }
                    $saved=self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$id]);
                    self::assertPrepared($saved??[],$scope,$snapshot,true);
                    $stored=json_decode((string)($saved['paid_stage']??''),true,16,JSON_THROW_ON_ERROR);
                    if ($saved['phase']!=='PAID_DESTINATION_STAGED'||!is_array($stored)||self::digest($stored)!==self::digest($proof))
                        throw new DomainException('REVIEW: original staged proof differs');
                    self::assertStagedRow($db,$scope,$saved,$dni);
                    if ($assertLease($reservation,$lease)!==true||!$db->commit())
                        throw new RuntimeException('Staging commit requires reconciliation');
                    // No new effect may follow a lost or uncertain fence.
                    if ($assertLease($reservation,$lease)!==true)
                        throw new RuntimeException('Staging fence requires reconciliation');
                    return $committed=['status'=>'PAID_DESTINATION_STAGED','destination_published'=>true,
                        'target_id'=>$dest,'destination_idpag'=>$reservation['reserved_idpag'],
                        'stage_sha256'=>self::digest($proof),'reused'=>$reused];
                });
                if (!$invoked||$committed===null||$result!==$committed)
                    throw new DomainException('REVIEW: staging fence did not confirm original operation');
                return $committed;
            }
            if ($sourceFence===null) return ['status'=>$job['phase'],'reused'=>$reused,'destination_published'=>false];

            // No WEB row transaction during the remote block. The independent
            // source fence must cover the entire callback, not just its start.
            $original=$job;$invoked=false;
            $result=$sourceFence($scope,function() use ($read,$db,$scope,$snapshot,$original,$user,$id,$lock,$stage,$block,&$targetLock,&$invoked):array {
                if ($invoked) throw new DomainException('REVIEW: duplicate fence invocation');
                $invoked=true;
                $ownership=self::one($db,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0) AS ok',[$lock]);
                if ((int)($ownership['ok']??0)!==1) throw new DomainException('REVIEW: WEB exclusion lost');
                [$current,$hash,$job]=$read();
                if ($current!==$scope||$hash!==$snapshot||$job===null
                    ||(string)$job['new_idpag']!==(string)$original['new_idpag'])
                    throw new DomainException('REVIEW: preparation changed before PAY block');
                if ($job['phase']==='PAID_DESTINATION_STAGED') {
                    if (!$stage||!$db->commit()) throw new RuntimeException('WEB staged replay uncertain');
                    $receipt=$block($scope,true);
                    if(($receipt['ok']??null)!==true||($receipt['blocked']??null)!==true)
                        throw new DomainException('REVIEW: original PAY block missing');
                    return ['status'=>'PAID_DESTINATION_STAGED','destination_published'=>true,'destination'=>(int)$job['target_id']];
                }
                if (!$db->commit()) throw new RuntimeException('WEB pre-block check uncertain');
                // The existing signed service owns revocation and its replay.
                // A lost response leaves PAID_PREPARED; never reopen the link.
                if($stage){
                    $receipt=$block($scope,false);
                    if(($receipt['ok']??null)!==true||($receipt['blocked']??null)!==true)
                        throw new DomainException('REVIEW: native PAY block not verified');
                }else (new SifPaymentLinkAdminService())->blockOriginalCourseLink($user,$id,$scope['source_idpag'],'COURSE_CHANGE');
                [$current,$hash,$job]=$read();
                if ($current!==$scope||$hash!==$snapshot||$job===null
                    ||(string)$job['new_idpag']!==(string)$original['new_idpag'])
                    throw new DomainException('REVIEW: preparation changed after PAY block');
                if ($job['phase']==='PAID_PREPARED') {
                    self::write($db,"UPDATE intra_course_change_2007 SET phase='PAID_PAY_BLOCKED'
                        WHERE source_id=? AND phase='PAID_PREPARED' AND target_id IS NULL AND request_hash=?",
                        [$id,self::digest($scope)]);
                }
                $saved=self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$id]);
                self::assertPrepared($saved??[],$scope,$snapshot);
                if ($saved['phase']!=='PAID_PAY_BLOCKED'||!$db->commit())
                    throw new RuntimeException('PAY block checkpoint uncertain');
                if (!$stage) return ['status'=>'PAID_PAY_BLOCKED','destination_published'=>false];
                [$current,$hash,$saved]=$read();
                if ($current!==$scope||$hash!==$snapshot||$saved['phase']!=='PAID_PAY_BLOCKED'
                    ||(string)$saved['new_idpag']!==(string)$original['new_idpag'])
                    throw new DomainException('REVIEW: blocked preparation changed');
                $new=(int)$saved['new_idpag'];
                $price=self::decimal($scope['destination_price_cents']);
                // Reuse the native matriculation identity and approved price;
                // do not inherit money, invoice, payment date or payment notes.
                self::write($db,"INSERT INTO inscripcions
                    (ANY,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                     Titulacio,TELEFON,A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,FACTURA_RELACIONADA,
                     `INSC CURS`,TIPUS_INSC,OBSERVACIONS,FRACCIONAT,usuari,INSC_MAILING,CONEGUT,IDPAG,TIPUS_DESC,VALID_DESC)
                    SELECT ?,?,?,NOW(),NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                     Titulacio,TELEFON,?,0,0,NULL,NULL,'0',TIPUS_INSC,?,0,usuari,INSC_MAILING,CONEGUT,?,TIPUS_DESC,VALID_DESC
                    FROM inscripcions WHERE ID=? AND IDPAG=? AND PAGAMENT=? AND A_PAGAR=?",
                    [...$scope['target_edition'],$price,'Canvi de curs · UC-071',$new,$id,$scope['source_idpag'],
                        self::decimal($scope['paid_cents']),self::decimal($scope['source_price_cents'])]);
                $dest=(int)$db->insert_id;
                if ($dest<1||$dest===$id) throw new DomainException('REVIEW: invalid staged destination');
                $name='intra-cancel-2008:'.$dest;
                if ((int)(self::one($db,'SELECT GET_LOCK(?,0) AS ok',[$name])['ok']??0)!==1)
                    throw new DomainException('REVIEW: staged destination busy');
                $targetLock=$name;
                self::write($db,"UPDATE intra_course_change_2007 SET phase='PAID_DESTINATION_STAGED',target_id=?
                    WHERE source_id=? AND phase='PAID_PAY_BLOCKED' AND target_id IS NULL AND request_hash=?",
                    [$dest,$id,self::digest($scope)]);
                $saved=self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$id]);
                self::assertStaged($db,$saved??[],$scope,$snapshot);
                if (!$db->commit()) throw new RuntimeException('WEB destination publication uncertain');
                return ['status'=>'PAID_DESTINATION_STAGED','destination_published'=>true,'destination'=>$dest];
            });
            if (!$invoked||!is_array($result)) throw new DomainException('REVIEW: source fence did not confirm operation');
            [$current,$hash,$saved]=$read();
            if ($current!==$scope||$hash!==$snapshot||$saved===null) throw new DomainException('REVIEW: missing checkpoint');
            $expected=$stage?['status'=>'PAID_DESTINATION_STAGED','destination_published'=>true,'destination'=>(int)$saved['target_id']]
                :['status'=>'PAID_PAY_BLOCKED','destination_published'=>false];
            if ($result!==$expected||$saved['phase']!==$expected['status']||!$db->commit())
                throw new DomainException('REVIEW: source fence did not confirm operation');
            return $result;
        } catch (Throwable $e) {
            try { $db->rollback(); } catch (Throwable) {}
            throw $e;
        } finally {
            try {
                if ($targetLock!==null) $db->execute_query('SELECT RELEASE_LOCK(?)',[$targetLock])->free();
                if ($held) $db->execute_query('SELECT RELEASE_LOCK(?)',[$lock])->free();
            } finally { $web->desconectarBD(); }
        }
    }

    private static function lockedSnapshot(mysqli $db,int $id,string $dni,array $scope,?int $expectedDestination=null):array
    {
        if (IntranetCourseChangeProgress::cancellation($db,$id)!==null)
            throw new DomainException('REVIEW: cancellation exists');
        if (self::one($db,"SELECT source_id FROM intra_course_change_2007
            WHERE target_id=? AND phase<>'COMPLETE' LIMIT 1 FOR UPDATE",[$id]))
            throw new DomainException('REVIEW: earlier change incomplete');
        $row=self::one($db,"SELECT ID,IDPAG,DNI,ANY,MES,CURS,Grup,usuari,PERENNE,A_PAGAR,PAGAMENT,\x60INSC CURS\x60 AS state,
            TIPUS_INSC,TIPUS_DESC,VALID_DESC,FRACCIONAT,FRACCIO,FACTURA_RELACIONADA,
            ENTITAT,GENERAT,USOC_PAYMENT_MODEL,DATA_BAIXA,\x60DATA PAG\x60 AS paid_at,CERTIFICAT
            FROM inscripcions WHERE ID=? FOR UPDATE",[$id]);
        if ($row===null||$row['DNI']!==$dni||(int)$row['IDPAG']!==$scope['source_idpag']
            ||[(int)$row['ANY'],(string)$row['MES'],(string)$row['CURS']]!==$scope['source_edition']
            ||self::cents($row['PAGAMENT'])!==$scope['paid_cents']
            ||self::cents($row['A_PAGAR'])!==$scope['source_price_cents']
            ||!in_array((string)$row['state'],['0','1'],true)||$row['TIPUS_INSC']!=='I'
            ||!in_array((string)$row['TIPUS_DESC'],['0','1','2','5','6','7','8'],true)
            ||trim((string)$row['ENTITAT'])!==''||trim((string)$row['USOC_PAYMENT_MODEL'])!==''
            ||in_array((string)$row['GENERAT'],['1','2'],true)||$row['DATA_BAIXA']!==null
            ||!in_array((string)$row['CERTIFICAT'],['','0'],true)
            ||!in_array((string)$row['PERENNE'],['0','1'],true))
            throw new DomainException('REVIEW: source scope changed or unsupported');
        // A carried fee must still be the same immutable completed chain
        // when preparing/staging, not merely when the modal was confirmed.
        if (array_key_exists('fee_prior_cents',$scope)||($scope['schema']==='UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1')) {
            require_once __DIR__.'/IntranetCourseChangeFeeHistory.php';
            $history=IntranetCourseChangeFeeHistory::read($db,$id,$dni,$scope['source_price_cents'],true);
            if ($history['cents']!==($scope['fee_prior_cents']??0))
                throw new DomainException('REVIEW: previous management fees changed');
        }
        if ($scope['paid_cents']===0&&($row['paid_at']!==null
            ||($scope['fiscal_plan']==='MANUAL_UNPAID_NEW'&&!in_array((string)$row['FACTURA_RELACIONADA'],['','0'],true))))
            throw new DomainException('REVIEW: original unpaid fiscal scope changed');
        if (!self::sourceFractionTerms($row,$scope['paid_cents'],$scope['source_price_cents'],$scope['source_fraction_sha256']??null))
            throw new DomainException('REVIEW: original fractional terms not attested');
        if (self::one($db,'SELECT ID FROM inscripcions WHERE IDPAG=? AND ID<>? LIMIT 1 FOR UPDATE',[$scope['source_idpag'],$id])
            ||self::one($db,'SELECT ID FROM regal WHERE USAT=? LIMIT 1 FOR UPDATE',[$id])
            ||self::one($db,'SELECT ID FROM inscripcions WHERE BINARY DNI=BINARY ? AND ANY=? AND MES=? AND CURS=? AND ID<>? LIMIT 1 FOR UPDATE',
                [$dni,...$scope['target_edition'],$expectedDestination??0]))
            throw new DomainException('REVIEW: shared, gift or duplicate destination');
        $target=self::one($db,'SELECT ANY,MES,CURS,ID_PREU,ESTAT,DATAI,DATAF FROM curs
            WHERE ANY=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',$scope['target_edition']);
        $request=self::one($db,'SELECT reviewed_input,operation_key FROM intra_course_change_request_2007
            WHERE source_id=? FOR UPDATE',[$id]);
        $input=json_decode((string)($request['reviewed_input']??'null'),true,16,JSON_THROW_ON_ERROR);
        $sourceEvent=$input['draft']['source_event_scope']??null;
        if ($sourceEvent!==null) {
            require_once __DIR__.'/IntranetCourseChangeNoticeData.php';
            if (!is_string($sourceEvent)||$request['operation_key']!==$scope['operation_key']
                ||$scope['paid_cents']<=0||$row['state']!=='0'||(string)$row['PERENNE']!=='0'
                ||(string)$row['GENERAT']!=='0'||($input['draft']['fee']??null)!==0
                ||($input['draft']['price']??null)!==($input['draft']['expected'][0]??null))
                throw new DomainException('REVIEW: source jornada not approved');
            IntranetCourseChangeNoticeData::lockedSourceEvent($db,$scope['source_edition'],$sourceEvent);
        }
        $marker=$input['draft']['event_scope']??null;
        if ($marker!==null) {
            require_once __DIR__.'/IntranetCourseChangeNoticeData.php';
            if ($target!==null||!is_string($marker)||$scope['paid_cents']<=0
                ||$request['operation_key']!==$scope['operation_key'])
                throw new DomainException('REVIEW: jornada scope changed');
            $target=self::one($db,'SELECT ANY AS `year`,MES AS `month`,CODI_CURS AS course,TITOL AS title,
                DATAI AS start,DATAF AS `end`,HORES AS hours,ID_PREU AS price_reference
                FROM jornades WHERE ANY=? AND MES=? AND CODI_CURS=? LIMIT 2 FOR UPDATE',$scope['target_edition']);
            if (!$target||!hash_equals($marker,IntranetCourseChangeNoticeData::eventScope($target)))
                throw new DomainException('REVIEW: jornada changed');
        } elseif ($target===null||$target['ESTAT']===null||(string)$target['ESTAT']==='0')
            throw new DomainException('REVIEW: target edition unavailable');
        // Same manual-enrollment plan as the unpaid executor. No Moodle
        // writes here. Bind the exact original plan and academic row into
        // the durable preparation; a subsequent change requires REVIEW.
        $plan=(new IntranetCourseChangeMoodle())->plan($row);
        foreach ($plan as $entry) {
            $sql="SELECT ID FROM inscripcions WHERE ID<>? AND BINARY usuari=BINARY ? AND CURS=?
                AND `INSC CURS` IN ('0','1','M')";
            $args=[$id,(string)$row['usuari'],(string)$row['CURS']];
            if ($entry[1]===(string)$row['CURS']) $sql.=" AND PERENNE='1'";
            else {$sql.=' AND ANY=? AND MES=? AND Grup=?';array_push($args,$row['ANY'],$row['MES'],$row['Grup']);}
            if (self::one($db,$sql.' LIMIT 1 FOR UPDATE',$args))
                throw new DomainException('REVIEW: another enrollment may need original Moodle access');
        }
        $snapshot=[$row,$target,$plan];
        if ($sourceEvent!==null) $snapshot[]=['source_event_scope'=>$sourceEvent];
        return [hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR)),$plan];
    }

    private static function assertStaged(mysqli $db,array $job,array $scope,string $snapshot):void
    {
        $dest=(int)($job['target_id']??0);
        if (($job['phase']??null)!=='PAID_DESTINATION_STAGED'||$dest<1||$dest===$scope['origin']
            ||($job['paid_academic']??null)!==null||($job['paid_moodle']??null)!==null)
            throw new DomainException('REVIEW: invalid staged job');
        self::assertPrepared(array_replace($job,['phase'=>'PAID_PAY_BLOCKED','target_id'=>null]),$scope,$snapshot);
        $row=self::one($db,"SELECT t.ID,t.IDPAG,t.ANY,t.MES,t.CURS,t.A_PAGAR,t.PAGAMENT,t.FRACCIO,t.FRACCIONAT,
            t.`INSC CURS` AS state,t.FACTURA_RELACIONADA,t.`DATA PAG` AS paid_at,t.DATA_BAIXA,
            BINARY t.DNI=BINARY s.DNI AS same_student
            FROM inscripcions t JOIN inscripcions s ON s.ID=? WHERE t.ID=? FOR UPDATE",[$scope['origin'],$dest]);
        if ($row===null||(int)$row['IDPAG']!==(int)$job['new_idpag']
            ||[(int)$row['ANY'],(string)$row['MES'],(string)$row['CURS']]!==$scope['target_edition']
            ||self::cents($row['A_PAGAR'])!==$scope['destination_price_cents']||self::cents($row['PAGAMENT'])!==0
            ||self::cents($row['FRACCIO'])!==0||(string)$row['FRACCIONAT']!=='0'||$row['state']!=='0'
            ||$row['FACTURA_RELACIONADA']!==null||$row['paid_at']!==null||$row['DATA_BAIXA']!==null
            ||(int)$row['same_student']!==1
            ||self::one($db,'SELECT ID FROM inscripcions WHERE IDPAG=? AND ID<>? LIMIT 1 FOR UPDATE',[$job['new_idpag'],$dest]))
            throw new DomainException('REVIEW: staged destination changed');
    }

    private static function decimal(int $cents):string
    {return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);}
    private static function assertStagedRow(mysqli $db,array $scope,array $job,string $dni):void
    {
        $dest=(int)$job['target_id'];
        $r=self::one($db, "SELECT ID,IDPAG,DNI,ANY,MES,CURS,A_PAGAR,PAGAMENT,`INSC CURS` AS state,
            TIPUS_INSC,FACTURA_RELACIONADA,DATA_BAIXA,`DATA PAG` AS paid_at,PERENNE,FRACCIONAT,FRACCIO
            FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE", [(int)$job['new_idpag']]);
        if ($r===null||(int)$r['ID']!==$dest||$r['DNI']!==$dni
            ||[(int)$r['ANY'],(string)$r['MES'],(string)$r['CURS']]!==$scope['target_edition']
            ||self::cents($r['PAGAMENT'])!==0||self::cents($r['A_PAGAR'])!==$scope['destination_price_cents']
            ||$r['state']!=='0'||$r['TIPUS_INSC']!=='I'||$r['DATA_BAIXA']!==null||$r['paid_at']!==null
            ||!in_array((string)$r['FACTURA_RELACIONADA'],['','0'],true)||(string)$r['PERENNE']!=='0'
            ||(string)$r['FRACCIONAT']!=='0'||(string)$r['FRACCIO']!=='0'
            ||IntranetCourseChangeProgress::cancellation($db,$dest)!==null)
            throw new DomainException('REVIEW: staged destination identity changed');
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

    private static function cents(mixed $raw):int
    {
        if ((!is_string($raw)&&!is_int($raw))||!preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$raw,$m))
            throw new DomainException('REVIEW: invalid WEB amount');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    private static function one(mysqli $db,string $sql,array $args):?array
    {
        $rows=$db->execute_query($sql,$args)->fetch_all(MYSQLI_ASSOC);
        if (count($rows)>1) throw new DomainException('REVIEW: ambiguous WEB row');
        return $rows[0]??null;
    }

    private static function write(mysqli $db,string $sql,array $args):void
    {
        IntranetCourseChangeWebScope::mutation($sql);
        if ($db->execute_query($sql,$args)!==true||$db->affected_rows!==1||$db->warning_count)
            throw new RuntimeException('WEB checkpoint not confirmed');
    }
}

