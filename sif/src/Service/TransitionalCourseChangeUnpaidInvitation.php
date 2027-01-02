<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** UC071 unpaid invitation-only handoff. No financial or academic effect.
 * The original command retains its exclusive WEB command lock through mail
 * delivery. Re-read the exact signed scope and actual canonical PAY evidence
 * before resolving the stable, recipient-bound destination invitation. */
final class TransitionalCourseChangeUnpaidInvitation
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new \DomainException('REVIEW: unpaid course change invitation unavailable');
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);self::check($q->execute($args));
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function one(PDO $db,string $sql,array $args):array
    {
        $r=self::rows($db,$sql,$args);self::check(count($r)===1);
        return $r[0];
    }

    public static function event(string $operation):string
    {
        self::check(preg_match('/^cc2007:[a-f0-9]{48}$/D',$operation)===1);
        $h=hash('sha256','UC071_UNPAID_NOTICE_V1:'.$operation);
        return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-8'.substr($h,17,3).'-'.substr($h,20,12);
    }

    /** Same independent signature domain as the original WEB preparation. */
    public static function verify(array $record,array $request,string $pem,int $now):array
    {
        $json=$record['json']??null;$signature=$record['signature']??null;
        self::check(count($record)===2&&is_string($json)&&strlen($json)<=65536&&is_string($signature)
            &&str_starts_with($pem,'-----BEGIN PUBLIC KEY-----'));
        $pem=str_replace('\\n',"\n",$pem);
        $key=@openssl_pkey_get_public($pem);
        self::check($key!==false);
        $details=openssl_pkey_get_details($key);$sig=base64_decode($signature,true);
        self::check(is_array($details)&&$details['type']===OPENSSL_KEYTYPE_RSA&&$details['bits']>=2048
            &&$sig!==false&&openssl_verify("PRISMA/DEV/COURSE_CHANGE/PREPARATION/1\n".$json,$sig,$key,OPENSSL_ALGO_SHA256)===1);
        $v=json_decode($json,true,16,JSON_THROW_ON_ERROR);
        self::check(is_array($v)&&count($v)===4&&($v['schema']??null)==='UC071_PREPARATION_APPROVAL_V1'
            &&is_int($v['issued']??null)&&is_int($v['expires']??null)&&$v['issued']<=$now
            &&$v['expires']>$now&&$v['expires']-$v['issued']<=900&&is_array($v['approval']??null));
        $a=$v['approval'];
        self::check(!array_key_exists('event',$a)&&($a['origin']??null)===(int)$request['source_id']
            &&($a['source_idpag']??null)===(int)$request['source_idpag']&&($a['actor']??null)===$request['actor']
            &&($a['operation_key']??null)===$request['operation_key']&&($a['request_input_hash']??null)===$request['input_hash']
            &&($a['notice_schema']??null)==='UC071_UNPAID_NOTICE_APPROVAL_V1'
            &&($a['approved']??null)===true&&($a['origin_kind']??null)==='COURSE_CHANGE'
            &&($a['paid_cents']??null)===0&&($a['fiscal_resolved']??null)===true
            &&($a['fiscal_action']??null)==='NONE'&&($a['requires_invoice_scope']??null)===false
            &&is_string($a['notice_data_sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$a['notice_data_sha256'])===1);
        return $a;
    }

    public static function resolve(PDO $sif,PDO $web,array $payload,string $actor,array $config):string
    {
        self::check(getenv('SIF_ENV')==='development'&&!$sif->inTransaction()&&!$web->inTransaction()
            &&$sif->query('SELECT DATABASE()')->fetchColumn()==='sif_dev'&&$web->query('SELECT DATABASE()')->fetchColumn()==='web_dev');
        $origin=$payload['origin'];$payment=$payload['payment'];$dest=$payment['destination']??null;
        self::check(is_int($origin)&&$origin>0&&$origin<=2147483647&&is_int($dest)&&$dest>0&&$dest<=2147483647&&$dest!==$origin
            &&is_string($payload['command_connection']??null)&&preg_match('/^[1-9][0-9]{0,19}$/D',$payload['command_connection'])===1);
        $lock='intra-cc-command-2007:'.$origin;
        $owned=static fn():bool=>(string)self::one($web,'SELECT IS_USED_LOCK(?) AS owner',[$lock])['owner']===$payload['command_connection'];
        self::check($owned());
        // Fail closed rather than wait behind an uncertain financial writer.
        $sif->exec('SET SESSION innodb_lock_wait_timeout=1');
        $web->exec('SET SESSION innodb_lock_wait_timeout=1');
        try {
            self::check($sif->beginTransaction()&&$web->beginTransaction());
            SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin,$dest]);
            $r=self::one($web,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=? FOR UPDATE',[$origin]);
            $j=self::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$origin]);
            self::check($r['actor']===$actor&&$j['actor']===$actor
                &&$r['operation_key']===$payload['operation_key']&&$r['input_hash']===$payload['input_hash']
                &&$j['phase']==='UNPAID_MOODLE_ACKNOWLEDGED'&&(int)$j['target_id']===$dest
                &&$j['paid_preparation']===null&&$j['unpaid_notice_ack']===null);
            $pem=getenv('SIF_DEV_COURSE_CHANGE_PREPARATION_PUBLIC_KEY');
            self::check(is_string($pem));
            $a=self::verify($payload['approval'],$r,$pem,time());
            $o=json_decode((string)$j['unpaid_notice_context'],true,16,JSON_THROW_ON_ERROR);
            $m=json_decode((string)$j['unpaid_moodle'],true,16,JSON_THROW_ON_ERROR);
            $input=json_decode((string)$r['reviewed_input'],true,16,JSON_THROW_ON_ERROR);
            $amount=json_decode((string)$r['reviewed_amounts'],true,16,JSON_THROW_ON_ERROR);
            self::check(($o['schema']??null)==='UC071_UNPAID_WEB_V1'&&$o['operation_key']===$r['operation_key']
                &&$o['input_hash']===$r['input_hash']&&$o['request_hash']===$j['request_hash']&&$o['snapshot_hash']===$j['snapshot_hash']
                &&$o['origin']===$origin&&$o['origin_idpag']===(int)$r['source_idpag']&&$o['origin_idpag']===(int)$j['old_idpag']
                &&$o['destination_idpag']===(int)$j['new_idpag']&&$o['origin_idpag']!==$o['destination_idpag']
                &&$a['destination']===$dest&&$a['destination_idpag']===$o['destination_idpag']&&$a['source_state']===$o['source_state']
                &&$a['source_price_cents']===$o['source_price']&&$a['destination_price_cents']===$o['price']
                &&is_int($o['price'])&&$o['price']>0&&is_int($o['source_price'])&&$o['source_price']>0
                &&$amount['price']===$o['price']&&$amount['paid']===0&&$amount['fee']===0&&$amount['destination_paid']===0
                &&$amount['refund']===0&&$amount['reserved_at_origin']===0&&$input['draft']['skip']===false
                &&$a['target_edition']===[$input['target']['year'],$input['target']['month'],$input['target']['course']]);
            $baseline=(new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($sif,$web,[$origin,$dest]);
            self::check($baseline[$origin]===['idpag'=>$o['origin_idpag'],'before_cents'=>0]
                &&$baseline[$dest]===['idpag'=>$o['destination_idpag'],'before_cents'=>0]);
            self::check(TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$origin)['price_cents']===$o['source_price']
                &&TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$dest)['price_cents']===$o['price']);
            $rows=[];
            foreach ([$origin,$dest] as $id) {
                $rows[$id]=self::one($web,'SELECT DNI,ANY,MES,CURS,Grup,usuari,FACTURA_RELACIONADA,
                    `DATA PAG` AS paid_at,`INSC CURS` AS state,DATA_BAIXA,QUI_BAIXA FROM inscripcions WHERE ID=? FOR UPDATE',[$id]);
                self::check(in_array((string)$rows[$id]['FACTURA_RELACIONADA'],['','0'],true)&&$rows[$id]['paid_at']===null
                    &&(new PendingRefundCases($sif))->reservations($id)===[]);
            }
            self::check($rows[$origin]['DNI']===$rows[$dest]['DNI']&&trim((string)$rows[$origin]['DNI'])!==''
                &&$rows[$origin]['state']==='C'&&$rows[$origin]['DATA_BAIXA']!==null&&$rows[$origin]['QUI_BAIXA']===$actor
                &&$rows[$dest]['state']==='0'&&$rows[$dest]['DATA_BAIXA']===null
                &&[(int)$rows[$dest]['ANY'],(string)$rows[$dest]['MES'],(string)$rows[$dest]['CURS']]===$a['target_edition']);
            $plan=json_decode((string)$j['moodle_plan'],true,16,JSON_THROW_ON_ERROR);
            self::check(TransitionalCourseChangeEventBinding::digest($m)===TransitionalCourseChangeEventBinding::digest(
                TransitionalCourseChangeMoodleCheckpoint::receipt($plan)));
            TransitionalCourseChangeMoodleCheckpoint::assertRoomScope(['academic'=>['source_state'=>$o['source_state'],
                'source_perenne'=>$o['source_perenne']]],$rows[$origin],$m);
            self::check(self::rows($web,'SELECT enrollment_id FROM intra_course_cancellation_2008 WHERE enrollment_id IN (?,?) LIMIT 1 FOR UPDATE',[$origin,$dest])===[]);
            // A zero projection alone is not proof of no earlier funds or fiscal scope.
            foreach (['fact_rels','factura_linia'] as $table)
                self::check(self::rows($sif,"SELECT SOURCE_ID FROM $table WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID IN (?,?) LIMIT 1 FOR UPDATE",[$origin,$dest])===[]);
            self::check(self::rows($sif,'SELECT ID_INSC_ORIGEN FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN IN (?,?) OR ID_INSC_DESTI IN (?,?) LIMIT 1 FOR UPDATE',
                [$origin,$dest,$origin,$dest])===[]);
            self::check(self::rows($sif,'SELECT IDPAG FROM payment_transaction WHERE IDPAG IN (?,?) LIMIT 1 FOR UPDATE',[$o['origin_idpag'],$o['destination_idpag']])===[]);
            self::check(self::rows($sif,'SELECT UUID_EVENT FROM course_change_event WHERE SOURCE_ENROLLMENT_ID IN (?,?) OR TARGET_ENROLLMENT_ID IN (?,?) LIMIT 1 FOR UPDATE',[$origin,$dest,$origin,$dest])===[]);
            TransitionalCourseChangePaymentGate::assertOriginalBlock(self::rows($sif,"SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,REASON_CODE,ACTOR_ID
                FROM payment_link_source_block WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND (SOURCE_ID=? OR IDPAG=?) LIMIT 3 FOR UPDATE",
                [(string)$origin,$o['origin_idpag']]),$origin,$o['origin_idpag'],$actor);
            $repo=new RedsysPaymentIntentRepository();
            foreach ([$origin=>$o['origin_idpag'],$dest=>$o['destination_idpag']] as $id=>$idpag) {
                foreach (['CURS','USOC_ALUMNE'] as $type)
                    self::check($repo->findUnnotifiedBySource($sif,$type,(string)$id,true,null,true)===[]
                        &&$repo->findUnnotifiedByIdpag($sif,$type,$idpag,true,true)===[]);
            }
            self::check(self::rows($sif,"SELECT UUID_INTENT FROM redsys_payment_intent
                WHERE (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) OR IDPAG=? LIMIT 1 FOR UPDATE",
                [(string)$dest,$o['destination_idpag']])===[]);
            $context=['schema'=>'UC071_UNPAID_NOTICE_CONTEXT_V1','event'=>self::event($r['operation_key']),
                'origin'=>$origin,'destination'=>$dest,'origin_idpag'=>$o['origin_idpag'],'destination_idpag'=>$o['destination_idpag'],
                'approval_sha256'=>TransitionalCourseChangeEventBinding::digest($a),
                'projection_sha256'=>TransitionalCourseChangeEventBinding::digest(['original'=>$o,'destination'=>$dest,'moodle'=>$m]),
                'notice_data_sha256'=>$a['notice_data_sha256'],'source_state'=>$o['source_state'],'price_cents'=>$o['price'],
                'fee_cents'=>0,'original_paid_cents'=>0,'destination_paid_cents'=>0,'reserved_at_origin_cents'=>0,
                'refund_cents'=>0,'treatment'=>'','surplus_case_id'=>null];
            self::check($owned());
            $url=TransitionalCourseChangeDestinationLink::issueUnpaidLocked($sif,$web,$context,$payment,$config);
            self::check($owned()&&self::verify($payload['approval'],$r,$pem,time())===$a);
            self::check($web->commit());
            self::check($sif->commit());
            return $url;
        } finally {
            if ($web->inTransaction()) $web->rollBack();
            if ($sif->inTransaction()) $sif->rollBack();
        }
    }
}
