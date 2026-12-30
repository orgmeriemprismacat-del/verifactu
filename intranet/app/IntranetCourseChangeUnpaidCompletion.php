<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetCourseChangeWebScope.php';

require_once __DIR__.'/IntranetCourseChangeNotice.php';
require_once __DIR__.'/IntranetCourseChangeNoticeOwner.php';

/** The unpaid course-change terminal owns only WEB and communication
 * checkpoints. It never writes payment, fiscal document or refund data. */
final class IntranetCourseChangeUnpaidCompletion
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new DomainException('REVIEW: original unpaid notice requires reconciliation');
    }

    private static function sha(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }

    private static function digest(array $a):string
    {
        $sort=static function(array &$v)use(&$sort):void {
            if (!array_is_list($v)) ksort($v,SORT_STRING);
            foreach ($v as &$x) if (is_array($x)) $sort($x);
            unset($x);
        };
        $sort($a);
        return hash('sha256',json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    public static function event(string $operation):string
    {
        self::check(preg_match('/^cc2007:[a-f0-9]{48}$/D',$operation)===1);
        $h=hash('sha256','UC071_UNPAID_NOTICE_V1:'.$operation);
        return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-8'.substr($h,17,3).'-'.substr($h,20,12);
    }

    private static function one(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);self::check($q->execute($args));
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);self::check(count($rows)===1);
        return $rows[0];
    }

    private static function cents(mixed $v):int
    {
        self::check((is_string($v)||is_int($v))&&preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)===1);
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    /** Match the persisted receipt to the exact original removal plan. */
    public static function assertMoodle(array $original,array $plan,array $receipt):void
    {
        $state=$original['source_state']??null;$perenne=$original['source_perenne']??null;
        self::check(in_array($state,['0','1'],true)&&in_array($perenne,['0','1'],true)
            &&array_is_list($plan)&&array_is_list($receipt)
            &&($state==='0'?($perenne==='0'&&$plan===[]):count($plan)===($perenne==='1'?2:1)));
        $expected=[];$seen=[];
        foreach ($plan as $entry) {
            self::check(is_array($entry)&&array_is_list($entry)&&count($entry)===3
                &&in_array($entry[0],['CURRENT','OLD'],true)&&is_string($entry[1])&&$entry[1]!==''
                &&!isset($seen[$entry[1]])&&is_array($entry[2]));
            $row=$entry[2];$r=['campus'=>$entry[0],'room'=>$entry[1]];
            foreach (['membership','assignment','student','course'] as $field) {
                self::check((is_string($row[$field]??null)||is_int($row[$field]??null))
                    &&preg_match('/^[1-9][0-9]{0,18}$/D',(string)$row[$field])===1);
                $r[$field]=(string)$row[$field];
            }
            self::check(($row['enrol']??null)==='manual'&&($row['shortname']??null)==='student'
                &&($row['component']??null)===''&&(string)($row['deleted']??'')==='0');
            $expected[]=$r;$seen[$entry[1]]=true;
        }
        self::check(self::digest($expected)===self::digest($receipt));
    }

    private static function originalScope(PDO $db,array $request,bool $lock,bool $terminal=false):array
    {
        $origin=(int)$request['source_id'];
        $job=self::one($db,'SELECT * FROM intra_course_change_2007 WHERE source_id=?'.($lock?' FOR UPDATE':''),[$origin]);
        $fresh=self::one($db,'SELECT operation_key,input_hash,reviewed_input,reviewed_amounts,actor,source_idpag
            FROM intra_course_change_request_2007 WHERE source_id=?'.($lock?' FOR UPDATE':''),[$origin]);
        $dest=(int)$job['target_id'];$original=json_decode((string)$job['unpaid_notice_context'],true,16,JSON_THROW_ON_ERROR);
        $moodle=json_decode((string)$job['unpaid_moodle'],true,16,JSON_THROW_ON_ERROR);
        $input=json_decode((string)$fresh['reviewed_input'],true,16,JSON_THROW_ON_ERROR);
        $amount=json_decode((string)$fresh['reviewed_amounts'],true,16,JSON_THROW_ON_ERROR);
        self::check($job['phase']==='UNPAID_MOODLE_ACKNOWLEDGED'&&$job['paid_preparation']===null&&$job['unpaid_notice_ack']===null
            &&$fresh['operation_key']===$request['operation_key']&&$fresh['input_hash']===$request['input_hash']
            &&$fresh['actor']===$request['actor']&&$job['actor']===$request['actor']&&$dest>0&&$dest!==$origin
            &&is_array($original)&&($original['schema']??null)==='UC071_UNPAID_WEB_V1'
            &&$original['operation_key']===$fresh['operation_key']&&$original['input_hash']===$fresh['input_hash']
            &&$original['request_hash']===$job['request_hash']&&$original['snapshot_hash']===$job['snapshot_hash']
            &&$original['origin']===$origin&&$original['origin_idpag']===(int)$fresh['source_idpag']
            &&$original['origin_idpag']===(int)$job['old_idpag']&&$original['destination_idpag']===(int)$job['new_idpag']
            &&$original['origin_idpag']!==$original['destination_idpag']
            &&in_array($original['source_state'],['0','1'],true)&&is_array($moodle)&&array_is_list($moodle)
            &&is_int($original['price'])&&$original['price']>0&&is_int($original['source_price'])&&$original['source_price']>0
            &&$amount['price']===$original['price']&&$amount['paid']===0&&$amount['fee']===0
            &&$amount['destination_paid']===0&&$amount['refund']===0&&$amount['reserved_at_origin']===0);
        self::assertMoodle($original,json_decode((string)$job['moodle_plan'],true,16,JSON_THROW_ON_ERROR),$moodle);
        self::check((int)$fresh['source_idpag']===(int)$request['source_idpag']
            &&is_array($input['target']??null)&&is_array($input['draft']??null)
            &&is_int($input['target']['year']??null)&&is_string($input['target']['month']??null)
            &&is_string($input['target']['course']??null)&&is_bool($input['draft']['skip']??null));
        $edition=[$input['target']['year'],$input['target']['month'],$input['target']['course']];
        $rows=[];
        foreach ([$origin,$dest] as $id) {
            $r=self::one($db,'SELECT ID,IDPAG,DNI,A_PAGAR,PAGAMENT,ANY,MES,CURS,FACTURA_RELACIONADA,`DATA PAG` AS paid_at,`INSC CURS` AS state
                FROM inscripcions WHERE ID=?'.($lock?' FOR UPDATE':''),[$id]);
            $unique=self::one($db,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2'.($lock?' FOR UPDATE':''),[(int)$r['IDPAG']]);
            self::check((int)$unique['ID']===$id);
            // After a complete durable notice batch, a legitimate destination
            // payment must not make the earlier change impossible to close.
            // Never relax the origin or use this mode to deliver new notices.
            if (!$terminal||$id===$origin) self::check(self::cents($r['PAGAMENT'])===0
                &&in_array((string)$r['FACTURA_RELACIONADA'],['','0'],true)&&$r['paid_at']===null);
            $rows[$id]=$r;
        }
        self::check($rows[$origin]['DNI']===$rows[$dest]['DNI']&&$rows[$origin]['state']==='C'
            &&in_array($rows[$dest]['state'],$terminal?['0','1']:['0'],true)&&(int)$rows[$origin]['IDPAG']===$original['origin_idpag']
            &&(int)$rows[$dest]['IDPAG']===$original['destination_idpag']
            &&self::cents($rows[$dest]['A_PAGAR'])===$original['price']
            &&self::cents($rows[$origin]['A_PAGAR'])===$original['source_price']
            &&[(int)$rows[$dest]['ANY'],(string)$rows[$dest]['MES'],(string)$rows[$dest]['CURS']]===$edition);
        $q=$db->prepare('SELECT enrollment_id FROM intra_course_cancellation_2008 WHERE enrollment_id IN (?,?) LIMIT 1'.($lock?' FOR UPDATE':''));
        self::check($q->execute([$origin,$dest])&&$q->fetchColumn()===false);
        return ['event'=>self::event($fresh['operation_key']),'origin'=>$origin,'destination'=>$dest,
            'origin_idpag'=>$original['origin_idpag'],'destination_idpag'=>$original['destination_idpag'],
            'projection_sha256'=>self::digest(['original'=>$original,'destination'=>$dest,'moodle'=>$moodle]),
            'source_state'=>$original['source_state'],'source_price_cents'=>$original['source_price'],
            'price_cents'=>$original['price'],'target_edition'=>$edition];
    }

    /** Independent preparation evidence can ONLY be captured after the
     * durable WEB/Moodle checkpoint and before a destination collection.
     * This is a private read-only candidate, not an execution approval.
     * NoticeData revalidates the original input digest and real recipient
     * facts. Only the digest leaves the private WEB connection. */
    public static function candidate(PDO $db,array $request):array
    {
        self::check(PHP_SAPI==='cli'&&getenv('SIF_ENV')==='development'&&$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query('SELECT DATABASE()')->fetchColumn()==='web_dev');
        require_once __DIR__.'/IntranetCourseChangeNoticeData.php';
        $scope=self::originalScope($db,$request,false);
        $facts=IntranetCourseChangeNoticeData::snapshot($db,$scope,$request);
        return ['schema'=>'UC071_UNPAID_NOTICE_CANDIDATE_V1',
            'request'=>array_intersect_key($request,array_flip(['source_id','source_idpag','actor','operation_key','input_hash'])),
            'scope'=>$scope,'notice_data_sha256'=>CanviCursMail::authorizedDataDigest($facts)];
    }

    /** The independent signer still owns fiscal and commercial authorization.
     * Never pass a candidate to finish() in place of its signed approval. */
    public static function assertApproval(array $scope,array $approval):void
    {
        self::check(!array_key_exists('event',$approval)
            &&($approval['notice_schema']??null)==='UC071_UNPAID_NOTICE_APPROVAL_V1'
            &&($approval['approved']??null)===true&&($approval['origin_kind']??null)==='COURSE_CHANGE'
            &&($approval['fiscal_resolved']??null)===true&&($approval['fiscal_action']??null)==='NONE'
            &&($approval['requires_invoice_scope']??null)===false&&($approval['paid_cents']??null)===0
            &&($approval['origin']??null)===$scope['origin']&&($approval['destination']??null)===$scope['destination']
            &&($approval['destination_idpag']??null)===$scope['destination_idpag']
            &&($approval['destination_price_cents']??null)===$scope['price_cents']
            &&($approval['source_price_cents']??null)===$scope['source_price_cents']
            &&($approval['source_state']??null)===$scope['source_state']
            &&($approval['target_edition']??null)===$scope['target_edition']
            &&self::sha($approval['notice_data_sha256']??null));
    }

    public static function assertCandidate(array $packet,array $approval):void
    {
        $scope=$packet['scope']??null;$request=$packet['request']??null;
        self::check(($packet['schema']??null)==='UC071_UNPAID_NOTICE_CANDIDATE_V1'
            &&is_array($scope)&&is_array($request)&&self::sha($packet['notice_data_sha256']??null)
            &&self::sha($scope['projection_sha256']??null)&&self::sha($request['input_hash']??null)
            &&is_int($request['source_id']??null)&&$request['source_id']>0
            &&is_int($request['source_idpag']??null)&&$request['source_idpag']>0
            &&is_string($request['actor']??null)&&is_string($request['operation_key']??null)
            &&($scope['origin']??null)===$request['source_id']
            &&($scope['origin_idpag']??null)===(int)$request['source_idpag']
            &&($approval['source_idpag']??null)===(int)$request['source_idpag']
            &&($approval['actor']??null)===$request['actor']
            &&($approval['operation_key']??null)===$request['operation_key']
            &&($approval['request_input_hash']??null)===$request['input_hash']
            &&($approval['notice_data_sha256']??null)===$packet['notice_data_sha256']);
        self::assertApproval($scope,$approval);
    }

    private static function context(PDO $db,array $request,array $approval,bool $lock,bool $terminal=false):array
    {
        $scope=self::originalScope($db,$request,$lock,$terminal);
        self::assertApproval($scope,$approval);
        return ['schema'=>'UC071_UNPAID_NOTICE_CONTEXT_V1','event'=>$scope['event'],
            'origin'=>$scope['origin'],'destination'=>$scope['destination'],'origin_idpag'=>$scope['origin_idpag'],
            'destination_idpag'=>$scope['destination_idpag'],'approval_sha256'=>self::digest($approval),
            'projection_sha256'=>$scope['projection_sha256'],
            'notice_data_sha256'=>$approval['notice_data_sha256'],'source_state'=>$scope['source_state'],
            'price_cents'=>$scope['price_cents'],'fee_cents'=>0,'original_paid_cents'=>0,'destination_paid_cents'=>0,
            'reserved_at_origin_cents'=>0,'refund_cents'=>0,'treatment'=>'','surplus_case_id'=>null];
    }

    /** Check the original student's send/skip decision against the durable
     * receipt even when the current paid destination cannot be re-rendered. */
    public static function assertTerminalSelection(string $event,string $sourceState,bool $skip,array $progress):void
    {
        $student=array_map(static fn(string $role):string=>$event.':'.$role,['alumne','inscripcions','resguard-alumne']);
        $tutor=array_map(static fn(string $role):string=>$event.':'.$role,['tutor-origen','resguard-tutor']);
        $keys=array_keys($progress);
        self::check(count(array_intersect($student,$keys))===($skip?0:3)
            &&in_array($sourceState,['0','1'],true)
            &&($sourceState!=='0'||array_intersect($tutor,$keys)===[]));
    }

    /** Reconcile only positive complete transport proof. New destination
     * payments cannot invalidate an earlier batch, but may never authorize an
     * additional delivery. A partial batch still requires strict live scope. */
    private static function closeAccepted(PDO $db,PDO $notice,array $request,Closure $readApproval,?array $delivery=null):?array
    {
        self::check($db!==$notice&&!$db->inTransaction()&&!$notice->inTransaction());
        IntranetCourseChangeNoticeOwner::assertWebCutover($db);
        IntranetCourseChangeNotice::assertStorage($notice,true);
        self::check($db->beginTransaction());
        try {
            $c=self::context($db,$request,$readApproval(),true,true);
            $event=$c['event'];
            // The notice CAS always committed before transport/closure. Lock
            // that already durable row on its real owner through the WEB ACK
            // commit. This transaction only reads; its rollback cannot erase
            // the receipt that justifies COMPLETE.
            self::check($notice->beginTransaction());
            $r=IntranetCourseChangeNoticeOwner::receipt($notice,$event,true);
            if ($r===null) {
                self::check($delivery===null);
                $db->rollBack();return null;
            }
            $scope=IntranetCourseChangeNotice::scopeDigest($event,$c['approval_sha256'],$c['projection_sha256'],$c['notice_data_sha256']);
            self::check(($r['scope_sha256']??null)===$scope);
            $progress=json_decode((string)$r['progress'],true,8,JSON_THROW_ON_ERROR);
            self::check(is_array($progress));
            if (in_array('PENDING',$progress,true)||in_array('IN_FLIGHT',$progress,true)) {
                self::check($delivery===null);
                $db->rollBack();return null;
            }
            $proof=IntranetCourseChangeNotice::terminalReceipt($event,$scope,$r);
            $draft=json_decode((string)$request['reviewed_input'],true,16,JSON_THROW_ON_ERROR)['draft'];
            self::check(is_bool($draft['skip']??null));
            self::assertTerminalSelection($event,$c['source_state'],$draft['skip'],$progress);
            if ($delivery!==null) self::check($proof['manifest']===$delivery['manifest']
                &&$proof['count']===$delivery['count']&&$proof['transport_status']===$delivery['status']);
            $q=$db->prepare(IntranetCourseChangeWebScope::mutation("UPDATE intra_course_change_2007 SET phase='COMPLETE',unpaid_notice_ack=?
                WHERE source_id=? AND target_id=? AND phase='UNPAID_MOODLE_ACKNOWLEDGED' AND unpaid_notice_ack IS NULL"));
            self::check($q->execute([json_encode($proof,JSON_THROW_ON_ERROR),$c['origin'],$c['destination']])&&$q->rowCount()===1);
            self::check($notice->inTransaction()&&$db->commit());
            return ['status'=>'COMPLETE','target_id'=>$c['destination']];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        } finally {
            // Release the read lock, never commit an INTRA mutation here.
            if($notice->inTransaction()) $notice->rollBack();
        }
    }

    /** The caller holds the actual unpaid all-channel fence and command
     * lock through delivery and closure. An original full receipt is closed
     * without resolving a capability or invoking the transport again. */
    public static function finish(PDO $db,PDO $notice,array $request,Closure $readApproval,Closure $readFields,
        Closure $resolvePay,Closure $transport,?Closure $lookup=null,?Closure $recheckMoodle=null):array
    {
        self::check(getenv('SIF_ENV')==='development'&&!$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query("SELECT DATABASE()='web_dev' AND @@autocommit=1")->fetchColumn()==1);
        $closed=self::closeAccepted($db,$notice,$request,$readApproval);
        if ($closed!==null) return $closed;
        if ($recheckMoodle!==null) self::check($recheckMoodle()===true);
        $c=self::context($db,$request,$readApproval(),false);
        $event=$c['event'];$d=json_decode((string)$request['reviewed_input'],true,16,JSON_THROW_ON_ERROR)['draft'];
        $result=IntranetCourseChangeNotice::deliver($notice,$event,
            static fn(string $id):array=>self::context($db,$request,$readApproval(),false),
            static function(string $id)use($readFields,$c,$request,$d):array {
                $v=$readFields($c,$request);self::check(is_array($v)&&($v['kind']??null)===$d['kind']
                    &&($v['send_student']??null)===!$d['skip']);
                return $v;
            },$resolvePay,$transport,$lookup,true);
        self::check(in_array($result['status']??null,['TRANSPORT_ACCEPTED','NO_NOTICES'],true)
            &&($result['event']??null)===$event&&self::sha($result['manifest']??null)&&is_int($result['count']??null));
        $closed=self::closeAccepted($db,$notice,$request,$readApproval,$result);
        self::check($closed!==null);
        return $closed;
    }

    /** Historical COMPLETE without receipt is intentionally not certified. */
    public static function terminalProof(array $ack,array $receipt):bool
    {
        try {
            $proof=IntranetCourseChangeNotice::terminalReceipt($ack['event'],$ack['scope_sha256'],$receipt);
            return self::digest($proof)===self::digest($ack);
        } catch (Throwable) {return false;}
    }
}
