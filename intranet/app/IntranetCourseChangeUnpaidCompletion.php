<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetCourseChangeNotice.php';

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

    private static function context(PDO $db,array $request,array $approval,bool $lock):array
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
        // Current independent signed zero-paid approval includes exact
        // destination, terms, recipient-data digest and original request hash.
        self::check(($approval['notice_schema']??null)==='UC071_UNPAID_NOTICE_APPROVAL_V1'
            &&($approval['approved']??null)===true&&($approval['origin_kind']??null)==='COURSE_CHANGE'
            &&($approval['fiscal_resolved']??null)===true&&($approval['fiscal_action']??null)==='NONE'
            &&($approval['requires_invoice_scope']??null)===false&&($approval['paid_cents']??null)===0
            &&($approval['origin']??null)===$origin&&($approval['destination']??null)===$dest
            &&($approval['destination_idpag']??null)===$original['destination_idpag']
            &&($approval['destination_price_cents']??null)===$original['price']
            &&($approval['source_price_cents']??null)===$original['source_price']
            &&($approval['source_state']??null)===$original['source_state']
            &&($approval['target_edition']??null)===[$input['target']['year'],$input['target']['month'],$input['target']['course']]
            &&self::sha($approval['notice_data_sha256']??null));
        $rows=[];
        foreach ([$origin,$dest] as $id) {
            $r=self::one($db,'SELECT ID,IDPAG,DNI,A_PAGAR,PAGAMENT,ANY,MES,CURS,FACTURA_RELACIONADA,`DATA PAG` AS paid_at,`INSC CURS` AS state
                FROM inscripcions WHERE ID=?'.($lock?' FOR UPDATE':''),[$id]);
            $unique=self::one($db,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2'.($lock?' FOR UPDATE':''),[(int)$r['IDPAG']]);
            self::check((int)$unique['ID']===$id&&self::cents($r['PAGAMENT'])===0
                &&in_array((string)$r['FACTURA_RELACIONADA'],['','0'],true)&&$r['paid_at']===null);
            $rows[$id]=$r;
        }
        self::check($rows[$origin]['DNI']===$rows[$dest]['DNI']&&$rows[$origin]['state']==='C'
            &&$rows[$dest]['state']==='0'&&(int)$rows[$origin]['IDPAG']===$original['origin_idpag']
            &&(int)$rows[$dest]['IDPAG']===$original['destination_idpag']
            &&self::cents($rows[$dest]['A_PAGAR'])===$original['price']
            &&self::cents($rows[$origin]['A_PAGAR'])===$original['source_price']
            &&[(int)$rows[$dest]['ANY'],(string)$rows[$dest]['MES'],(string)$rows[$dest]['CURS']]===$approval['target_edition']);
        $q=$db->prepare('SELECT enrollment_id FROM intra_course_cancellation_2008 WHERE enrollment_id IN (?,?) LIMIT 1'.($lock?' FOR UPDATE':''));
        self::check($q->execute([$origin,$dest])&&$q->fetchColumn()===false);
        return ['schema'=>'UC071_UNPAID_NOTICE_CONTEXT_V1','event'=>self::event($fresh['operation_key']),
            'origin'=>$origin,'destination'=>$dest,'origin_idpag'=>$original['origin_idpag'],
            'destination_idpag'=>$original['destination_idpag'],'approval_sha256'=>self::digest($approval),
            'projection_sha256'=>self::digest(['original'=>$original,'destination'=>$dest,'moodle'=>$moodle]),
            'notice_data_sha256'=>$approval['notice_data_sha256'],'source_state'=>$original['source_state'],
            'price_cents'=>$original['price'],'fee_cents'=>0,'original_paid_cents'=>0,'destination_paid_cents'=>0,
            'reserved_at_origin_cents'=>0,'refund_cents'=>0,'treatment'=>'','surplus_case_id'=>null];
    }

    /** The caller holds the actual unpaid all-channel fence and command
     * lock through delivery and closure. The independent PAY provider must
     * return the same canonical verified destination URL on replay. */
    public static function finish(PDO $db,array $request,Closure $readApproval,Closure $readFields,
        Closure $resolvePay,Closure $transport,?Closure $lookup=null):array
    {
        self::check(getenv('SIF_ENV')==='development'&&!$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query("SELECT DATABASE()='web_dev' AND @@autocommit=1")->fetchColumn()==1);
        $c=self::context($db,$request,$readApproval(),false);
        $event=$c['event'];$d=json_decode((string)$request['reviewed_input'],true,16,JSON_THROW_ON_ERROR)['draft'];
        $result=IntranetCourseChangeNotice::deliver($db,$event,
            static fn(string $id):array=>self::context($db,$request,$readApproval(),false),
            static function(string $id)use($readFields,$c,$request,$d):array {
                $v=$readFields($c,$request);self::check(is_array($v)&&($v['kind']??null)===$d['kind']
                    &&($v['send_student']??null)===!$d['skip']);
                return $v;
            },$resolvePay,$transport,$lookup);
        self::check(in_array($result['status']??null,['TRANSPORT_ACCEPTED','NO_NOTICES'],true)
            &&($result['event']??null)===$event&&self::sha($result['manifest']??null)&&is_int($result['count']??null));
        $scope=IntranetCourseChangeNotice::scopeDigest($event,$c['approval_sha256'],$c['projection_sha256'],$c['notice_data_sha256']);
        $db->beginTransaction();
        try {
            self::check(self::context($db,$request,$readApproval(),true)===$c);
            $r=self::one($db,'SELECT scope_sha256,manifest,revision,progress FROM intra_course_change_notice_2007
                WHERE event_id=? FOR UPDATE',[$event]);
            $progress=json_decode((string)$r['progress'],true,16,JSON_THROW_ON_ERROR);
            self::check($r['scope_sha256']===$scope&&$r['manifest']===$result['manifest']&&is_array($progress)
                &&count($progress)===$result['count']&&(int)$r['revision']===2*count($progress));
            foreach ($progress as $key=>$receipt)
                self::check(str_starts_with($key,$event.':')&&self::sha($receipt));
            $ack=['event'=>$event,'scope_sha256'=>$scope,'manifest'=>$r['manifest'],
                'receipt_sha256'=>self::digest($progress),'count'=>count($progress)];
            $q=$db->prepare("UPDATE intra_course_change_2007 SET phase='COMPLETE',unpaid_notice_ack=?
                WHERE source_id=? AND target_id=? AND phase='UNPAID_MOODLE_ACKNOWLEDGED' AND unpaid_notice_ack IS NULL");
            self::check($q->execute([json_encode($ack,JSON_THROW_ON_ERROR),$c['origin'],$c['destination']])&&$q->rowCount()===1);
            self::check($db->commit());
            return ['status'=>'COMPLETE','target_id'=>$c['destination']];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Historical COMPLETE without receipt is intentionally not certified. */
    public static function terminalProof(array $ack,array $receipt):bool
    {
        try {
            $p=json_decode((string)$receipt['progress'],true,16,JSON_THROW_ON_ERROR);
            return is_array($p)&&($ack['event']??null)===($receipt['event_id']??null)
                &&self::sha($ack['scope_sha256']??null)&&($receipt['scope_sha256']??null)===$ack['scope_sha256']
                &&self::sha($ack['manifest']??null)&&($receipt['manifest']??null)===$ack['manifest']
                &&($ack['count']??null)===count($p)&&(int)$receipt['revision']===2*count($p)
                &&($ack['receipt_sha256']??null)===self::digest($p)
                &&count(array_filter($p,static fn($r)=>self::sha($r)))===count($p);
        } catch (Throwable) {return false;}
    }
}
