<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** UC071 pre-staging evidence bridge. It verifies an independent authority;
 * it cannot sign, make a fiscal decision, reserve IDPAG or authorize money. */
final class TransitionalCourseChangePreparationPacket
{
    private static function check(bool $ok):void
    {
        if (!$ok) throw new \DomainException('REVIEW: course-change preparation candidate differs');
    }

    private static function sha(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }

    public static function request(array $p):array
    {
        $o=$p['origin']??null;$amounts=$p['intent']['amounts']??null;
        $phase=$p['preparation_phase']??null;
        $noDoc=($amounts['paid']??null)===0&&($amounts['fee']??null)===0
            &&($p['source_documents']??null)===[]&&($p['unpaid_legacy_invoice_present']??null)===false;
        self::check(($p['schema']??null)==='UC071_EVIDENCE_CONTEXT_V1'
            &&($p['status']??null)==='INDEPENDENT_APPROVAL_REQUIRED'
            &&array_key_exists('destination',$p)&&$p['destination']===null
            &&array_key_exists('preparation_phase',$p)
            &&in_array($phase,$noDoc?[null,'PAY_PENDING','MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED']:[null,'PAID_PREPARED','PAID_PAY_BLOCKED'],true)
            &&is_array($o)&&is_int($o['enrollment_id']??null)&&is_int($o['idpag']??null)
            &&$o['idpag']>0&&$o['idpag']<=2147483647
            &&TransitionalCourseChangeEvidenceContext::workIdentity($o['enrollment_id'],$p['operation_key']??null,$p['actor']??null)
            &&strlen($p['actor'])<=100&&self::sha($p['input_hash']??null)
            &&is_array($amounts)&&is_int($amounts['paid']??null)&&$amounts['paid']>=0
            &&($o['payment_cents']??null)===$amounts['paid']
            &&($p['unresolved_lots']??null)===[]&&($p['reservations']??null)===[]
            &&is_array($p['receipt_candidates']??null)
            &&($amounts['paid']===0?$p['receipt_candidates']===[]:$p['receipt_candidates']!==[])
            &&self::sha($p['source_fraction_sha256']??null)&&is_bool($p['source_fraction_requires_attestation']??null)
            &&self::sha($p['target_edition_sha256']??null)
            &&array_key_exists('preparation_scope',$p)&&array_key_exists('reserved_idpag',$p)
            &&($phase===null?($p['preparation_scope']===null&&$p['reserved_idpag']===null):
                (($noDoc?$p['preparation_scope']===null:is_array($p['preparation_scope']))&&is_int($p['reserved_idpag'])&&$p['reserved_idpag']>0
                 &&$p['reserved_idpag']<=2147483647&&$p['reserved_idpag']!==$o['idpag'])));
        if ($amounts['paid']===0) self::unpaidPlan($p);
        if($noDoc) {
            $closed=in_array($phase,['MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'],true);
            self::check(self::sha($p['source_identity_sha256']??null)
                &&in_array($o['state']??null,$closed?['C']:['0','1'],true));
            $dest=$p['unpaid_recovery_destination']??null;
            self::check($closed?(is_array($dest)&&is_int($dest['enrollment_id']??null)
                &&$dest['enrollment_id']>0&&$dest['enrollment_id']!==$o['enrollment_id']
                &&($dest['idpag']??null)===$p['reserved_idpag']&&($dest['state']??null)==='0'
                &&($dest['payment_cents']??null)===0&&($dest['price_cents']??null)===$amounts['price']):
                !array_key_exists('unpaid_recovery_destination',$p));
        }
        return ['source_id'=>$o['enrollment_id'],'source_idpag'=>$o['idpag'],'actor'=>$p['actor'],
            'operation_key'=>$p['operation_key'],'input_hash'=>$p['input_hash']];
    }

    /** Only classify the already inspected document scope; the independent
     * fiscal owner must sign the corresponding plan. Never create an invoice
     * or assert its actual fiscal resolution here. For several exclusive
     * unpaid F1s retain the exact sorted document identities; never flatten
     * them into a synthetic original. Ambiguous/legacy scopes remain REVIEW. */
    public static function unpaidPlan(array $p):array
    {
        $m=$p['intent']['amounts']??null;$docs=$p['source_documents']??null;
        self::check(is_array($m)&&($m['paid']??null)===0&&is_int($m['price']??null)&&$m['price']>0
            &&is_int($m['fee']??null)&&$m['fee']>=0&&($m['due']??null)===$m['price']+$m['fee']
            &&($m['destination_paid']??null)===0&&($m['reserved_at_origin']??null)===0
            &&($m['refund']??null)===0&&($m['treatment']??null)===''
            &&($p['unpaid_no_money']??null)===true&&is_bool($p['unpaid_legacy_invoice_present']??null)
            &&is_array($docs)&&array_is_list($docs));
        if ($docs===[]) {
            self::check($p['unpaid_legacy_invoice_present']===false);
            return [$m['fee']===0?'NO_DOCUMENT':'MANUAL_UNPAID_NEW',null];
        }
        self::check(count($docs)<=16);
        $ids=[];$sum=0;$multi=count($docs)>1;
        foreach ($docs as $d) {
            self::check(is_array($d));
            $uuid=$d['uuid_factura']??null;
            self::check(is_string($uuid)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$uuid)===1
                &&!in_array($uuid,$ids,true)&&($d['historical']??null)===false&&($d['issued_before_payment']??null)===true
                &&($d['status']??null)==='BEFORE_PAYMENT_NO_CONFIRMED_CHARGE'
                &&array_key_exists('attributed_charge_cents',$d)&&$d['attributed_charge_cents']===null
                &&($d['receipt_roots']??null)===[]);
            if ($multi) {
                self::check(($d['document_line_status']??null)==='DIRECT_DOCUMENT_NET'
                    &&is_int($d['document_line_net_cents']??null)&&$d['document_line_net_cents']>0);
                $sum+=$d['document_line_net_cents'];
            }
            $ids[]=$uuid;
        }
        if (!$multi) return ['MANUAL_UNPAID_REPLACEMENT',$ids[0]];
        self::check(($m['fee_prior']??0)===0&&($p['origin']['price_cents']??null)===$sum);
        sort($ids,SORT_STRING);
        return ['MANUAL_UNPAID_MULTI_REPLACEMENT',$ids];
    }

    /** Same public-key domain and freshness as the INTRA publisher. */
    public static function verify(array $request,array $record,string $pem,int $now):array
    {
        self::check(count($record)===2&&is_string($record['json']??null)&&strlen($record['json'])<=65536
            &&is_string($record['signature']??null)&&strlen($record['signature'])<=16384
            &&str_starts_with($pem,'-----BEGIN PUBLIC KEY-----'));
        $pem=str_replace('\\n',"\n",$pem);
        $key=@openssl_pkey_get_public($pem);
        self::check($key!==false);
        $details=openssl_pkey_get_details($key);$sig=base64_decode($record['signature'],true);
        self::check(is_array($details)&&$details['type']===OPENSSL_KEYTYPE_RSA&&$details['bits']>=2048
            &&$sig!==false&&openssl_verify("PRISMA/DEV/COURSE_CHANGE/PREPARATION/1\n".$record['json'],$sig,$key,OPENSSL_ALGO_SHA256)===1);
        $data=json_decode($record['json'],true,16,JSON_THROW_ON_ERROR);
        self::check(is_array($data)&&count($data)===4&&($data['schema']??null)==='UC071_PREPARATION_APPROVAL_V1'
            &&is_int($data['issued']??null)&&is_int($data['expires']??null)&&$data['issued']<=$now
            &&$data['expires']>$now&&$data['expires']-$data['issued']<=900&&is_array($data['approval']??null));
        $a=$data['approval'];
        self::check(!array_key_exists('event',$a)&&($a['origin']??null)===$request['source_id']
            &&($a['source_idpag']??null)===$request['source_idpag']&&($a['actor']??null)===$request['actor']
            &&($a['operation_key']??null)===$request['operation_key']&&($a['request_input_hash']??null)===$request['input_hash']);
        return $a;
    }

    /** Reconcile exactly what the WEB owner would persist. The signer's
     * independent evidence refs are preserved, not derived from the modal. */
    public static function assertCandidate(array $p,array $a):void
    {
        $r=self::request($p);$o=$p['origin'];$d=$p['intent']['input']['draft']??null;
        $t=$p['intent']['input']['target']??null;$m=$p['intent']['amounts'];
        self::check(is_array($d)&&is_array($t)&&is_array($d['expected']??null)
            &&is_int($m['price']??null)&&$m['price']>0&&is_int($m['fee']??null)&&$m['fee']>=0
            &&is_int($o['price_cents']??null)&&$o['price_cents']>0
            &&$o['price_cents']===($d['expected'][2]??null)&&is_string($d['notes']??null)
            &&($p['target_edition']??null)===[$t['year'],$t['month'],$t['course']]
            &&self::edition($p['source_edition']??null)&&self::edition($p['target_edition']??null)
            &&$p['source_edition']!==$p['target_edition']
            &&!array_key_exists('event',$a)&&($a['origin']??null)===$r['source_id']
            &&($a['source_idpag']??null)===$r['source_idpag']&&($a['actor']??null)===$r['actor']
            &&($a['operation_key']??null)===$r['operation_key']&&($a['request_input_hash']??null)===$r['input_hash']
            &&($a['origin_kind']??null)==='COURSE_CHANGE'&&($a['approved']??null)===true
            &&($a['source_edition']??null)===$p['source_edition']&&($a['target_edition']??null)===$p['target_edition']
            &&($a['paid_cents']??null)===$m['paid']&&($a['source_price_cents']??null)===$o['price_cents']
            &&($a['destination_price_cents']??null)===$m['price']+$m['fee']
            &&($a['destination_notes']??null)===$d['notes']
            &&in_array($a['fiscal_action']??null,['NONE','RECTIFY_AND_REISSUE'],true)&&is_bool($a['requires_invoice_scope']??null)
            &&!array_key_exists('manual_fiscal_resolution',$a));
        $manual=array_key_exists('fiscal_plan',$a);$unpaid=$m['paid']===0;
        self::check(!array_key_exists('source_unfunded_invoices',$a)||TransitionalCourseChangeFiscalResolution::isPartialMixed($a));
        $native=($a['fiscal_action']??null)==='RECTIFY_AND_REISSUE';
        if($native) {
            self::check(!$unpaid&&!$manual&&($a['fiscal_resolved']??null)===false
                &&$a['requires_invoice_scope']===true);
            TransitionalCourseChangeEvidenceContext::nativeFiscalGroups($p);
        } elseif (TransitionalCourseChangeFiscalResolution::isPartialMulti($a)) {
            self::check(!$unpaid&&$a['requires_invoice_scope']===true&&TransitionalCourseChangeFiscalResolution::partialMultiAmounts($m));
            $mixed=TransitionalCourseChangeFiscalResolution::isPartialMixed($a);
            $identity=TransitionalCourseChangeEvidenceContext::partialMultiDocumentIdentity($p,$mixed);
            self::check($identity===TransitionalCourseChangeFiscalResolution::partialMultiIdentity($a)
                &&($p['partial_multi_originals']??null)===$identity['source_invoices']
                &&($mixed?($p['partial_multi_unfunded_originals']??null)===$identity['source_unfunded_invoices']:!array_key_exists('partial_multi_unfunded_originals',$p)));
        } elseif (!$unpaid) {
            self::check(is_array($p['receipt_fiscal_groups']??null)
                &&!(TransitionalCourseChangeFiscalResolution::partialMultiAmounts($m)&&TransitionalCourseChangeEvidenceContext::hasUnfundedCandidate($p)));
            TransitionalCourseChangeFiscalResolution::requireReceiptScope($p['receipt_fiscal_groups'],$a['requires_invoice_scope']);
        }
        $mode=$a['fiscal_plan']??null;
        if ($unpaid) {
            [$expectedMode,$invoice]=self::unpaidPlan($p);
            if($expectedMode==='NO_DOCUMENT'){
                self::check(TransitionalCourseChangeNativeUnpaid::noDocumentApproval($a)
                    &&($a['source_identity_sha256']??null)===$p['source_identity_sha256']
                    &&$p['preparation_scope']===null
                    &&!array_key_exists('fee_prior',$m)&&!array_key_exists('fee_increment',$m)
                    &&!array_key_exists('event_scope',$d)&&!array_key_exists('source_event_scope',$d));
                foreach(['approval_ref','fiscal_evidence_ref'] as $f)
                    self::check(is_string($a[$f]??null)&&trim($a[$f])===$a[$f]
                        &&$a[$f]!==''&&strlen($a[$f])<=160&&preg_match('/[\x00-\x1f\x7f]/',$a[$f])===0);
                if(array_key_exists('source_fraction_sha256',$a)||$p['source_fraction_requires_attestation'])
                    self::check(($a['source_fraction_sha256']??null)===$p['source_fraction_sha256']);
                return;
            }
            self::check($mode===$expectedMode&&array_key_exists('source_invoice',$a)&&$a['source_invoice']===$invoice);
        }
        self::check($native||($manual?(($unpaid||in_array($mode,['MANUAL_REPLACEMENT',TransitionalCourseChangeFiscalResolution::PARTIAL_MULTI_MODE,TransitionalCourseChangeFiscalResolution::PARTIAL_MIXED_MODE],true))&&($a['fiscal_resolved']??null)===false
            &&$a['requires_invoice_scope']===true):(!$unpaid&&($a['fiscal_resolved']??null)===true)));
        foreach (['approval_ref','fiscal_evidence_ref'] as $f) {
            $v=$a[$f]??null;
            self::check(is_string($v)&&trim($v)===$v&&$v!==''&&strlen($v)<=160&&preg_match('/[\x00-\x1f\x7f]/',$v)===0);
        }
        // This is the exact durable INTRA preparation scope (no new IDPAG).
        $scope=['schema'=>$unpaid?'UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1':($native?'PAID_COURSE_CHANGE_PREPARATION_V2':'PAID_COURSE_CHANGE_PREPARATION_V1'),'origin'=>$r['source_id'],'actor'=>$r['actor'],
            'operation_key'=>$r['operation_key'],'approval_ref'=>$a['approval_ref'],'fiscal_evidence_ref'=>$a['fiscal_evidence_ref'],
            'source_edition'=>$a['source_edition'],'target_edition'=>$a['target_edition'],'source_idpag'=>$r['source_idpag'],
            'paid_cents'=>$m['paid'],'source_price_cents'=>$o['price_cents'],'destination_price_cents'=>$a['destination_price_cents']];
        if ($a['requires_invoice_scope']) $scope['requires_invoice_scope']=true;
        if ($native) $scope['fiscal_action']='RECTIFY_AND_REISSUE';
        if ($m['fee']>0) {
            $prior=$m['fee_prior']??null;$increment=$m['fee_increment']??null;
            self::check(($manual||($native&&TransitionalCourseChangeDriver::nativeFeeAmounts($m)))
                &&is_int($prior)&&is_int($increment)&&$prior>=0&&$increment>=0
                &&$prior+$increment===$m['fee']&&$prior<$o['price_cents']
                &&($prior===0||$m['paid']<=$o['price_cents'])
                &&($a['fee_prior_cents']??null)===$prior&&($a['fee_increment_cents']??null)===$increment);
            $scope['fee_prior_cents']=$prior;$scope['fee_increment_cents']=$increment;
        } else self::check(!array_key_exists('fee_prior_cents',$a)&&!array_key_exists('fee_increment_cents',$a)
            &&!array_key_exists('fee_prior',$m)&&!array_key_exists('fee_increment',$m));
        if ($manual) $scope['fiscal_plan']=$mode;
        if(TransitionalCourseChangeFiscalResolution::isPartialMulti($a))$scope+=TransitionalCourseChangeFiscalResolution::partialMultiIdentity($a);
        if ($unpaid) $scope['source_invoice']=$invoice;
        if (array_key_exists('source_fraction_sha256',$a)||$p['source_fraction_requires_attestation']) {
            self::check(($a['source_fraction_sha256']??null)===$p['source_fraction_sha256']);
            $scope['source_fraction_sha256']=$a['source_fraction_sha256'];
        }
        if ($p['preparation_scope']!==null) {
            self::check(TransitionalCourseChangeEventBinding::digest($scope)===
                TransitionalCourseChangeEventBinding::digest($p['preparation_scope']));
        }
    }

    private static function edition(mixed $v):bool
    {
        if (!is_array($v)||!array_is_list($v)||count($v)!==3||!is_int($v[0])||$v[0]<1900||$v[0]>9999) return false;
        foreach ([1=>32,2=>64] as $i=>$max) {
            if (!is_string($v[$i])||trim($v[$i])!==$v[$i]||$v[$i]===''||strlen($v[$i])>$max
                ||preg_match('/[\x00-\x1f\x7f]/',$v[$i])!==0) return false;
        }
        return true;
    }
}
