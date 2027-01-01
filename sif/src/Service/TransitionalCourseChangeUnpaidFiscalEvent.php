<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;

/** UC071-only durable acknowledgement of a real zero-money obligation.
 * No FLOW operation, journal projection, transfer, reservation or payment
 * is manufactured. The existing course-change event owns recovery. */
final class TransitionalCourseChangeUnpaidFiscalEvent
{
    private static function check(bool $ok):void
    { if (!$ok) throw new \DomainException('REVIEW: unpaid fiscal event differs'); }
    private static function sha(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1; }
    private static function uuid(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1; }
    private static function digest(array $v):string
    { return TransitionalCourseChangeEventBinding::digest($v); }

    public static function decision(array $a,array $fiscal):array
    {
        $m=$a['amounts'];$p=$a['unpaid_fiscal_resolution'];
        self::check(($a['schema']??null)==='UC071_UNPAID_FISCAL_FINAL_V1'&&$m['paid']===0
            &&$m['price']>0&&is_int($m['fee'])&&$m['fee']>=0&&$m['fee_prior']+$m['fee_increment']===$m['fee']
            &&($m['fee']>0||self::uuid($p['source_invoice']??null)||is_array($p['source_invoice']??null))
            &&$m['due']===$m['price']+$m['fee']&&count($fiscal)===7&&($fiscal['invoice_uuid']??null)===$p['destination_invoice']
            &&($fiscal['course_price_cents']??null)===$m['price']&&($fiscal['total_cents']??null)===$m['due']
            &&($fiscal['fee_prior_cents']??null)===$m['fee_prior']&&($fiscal['fee_increment_cents']??null)===$m['fee_increment']
            &&array_key_exists('fee_line_id',$fiscal)&&$fiscal['fee_line_id']===$p['destination_fee_line_id']
            &&($m['fee']===0?$fiscal['fee_line_id']===null:(is_int($fiscal['fee_line_id'])&&$fiscal['fee_line_id']>0))
            &&is_int($fiscal['course_line_id']??null)&&$fiscal['course_line_id']>0
            &&$fiscal['course_line_id']!==$fiscal['fee_line_id']&&self::uuid($fiscal['invoice_uuid'])
            &&self::sha($a['notice_data_sha256']??null));
        self::assertProofShape($p,$m['fee_prior'],$m['fee_increment']);
        $commercial=['schema'=>'UC071_ZERO_OBLIGATION_V1','origin'=>$a['origin'],'destination'=>$a['destination'],
            'source_idpag'=>$a['source_idpag'],'destination_idpag'=>$a['destination_idpag'],'paid_cents'=>0,
            'fiscal'=>$fiscal];
        if ($p['schema']==='UC071_UNPAID_FISCAL_RESOLUTION_V2') $commercial['fiscal_resolution_sha256']=self::digest($p);
        return ['mode'=>'TRANSITIONAL_2007','subtype'=>'UNPAID_FISCAL_V1','approval_sha256'=>self::digest($a),
            'target_enrollment_id'=>$a['destination'],'fiscal_action'=>'NONE','commercial'=>$commercial,
            'commercial_sha256'=>self::digest($commercial),'unpaid_fiscal_resolution'=>$p,
            'notice_data_sha256'=>$a['notice_data_sha256']];
    }

    public static function isUnpaid(array $row):bool
    {
        $d=json_decode((string)($row['DECISION_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        return is_array($d)&&($d['mode']??null)==='TRANSITIONAL_2007'&&($d['subtype']??null)==='UNPAID_FISCAL_V1';
    }

    public static function checkpoint(array $decision):array
    {
        return ['schema'=>'UC071_UNPAID_FISCAL_ACK_V1','approval_sha256'=>$decision['approval_sha256'],
            'commercial_sha256'=>$decision['commercial_sha256'],'paid_cents'=>0];
    }

    public static function register(PDO $db,array $a,array $decision):array
    {
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction());
        $repo=new CourseChangeRepository(new UuidGenerator());
        $key=$a['operation_key'];$actor=$a['actor'];$origin=$a['origin'];$destination=$a['destination'];
        $parent=$repo->latestForEnrollment($db,$origin);
        $digest=$decision['approval_sha256'];
        $created=$repo->createOrReuse($db,[
            'idempotency_key'=>$key,'source_enrollment_id'=>$origin,'parent_uuid_event'=>$parent['UUID_EVENT']??null,
            'source_course'=>$a['source_edition'][2],'target_course'=>$a['target_edition'][2],
            'preview_fingerprint'=>$digest,'preview'=>['mode'=>'TRANSITIONAL_2007','approval_sha256'=>$digest],
            'decision'=>$decision,'economic_action'=>'COLLECT_DIFFERENCE','fiscal_action'=>'NONE',
            'status'=>'ECONOMIC_PENDING','actor_id'=>$actor,'actor_role'=>null,
            'correlation_id'=>'UC071|UNPAID|'.substr($digest,0,40),'reason'=>'TRANSITIONAL_2007_UNPAID_FISCAL']);
        self::check($created['idempotency_reused']===false);
        $event=$created['row']['UUID_EVENT'];
        $repo->bindTransitionalTarget($db,$event,$destination);
        $repo->appendPhase($db,$event,'CONFIRMATION','SUCCEEDED',['approval_sha256'=>$digest],$actor);
        $repo->appendPhase($db,$event,'EVENT','COMMITTED',['target_enrollment_id'=>$destination],$actor);
        $repo->appendPhase($db,$event,'ECONOMIC','SKIPPED',self::checkpoint($decision),$actor);
        $repo->transition($db,$event,['ECONOMIC_PENDING'],'ACADEMIC_PENDING',$destination);
        return $repo->findByUuid($db,$event,true)??throw new \DomainException('REVIEW: missing unpaid event');
    }

    /** Read actual immutable decision and ordered phases; no positive
     * transfer or fiscal effect can coexist with this zero-money event. */
    public static function validate(array $row,array $phases,int $destination,?int $idpag,
        ?array $a=null,bool $requireAcademic=true):array
    {
        $decision=json_decode((string)($row['DECISION_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        $c=$decision['commercial']??null;$f=$c['fiscal']??null;$p=$decision['unpaid_fiscal_resolution']??null;
        $event=$row['UUID_EVENT']??null;$actor=$row['ACTOR_ID']??null;$key=$row['IDEMPOTENCY_KEY']??null;
        $status=$row['STATUS']??null;$origin=(int)($row['SOURCE_ENROLLMENT_ID']??0);
        self::check(self::isUnpaid($row)&&is_array($decision)&&is_array($c)&&is_array($f)&&is_array($p)
            &&self::uuid($event)&&is_string($actor)&&trim($actor)!==''&&is_string($key)&&preg_match('/^cc2007:[a-f0-9]{48}$/D',$key)
            &&$origin>0&&$origin!==$destination&&(int)$row['TARGET_ENROLLMENT_ID']===$destination
            &&($row['ECONOMIC_ACTION']??null)==='COLLECT_DIFFERENCE'&&($row['FISCAL_ACTION']??null)==='NONE'
            &&($decision['fiscal_action']??null)==='NONE'&&($decision['target_enrollment_id']??null)===$destination
            &&self::sha($decision['approval_sha256']??null)&&$decision['approval_sha256']===$row['PREVIEW_FINGERPRINT']
            &&self::sha($decision['notice_data_sha256']??null)&&($decision['commercial_sha256']??null)===self::digest($c)
            &&($c['schema']??null)==='UC071_ZERO_OBLIGATION_V1'&&$c['origin']===$origin&&$c['destination']===$destination
            &&is_int($c['source_idpag']??null)&&$c['source_idpag']>0&&is_int($c['destination_idpag']??null)
            &&$c['destination_idpag']>0&&$c['source_idpag']!==$c['destination_idpag']
            &&($idpag===null||$c['destination_idpag']===$idpag)&&$c['paid_cents']===0
            &&in_array($p['schema']??null,['UC071_UNPAID_FISCAL_RESOLUTION_V1','UC071_UNPAID_FISCAL_RESOLUTION_V2'],true)
            &&self::uuid($f['invoice_uuid']??null)&&$p['destination_invoice']===$f['invoice_uuid']
            &&is_int($f['course_price_cents']??null)&&$f['course_price_cents']>0
            &&is_int($f['fee_prior_cents']??null)&&$f['fee_prior_cents']>=0
            &&is_int($f['fee_increment_cents']??null)&&$f['fee_increment_cents']>=0
            &&($f['fee_prior_cents']+$f['fee_increment_cents']>0||self::uuid($p['source_invoice']??null)||is_array($p['source_invoice']??null))
            &&$f['total_cents']===$f['course_price_cents']+$f['fee_prior_cents']+$f['fee_increment_cents']
            &&$f['total_cents']<=9999999999
            &&array_key_exists('source_invoice',$p)
            &&!array_key_exists('uuid_operation',$decision)&&!array_key_exists('parts',$decision)
            &&is_int($f['course_line_id']??null)&&$f['course_line_id']>0
            &&array_key_exists('fee_line_id',$f)&&($f['fee_prior_cents']+$f['fee_increment_cents']===0
                ?$f['fee_line_id']===null:(is_int($f['fee_line_id'])&&$f['fee_line_id']>0&&$f['fee_line_id']!==$f['course_line_id']))
            &&array_key_exists('destination_fee_line_id',$p)&&$p['destination_fee_line_id']===$f['fee_line_id']
            &&in_array($status,$requireAcademic?['COMMUNICATION_PENDING','COMPLETED']:
                ['ACADEMIC_PENDING','COMMUNICATION_PENDING','COMPLETED'],true));
        self::assertProofShape($p,$f['fee_prior_cents'],$f['fee_increment_cents']);
        if ($p['schema']==='UC071_UNPAID_FISCAL_RESOLUTION_V2')
            self::check(($c['fiscal_resolution_sha256']??null)===self::digest($p));
        else self::check(!array_key_exists('fiscal_resolution_sha256',$c));
        if ($a!==null) {
            self::check($a['origin']===$origin&&$a['destination']===$destination&&$a['actor']===$actor
                &&$a['operation_key']===$key&&self::digest(self::decision($a,$f))===self::digest($decision)
                &&$row['SOURCE_COURSE']===$a['source_edition'][2]&&$row['TARGET_COURSE']===$a['target_edition'][2]);
        }
        $expect=[['CONFIRMATION','SUCCEEDED',['approval_sha256'=>$decision['approval_sha256']]],
            ['EVENT','COMMITTED',['target_enrollment_id'=>$destination]],['ECONOMIC','SKIPPED',self::checkpoint($decision)]];
        if ($status!=='ACADEMIC_PENDING') $expect[]=['ACADEMIC','COMPLETED',null];
        if ($status==='COMPLETED') $expect[]=['COMMUNICATIONS','COMPLETED',null];
        self::check(count($phases)===count($expect));
        $details=[];
        foreach ($expect as $i=>[$phase,$result,$value]) {
            $r=$phases[$i];$v=json_decode((string)($r['DETAILS_JSON']??''),true,16,JSON_THROW_ON_ERROR);
            self::check(($r['PHASE']??null)===$phase&&($r['RESULT']??null)===$result
                &&($r['ACTOR_ID']??null)===$actor&&is_array($v)
                &&($value===null||self::digest($v)===self::digest($value)));
            $details[]=$v;
        }
        if ($status!=='ACADEMIC_PENDING') {
            $academic=$details[3];
            self::check(($academic['target_enrollment_id']??null)===$destination
                &&($academic['approval_sha256']??null)===$decision['approval_sha256']
                &&($academic['economic_checkpoint_sha256']??null)===TransitionalCourseChangeAcademicClosure::digest($details[2])
                &&self::sha($academic['web_closure_sha256']??null)&&self::sha($academic['moodle_ack_sha256']??null));
            if ($status==='COMPLETED') self::check(($details[4]['academic_ack_sha256']??null)===
                TransitionalCourseChangeAcademicClosure::digest($academic));
        }
        return $decision;
    }

    /** Validate all sealed source documents on PAY replay, including when
     * the destination has unpaid fees. Never infer a missing rectification. */
    private static function assertProofShape(array $p,int $prior,int $increment):void
    {
        if (($p['schema']??null)==='UC071_UNPAID_FISCAL_RESOLUTION_V2') {
            self::check($prior===0);
            TransitionalCourseChangeFiscalResolution::assertMultiUnpaidProof($p);
            return;
        }
        self::check(($p['schema']??null)==='UC071_UNPAID_FISCAL_RESOLUTION_V1'&&array_key_exists('source_invoice',$p));
        if ($p['source_invoice']===null) {self::check(count($p)===4&&$prior+$increment>0);return;}
        self::check(self::uuid($p['source_invoice'])&&count($p)===9&&array_key_exists('source_fee_line_id',$p)
            &&($prior===0?$p['source_fee_line_id']===null:(is_int($p['source_fee_line_id'])&&$p['source_fee_line_id']>0)));
        foreach (['classification_event_uuid','rectification_invoice_uuid','rectification_audit_event_uuid',
            'rectification_operational_event_uuid'] as $name) self::check(self::uuid($p[$name]??null));
        self::check(count(array_unique([$p['source_invoice'],$p['destination_invoice'],$p['rectification_invoice_uuid']]))===3
            &&$p['classification_event_uuid']!==$p['rectification_audit_event_uuid']);
    }

    public static function collectionProof(array $decision,string $event):array
    {
        $c=$decision['commercial'];$f=$c['fiscal'];
        return ['event'=>$event,'idpag'=>$c['destination_idpag'],'destination'=>$c['destination'],
            'already_paid_cents'=>0,'invoice_uuid'=>$f['invoice_uuid'],'movement_uuids'=>[],'zero_fiscal'=>true]+
            ($f['fee_prior_cents']+$f['fee_increment_cents']===0?['course_only_collection'=>[
                'price'=>$f['course_price_cents'],'total'=>$f['total_cents'],'course_line_id'=>$f['course_line_id']]]:['fee_collection'=>['price'=>$f['course_price_cents'],'fee'=>$f['fee_prior_cents']+$f['fee_increment_cents'],
                'total'=>$f['total_cents'],'fee_line_id'=>$f['fee_line_id'],'course_line_id'=>$f['course_line_id'],'course_first'=>true]]);
    }
}
