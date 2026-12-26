<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetCourseChangeNotice.php';

/** Read-only WEB projection of the proof written after SIF COMPLETED.
 * No signing, transfer, fiscal operation, or contact mutation. */
final class IntranetCourseChangePaidTerminal
{
    private static function sha(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1; }

    private static function digest(array $v):string
    {
        $sort=static function(array &$a)use(&$sort):void {
            if (!array_is_list($a)) ksort($a,SORT_STRING);
            foreach ($a as &$x) if (is_array($x)) $sort($x);
            unset($x);
        };
        $sort($v);
        return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    private static function academicDigest(array $v):string
    { return self::digest(['value'=>$v]); }

    public static function verified(array $request,array $job,array $ack,array $receipt):bool
    {
        try {
            $c=json_decode((string)$job['paid_academic'],true,16,JSON_THROW_ON_ERROR);
            $m=json_decode((string)$job['paid_moodle'],true,16,JSON_THROW_ON_ERROR);
            $event=$ack['event']??null;
            $prepared=isset($job['paid_preparation'])?json_decode((string)$job['paid_preparation'],true,16,JSON_THROW_ON_ERROR):null;
            $unpaidFiscal=($prepared['scope']['schema']??null)==='UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1';
            $schema=$unpaidFiscal?'UC071_UNPAID_FISCAL_TERMINAL_WEB_V1':'UC071_PAID_TERMINAL_WEB_V1';
            if (($job['phase']??null)!=='COMPLETE'||($ack['schema']??null)!==$schema
                ||($ack['operation_key']??null)!==$request['operation_key']
                ||($ack['request_input_hash']??null)!==$request['input_hash']
                ||($ack['actor']??null)!==$request['actor']||$job['actor']!==$request['actor']
                ||($ack['origin']??null)!==(int)$request['source_id']
                ||($ack['destination']??null)!==(int)$job['target_id']
                ||($ack['origin_idpag']??null)!==(int)$job['old_idpag']||$ack['origin_idpag']!==(int)$request['source_idpag']
                ||($ack['destination_idpag']??null)!==(int)$job['new_idpag']
                ||$ack['origin']<1||$ack['destination']<1||$ack['origin']===$ack['destination']
                ||$ack['origin_idpag']<1||$ack['destination_idpag']<1||$ack['origin_idpag']===$ack['destination_idpag']
                ||!is_array($c)||!is_array($m)||!is_string($event)||$event!==($c['event']??null)||$event!==($m['event']??null)
                ||($c['origin']??null)!==$ack['origin']||($c['destination']??null)!==$ack['destination']
                ||($c['request_hash']??null)!==$job['request_hash']
                ||!self::sha($c['approval_sha256']??null)||!self::sha($c['checkpoint_sha256']??null)
                ||!self::sha($ack['projection_sha256']??null)||!self::sha($ack['notice_data_sha256']??null)
                ||($m['closure_sha256']??null)!==self::academicDigest($c)
                ||($m['moodle_plan_sha256']??null)!==($c['moodle_plan_sha256']??null)
                ||!self::sha($m['moodle_plan_sha256']??null)||!self::sha($m['receipt_sha256']??null)
                ||!is_int($m['rooms']??null)||$m['rooms']<0||$m['rooms']>2)
                return false;
            $scope=IntranetCourseChangeNotice::scopeDigest($event,$c['approval_sha256'],
                $ack['projection_sha256'],$ack['notice_data_sha256']);
            $proof=IntranetCourseChangeNotice::terminalReceipt($event,$scope,$receipt);
            $academic=['target_enrollment_id'=>$ack['destination'],'approval_sha256'=>$c['approval_sha256'],
                'economic_checkpoint_sha256'=>$c['checkpoint_sha256'],
                'web_closure_sha256'=>self::academicDigest($c),'moodle_ack_sha256'=>self::academicDigest($m)];
            return is_array($ack['proof']??null)&&self::digest($ack['proof'])===self::digest(
                $proof+['academic_ack_sha256'=>self::academicDigest($academic)]);
        } catch (Throwable) {return false;}
    }
}
