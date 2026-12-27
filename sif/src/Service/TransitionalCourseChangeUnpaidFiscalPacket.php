<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Non-monetary UC071 evidence for a zero-paid destination already staged.
 * Proves exact confirmed scope and fiscal resolution references; cannot
 * serve as an approval to transfer or reserve money. */
final class TransitionalCourseChangeUnpaidFiscalPacket
{
    private static function check(bool $ok):void
    {
        if (!$ok) throw new \DomainException('REVIEW: unpaid fiscal course-change scope differs');
    }

    private static function sha(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }

    public static function finalAmounts(array $m):array
    {
        $fee=$m['fee']??null;
        self::check(is_int($fee)&&$fee>=0&&($m['paid']??null)===0&&is_int($m['price']??null)&&$m['price']>0
            &&($m['due']??null)===$m['price']+$fee);
        $prior=$m['fee_prior']??0;$increment=$m['fee_increment']??0;
        self::check(is_int($prior)&&is_int($increment)&&$prior>=0&&$increment>=0&&$prior+$increment===$fee
            &&($fee>0?(array_key_exists('fee_prior',$m)&&array_key_exists('fee_increment',$m)):
                (!array_key_exists('fee_prior',$m)&&!array_key_exists('fee_increment',$m))));
        return ['price'=>$m['price'],'fee'=>$fee,'paid'=>0,'due'=>$m['due'],'fee_prior'=>$prior,'fee_increment'=>$increment];
    }

    /** Validate the actual WEB preparation, never regenerate the reserved IDPAG. */
    public static function staged(array $job,array $request,array $intent,array $source,array $target):array
    {
        $scopeRecord=json_decode((string)($job['paid_preparation']??''),true,16,JSON_THROW_ON_ERROR);
        $stage=json_decode((string)($job['paid_stage']??''),true,16,JSON_THROW_ON_ERROR);
        $s=$scopeRecord['scope']??null;$m=$intent['amounts'];$t=$intent['input']['target'];
        $id=$source['enrollment_id'];$dest=$target['enrollment_id'];
        self::check(is_array($scopeRecord)&&count($scopeRecord)===2&&is_array($s)&&is_array($stage)
            &&($job['phase']??null)==='PAID_DESTINATION_STAGED'&&$job['actor']===$request['actor']
            &&(int)$job['source_id']===$id&&(int)$job['target_id']===$dest
            &&(int)$job['old_idpag']===$source['idpag']&&(int)$job['new_idpag']===$target['idpag']
            &&$id!==$dest&&$source['idpag']!==$target['idpag']
            &&$scopeRecord['reserved_idpag']===$target['idpag']
            &&($s['schema']??null)==='UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1'
            &&($s['origin']??null)===$id&&($s['source_idpag']??null)===$source['idpag']
            &&($s['actor']??null)===$request['actor']&&($s['operation_key']??null)===$request['operation_key']
            &&($s['paid_cents']??null)===0&&$source['payment_cents']===0&&$target['payment_cents']===0
            &&($s['source_price_cents']??null)===$source['price_cents']
            &&($s['destination_price_cents']??null)===$target['price_cents']
            &&($s['target_edition']??null)===[$t['year'],$t['month'],$t['course']]
            &&is_array($s['source_edition']??null)&&$s['source_edition']!==$s['target_edition']
            &&($s['requires_invoice_scope']??null)===true
            &&($m['paid']??null)===0&&is_int($m['price']??null)&&$m['price']>0
            &&is_int($m['fee']??null)&&$m['fee']>=0&&$m['due']===$m['price']+$m['fee']
            &&$m['destination_paid']===0&&$m['reserved_at_origin']===0&&$m['refund']===0&&$m['treatment']===''
            &&$m['price']+$m['fee']===$target['price_cents']
            &&TransitionalCourseChangeFiscalResolution::unpaidFeeComponents($s)===
                [self::finalAmounts($m)['fee_prior'],self::finalAmounts($m)['fee_increment']]
            &&self::sha($job['request_hash']??null)&&self::sha($job['snapshot_hash']??null)
            &&TransitionalCourseChangeEventBinding::digest($s)===$job['request_hash']);
        $reservation=['schema'=>'UC071_STAGE_RESERVATION_V1','operation_key'=>$s['operation_key'],
            'origin'=>$id,'actor'=>$s['actor'],'source_idpag'=>$source['idpag'],'reserved_idpag'=>$target['idpag'],
            'request_hash'=>$job['request_hash'],'snapshot_hash'=>$job['snapshot_hash']];
        self::check(count($stage)===5&&($stage['schema']??null)==='UC071_STAGE_PROOF_V1'
            &&($stage['destination']??null)===$dest&&($stage['destination_idpag']??null)===$target['idpag']
            &&($stage['reservation_sha256']??null)===TransitionalCourseChangeEventBinding::digest($reservation)
            &&is_string($stage['evidence_ref']??null)&&trim($stage['evidence_ref'])===$stage['evidence_ref']
            &&$stage['evidence_ref']!==''&&strlen($stage['evidence_ref'])<=160
            &&preg_match('/[\x00-\x1f\x7f]/',$stage['evidence_ref'])===0);
        return ['unpaid_preparation_scope'=>$s,'unpaid_stage'=>$stage];
    }

    /** Runtime-only expansion of the signed scope. The assigned event and
     * derived IDPAG map never authorize a money operation. Reconcile the
     * original durable staging proof on every replay, including terminal. */
    public static function bind(array $a,array $job):array
    {
        $origin=$a['origin'];$destination=$a['destination'];
        $prepared=json_decode((string)($job['paid_preparation']??''),true,16,JSON_THROW_ON_ERROR);
        $scope=$prepared['scope']??null;
        self::check(is_array($scope)&&($a['schema']??null)==='UC071_UNPAID_FISCAL_FINAL_V1'
            &&is_array($a['academic']??null)&&is_array($a['amounts']??null)&&count($a['amounts'])===6
            &&is_int($origin)&&$origin>0&&is_int($destination)&&$destination>0
            &&is_int($a['source_idpag']??null)&&$a['source_idpag']>0
            &&is_int($a['destination_idpag']??null)&&$a['destination_idpag']>0
            &&!array_key_exists('event',$a)&&!array_key_exists('parts',$a)
            &&!array_key_exists('reserve_parts',$a)&&!array_key_exists('uuid_operation',$a)
            &&!array_key_exists('baseline',$a)
            &&!array_key_exists('source_edition',$a)&&!array_key_exists('target_edition',$a)
            &&!array_key_exists('stage_sha256',$a['academic']));
        $bound=$a+['baseline'=>[$origin=>['idpag'=>$a['source_idpag']],
            $destination=>['idpag'=>$a['destination_idpag']]],
            'source_edition'=>$scope['source_edition'],'target_edition'=>$scope['target_edition']];
        $bound['academic']['stage_sha256']=$a['stage_sha256'];
        self::jobScope($bound,$job);
        return $bound;
    }

    public static function jobScope(array $a,array $job):array
    {
        $stored=json_decode((string)($job['paid_preparation']??''),true,16,JSON_THROW_ON_ERROR);
        $s=$stored['scope']??null;
        $stage=json_decode((string)($job['paid_stage']??''),true,16,JSON_THROW_ON_ERROR);
        $m=$a['amounts'];$o=$a['origin'];$d=$a['destination'];
        self::check(is_array($stored)&&count($stored)===2&&is_array($s)&&is_array($stage)
            &&($a['schema']??null)==='UC071_UNPAID_FISCAL_FINAL_V1'&&$a['approved']===true
            &&$a['origin_kind']==='COURSE_CHANGE'&&$a['fiscal_resolved']===true&&$a['fiscal_action']==='NONE'
            &&$a['requires_invoice_scope']===true&&$m['paid']===0&&is_int($m['fee'])&&$m['fee']>=0
            &&$m['due']===$m['price']+$m['fee']&&$m['fee_prior']+$m['fee_increment']===$m['fee']
            &&($job['actor']??null)===$a['actor']&&(int)$job['source_id']===$o&&(int)$job['target_id']===$d
            &&$o!==$d&&$a['source_idpag']!==$a['destination_idpag']
            &&(int)$job['old_idpag']===$a['source_idpag']&&(int)$job['new_idpag']===$a['destination_idpag']
            &&$stored['reserved_idpag']===$a['destination_idpag']
            &&($s['origin']??null)===$o&&($s['actor']??null)===$a['actor']
            &&($s['source_idpag']??null)===$a['source_idpag']&&($s['operation_key']??null)===$a['operation_key']
            &&($s['destination_price_cents']??null)===$m['due']
            &&TransitionalCourseChangeFiscalResolution::unpaidFeeComponents($s)===[$m['fee_prior'],$m['fee_increment']]
            &&($s['source_edition']??null)===$a['source_edition']&&($s['target_edition']??null)===$a['target_edition']
            &&$a['prepared_scope_sha256']===TransitionalCourseChangeEventBinding::digest($s)
            &&$a['prepared_scope_sha256']===$job['request_hash']
            &&$a['academic']['preparation_request_hash']===$job['request_hash']
            &&$a['academic']['preparation_snapshot_hash']===$job['snapshot_hash']
            &&$a['stage_sha256']===TransitionalCourseChangeEventBinding::digest($stage)
            &&$a['academic']['stage_sha256']===$a['stage_sha256']);
        $reservation=['schema'=>'UC071_STAGE_RESERVATION_V1','operation_key'=>$s['operation_key'],
            'origin'=>$o,'actor'=>$a['actor'],'source_idpag'=>$a['source_idpag'],'reserved_idpag'=>$a['destination_idpag'],
            'request_hash'=>$job['request_hash'],'snapshot_hash'=>$job['snapshot_hash']];
        self::check(count($stage)===5&&($stage['schema']??null)==='UC071_STAGE_PROOF_V1'
            &&($stage['destination']??null)===$d&&($stage['destination_idpag']??null)===$a['destination_idpag']
            &&($stage['reservation_sha256']??null)===TransitionalCourseChangeEventBinding::digest($reservation)
            &&is_string($stage['evidence_ref']??null)&&trim($stage['evidence_ref'])!==''&&strlen($stage['evidence_ref'])<=160);
        TransitionalCourseChangeFiscalResolution::unpaidEnvelope($s,$a['unpaid_fiscal_resolution']);
        return $s;
    }

    /** Exact unsigned proposal built from the locked canonical fiscal
     * discovery. Only the independent signers can add approved=true and
     * attest it. No invented receipts, fiscal classification or consent. */
    public static function unsignedCandidate(array $p,array $proof):array
    {
        $m=$p['intent']['amounts'];$o=$p['origin'];$d=$p['destination'];
        $unsigned=['schema'=>'UC071_UNPAID_FISCAL_FINAL_V1','origin_kind'=>'COURSE_CHANGE',
            'actor'=>$p['actor'],'operation_key'=>$p['operation_key'],'request_input_hash'=>$p['input_hash'],
            'origin'=>$o['enrollment_id'],'destination'=>$d['enrollment_id'],'source_idpag'=>$o['idpag'],
            'destination_idpag'=>$d['idpag'],'stage_sha256'=>$p['stage_sha256'],
            'prepared_scope_sha256'=>TransitionalCourseChangeEventBinding::digest($p['unpaid_preparation_scope']),
            'fiscal_resolved'=>true,'requires_invoice_scope'=>true,'fiscal_action'=>'NONE',
            'notice_data_sha256'=>$p['notice_data_sha256'],'academic'=>$p['unpaid_academic'],
            'amounts'=>self::finalAmounts($m),
            'unpaid_fiscal_resolution'=>TransitionalCourseChangeFiscalResolution::unpaidEnvelope($p['unpaid_preparation_scope'],$proof)];
        // Validate the shape, not authority. The unsigned candidate contains
        // no approval marker; the verifier below is also used after signing.
        self::assertFinal($p,$unsigned+['approved'=>true]);
        return $unsigned;
    }

    /** Re-signing changes only the outer lifetime, never the committed
     * payload. The locked renewal capture binds the original to SIF/WEB;
     * this pure check prevents even a valid signer from changing it. */
    public static function assertRenewalCandidate(array $p,array $a):void
    {
        $c=$p['unpaid_fiscal_candidate']??null;
        $phase=$p['preparation_phase']??null;$status=$p['sif_status']??null;
        self::check(($p['schema']??null)==='UC071_EVIDENCE_CONTEXT_V1'
            &&($p['status']??null)==='INDEPENDENT_RENEWAL_REQUIRED'
            &&is_array($c)&&!array_key_exists('approved',$c)&&!array_key_exists('event',$c)
            &&!array_key_exists('event',$a)&&!array_key_exists('parts',$a)
            &&!array_key_exists('reserve_parts',$a)&&!array_key_exists('uuid_operation',$a)
            &&($a['schema']??null)==='UC071_UNPAID_FISCAL_FINAL_V1'&&($a['approved']??null)===true
            &&($a['origin_kind']??null)==='COURSE_CHANGE'&&($a['operation_key']??null)===($p['operation_key']??null)
            &&($a['actor']??null)===($p['actor']??null)
            &&is_string($p['event']??null)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$p['event'])===1
            &&is_int($p['previous_issued']??null)&&is_int($p['previous_expires']??null)
            &&$p['previous_issued']<$p['previous_expires']&&$p['previous_expires']-$p['previous_issued']<=900
            &&in_array($phase,['PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED'],true)
            &&in_array($status,['ACADEMIC_PENDING','COMMUNICATION_PENDING','COMPLETED'],true)
            &&($status==='ACADEMIC_PENDING'||$phase==='PAID_MOODLE_ACKNOWLEDGED')
            &&($phase==='PAID_DESTINATION_STAGED'?($p['academic_sha256']??null)===null:self::sha($p['academic_sha256']??null))
            &&($phase==='PAID_MOODLE_ACKNOWLEDGED'?self::sha($p['moodle_sha256']??null):($p['moodle_sha256']??null)===null)
            &&(($p['notice_sha256']??null)===null||self::sha($p['notice_sha256']))
            &&($status!=='COMPLETED'||self::sha($p['notice_sha256']??null))
            &&self::sha($p['event_approval_sha256']??null)&&self::sha($p['commercial_sha256']??null)
            &&self::sha($p['original_approval_sha256']??null)
            &&TransitionalCourseChangeEventBinding::digest($a)===$p['original_approval_sha256']
            &&TransitionalCourseChangeEventBinding::digest($c+['approved'=>true])===$p['original_approval_sha256']);
    }

    public static function assertFinal(array $p,array $a):void
    {
        $s=$p['unpaid_preparation_scope']??null;$o=$p['origin']??null;$d=$p['destination']??null;
        $m=$p['intent']['amounts']??null;$academic=$p['unpaid_academic']??null;
        self::check(($p['schema']??null)==='UC071_EVIDENCE_CONTEXT_V1'
            &&($p['status']??null)==='INDEPENDENT_APPROVAL_REQUIRED'
            &&($p['preparation_phase']??null)==='PAID_DESTINATION_STAGED'
            &&($p['unpaid_no_money']??null)===true&&($p['receipt_candidates']??null)===[]
            &&($p['unresolved_lots']??null)===[]&&($p['reservations']??null)===[]
            &&($p['destination_reservations']??null)===[]
            &&is_array($s)&&is_array($o)&&is_array($d)&&is_array($m)
            &&$o['payment_cents']===0&&$d['payment_cents']===0
            &&($a['schema']??null)==='UC071_UNPAID_FISCAL_FINAL_V1'
            &&($a['origin_kind']??null)==='COURSE_CHANGE'&&($a['approved']??null)===true
            &&($a['actor']??null)===$p['actor']&&($a['operation_key']??null)===$p['operation_key']
            &&($a['request_input_hash']??null)===$p['input_hash']&&self::sha($p['input_hash']??null)
            &&($a['origin']??null)===$o['enrollment_id']&&($a['destination']??null)===$d['enrollment_id']
            &&($a['source_idpag']??null)===$o['idpag']&&($a['destination_idpag']??null)===$d['idpag']
            &&($a['stage_sha256']??null)===$p['stage_sha256']&&self::sha($p['stage_sha256']??null)
            &&($a['prepared_scope_sha256']??null)===TransitionalCourseChangeEventBinding::digest($s)
            &&($a['fiscal_resolved']??null)===true&&($a['requires_invoice_scope']??null)===true
            &&($a['fiscal_action']??null)==='NONE'&&self::sha($p['notice_data_sha256']??null)
            &&($a['notice_data_sha256']??null)===$p['notice_data_sha256']
            &&is_array($academic)&&count($academic)===8&&is_array($a['academic']??null)
            &&in_array($academic['source_state']??null,['0','1'],true)
            &&($academic['source_state']??null)===($o['state']??null)
            &&in_array($academic['source_perenne']??null,['0','1'],true)
            &&($academic['source_state']==='1'||$academic['source_perenne']==='0')
            &&is_string($academic['reason']??null)&&trim($academic['reason'])!==''
            &&strlen($academic['reason'])<=2000&&preg_match('/[<>\x00-\x1f\x7f]/',$academic['reason'])===0
            &&($academic['reason']??null)===($p['intent']['input']['draft']['reason']??null)
            &&self::sha($academic['source_identity_sha256']??null)&&self::sha($academic['destination_identity_sha256']??null)
            &&self::sha($academic['moodle_plan_sha256']??null)&&self::sha($academic['preparation_request_hash']??null)
            &&self::sha($academic['preparation_snapshot_hash']??null)
            &&$academic['preparation_request_hash']===TransitionalCourseChangeEventBinding::digest($s)
            &&TransitionalCourseChangeEventBinding::digest($a['academic'])===
                TransitionalCourseChangeEventBinding::digest($academic)
            &&!array_key_exists('event',$a)&&!array_key_exists('parts',$a)&&!array_key_exists('reserve_parts',$a)
            &&!array_key_exists('uuid_operation',$a)&&is_array($a['unpaid_fiscal_resolution']??null));
        $expected=self::finalAmounts($m);
        self::check(TransitionalCourseChangeFiscalResolution::unpaidFeeComponents($s)===
            [$expected['fee_prior'],$expected['fee_increment']]);
        self::check(is_array($a['amounts']??null)&&count($a['amounts'])===count($expected));
        foreach ($expected as $field=>$value) self::check(($a['amounts'][$field]??null)===$value);
        TransitionalCourseChangeFiscalResolution::unpaidEnvelope($s,$a['unpaid_fiscal_resolution']);
        if (array_key_exists('unpaid_fiscal_candidate',$p)) {
            $candidate=$p['unpaid_fiscal_candidate'];
            self::check(is_array($candidate)&&!array_key_exists('approved',$candidate)
                &&TransitionalCourseChangeEventBinding::digest($a)===
                    TransitionalCourseChangeEventBinding::digest($candidate+['approved'=>true]));
        }
    }
}
