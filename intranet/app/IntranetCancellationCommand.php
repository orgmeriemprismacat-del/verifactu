<?php
declare(strict_types=1);

require_once __DIR__.'/EnrollmentCancellationRuntime.php';
require_once __DIR__.'/EnrollmentCancellationWorkflow.php';
require_once __DIR__.'/SifPaymentLinkAdminService.php';
require_once __DIR__.'/IntranetEnrollmentPaymentReader.php';
require_once __DIR__.'/IntranetCancellationModal.php';
require_once __DIR__.'/IntranetEnrollmentAcademicReader.php';
require_once __DIR__.'/CourseCancellationCommercialOwner.php';

final class IntranetCancellationValidation extends RuntimeException
{
    /** Safe diagnostic metadata only; never carry arguments or SQL. */
    public function __construct(string $message='',int $code=409,?Throwable $previous=null,
        public readonly ?string $validationSource=null,public readonly ?string $validationReason=null)
    {parent::__construct($message,$code,$previous);}
}

/** Only a fixed operator message may leave the individual preview boundary. */
final class IntranetCancellationPreviewFailure extends RuntimeException
{
    public function __construct(public readonly string $stage,Throwable $cause)
    {
        $message=match($stage) {
            'transport'=>'No s’ha pogut configurar la connexió autoritzada de baixa a PAY.',
            'status'=>'No s’ha pogut verificar l’estat de l’expedient al SIF.',
            'preview'=>'El SIF no ha confirmat la comprovació econòmica de la baixa.',
            default=>'No s’ha pogut validar la matrícula a WEB.',
        };
        parent::__construct($message,in_array($cause->getCode(),[403,409,422],true)?$cause->getCode():503,$cause);
    }
}

/** DEV adapter. SIF owns economic decisions, WEB owns the recoverable operator intent. */
final class IntranetCancellationCommand
{
    private const TUTOR_SQL = "SELECT p.MAIL_PRISMA,p.NOM FROM rel_cuho r
                JOIN honoraris h ON h.ID=r.id_hono JOIN personal p ON p.DNI=h.DNI_TUTOR
                WHERE r.id_cuho=? AND h.PERFIL='tutor' LIMIT 2";
    private const TABLE = 'intra_course_cancellation_2008';
    private const SOURCE = "SELECT ID,DNI,`ANY`,MES,CURS,Grup,usuari,CORREU,GENERAT,`INSC CURS` AS state,
        IDPAG,DATA_BAIXA,TIPUS_INSC,TIPUS_DESC,USOC_PAYMENT_MODEL,PAGAMENT,A_PAGAR,FRACCIONAT,FRACCIO,
        FACTURA_RELACIONADA,`DATA PAG` AS paid_at,PERENNE,MOTIU_BAIXA,
        (SELECT COUNT(*) FROM inscripcions m WHERE m.IDPAG=i.IDPAG) AS members,
        (SELECT COUNT(*) FROM regal g WHERE g.USAT=i.ID) AS gifts
        FROM inscripcions i WHERE ID=? AND BINARY DNI=BINARY ?";

    public static function enabled(): bool
    {
        return EnrollmentCancellationRuntime::transitionalEnabled();
    }

    private static function ensure(bool $ok,string $message='Cal revisar la matrícula abans de continuar.',?string $reason=null):void
    {
        if ($ok) return;
        // The thrown line is this shared helper, not the failed condition.
        // Capture the caller's file/line only, never trace arguments.
        $caller=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]??[];
        $source=isset($caller['file'],$caller['line'])?basename($caller['file']).':'.$caller['line']:null;
        throw new IntranetCancellationValidation($message,409,null,$source,$reason);
    }

    public static function normalize(array $data, int $paid): array
    {
        $keys=['reason','notes','choice','partial','skip'];
        self::ensure(count($data)===count($keys) && !array_diff($keys,array_keys($data))
            && is_bool($data['skip']) && is_string($data['partial']) && is_string($data['choice']));
        foreach (['reason'=>80,'notes'=>1500] as $key=>$limit) {
            $field=$key==='reason'?'El motiu de la baixa':'Les observacions internes';
            self::ensure(is_string($data[$key]) && mb_strlen($data[$key],'UTF-8')<=$limit,
                $field.($key==='reason'?' no pot superar ':' no poden superar ').$limit.' caràcters.');
            self::ensure(!preg_match('/[<>\x00-\x08\x0b\x0c\x0e-\x1f]|\[SIF_/i',$data[$key]),
                $field.($key==='reason'?' conté':' contenen').' caràcters no admesos.');
            $data[$key]=trim($data[$key]);
        }
        self::ensure($data['reason']!=='','Indica el motiu de la baixa.');
        $choice=$data['choice'];
        self::ensure($paid>=0 && in_array($choice,$paid===0?['NO_PAYMENT']:['KEEP','REFUND_TOTAL','REFUND_PARTIAL','REVIEW'],true));
        $refund=0;
        if ($choice==='REFUND_PARTIAL') {
            self::ensure(preg_match('/^[0-9]{1,10}(?:[.,][0-9]{1,2})?$/D',$data['partial'])===1);
            $refund=IntranetCancellationModal::cents($data['partial']);
            self::ensure($refund>0 && $refund<$paid,'Import parcial fora de límits.');
        } else {
            self::ensure($data['partial']==='');
            if ($choice==='REFUND_TOTAL') $refund=$paid;
        }
        if (in_array($choice,['KEEP','REFUND_PARTIAL'],true)) {
            self::ensure($data['notes']!=='','Documenta l’acord i les condicions per conservar els diners.');
        }
        return ['reason'=>$data['reason'],'notes'=>$data['notes'],'skip'=>$data['skip'],'choice'=>$choice,
            'paid'=>$paid,'refund'=>$refund,'keep'=>$choice==='REVIEW'?0:$paid-$refund,
            'hold'=>$choice==='REVIEW'?$paid:0];
    }

    /** MySQL JSON may reorder keys. Restore the original #2008 serialization
     * before checking the persisted digest; never hash MySQL's JSON text. */
    public static function restoreIntent(array $stored,string $digest): array
    {
        $order=static function(array $input,array $keys): array {
            self::ensure(count($input)===count($keys) && !array_diff($keys,array_keys($input)),
                'La preparació desada és incompleta. Cal conciliar-la.');
            $out=[];
            foreach ($keys as $key) $out[$key]=$input[$key];
            return $out;
        };
        $keys=['reason','notes','skip','choice','paid','refund','keep','hold'];
        $hasMail=array_key_exists('mail',$stored) || array_key_exists('notices',$stored);
        $hasBatch=array_key_exists('course_cancellation',$stored);
        if ($hasMail) $keys=array_merge($keys,['notices','mail']);
        if ($hasBatch) $keys[]='course_cancellation';
        if (array_key_exists('final_ticket',$stored)) {
            self::ensure(!$hasBatch && is_string($stored['final_ticket']) && preg_match('/^[a-f0-9]{64}$/D',$stored['final_ticket'])===1);
            $keys[]='final_ticket';
        }
        $intent=$order($stored,$keys);
        if ($hasBatch) {
            self::ensure($hasMail && is_array($intent['course_cancellation'])
                && $intent['reason']==='CURS ANUL·LAT' && $intent['skip']===true
                && in_array($intent['choice'],['NO_PAYMENT','REVIEW'],true) && $intent['notes']==='');
            $intent['course_cancellation']=self::restoreBatchBinding($intent['course_cancellation']);
        }
        if ($hasMail) {
            self::ensure(is_array($intent['notices']) && is_array($intent['mail']));
            $intent['notices']=$order($intent['notices'],['tutor_hash']);
            if ($hasBatch) self::ensure($intent['notices']['tutor_hash']===null);
            $intent['mail']=$order($intent['mail'],['student_hash','author','department','course','more']);
            self::ensure(is_array($intent['mail']['course']));
            $course=$intent['mail']['course'];
            $intent['mail']['course']=$order($course,array_key_exists('TUTOR_NOM',$course)
                ? ['TITOL','DATAI','TUTOR_NOM']:['TITOL','DATAI']);
        }
        self::ensure(hash_equals($digest,self::fingerprint($intent)),
            'La preparació desada no coincideix amb la seva traça. Cal conciliar-la.');
        return $intent;
    }

    /** The FAC044 display reference is the cancellation request, never a case grant. */
    private static function tracking(string $request, array $intent): array
    {
        if (isset($intent['course_cancellation']) || isset($intent['final_ticket'])) return [];
        return ['withdrawal_reference'=>$request,
            'approval_enabled'=>getenv('INTRA_CANCELLATION_2008_PAID')==='1' && isset($intent['notices'],$intent['mail']),
            'expects_case'=>in_array($intent['choice'],['REFUND_TOTAL','REFUND_PARTIAL','REVIEW'],true)];
    }

    /** Only the normalized operator fields may leave the WEB journal. */
    private static function publicDraft(array $intent): array
    {
        return array_intersect_key($intent,array_flip(['reason','notes','skip','choice','paid','refund','keep','hold']));
    }

    /** Historical choice, not a current refund balance or a delivery receipt. */
    private static function completed(string $request,array $intent): array
    {
        $tracking=self::tracking($request,$intent);
        $response=['ok'=>true,'phase'=>'COMPLETE']+$tracking;
        if ($tracking!==[]) {
            $response['recorded_decision']=self::publicDraft($intent);
            $response['tutor_notice_expected']=isset($intent['notices']['tutor_hash']);
        }
        return $response;
    }

    public static function automatic(array $row,array $snapshot,array $intent): bool
    {
        // CUR010's frozen administrative intent can cancel an unstarted
        // instalment plan. FRACCIONAT=1 is a payment preference, not proof
        // of a collected instalment. Keep the individual rule unchanged;
        // the actual instalment counter, dates, invoices and SIF funds must
        // still be empty, including on replay and before confirmation.
        $unstartedPlan=isset($intent['course_cancellation'])
            && in_array($row['FRACCIONAT']??null,[1,'1'],true)
            && in_array($row['FRACCIO']??null,[null,'',0,'0'],true);
        return $intent['choice']==='NO_PAYMENT' && $intent['paid']===0
            && IntranetCancellationModal::cents($row['PAGAMENT'])===0
            && in_array(trim((string)$row['FACTURA_RELACIONADA']),['','0'],true)
            && (empty($row['FRACCIONAT']) || $unstartedPlan)
            && empty($row['FRACCIO']) && in_array((string)$row['paid_at'],['','0000-00-00','0000-00-00 00:00:00'],true)
            && ($snapshot['enrollment_id']??null)===(int)$row['ID']
            && ($snapshot['invoice_count']??null)===0 && ($snapshot['related_invoice_count']??null)===0
            && ($snapshot['fiscal_status']??null)==='NO_ISSUED_INVOICE'
            && ($snapshot['fund_source']??null)==='SIF_PAYMENT_ALLOCATION_FALLBACK'
            && ($snapshot['fund_attribution_review_required']??null)===false
            && ($snapshot['invoice_before_payment_detected']??null)===false
            && ($snapshot['available_funds']??null)==='0.00' && ($snapshot['net_paid_allocated']??null)==='0.00';
    }

    /** A replay must carry the same durable zero-payment decision, not merely an applied state. */
    public static function zeroDecisionCurrent(array $case,array $job,array $row,array $intent): bool
    {
        $decision=$case['decision']??null;
        $snapshot=$case['snapshot']??null;
        if (!is_array($decision) || !is_array($snapshot)
            || ($case['request_id']??null)!==($job['request_id']??null)
            || ($case['enrollment_id']??null)!==(int)$job['enrollment_id']
            || (int)$row['ID']!==(int)$job['enrollment_id']
            || !in_array($case['state']??null,['ECONOMIC_FISCAL_APPLIED','ACADEMIC_REVIEW_REQUIRED',
                'ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true)
            || !self::automatic($row,$snapshot,$intent)
            || isset($decision['mode'])
            || ($decision['economic_action']??null)!=='NO_RETURN'
            || ($decision['fiscal_action']??null)!=='NO_FISCAL_EFFECT'
            || ($decision['administrative_reason']??null)!==$intent['reason']
            || ($decision['requires_review']??null)!==false
            || ($decision['refund_confirmed']??null)!==false) return false;
        foreach (['return_amount','credit_amount','compensation_amount','non_return_amount'] as $field) {
            if (($decision[$field]??null)!=='0.00') return false;
        }
        return true;
    }

    /** Only the closed authority status from the PAY individual preparation
     * boundary may be rendered or propagated to the operator. */
    public static function fiscalAuthorityDiagnostic(mixed $reason):?array
    {
        return match($reason) {
            'AL012_FISCAL_UC074_ROLES_CONFIG'=>[503,'Cal revisar els rols fiscals de classificació UC074 ja autoritzats i configurats a PAY.'],
            'AL012_FISCAL_UC005_ROLES_CONFIG'=>[503,'Cal revisar els rols d’emissió de rectificatives UC005 ja autoritzats i configurats a PAY.'],
            'AL012_FISCAL_UC074_PERMISSION'=>[403,'El perfil actual no té autorització fiscal de classificació UC074.'],
            'AL012_FISCAL_UC005_PERMISSION'=>[403,'El perfil actual no té autorització d’emissió de rectificatives UC005.'],
            'AL012_FISCAL_UC074_GATE'=>[403,'El circuit fiscal UC074 no està habilitat per a aquesta operació.'],
            'AL012_FISCAL_UC005_GATE'=>[403,'El circuit d’emissió UC005 no està habilitat per a aquesta operació.'],
            default=>null,
        };
    }

    /** Do not gate a manual, specialist, retained or already-issued case
     * using new-issue capability. Absence preserves rolling deployment. */
    public static function withFiscalAuthority(array $review,array $pay):array
    {
        if(($review['native_fiscal_check']??null)!=='AUTO')return $review;
        if(array_key_exists('fiscal_auto_document',$pay)&&$pay['fiscal_auto_document']!=='READY'){
            $manual=$pay['fiscal_auto_document']==='MANUAL_REVIEW';
            $review['native_fiscal_check']=$manual?'REQUIRED':'SCOPE';
            $review['fiscal_auto_document']=$manual?'MANUAL_REVIEW':'UNVERIFIED';
            return $review;
        }
        if(!array_key_exists('fiscal_auto_preflight',$pay))return $review;
        $reason=$pay['fiscal_auto_preflight'];
        if($reason==='READY'){
            $review['fiscal_auto_preflight']=['ready'=>true];
            return $review;
        }
        $diagnostic=self::fiscalAuthorityDiagnostic($reason);
        $review['fiscal_auto_preflight']=['ready'=>false,'reason'=>$diagnostic===null?'UNVERIFIED':$reason,
            'message'=>$diagnostic[1]??'No s’ha pogut verificar l’autoritat fiscal de PAY. Recupera la preparació.'];
        return $review;
    }

    /** Presentation of determinable native fiscal prerequisites, not
     * an approval or a replacement for the real UC074/UC005 checks in PAY. */
    public static function nativeFiscalCheck(array $snapshot,array $intent,?int $price):?string
    {
        $paid=$intent['paid']??null;
        $docs=$snapshot['invoices']??[];
        $roots=array_values(array_filter($docs,static fn(array $d):bool=>($d['fiscal_role']??null)==='ROOT'));
        if(!is_int($paid)||$paid<=0||count($roots)!==1
            ||($roots[0]['enrollment_attribution']??null)!=='EXCLUSIVE_OR_SINGLE_ENROLLMENT')return null;
        $root=$roots[0];$rects=array_values(array_filter($docs,static fn(array $d):bool=>($d['fiscal_role']??null)==='RECTIFICATIVE'));
        $total=IntranetCancellationModal::cents($root['total']??null);
        if(($snapshot['invoice_count']??null)!==1||($snapshot['related_invoice_count']??null)!==count($docs)
            ||count($docs)!==1+count($rects)||!is_string($root['uuid_factura']??null)
            ||($snapshot['fiscal_roots'][0]??null)!==$root||!empty($root['rectifies'])
            ||$total===null||$total<=0)return 'SCOPE';
        if($rects===[]){
            if(($root['estat_factura']??null)!=='ISSUED'||!empty($root['rectifications']))return 'SCOPE';
            if(($intent['choice']??null)==='KEEP')return 'CLASSIFICATION';
            if(in_array($intent['choice']??null,['REFUND_TOTAL','REFUND_PARTIAL'],true)&&$total===$paid&&$price!==null&&$price>=$paid
                &&($snapshot['fund_source']??null)==='ENROLLMENT_FUND_LEDGER'
                &&($snapshot['fund_attribution_review_required']??null)===false
                &&IntranetCancellationModal::cents($snapshot['available_funds']??null)===$paid
                &&IntranetCancellationModal::cents($snapshot['net_paid_allocated']??null)===$paid
                &&IntranetCancellationModal::cents($root['net_paid']??null)===$paid)return 'AUTO';
            return 'REQUIRED';
        }
        $r=$rects[0];$links=$root['rectifications']??[];$link=$links[0]??[];
        $value=$r['total']??null;
        $delta=is_string($value)&&str_starts_with($value,'-')?IntranetCancellationModal::cents(substr($value,1)):null;
        if(count($rects)!==1||count($links)!==1||($r['rectifies']??null)!==[$link]||!empty($r['rectifications'])
            ||($link['MODE_RECTIFICACIO']??null)!=='DIFERENCIES'||($link['UUID_FACTURA_RECTIFICADA']??null)!==$root['uuid_factura']
            ||!is_string($r['uuid_factura']??null)||($link['UUID_FACTURA_RECTIFICATIVA']??null)!==$r['uuid_factura']
            ||!in_array($r['enrollment_attribution']??null,['EXCLUSIVE_OR_SINGLE_ENROLLMENT','REVIEW_REQUIRED'],true)||($r['net_paid']??null)!=='0.00'
            ||!in_array($root['estat_factura']??null,['ISSUED','RECTIFIED'],true)||($r['estat_factura']??null)!=='ISSUED'
            ||$delta===null||$delta<=0||$delta>$total||!in_array($total,[$price,$paid],true))return 'SCOPE';
        $protected=$total-$delta;
        if($intent['keep']<min($paid,$protected))return 'AMOUNT';
        if(($intent['choice']??null)==='REFUND_PARTIAL'&&$intent['keep']!==$protected)return 'RETENTION';
        return 'DOCUMENTED';
    }

    /** Operator projection only. Never return billing identity or SIF evidence IDs. */
    public static function review(array $row,array $snapshot,array $intent): array
    {
        self::ensure(($snapshot['enrollment_id']??null)===(int)$row['ID']);
        $paid=$intent['paid'];
        $funds=IntranetCancellationModal::cents($snapshot['available_funds']??null);
        $issues=[];
        if (($snapshot['fund_attribution_review_required']??null)!==false) $issues[]='OWNER';
        if ($funds!==$paid) $issues[]='BALANCE';
        if ($paid>0 && ($snapshot['fund_source']??null)!=='ENROLLMENT_FUND_LEDGER') $issues[]='LOTS';
        if (!empty($row['FRACCIONAT']) || !empty($row['FRACCIO'])) $issues[]='INSTALMENTS';
        $documents=[];
        $roots=0;
        $fiscalRoots=$snapshot['fiscal_roots']??[];
        // Canonical rectificatives cite the original invoice, not the
        // enrollment directly. Distinguish that fiscal link from an attributed
        // payment/member scope; PAY still verifies UC074/UC005 before reserve.
        $exclusiveRoot=is_array($fiscalRoots)&&count($fiscalRoots)===1
            &&($fiscalRoots[0]['enrollment_attribution']??null)==='EXCLUSIVE_OR_SINGLE_ENROLLMENT'
            ?$fiscalRoots[0]:null;
        foreach (($snapshot['invoices']??[]) as $doc) {
            $role=$doc['fiscal_role']??null;
            $total=$doc['total']??null;
            if (!in_array($role,['ROOT','RECTIFICATIVE'],true) || !is_string($total)
                || !preg_match('/^-?[0-9]{1,10}\.[0-9]{2}$/D',$total)
                || !is_string($doc['num_visible']??null) || trim($doc['num_visible'])==='') {
                $issues[]='INCOMPLETE';
                continue;
            }
            if ($role==='ROOT') ++$roots;
            $scope=$doc['enrollment_attribution']??null;
            $document=['role'=>$role,'number'=>$doc['num_visible'],'total'=>$total];
            if ($scope==='GROUPED_UC004_MEMBER') {
                // SIF already projects the member amount, including rectifications.
                $document['scope']='member';
            } elseif ($scope!=='EXCLUSIVE_OR_SINGLE_ENROLLMENT') {
                $links=$doc['rectifies']??[];
                $rootLinks=$exclusiveRoot['rectifications']??[];
                $linked=$role==='RECTIFICATIVE'&&$scope==='REVIEW_REQUIRED'&&is_array($exclusiveRoot)&&is_array($links)&&is_array($rootLinks)&&count($links)===1&&count($rootLinks)===1
                    &&($links[0]['UUID_FACTURA_RECTIFICADA']??null)===($exclusiveRoot['uuid_factura']??null)
                    &&is_string($doc['uuid_factura']??null)&&($links[0]['UUID_FACTURA_RECTIFICATIVA']??null)===$doc['uuid_factura']
                    &&($links[0]['MODE_RECTIFICACIO']??null)==='DIFERENCIES'&&$links[0]===$rootLinks[0]
                    &&($doc['net_paid']??null)==='0.00'&&($doc['estat_factura']??null)==='ISSUED'
                    &&($doc['rectifications']??[])===[]&&str_starts_with($total,'-');
                if($linked){
                    $document['scope']='linked';
                }else{
                    $document['scope']='unattributed';
                    $issues[]='SHARED';
                }
            }
            $documents[]=$document;
        }
        if (($snapshot['related_invoice_count']??null)!==count($documents)
            || ($snapshot['invoice_count']??null)!==$roots || count($documents)>=100
            || (!$documents && !in_array(trim((string)$row['FACTURA_RELACIONADA']),['','0'],true))) $issues[]='INCOMPLETE';
        if ($roots>1) $issues[]='MULTIPLE';
        if ($documents) $issues[]=count($documents)>$roots?'RECTIFIED':'CLASSIFY';
        $price=IntranetCancellationModal::cents($row['A_PAGAR']??null);
        $excess=$price!==null && $paid>$price;
        $pending=$price!==null && $price>$paid ? $price-$paid : 0;
        if ($paid>0 && $pending>0) $issues[]='INSTALMENTS';
        // Distinguish the commercial WEB price still unpaid from the amount
        // actually invoiced but not collected. Never assert a debt release.
        $invoicedPending=null;
        if ($exclusiveRoot!==null && ($snapshot['invoice_count']??null)===1
            && ($snapshot['related_invoice_count']??null)===1 && ($snapshot['invoices']??null)===[$exclusiveRoot]
            && ($exclusiveRoot['fiscal_role']??null)==='ROOT' && empty($exclusiveRoot['rectifies'])) {
            $rootTotal=IntranetCancellationModal::cents($exclusiveRoot['total']??null);
            $rootPaid=IntranetCancellationModal::cents($exclusiveRoot['net_paid']??null);
            if ($rootTotal!==null && $rootTotal>0 && $rootPaid===$paid && $rootTotal>=$paid
                && empty($exclusiveRoot['rectifications']) && ($exclusiveRoot['estat_factura']??null)==='ISSUED')
                $invoicedPending=$rootTotal-$paid;
        }
        if ($paid===0 && $invoicedPending!==null && $invoicedPending>0) $issues[]='INSTALMENTS';
        $missingInvoice=$paid>0 && $roots===0 && ($snapshot['invoice_count']??null)===0
            && ($snapshot['fiscal_status']??null)==='NO_ISSUED_INVOICE';
        if ($excess) $issues[]='EXCESS';
        if ($missingInvoice) $issues[]='PAID_WITHOUT_INVOICE';
        if ($paid>0 && !$excess && !$missingInvoice) $issues[]='APPROVAL';
        $root=$snapshot['fiscal_roots'][0]??[];
        $grouped=null;
        if ($roots===1 && ($snapshot['fund_attribution_review_required']??null)===false
            && ($snapshot['invoice_before_payment_detected']??null)===true
            && ($root['enrollment_attribution']??null)==='GROUPED_UC004_MEMBER'
            && ($root['estat_factura']??null)==='ISSUED'
            && is_string($root['member_fiscal_net']??null)
            && preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$root['member_fiscal_net'])
            && $root['member_fiscal_net']!=='0.00') $grouped=['current_amount'=>$root['member_fiscal_net']];
        return ['documents'=>$documents,'issues'=>array_values(array_unique($issues)),'grouped_rectification'=>$grouped,
            'refund'=>$intent['refund'],'keep'=>$intent['keep'],'hold'=>$intent['hold'],
            'native_fiscal_check'=>self::nativeFiscalCheck($snapshot,$intent,$price),
            'outstanding_cents'=>$pending,'invoiced_outstanding_cents'=>$invoicedPending];
    }

    /** PAY is live data. Never infer clearance from a stored fiscal snapshot. */
    private static function checkReviewLink(array $review,SifPaymentLinkAdminService $links,
        Usuari $user,int $id,int $idpag,bool $automatic): array
    {
        if (!$automatic && (getenv('INTRA_CANCELLATION_2008_PAID')!=='1'
            || !in_array('ROOT',array_column($review['documents'],'role'),true)
            || array_intersect(['EXCESS','PAID_WITHOUT_INVOICE'],$review['issues']))) return $review;
        try {
            $blocked=$links->previewOriginalCourseLink($user,$id,$idpag)['link_blocked']??null;
        } catch (RuntimeException $failure) {
            // Keep the draft and fiscal diagnostics available during a PAY outage.
            // Only the service's closed reason vocabulary is exposed, not exception messages.
            $blocked=null;
            $review['pay_diagnostic']=$failure instanceof IntranetPaymentLinkPreviewFailure
                ? ['reason'=>$failure->diagnostic,'reference'=>$failure->reference]
                : ['reason'=>'LOCAL_PREFLIGHT_FAILED','reference'=>null];
            $issue=match ($failure->getCode()) {
                401,403=>'PAY_PERMISSION',
                503=>'PAY_UNAVAILABLE',
                409=>'PAY_IDENTITY',
                default=>'PAY_LINK',
            };
        }
        $review['pay_clear']=$blocked===false;
        if ($blocked!==false) $review['issues'][]=$blocked===true?'PAY_BLOCKED':($issue??'PAY_LINK');
        return $review;
    }

    public static function approved(array $case,array $job,array $intent,bool $academicOnly=false): bool
    {
        $decision=$case['decision']??[];
        if (getenv('INTRA_CANCELLATION_2008_PAID')!=='1' || ($case[$academicOnly?'transitional_acknowledged':'transitional_current']??false)!==true
            || ($case['request_id']??null)!==$job['request_id'] || ($case['enrollment_id']??null)!==(int)$job['enrollment_id']
            || ($decision['mode']??null)!=='INTRA_2008' || ($decision['economic_action']??null)!==$intent['choice']
            || (($intent['paid']??null)===0
                ? (($intent['choice']??null)!=='NO_PAYMENT' || ($decision['obligation_disposition']??null)!=='UNCHANGED'
                    || !in_array($decision['fiscal_action']??null,['NO_FISCAL_EFFECT','RECTIFICATION_COMPLETED'],true)
                    || !array_key_exists('reservation_id',$case['result']??[]) || $case['result']['reservation_id']!==null)
                : (($decision['fiscal_action']??null)!=='RECTIFICATION_COMPLETED'
                    && !(($decision['fiscal_action']??null)==='NO_FISCAL_EFFECT'
                        && ($intent['choice']??null)==='KEEP'
                        && ($decision['obligation_disposition']??null)==='RETAINED'
                        && is_int($decision['protected_cents']??null)
                        && $decision['protected_cents']>0
                        && $decision['protected_cents']===($decision['price_cents']??null)
                        && array_key_exists('reservation_id',$case['result']??[])
                        && $case['result']['reservation_id']===null)))
            || ($decision['administrative_reason']??null)!==$intent['reason']
            || ($decision['tutor_hash']??null)!==($intent['notices']['tutor_hash']??null)
            || ($decision['input_hash']??null)!==$job['input_hash'] || ($decision['source_hash']??null)!==$job['source_hash']
            || !isset($intent['mail'],$intent['notices']) || !is_int($intent['paid']) || $intent['paid']<0) return false;
        if (isset($intent['final_ticket']) && (($decision['fiscal_action']??null)!=='RECTIFICATION_COMPLETED'
            || !array_key_exists('reservation_id',$case['result']??[]) || $case['result']['reservation_id']!==null
            || ($intent['paid']>0 && (($intent['choice']??null)!=='KEEP'
                || array_key_exists('obligation_disposition',$decision) || array_key_exists('protected_cents',$decision))))) return false;
        foreach (['paid','refund','hold','keep','skip'] as $field) {
            if (!array_key_exists($field,$decision) || $decision[$field]!==$intent[$field]) return false;
        }
        return true;
    }

    /**
     * Once WEB, PAY and Moodle have been acknowledged by SIF, V5 may settle
     * the reserved funds before the notification ACK. Recover only the
     * notification phase; never re-run the economic or academic effects.
     */
    public static function acknowledged(array $case,array $job,array $row,array $intent,string $actor): bool
    {
        $final=isset($intent['final_ticket']);
        if (!in_array($job['phase']??null,['ACADEMIC','BLOCKING_PAY','MOODLE_REVIEW','COMPLETE'],true)
            || ($row['state']??null)!=='X' || (!$final && ($row['PERENNE']??null)!=='X')
            || ($final ? !str_ends_with((string)($row['MOTIU_BAIXA']??''),$intent['reason']) : ($row['MOTIU_BAIXA']??null)!==$intent['reason'])
            || !in_array($case['state']??null,['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true)
            || ($job['actor']??null)!==$actor
            || (int)($row['ID']??0)!==(int)$job['enrollment_id']
            || !isset($intent['mail'],$intent['notices'])
            || !IntranetCancellationModal::day((string)($row['DATA_BAIXA']??''))
            || (($intent['paid']??null)===0 && ($case['decision']['mode']??null)!=='INTRA_2008'
                ? !self::zeroDecisionCurrent($case,$job,$row,$intent)
                : !self::approved($case,$job,$intent,true))) return false;
        if ($intent['paid']===0 && IntranetCancellationModal::cents($row['PAGAMENT']??null)!==0) return false;
        // An ordinary NO_PAYMENT replay must also carry its committed
        // economic audit identity; do not infer completion from X alone.
        if ($intent['paid']===0 && (!is_string($case['result']['uuid_operational_event']??null)
            || $case['result']['uuid_operational_event']==='')) return false;
        $academic=$case['result']['academic']??[];
        if (!in_array($academic['moodle_status']??null,['REVOKED','NOT_ENROLLED','NOT_APPLICABLE'],true)
            || !in_array($academic['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
            || !is_string($academic['uuid_academic_event']??null) || $academic['uuid_academic_event']==='') return false;
        $identity=[];
        foreach (['ID','ANY','MES','CURS','Grup','usuari','CORREU'] as $field) {
            if (!array_key_exists($field,$row)) return false;
            $identity[$field]=$row[$field];
        }
        if ($intent['notes']!=='') $identity['notes']=$intent['notes'];
        $identity['original_idpag']=(int)$row['IDPAG'];
        if ($final) $identity['final_claim']=true;
        $key=self::fingerprint([$job['request_id'],$actor,$intent['reason'],$identity]);
        return ($row['QUI_BAIXA']??null)===$actor
            && is_string($row['OBSERVACIONS']??null)
            && substr_count($row['OBSERVACIONS'],'[SIF_UC006:')===1
            && preg_match('/\\[SIF_UC006:'.preg_quote($key,'/').':[01][01]\\]/',$row['OBSERVACIONS'])===1;
    }

    private static function one(PDO $db,string $sql,array $args): ?array
    {
        $q=$db->prepare($sql);
        $q->execute($args);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::ensure(count($rows)<=1);
        return $rows[0]??null;
    }

    /** The original completed-course list permits M, the history and active lists do not. */
    public static function checkFinishedCourse(PDO $db,array $row): void
    {
        if (($row['state']??null)!=='M') return;
        $course=self::one($db,IntranetEnrollmentAcademicReader::CANCELLATION_EDITION_SQL
            .($db->inTransaction()?' FOR SHARE':''),[$row['ANY'].$row['CURS'].$row['MES'],$row['Grup']]);
        self::ensure(!in_array((string)($row['GENERAT']??''),['1','2'],true)
            && IntranetCancellationModal::finished((string)($course['DATAF']??'')),
            'Cal acreditar que el curs ha acabat i que no hi ha certificat generat.');
    }

    private static function notices(PDO $db,array $row,?array $finalFrozen=null): array
    {
        if (in_array((string)$row['state'],['0','M'],true)) return ['tutor_hash'=>null];
        self::ensure((string)$row['state']==='1');
        $edition=[$row['ANY'].$row['CURS'].$row['MES'],$row['Grup']];
        $course=self::one($db,"SELECT c.DATAF,a.ID_CUHO FROM curs c
            JOIN aula a ON a.ID_AULA=c.ID_AULA WHERE c.ID_CURS=? AND a.AULA=? LIMIT 2",$edition);
        self::ensure($course!==null && IntranetCancellationModal::day((string)$course['DATAF'])!==null);
        $tutor=null;
        if ($finalFrozen!==null ? $finalFrozen['tutor_hash']!==null : IntranetCancellationModal::tutorDue((string)$row['state'],(string)$course['DATAF'],new DateTimeImmutable())) {
            $recipient=self::one($db,self::TUTOR_SQL,[$course['ID_CUHO']]);
            self::ensure(trim((string)($recipient['NOM']??''))!=='','Cal verificar la tutoria.');
            $mail=strtolower(trim((string)$recipient['MAIL_PRISMA']));
            self::ensure((bool)filter_var($mail,FILTER_VALIDATE_EMAIL),'Cal verificar el correu de tutoria.');
            $tutor=hash('sha256',$mail);
        }
        return ['tutor_hash'=>$tutor];
    }

    /** Profile metadata is not the authenticated actor or its permissions.
     * Usuari legitimately retains null for an unset name part or department.
     * Preserve bytes for already stored intents; never invent a signature. */
    private static function operatorText(mixed $value):string
    {
        if (is_object($value)&&method_exists($value,'get')) $value=$value->get();
        if ($value===null) return '';
        self::ensure(is_string($value),'Dades de l’operador no verificades.','CUR010_UC006_OPERATOR_PROFILE_UNVERIFIED');
        return $value;
    }

    private static function operatorSignature(Usuari $user,bool $batch=false):array
    {
        $author=trim(self::operatorText($user->getNom()).' '.self::operatorText($user->getCognom()));
        if ($batch&&$author==='') {
            // Private suppressed-message snapshot only; authenticated actor
            // is factual provenance, not a fabricated personal signature.
            [$author]=SifAuthenticatedActor::fromUser($user);
        }
        self::ensure($author!=='','El nom de l’operador no està informat al perfil de la intranet.',
            'CUR010_UC006_OPERATOR_PROFILE_UNVERIFIED');
        return ['author'=>$author,'department'=>self::operatorText($user->getDepart())];
    }

    /** Identical read for the individual preview and the durable notice snapshot. */
    public static function individualSignature(Usuari $user):array
    {
        try {
            require_once __DIR__.'/IntranetCancellationOperator.php';
            return IntranetCancellationOperator::individual($user);
        } catch (Throwable $error) {
            error_log('INTRA_CANCELLATION_PROFILE '.get_class($error));
            throw new IntranetCancellationValidation('No s’ha pogut verificar la signatura de l’operador. Revisa el perfil de la intranet i torna a obrir la baixa.',409,$error);
        }
    }

    /** Exact parent edition is the authority for a pre-start mass child.
     * Group and legacy concatenated ID_CURS are not enrollment requirements
     * for this suppressed individual notice. Do not select another edition. */
    public static function batchMailEditionScope(array $row,array $binding):array
    {
        $parts=[(string)($row['ANY']??''),str_pad((string)($row['MES']??''),2,'0',STR_PAD_LEFT),(string)($row['CURS']??'')];
        self::ensure(implode(':',$parts)===($binding['edition_id']??null)
            &&preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',implode(':',$parts))===1,
            'La matrícula no pertany a l’edició original.','CUR010_UC006_MAIL_EDITION_UNVERIFIED');
        return $parts;
    }

    public static function batchMailEdition(PDO $db,array $row,array $binding):array
    {
        $parts=self::batchMailEditionScope($row,$binding);
        $q=$db->prepare('SELECT NOM_CURS AS TITOL,DATAI FROM curs WHERE `ANY`=? AND MES=? AND BINARY CURS=BINARY ? LIMIT 2');
        $q->execute($parts);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        return self::batchMailEditionProjection($rows);
    }

    public static function batchMailEditionProjection(array $rows):array
    {
        self::ensure(count($rows)===1,'Cal verificar l’edició original.','CUR010_UC006_MAIL_EDITION_UNVERIFIED');
        $course=$rows[0];
        self::ensure(IntranetCancellationModal::day((string)($course['DATAI']??''))!==null
            &&trim((string)($course['TITOL']??''))!=='',
            'La data o el títol de l’edició original no són vàlids.','CUR010_UC006_MAIL_EDITION_UNVERIFIED');
        // Original journal serialization is TITOL,DATAI (also PAY's
        // matchesIntentDigest). Never change or backfill a stored digest.
        return ['TITOL'=>$course['TITOL'],'DATAI'=>$course['DATAI']];
    }

    /** Private WEB snapshot. Never include it in the SIF request or the resumed form. */
    private static function mailContext(PDO $db,array $row,Usuari $user,array $notices,?array $batch=null):array
    {
        if ($batch!==null) {
            self::ensure(array_key_exists('tutor_hash',$notices)&&$notices['tutor_hash']===null,
                'La comunicació correspon al lot original.','CUR010_UC006_NOTICE_SCOPE_UNVERIFIED');
            $course=self::batchMailEdition($db,$row,$batch);
        } else {
            $course=self::one($db,IntranetEnrollmentAcademicReader::CANCELLATION_EDITION_SQL,
                [$row['ANY'].$row['CURS'].$row['MES'],$row['Grup']]);
            self::ensure($course && IntranetCancellationModal::day((string)$course['DATAI'])!==null && trim($course['TITOL'])!=='',
                'Cal verificar l’edició i l’aula de la matrícula.','CUR010_UC006_MAIL_EDITION_UNVERIFIED');
        }
        if ($notices['tutor_hash']!==null) {
            $recipient=self::one($db,self::TUTOR_SQL,[$course['ID_CUHO']]);
            self::ensure($recipient && hash('sha256',strtolower(trim($recipient['MAIL_PRISMA'])))===$notices['tutor_hash'],
                'Cal verificar la tutoria.','CUR010_UC006_NOTICE_SCOPE_UNVERIFIED');
            $course['TUTOR_NOM']=$recipient['NOM'];
        }
        $student=self::one($db,'SELECT NOM,COGNOMS FROM inscripcions WHERE ID=? AND DNI=?',[$row['ID'],$row['DNI']]);
        $signature=$batch!==null ? self::operatorSignature($user,true) : self::individualSignature($user);
        self::ensure((bool)$student,'Cal verificar l’alumne i l’operador.','CUR010_UC006_NOTICE_IDENTITY_UNVERIFIED');
        return ['student_hash'=>self::fingerprint([$student['NOM'],$student['COGNOMS'],$row['CORREU'],$row['Grup']]),
            'author'=>$signature['author'],
            'department'=>$signature['department'],
            'course'=>array_intersect_key($course,array_flip(['DATAI','TITOL','TUTOR_NOM'])),
            'more'=>self::one($db,IntranetEnrollmentAcademicReader::OTHER_ACTIVE_SQL,
                [$row['ID'],$row['usuari'],$row['DNI']])!==null];
    }

    /** A CUR010 child does not send its individual UC006 notification. Its
     * persisted intent (including all old presentation bytes) remains verified
     * against input_hash and bound to the same actor, child, edition and source.
     * The parent independently reads, seals and sends its shared notices.
     * Compare identity and the start day, not the current signature, course
     * label, sibling flag or associative-array serialization order. */
    private static function batchMailContextMismatch(array $live,mixed $saved):?string
    {
        $keys=['student_hash','author','department','course','more'];
        foreach ([$live,$saved] as $snapshot) {
            if (!is_array($snapshot) || count($snapshot)!==count($keys)
                || array_diff($keys,array_keys($snapshot))
                || !is_string($snapshot['student_hash']) || preg_match('/^[a-f0-9]{64}$/D',$snapshot['student_hash'])!==1
                || !is_string($snapshot['author']) || trim($snapshot['author'])===''
                || !is_string($snapshot['department']) || !is_bool($snapshot['more'])
                || !is_array($snapshot['course']) || count($snapshot['course'])!==2
                || !is_string($snapshot['course']['TITOL']??null) || trim($snapshot['course']['TITOL'])===''
                || !is_string($snapshot['course']['DATAI']??null)) {
                return 'CUR010_UC006_NOTICE_SCOPE_UNVERIFIED';
            }
            if (IntranetCancellationModal::day($snapshot['course']['DATAI'])===null)
                return 'CUR010_UC006_MAIL_EDITION_UNVERIFIED';
        }
        if (!hash_equals($saved['student_hash'],$live['student_hash']))
            return 'CUR010_UC006_NOTICE_IDENTITY_UNVERIFIED';
        if (substr($live['course']['DATAI'],0,10)!==substr($saved['course']['DATAI'],0,10))
            return 'CUR010_UC006_MAIL_EDITION_UNVERIFIED';
        return null;
    }

    public static function sameMailContext(array $live,array $saved,bool $batch):bool
    {
        return $batch?self::batchMailContextMismatch($live,$saved)===null:$live==$saved;
    }

    private static function assertMailContext(array $live,mixed $saved,bool $batch):void
    {
        if ($batch) {
            $reason=self::batchMailContextMismatch($live,$saved);
            self::ensure($reason===null,'Cal verificar el context original de l’avís individual suprimit.',$reason);
        } else {
            self::ensure(is_array($saved) && self::sameMailContext($live,$saved,false),
                'Torna a preparar la baixa per verificar els correus.');
        }
    }

    /** Snapshot for the private specialist owner. Same WEB tutoring, archive
     * and student suppression rules as the ordinary flow. */
    public static function specialistNoticeContext(PDO $db,array $person,Usuari $user):array
    {
        $notices=self::notices($db,$person);
        return ['notices'=>$notices,'mail'=>self::mailContext($db,$person,$user,$notices)];
    }

    public static function tutorAddress(PDO $db,array $person,?string $hash):?string
    {
        if ($hash===null) return null;
        $course=self::one($db,IntranetEnrollmentAcademicReader::CANCELLATION_EDITION_SQL,
            [$person['ANY'].$person['CURS'].$person['MES'],$person['Grup']]);
        self::ensure((bool)$course);
        $recipient=self::one($db,self::TUTOR_SQL,[$course['ID_CUHO']]);
        $email=strtolower(trim((string)($recipient['MAIL_PRISMA']??'')));
        self::ensure(hash_equals($hash,hash('sha256',$email)));
        return $email;
    }

    private static function phase(PDO $db,string $request,string $phase): void
    {
        $db->prepare('UPDATE '.self::TABLE.' SET phase=? WHERE request_id=?')->execute([$phase,$request]);
    }

    private static function fingerprint(array $row): string
    {
        return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
    }

    /** Match the complete old WEB fingerprint, allowing only settlement of
     * an excess to the exact price or a first WEB invoice reference. */
    public static function reconciledSource(array $row,int $oldPaid,string $previous): bool
    {
        $paid=IntranetCancellationModal::cents($row['PAGAMENT']??null);
        $price=IntranetCancellationModal::cents($row['A_PAGAR']??null);
        if ($paid===null || $paid<=0 || $price===null || $paid>$price
            || !array_key_exists('FACTURA_RELACIONADA',$row)) return false;
        if ($oldPaid!==$paid) {
            if ($oldPaid<=$price || $paid!==$price) return false;
            $row['PAGAMENT']=sprintf('%d.%02d',intdiv($oldPaid,100),$oldPaid%100);
            if (hash_equals($previous,self::fingerprint($row))) return true;
        }
        if (!preg_match('/^[1-9][0-9]*$/D',(string)$row['FACTURA_RELACIONADA'])) return false;
        foreach ([null,0,'0'] as $empty) {
            $row['FACTURA_RELACIONADA']=$empty;
            if (hash_equals($previous,self::fingerprint($row))) return true;
        }
        return false;
    }

    public static function recoverable(int $id,string $actor): bool
    {
        if (!self::enabled()) return false;
        try {
            $db=EnrollmentCancellationRuntime::webForCancellation();
            if(self::one($db,"SELECT enrollment_id FROM ".self::TABLE."
                WHERE enrollment_id=? AND BINARY actor=BINARY ? AND phase IN ('BLOCKING_PAY','ACADEMIC','MOODLE_REVIEW')
                AND JSON_EXTRACT(decision_json,'$.course_cancellation') IS NULL",
                [$id,$actor])!==null)return true;
            require_once __DIR__.'/IndividualSpecialistCancellationBridge.php';
            return IndividualSpecialistCancellationBridge::configured()&&self::one($db,"SELECT ID FROM inscripcions WHERE ID=? AND BINARY QUI_BAIXA=BINARY ? AND `INSC CURS`='X' AND OBSERVACIONS LIKE '%[SIF_UC006:%' AND (TIPUS_INSC IN ('P','G') OR TIPUS_DESC=4) AND COALESCE(USOC_PAYMENT_MODEL,'')<>'ENTITY_FINANCING'",[$id,$actor])!==null;
        } catch (Throwable) { return false; }
    }

    /** Exact immutable child identity returned by the existing SIF root.
     * This is not a request ID allocated by the modal or accepted from POST.
     * Both sides bind the same operation, actor, roster and request digest. */
    public static function batchBinding(array $handoff,int $id,string $actor):array
    {
        $manifest=$handoff['manifest']??null;
        self::ensure(is_array($manifest) && ($manifest['actor']??null)===$actor
            && ($manifest['reason']??null)==='CURS ANUL·LAT' && ($manifest['target_state']??null)==='ANUL·LAT'
            && in_array($manifest['previous_state']??null,['ACTIU','PENDENT'],true)
            && is_array($manifest['children']??null) && array_is_list($manifest['children']));
        $digest=$manifest['digest']??null;unset($manifest['digest']);
        self::ensure(is_string($digest) && hash_equals($digest,hash('sha256',json_encode($manifest,JSON_THROW_ON_ERROR))));
        $op=$manifest['operation_id']??null;$event=$manifest['event_uuid']??null;$edition=$manifest['edition_id']??null;
        self::ensure(is_string($op) && is_string($event) && is_string($edition) && $id>0);
        $child='CUR010-'.hash('sha256',$op.':'.$id);$matches=0;$last=0;
        foreach ($manifest['children'] as $entry) {
            self::ensure(is_array($entry) && is_int($entry['enrollment_id']??null)
                && $entry['enrollment_id']>$last && ($entry['original_state']??null)==='0'
                && ($entry['child_key']??null)==='CUR010-'.hash('sha256',$op.':'.$entry['enrollment_id']));
            $last=$entry['enrollment_id'];
            if ($last===$id) $matches++;
        }
        $request='CANCEL-'.substr(hash('sha256','CUR010:UC006:'.$event.':'.$child),0,32);
        self::ensure($matches===1 && ($handoff['child_key']??null)===$child && ($handoff['baixa_request']??null)===$request);
        return self::restoreBatchBinding(['operation_id'=>$op,'event_uuid'=>$event,'manifest_digest'=>$digest,
            'edition_id'=>$edition,'child_key'=>$child,'baixa_request'=>$request]);
    }

    private static function restoreBatchBinding(array $value):array
    {
        $patterns=['operation_id'=>'/^[a-f0-9]{32}$/D','event_uuid'=>'/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',
            'manifest_digest'=>'/^[a-f0-9]{64}$/D','edition_id'=>'/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',
            'child_key'=>'/^CUR010-[a-f0-9]{64}$/D','baixa_request'=>'/^CANCEL-[a-f0-9]{32}$/D'];
        self::ensure(count($value)===count($patterns));
        $out=[];
        foreach ($patterns as $key=>$pattern) {
            self::ensure(is_string($value[$key]??null) && preg_match($pattern,$value[$key])===1);
            $out[$key]=$value[$key];
        }
        return $out;
    }

    /** Check existing WEB journal ownership even for COMPLETE/recovery.
     * Ordinary UI cannot edit, confirm or recover a mass-operation child. */
    public static function assertBatchJob(?array $job,?array $binding):void
    {
        if ($job===null) return;
        $saved=json_decode((string)($job['decision_json']??''),true,32,JSON_THROW_ON_ERROR);
        self::ensure(is_array($saved));
        $intent=self::restoreIntent($saved,(string)($job['input_hash']??''));
        $stored=$intent['course_cancellation']??null;
        self::ensure($stored===$binding && ($binding===null || ($job['request_id']??null)===$binding['baixa_request']),
            'La baixa pertany a un altre circuit. Recupera el lot original.');
    }

    /** Private read of the original journal and WEB marker, using exactly
     * the same source and digest as the native command. No data leaves the
     * co-located owner; never infer COMPLETE from state X. */
    public static function readBatchProgress(PDO $web,array $handoff,int $id,string $actor):array
    {
        if (getenv('SIF_ENV')!=='development' || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new DomainException('CUR010 WEB journal unavailable');
        $binding=self::batchBinding($handoff,$id,$actor);
        $identity=self::one($web,'SELECT DNI FROM inscripcions WHERE ID=?',[$id]);
        self::ensure($identity!==null);
        $row=self::one($web,self::SOURCE,[$id,$identity['DNI']]);
        self::ensure($row!==null && (int)$row['ID']===$id
            && [(string)$row['ANY'],str_pad((string)$row['MES'],2,'0',STR_PAD_LEFT),(string)$row['CURS']]===explode(':',$binding['edition_id'],3)
            && in_array($row['state'],['0','X'],true));
        $job=self::one($web,'SELECT * FROM '.self::TABLE.' WHERE enrollment_id=?',[$id]);
        self::assertBatchJob($job,$binding);
        if ($job===null) {
            self::ensure($row['state']==='0');
            $hint=self::one($web,'SELECT OBSERVACIONS FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ?',[$id,$identity['DNI']]);
            self::ensure($hint!==null);
            self::ensure((int)$row['members']===1 || CourseCancellationCommercialOwner::historicalChange($web,$row),
                'El rebut compartit requereix revisió.');
            return ['row'=>$row+$hint,'job'=>null,'intent'=>null,'source_current'=>true];
        }
        self::ensure($job['actor']===$actor && (int)$job['enrollment_id']===$id);
        $intent=self::restoreIntent(json_decode($job['decision_json'],true,32,JSON_THROW_ON_ERROR),$job['input_hash']);
        $marker=self::one($web,'SELECT OBSERVACIONS,QUI_BAIXA FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ?',[$id,$identity['DNI']]);
        self::ensure($marker!==null);
        return ['row'=>$row+$marker,'job'=>$job,'intent'=>$intent,'source_current'=>self::fingerprint($row)===$job['source_hash']];
    }

    /** A route-level 404 or a rejected status is not proof that the case is absent. */
    private static function individualStatus(array $reply,string $request,int $id):string
    {
        if (($reply['_http_status']??null)===404 && ($reply['ok']??null)===false
            && ($reply['error']??null)==='Cancellation case not found' && !isset($reply['case'])) return 'absent';
        $case=$reply['case']??null;
        if (($reply['_http_status']??null)===200 && ($reply['ok']??null)===true
            && ($case['request_id']??null)===$request && ($case['enrollment_id']??null)===$id
            && is_string($case['state']??null) && $case['state']!=='') return 'present';
        return 'unverified';
    }

    /** Recover the read-only preview outcome after a lost response. An
     * existing DECISION_REQUIRED case is not economic approval. */
    public static function recoveredPreparationPhase(array $status,array $job,array $row,array $intent,bool $linkUnblocked,bool $individual=false):string
    {
        $case=$status['case']??[];
        if (($status['_http_status']??null)!==200 || ($status['ok']??null)!==true
            || ($job['phase']??null)!=='PREPARING' || ($case['request_id']??null)!==$job['request_id']
            || ($case['enrollment_id']??null)!==(int)$job['enrollment_id']
            || ($case['state']??null)!=='DECISION_REQUIRED' || !is_array($case['snapshot']??null)
            || isset($case['decision']['mode'])
            || !in_array($row['state']??null,$individual ? ['0','1','M'] : ['0'],true)
            || ($individual && (isset($intent['course_cancellation']) || isset($intent['final_ticket'])
                || ($case['snapshot']['enrollment_id']??null)!==(int)$job['enrollment_id'])))
            throw new DomainException('Cancellation preparation outcome unverified');
        return $linkUnblocked && self::automatic($row,$case['snapshot'],$intent)?'READY':'REVIEW';
    }

    /** Internal CUR010 entry into the SAME #2008 intent, payment, academic,
     * PAY/Moodle and notification workflow. No public controller registers
     * this method. The owner must continuously prove the edition fence;
     * per-enrollment locks within this command are not that fence.
     * $readChild reads the stored SIF child under that owner (not browser).
     * Paid proposals only request REVIEW/hold; signed approval and the
     * existing fiscal gates are still required before academic effects. */
    public static function runCourseCancellationChild(Usuari $user,int $id,string $action,?string $ticket,
        Closure $readChild,Closure $assertEditionFence,?Closure $batchPaymentMethods=null,?Closure $batchCommandContext=null):array
    {
        if (!self::enabled() || getenv('SIF_ENV')!=='development') throw new RuntimeException('Baixa DEV no habilitada',503);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        $binding=self::batchBinding($readChild($id,$actor),$id,$actor);
        $guard=static function()use($id,$actor,$binding,$readChild,$assertEditionFence):void {
            self::ensure($assertEditionFence($binding,$id,$actor)===true
                && self::batchBinding($readChild($id,$actor),$id,$actor)===$binding,
                'El lot o la protecció transversal ha canviat.','CUR010_UC006_CHILD_FENCE_UNVERIFIED');
        };
        $guard();
        // DNI is resolved from the original WEB enrollment, not accepted
        // from the operator or a different child in a reused snapshot.
        $db=EnrollmentCancellationRuntime::webForCancellation();
        $row=self::one($db,'SELECT DNI FROM inscripcions WHERE ID=?',[$id]);
        self::ensure(is_string($row['DNI']??null) && $row['DNI']!=='');
        self::ensure(in_array($action,['prepare','resume','confirm'],true)
            && ($action==='confirm'?is_string($ticket)&&preg_match('/^[a-f0-9]{64}$/D',$ticket):$ticket===null));
        $result=self::runInternal($user,$id,$row['DNI'],$action,$action==='confirm'?['ticket'=>$ticket]:[],$binding,$guard,null,$batchPaymentMethods,$batchCommandContext);
        $guard();
        // The confirmed edition operation is the administrative decision. PAY
        // still checks the frozen child, real receipt and executed fiscal facts.
        // Never acquire the PAY lock while runInternal holds the WEB named lock.
        if($action==='resume'&&($result['phase']??null)==='REVIEW'
            &&($result['review_stored']??false)===true){
            // A historical reconciliation may have added the fiscal document
            // or real lots since the original preview. Refresh before deciding
            // whether the root is eligible; keep the original child request.
            $client=SifInternalApiClient::forCourseStatus($batchCommandContext);
            $fresh=$client->manageEnrollmentCancellation($actor,$roles,
                ['action'=>'preview','request_id'=>$binding['baixa_request'],'id_insc'=>$id,'reason_code'=>'ADMIN_CANCELLATION']);
            self::ensure(($fresh['_http_status']??null)===200&&($fresh['ok']??null)===true
                &&($fresh['request_id']??null)===$binding['baixa_request']&&($fresh['state']??null)==='DECISION_REQUIRED');
            $guard();
            $result=self::runInternal($user,$id,$row['DNI'],'resume',[],$binding,$guard,null,$batchPaymentMethods,$batchCommandContext);
        }
        $applyReview=null;
        if($action==='resume' && ($result['phase']??null)==='REVIEW'
            && getenv('INTRA_CANCELLATION_2008_PAID')==='1' && ($result['review_stored']??false)===true
            && ($result['review']['pay_clear']??false)===true
            && is_int($result['draft']['paid']??null) && $result['draft']['paid']>=0 && is_string($result['ticket']??null)) {
            $roots=array_values(array_filter($result['review']['documents']??[],static fn(array $d):bool=>($d['role']??null)==='ROOT'));
            if(count($roots)===1&&!in_array($roots[0]['scope']??null,['member','unattributed'],true)) {
                $client=SifInternalApiClient::forCourseStatus($batchCommandContext);
                $guard();
                $reply=$client->manageEnrollmentCancellation($actor,$roles,
                    ['action'=>'apply_operator_course','request_id'=>$binding['baixa_request'],'id_insc'=>$id,'ticket'=>$result['ticket']]);
                // A missing fiscal correction remains a real review, not a
                // fabricated approval. Unknown responses resume the original.
                if(($reply['_http_status']??null)===200&&($reply['ok']??null)===true
                    &&($reply['request_id']??null)===$binding['baixa_request']&&($reply['enrollment_id']??null)===$id
                    &&($reply['state']??null)==='ECONOMIC_FISCAL_APPLIED') {
                    $guard();
                    $result=self::runInternal($user,$id,$row['DNI'],'resume',[],$binding,$guard,null,$batchPaymentMethods,$batchCommandContext);
                } else {
                    // Preserve the original journal; distinguish a business review from an unknown response.
                    $status=$reply['_http_status']??0;
                    if ($status!==409) throw new DomainException('CUR010_UC006_ECONOMIC_API_UNAVAILABLE',409);
                    error_log('CUR010_UC006_REVIEW request='.$binding['operation_id'].' child='.$id.' http=409');
                    $applyReview=($reply['error']??null)==='CUR010_HISTORICAL_RECEIPT_REVIEW'
                        ?'CUR010_HISTORICAL_RECEIPT_REVIEW':null;
                    $reason=$applyReview??'CUR010_UC006_ECONOMIC_REVIEW';
                    Cur010CommandDiagnostics::log(new DomainException($reason,409),
                        $binding['operation_id'],'UC006_FISCAL_REVIEW',409);
                }
            }
        }
        if ($action==='resume' && ($result['phase']??null)==='REVIEW') {
            $result['course_review_reason']=$applyReview??self::courseReviewReason($result);
        }
        $guard();
        return $result+['baixa_request'=>$binding['baixa_request'],'child_key'=>$binding['child_key']];
    }

    /** Safe explanation of a stored review; never a decision or an ACK. */
    public static function courseReviewReason(array $result):string
    {
        if (($result['review_stored']??false)!==true) return 'CUR010_UC006_REVIEW_SNAPSHOT_UNVERIFIED';
        $review=$result['review']??[];$issues=$review['issues']??[];
        if (in_array('PAID_WITHOUT_INVOICE',$issues,true)) {
            // A WEB legacy reference with no exact SIF document by enrollment
            // is an attribution gap, not proof that the invoice does not exist.
            return in_array('INCOMPLETE',$issues,true)
                ?'CUR010_HISTORICAL_INVOICE_ATTRIBUTION_REQUIRED':'CUR010_HISTORICAL_INVOICE_MISSING';
        }
        if (in_array('PAY_BLOCKED',$issues,true)) return 'CUR010_UC006_REVIEW_LINK_BLOCKED';
        if (in_array('PAY_PERMISSION',$issues,true)) return 'CUR010_UC006_REVIEW_PAY_PERMISSION';
        if (in_array('PAY_UNAVAILABLE',$issues,true)) return 'CUR010_UC006_REVIEW_PAY_UNAVAILABLE';
        if (in_array('PAY_IDENTITY',$issues,true)) return 'CUR010_UC006_REVIEW_PAY_IDENTITY';
        if (in_array('PAY_LINK',$issues,true)) return 'CUR010_UC006_PAY_LINK';
        if (in_array('SHARED',$issues,true)||in_array('MULTIPLE',$issues,true)) return 'CUR010_UC006_REVIEW_FISCAL_SCOPE';
        if (in_array('EXCESS',$issues,true)) return 'CUR010_UC006_REVIEW_EXCESS';
        if (in_array('BALANCE',$issues,true)||in_array('LOTS',$issues,true)||in_array('OWNER',$issues,true)) return 'CUR010_HISTORICAL_RECEIPT_REVIEW';
        if (in_array('INCOMPLETE',$issues,true)) return 'CUR010_UC006_REVIEW_FISCAL_SCOPE';
        if (in_array('INSTALMENTS',$issues,true)) return 'CUR010_UC006_REVIEW_INSTALMENT_EVIDENCE';
        return 'CUR010_UC006_ECONOMIC_REVIEW';
    }

    /** Actual signed composition for the canonical batch owner. The lease
     * remains independently owned by the edition coordinator; this reader
     * cannot acquire or assert it by itself. */
    public static function runSignedCourseCancellationChild(Usuari $user,int $id,string $event,string $edition,
        string $action,?string $ticket,SifInternalApiClient $client,Closure $assertEditionFence):array
    {
        [, $roles]=SifAuthenticatedActor::fromUser($user);
        return self::runCourseCancellationChild($user,$id,$action,$ticket,
            static fn(int $enrollment,string $actor):array=>$client->readCourseCancellationChild($actor,$roles,$event,$edition,$enrollment),
            $assertEditionFence);
    }

    public static function run(Usuari $user,int $id,string $dni,string $action,array $payload,?string $finalTicket=null): array
    {
        if ($action==='apply_signed') {
            self::ensure($finalTicket===null && array_keys($payload)===['ticket'] && is_string($payload['ticket'])
                && preg_match('/^[a-f0-9]{64}$/D',$payload['ticket'])===1 && getenv('INTRA_CANCELLATION_2008_PAID')==='1');
            // Resume releases the WEB named lock before the SIF owner acquires it.
            $saved=self::runInternal($user,$id,$dni,'resume',[],null,null,null);
            self::ensure(($saved['phase']??null)==='REVIEW' && ($saved['approval_enabled']??false)===true
                && isset($saved['withdrawal_reference'],$saved['review']) && hash_equals($saved['ticket'],$payload['ticket']),
                'Recupera la preparació vigent abans de tramitar la decisió.');
            self::ensure(($saved['review']['pay_clear']??false)===true,
                'Cal verificar l’enllaç original de PAY abans de tramitar la decisió.');
            [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
            $request=$saved['withdrawal_reference'];
            $roots=array_values(array_filter($saved['review']['documents']??[],static fn(array $d):bool=>($d['role']??null)==='ROOT'));
            $native=($saved['draft']['paid']??0)>0&&count($roots)===1
                &&!in_array($roots[0]['scope']??null,['member','unattributed'],true);
            if($native) self::ensure(!in_array($saved['review']['native_fiscal_check']??null,['SCOPE','AMOUNT','REQUIRED','RETENTION'],true),
                'Cal resoldre la rectificativa i actualitzar la comprovació de la mateixa baixa.');
            if($native&&($saved['review']['native_fiscal_check']??null)==='AUTO'
                &&isset($saved['review']['fiscal_auto_preflight'])&&($saved['review']['fiscal_auto_preflight']['ready']??null)!==true) {
                $reason=$saved['review']['fiscal_auto_preflight']['reason']??null;
                $diagnostic=self::fiscalAuthorityDiagnostic($reason);
                throw new IntranetCancellationValidation($diagnostic[1]??'No s’ha pogut verificar l’autoritat fiscal de PAY.',
                    $diagnostic[0]??503,null,null,$diagnostic===null?null:$reason);
            }
            $operation=$native?'apply_operator':'apply_signed';
            $reply=SifInternalApiClient::forIndividualCancellation()->manageEnrollmentCancellation($actor,$roles,
                ['action'=>$operation,'request_id'=>$request,'id_insc'=>$id,'ticket'=>$payload['ticket']]);
            if ($native && ($reply['_http_status']??null)===409 && ($reply['ok']??null)===false) {
                $message=match($reply['error']??null) {
                    'FAC044_OPERATOR_SNAPSHOT_CHANGED'=>'Han canviat les dades econòmiques o fiscals. Recupera la preparació i torna a comprovar-la amb la mateixa decisió.',
                    'FAC044_OPERATOR_FUNDS_REVIEW'=>'El saldo disponible o els lots del cobrament no coincideixen amb la matrícula. Revisa Gestió de diners.',
                    'FAC044_OPERATOR_RECEIPT_SCOPE'=>'No s’ha pogut vincular el cobrament directe a aquesta factura i matrícula. Revisa el vincle original, no generis una acreditació nova.',
                    'FAC044_OPERATOR_RECEIPT_OCCUPIED'=>'El cobrament original ja està vinculat a un cas de Gestió de devolucions, encara que no tingui diners reservats. Revisa el cas existent i recupera la baixa abans de generar una rectificativa.',
                    'FAC044_OPERATOR_REFUND_DISPLAY_REVIEW'=>'Les dades de l’alumne, del curs o del cobrament no permeten preparar el registre de Gestió de devolucions. Revisa-les i recupera la mateixa baixa abans de generar una rectificativa.',
                    'FAC044_OPERATOR_RECTIFICATION_REQUIRED'=>'Falta la rectificativa corresponent. Resol-la a Facturació i actualitza la comprovació de la mateixa baixa.',
                    'FAC044_OPERATOR_FISCAL_SCOPE'=>'La rectificativa no és compatible amb el recorregut individual per diferències. Revisa la cobertura fiscal existent.',
                    'FAC044_OPERATOR_FISCAL_AMOUNT'=>'L’import que es vol retornar o reservar supera el que permet la rectificació existent. Revisa els imports de la decisió i la factura.',
                    'FAC044_OPERATOR_CLASSIFICATION_REQUIRED'=>'No consta una única decisió fiscal vàlida associada al document. Revisa la classificació a Facturació.',
                    'FAC044_OPERATOR_AUTO_RECTIFICATION_REVIEW'=>'El cobrament, la factura o la configuració fiscal no permeten l’emissió automàtica ordinària. Revisa l’original a Facturació i recupera la mateixa baixa. Si encara no s’ha executat la proposta fiscal, es tornarà a validar.',
                    'FAC044_OPERATOR_AUTO_RECTIFICATION_CHANGED'=>'La preparació fiscal ja iniciada està vinculada a una altra versió de la decisió. Recupera-la i concilia el document original; no generis una altra rectificativa.',
                    'FAC044_OPERATOR_RETENTION_MISMATCH'=>'L’import que es conserva ha de continuar protegit per la factura original. Revisa la rectificativa i la cobertura restant abans de continuar.',
                    default=>null,
                };
                if ($message!==null) {
                    $reference=$reply['reference']??null;
                    if (is_string($reference)&&preg_match('/^[a-f0-9]{16}$/D',$reference)) $message.=' Referència PAY: '.$reference.'.';
                    self::ensure(false,$message,$reply['error']);
                }
            }
            if($native&&($reply['ok']??null)===false){
                $reason=$reply['error']??null;$diagnostic=self::fiscalAuthorityDiagnostic($reason);
                if($diagnostic!==null&&($reply['_http_status']??null)===$diagnostic[0]){
                    $message=$diagnostic[1];$reference=$reply['reference']??null;
                    if(is_string($reference)&&preg_match('/^[a-f0-9]{16}$/D',$reference))$message.=' Referència PAY: '.$reference.'.';
                    throw new IntranetCancellationValidation($message,$diagnostic[0],null,null,$reason);
                }
            }
            self::ensure(($reply['_http_status']??null)===200 && ($reply['ok']??null)===true
                && ($reply['request_id']??null)===$request && ($reply['enrollment_id']??null)===$id
                && ($reply['state']??null)==='ECONOMIC_FISCAL_APPLIED',
                'No s’ha confirmat la decisió. Recupera la preparació i comprova el cobrament i les factures.');
            $action='resume';
            $payload=[];
        }
        $result=self::runInternal($user,$id,$dni,$action,$payload,null,null,$finalTicket);
        // Consult PAY after releasing WEB locks. A missing receipt never invalidates a completed withdrawal.
        if (($result['phase']??null)==='COMPLETE' && isset($result['withdrawal_reference'])) {
            $request=$result['withdrawal_reference'];
            $result['notice_states']=[];
            try {
                [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
                $reply=SifInternalApiClient::forIndividualCancellation()->manageEnrollmentCancellation($actor,$roles,
                    ['action'=>'status','request_id'=>$request,'id_insc'=>$id]);
                $case=$reply['case']??[];
                if (($reply['_http_status']??null)===200 && ($reply['ok']??null)===true
                    && ($case['request_id']??null)===$request && ($case['enrollment_id']??null)===$id
                    && ($case['state']??null)==='COMPLETED' && ($case['reason_code']??null)==='ADMIN_CANCELLATION'
                    && is_array($case['notice_states']??null)) {
                    foreach (['ALUMNE','TUTOR','RESGUARD','RESGUARD_TUTOR','INSCRIPCIONS'] as $role) {
                        $state=$case['notice_states'][$role]??null;
                        if (in_array($state,['PENDING','SENDING','SENT','SENT_QA','FAILED','CANCELLED','REVIEW'],true))
                            $result['notice_states'][$role]=$state;
                    }
                }
            } catch (\Throwable) {
                // Keep the receipt available when the status service is offline.
            }
        }
        return $result;
    }

    /** Local locked observation. Positive amounts can only prepare REVIEW;
     * no method is invented. Zero is accepted only with an explicit negative
     * scoped method result, never with an unavailable lookup. */
    public static function batchPaymentObservation(array $row,?array $actual,?array $methods):array
    {
        $paid=IntranetCancellationModal::cents($row['PAGAMENT']??null);
        self::ensure($actual===$row&&$paid!==null&&IntranetCancellationModal::cents($row['A_PAGAR']??null)!==null
            &&($paid>0||($methods!==null&&($methods['matched']??null)===[]&&($methods['review']??null)===[])),
            'Pagament no verificat.');
        return array_intersect_key($row,array_flip(['A_PAGAR','PAGAMENT','FACTURA_RELACIONADA']))
            +['direct_evidence'=>$paid===0?false:null];
    }

    private static function runInternal(Usuari $user,int $id,string $dni,string $action,array $payload,
        ?array $batch,?Closure $batchGuard,?string $finalTicket=null,?Closure $batchPaymentMethods=null,?Closure $batchCommandContext=null): array
    {
        if (!self::enabled()) throw new RuntimeException('Baixa no habilitada',503);
        self::ensure(in_array($action,['prepare','resume','confirm','propose_rectification'],true)
            && ($action!=='resume' || $payload===[]),'Acció de baixa no vàlida.');
        if($action==='prepare'&&$finalTicket===null&&trim((string)($payload['reason']??''))==='Baixa no aprovat i no pagat')
            throw new RuntimeException('Prepara la baixa des de Reclamació final de pagament (UC012).',409);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        $clientForOperation=static fn():SifInternalApiClient=>$batch===null?new SifInternalApiClient():SifInternalApiClient::forCourseStatus($batchCommandContext);
        $db=EnrollmentCancellationRuntime::webForCancellation();
        // The private owner acquires all family locks itself, before the
        // ordinary owner's single-row WEB lock. Never borrow that lock.
        if($batch===null&&in_array($action,['prepare','resume','confirm'],true)){
            $hint=self::one($db,self::SOURCE,[$id,$dni]);
            $quotasOnly=($payload['quotasOnly']??false)===true;
            if($quotasOnly) self::ensure($action==='prepare' && $finalTicket===null
                && ($hint['TIPUS_INSC']??null)==='I' && (int)($hint['TIPUS_DESC']??0)===4
                && ($hint['USOC_PAYMENT_MODEL']??null)==='ENTITY_FINANCING',
                'La matrícula USOC ha canviat. Torna a consultar-la.');
            if($hint!==null&&(in_array($hint['TIPUS_INSC'],['P','G'],true)||(int)$hint['TIPUS_DESC']===4
                ||trim((string)$hint['USOC_PAYMENT_MODEL'])!=='')
                &&self::one($db,'SELECT enrollment_id FROM '.self::TABLE.' WHERE enrollment_id=?',[$id])===null){
                require_once __DIR__.'/IndividualSpecialistCancellationBridge.php';
                if($finalTicket!==null) self::ensure($action==='prepare'&&$hint['TIPUS_INSC']==='P');
                self::checkFinishedCourse($db,$hint);
                $specialist=$quotasOnly?null:IndividualSpecialistCancellationBridge::run($user,$db,$id,$dni,$action,$payload,$finalTicket);
                if($specialist!==null)return $specialist;
                self::ensure($finalTicket===null,'El propietari UC006 especialitzat no està disponible.');
                if($action==='prepare'){
                    self::ensure(in_array($hint['state'],['0','1','M'],true)
                        && IntranetCancellationModal::cents($hint['PAGAMENT'])!==null
                        &&($payload['expectedPaid']??null)===IntranetCancellationModal::cents($hint['PAGAMENT']),
                        'La matrícula o el pagament ha canviat.');
                    // SIF preview owns the entire family lease. Do not call it
                    // while the ordinary WEB named lock is held by this session.
                    try {
                        $reply=SifInternalApiClient::forIndividualCancellation()->manageEnrollmentCancellation($actor,$roles,
                            ['action'=>'specialist_preview','id_insc'=>$id]);
                    } catch (Throwable $failure) {
                        throw new IntranetCancellationPreviewFailure('transport',$failure);
                    }
                    if (($reply['_http_status']??null)!==200||($reply['ok']??false)!==true) {
                        $status=(int)($reply['_http_status']??0);
                        $reason=$reply['error']??null;
                        $message=match($reason) {
                            'SPECIALIST_GATE'=>'El circuit transitori de comprovació de baixes no està disponible a PAY.',
                            'SPECIALIST_ACL'=>'PAY no ha pogut verificar el permís per consultar aquesta baixa.',
                            'SPECIALIST_SCHEMA'=>'Falta una dependència de dades del circuit de baixes a PAY.',
                            'SPECIALIST_RECEIPT_OWNER'=>'Falta acreditar el titular real d’almenys un rebut d’aquesta inscripció.',
                            'SPECIALIST_RECEIPT_SCOPE'=>'Cal conciliar els lots i documents fiscals d’aquesta inscripció.',
                            'SPECIALIST_PENDING_PAY'=>'Hi ha un pagament pendent de conciliació de la família d’inscripcions.',
                            'SPECIALIST_BUSY'=>'Hi ha una altra operació oberta en aquesta família d’inscripcions.',
                            'SPECIALIST_SCOPE'=>'No s’ha pogut verificar la família d’inscripcions o el seu estat.',
                            'SPECIALIST_WRITER_COVERAGE'=>'Els escriptors del circuit econòmic encara no estan acreditats.',
                            default=>'No s’ha pogut completar la comprovació especialitzada a PAY.',
                        };
                        $reference=$reply['reference']??null;
                        if (is_string($reference)&&preg_match('/^[a-f0-9]{16}$/D',$reference)) $message.=' Referència: '.$reference.'.';
                        throw new IntranetCancellationValidation($message,in_array($status,[403,409,422,503],true)?$status:503);
                    }
                    self::ensure(($reply['read_only']??false)===true&&in_array($reply['owner']??null,['PACK','GRUP','USOC'],true)
                        &&is_array($reply['partitions']??null)&&self::one($db,self::SOURCE,[$id,$dni])===$hint,
                        'La matrícula o la resposta de PAY ha canviat. Torna a obrir la baixa.');
                    return ['ok'=>true,'phase'=>'SPECIALIST_REVIEW','owner'=>$reply['owner'],'partitions'=>$reply['partitions'],
                        'quotas'=>is_array($reply['quotas']??null)?$reply['quotas']:[]];
                }
                self::ensure(false,'Recupera la baixa amb el propietari especialitzat.');
            }
            self::ensure(!$quotasOnly,'Cal recuperar l’expedient existent abans de continuar.');
        }
        $lock='intra-cancel-2008:'.$id;
        self::ensure((int)self::one($db,'SELECT GET_LOCK(?,2) AS acquired',[$lock])['acquired']===1,'Baixa en curs.','CUR010_UC006_WEB_LOCK_BUSY');
        try {
            if ($batchGuard!==null) $batchGuard();
            $row=self::one($db,self::SOURCE,[$id,$dni]);
            self::ensure($row!==null);
            $job=self::one($db,'SELECT * FROM '.self::TABLE.' WHERE enrollment_id=?',[$id]);
            if ($finalTicket!==null) {
                self::ensure($action==='prepare' && preg_match('/^[a-f0-9]{64}$/D',$finalTicket)===1);
            }
            if ($job) {
                $savedIntent=self::restoreIntent(json_decode($job['decision_json'],true,16,JSON_THROW_ON_ERROR),$job['input_hash']);
                $savedFinal=$savedIntent['final_ticket']??null;
                // Do not transform an ordinary cancellation into FINAL, or
                // remove a FINAL origin by editing a resumed ordinary form.
                self::ensure($finalTicket===null || ($savedFinal!==null && hash_equals($savedFinal,$finalTicket)),
                    'Ja existeix una baixa amb un altre origen. Cal conciliar-la.');
                $finalTicket=$savedFinal;
            }
            self::ensure(!$job || $job['actor']===$actor,'Un altre operador ja està gestionant la baixa.');
            self::ensure($batch===null || $finalTicket===null,'La baixa pertany a un altre circuit.');
            self::assertBatchJob($job,$batch);
            if ($batch===null && $finalTicket===null) {
                $clientForOperation=static fn():SifInternalApiClient=>SifInternalApiClient::forIndividualCancellation();
            }
            if ($batch!==null) {
                if ($job===null) {
                    $hint=self::one($db,'SELECT OBSERVACIONS FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ?',[$id,$dni]);
                    self::ensure($hint!==null && CourseCancellationCommercialOwner::supported($row+$hint+['historical_change'=>CourseCancellationCommercialOwner::historicalChange($db,$row)]),
                        'La matrícula requereix un propietari especialitzat.','CUR010_UC006_COMMERCIAL_OWNER_UNVERIFIED');
                }
                self::ensure(sprintf('%s:%02d:%s',$row['ANY'],(int)$row['MES'],$row['CURS'])===$batch['edition_id']
                    && ($row['state']==='0' || ($job!==null && $row['state']==='X')),
                    'La matrícula no pertany al cens original del lot.','CUR010_UC006_SOURCE_SCOPE_UNVERIFIED');
            }
            if ($job && $job['phase']==='COMPLETE' && $row['state']==='X') {
                return self::completed($job['request_id'],$savedIntent);
            }
            if ($action==='propose_rectification') self::ensure($batch===null && $job && $job['phase']==='REVIEW','Cal una revisió de baixa oberta.');
            $recovery=$job && in_array($job['phase'],['ACADEMIC','BLOCKING_PAY','MOODLE_REVIEW'],true);
            // Once the academic ACK is durable, recover notifications without
            // consulting a potentially unavailable payment projection. Paid
            // cases still require the existing gate and immutable V5 trace;
            // zero cases recheck the original no-payment evidence.
            if ($recovery && $row['state']==='X' && $action!=='prepare') {
                $saved=json_decode($job['decision_json'],true,16,JSON_THROW_ON_ERROR);
                self::ensure(is_array($saved));
                $intent=self::restoreIntent($saved,$job['input_hash']);
                if ($intent['paid']===0 || getenv('INTRA_CANCELLATION_2008_PAID')==='1') {
                    $client=$clientForOperation();
                    $status=$client->manageEnrollmentCancellation($actor,$roles,
                        ['action'=>'status','request_id'=>$job['request_id'],'id_insc'=>$id]);
                    $case=$status['case']??[];
                    if (in_array($case['state']??null,['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true)) {
                        $marker=self::one($db,'SELECT OBSERVACIONS,QUI_BAIXA FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ?',[$id,$dni]);
                        self::ensure(($status['_http_status']??null)===200 && ($status['ok']??false)===true
                            && $marker!==null && self::acknowledged($case,$job,$row+$marker,$intent,$actor),
                            'La baixa acadèmica acreditada no coincideix amb la traça WEB.');
                        $ticket=hash('sha256',$job['request_id'].$job['input_hash'].$job['source_hash'].'|COMMUNICATION');
                        if ($action==='resume') return ['ok'=>true,'phase'=>'FINALIZING','ticket'=>$ticket]
                            + self::tracking($job['request_id'],$intent);
                        self::ensure(array_keys($payload)===['ticket'] && is_string($payload['ticket']) && hash_equals($ticket,$payload['ticket']));
                        if ($case['state']!=='COMPLETED') {
                            if ($batchGuard!==null) $batchGuard();
                            $reply=$finalTicket!==null
                                ?$client->finalDebtClaimCommand($actor,$roles,$id,'queue_final_cancellation',$finalTicket,null,$job['request_id'])
                                :$client->manageEnrollmentCancellation($actor,$roles,['action'=>'communicate',
                                    'request_id'=>$job['request_id'],'id_insc'=>$id,
                                    'suppress_student_notification'=>$intent['skip'],'intra_2008'=>$intent['notices']]);
                            self::ensure(($reply['_http_status']??null)===200 && ($reply['ok']??false)===true
                                && ($reply['request_id']??null)===$job['request_id'] && ($reply['state']??null)==='COMPLETED');
                        }
                        self::phase($db,$job['request_id'],'COMPLETE');
                        return self::completed($job['request_id'],$intent);
                    }
                }
            }
            if ($row['state']==='M') {
                self::ensure($batch===null && $finalTicket===null);
                self::checkFinishedCourse($db,$row);
            }
            $projection=null;
            if ($batch===null) {
                IntranetEnrollmentPaymentReader::read($id,$dni,$user,static function(array $p) use (&$projection):void {
                    $projection=$p;
                });
            } else {
                // A positive WEB amount is an observed REVIEW intent, not
                // proof of funds. Canonical PAY preview/approval reconciles
                // the real receipt/ledger before any economic/academic effect.
                // Requiring all four method selectors here deadlocks historical
                // reconciliation. Zero remains different: prove no evidence.
                $observed=IntranetCancellationModal::cents($row['PAGAMENT']??null);
                self::ensure($observed!==null&&IntranetCancellationModal::cents($row['A_PAGAR']??null)!==null,
                    'Pagament no verificat.');
                $methods=null;
                if ($observed===0) {
                    try {
                        self::ensure(!$db->inTransaction());
                        $methods=$batchPaymentMethods!==null?$batchPaymentMethods($id,$actor)
                            :$clientForOperation()->courseCancellationPaymentMethods($actor,$roles,$id);
                    } catch (Throwable $e) {
                        error_log('CUR010_UC006_ZERO_PAYMENT_READ_FAIL request='.$batch['operation_id'].' child='.$id
                            .' class='.get_class($e).' code='.(int)$e->getCode().' source='.basename($e->getFile()).':'.$e->getLine());
                        throw new DomainException('CUR010_ZERO_PAYMENT_METHOD_UNAVAILABLE',409,$e);
                    }
                }
                $actual=self::one($db,self::SOURCE,[$id,$dni]);
                if ($observed===0&&($methods['matched']??null)!==[])
                    throw new DomainException('CUR010_ZERO_PAYMENT_EVIDENCE_CONFLICT',409);
                $projection=self::batchPaymentObservation($row,$actual,$methods);
            }
            $paid=IntranetCancellationModal::cents($projection['PAGAMENT']??null);
            self::ensure($paid!==null && $paid===IntranetCancellationModal::cents($row['PAGAMENT'])
                && ($paid>0 || ($projection['direct_evidence']??true)===false)
                && IntranetCancellationModal::cents($row['A_PAGAR'])!==null,'Pagament no verificat.');
            $idpag=(int)$row['IDPAG'];
            self::ensure($row['TIPUS_INSC']==='I' && $row['TIPUS_DESC']!==null && (int)$row['TIPUS_DESC']!==4
                && trim((string)$row['USOC_PAYMENT_MODEL'])==='' && ((int)$row['members']===1 || ($batch!==null && CourseCancellationCommercialOwner::historicalChange($db,$row))) && (int)$row['gifts']===0
                && $idpag>0 && (string)$idpag===(string)$row['IDPAG']
                && !in_array((string)$row['GENERAT'],['1','2'],true),'Cal el procediment específic de revisió.','CUR010_UC006_COMMERCIAL_OWNER_UNVERIFIED');
            $hash=self::fingerprint($row);
            if ($row['state']!=='X') {
                self::ensure(in_array((string)$row['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true),
                    'La matrícula conserva una data de baixa anterior. Cal conciliar-la.','CUR010_UC006_PREVIOUS_WITHDRAWAL_DATE');
            }
            $reconciled=$job && $job['phase']==='REVIEW' && $finalTicket===null
                && ($batch===null || ($paid===$savedIntent['paid']&&$paid>0))
                && $hash!==$job['source_hash'] && self::reconciledSource($row,$savedIntent['paid'],$job['source_hash']);
            if($reconciled&&$batch!==null&&$action==='resume'){
                // Only a first invoice reference on an otherwise identical
                // source. The original amount/roster/intent are immutable.
                $action='prepare';$payload=[];
            }
            if ($reconciled && $action!=='prepare') {
                self::ensure(false,'El cobrament o la factura ha canviat. Torna a obrir la matrícula, revisa els imports i prem «Desa i comprova la baixa».');
            }
            self::ensure(($recovery && $row['state']==='X') || (in_array($row['state'],['0','1','M'],true)
                && (!$job || $hash===$job['source_hash'] || $reconciled)),'La matrícula ha canviat. Cal conciliar-la.');
            if ($action==='prepare') {
                // A recovered root has bypassed the *new-root* release check,
                // not the paid UC006 gate. Report the exact existing gate
                // instead of falling through to a missing mail snapshot.
                if ($batch!==null && $paid>0 && getenv('INTRA_CANCELLATION_2008_PAID')!=='1')
                    throw new DomainException('CUR010_OWNER_UC006_PAID_DISABLED',409);
                // Reject edits before touching a journal whose confirmation may have committed.
                self::ensure(!$job || in_array($job['phase'],['PREPARING','READY','REVIEW'],true),
                    'Recupera la mateixa baixa iniciada.');
                if ($batch!==null) {
                    self::ensure($payload===[]);
                    $payload=['expectedPaid'=>$paid,'reason'=>'CURS ANUL·LAT','notes'=>'','choice'=>$paid===0?'NO_PAYMENT':'REVIEW','partial'=>'','skip'=>true];
                }
                self::ensure(array_key_exists('expectedPaid',$payload) && $payload['expectedPaid']===$paid,
                    'El pagament ha canviat. Torna a obrir la matrícula.');
                unset($payload['expectedPaid']);
                $intent=self::normalize($payload,$paid);
                if ($finalTicket!==null) {
                    $prefix='Reclamació final de pagament (UC012).';
                    $finalNotes=$intent['notes'];
                    // The preliminary REVIEW is not consent. The existing
                    // authorized UC006 modal records the actual agreement in
                    // notes; retain the immutable FINAL origin and no-refund intent.
                    self::ensure($intent['reason']==='Baixa no aprovat i no pagat' && !$intent['skip']
                        && ($paid===0
                            ? ($intent['choice']==='NO_PAYMENT' && $finalNotes===$prefix)
                            : (($intent['choice']==='REVIEW' && $finalNotes===$prefix)
                                || ($intent['choice']==='KEEP' && str_starts_with($finalNotes,$prefix."\n")
                                    && trim(substr($finalNotes,strlen($prefix)))!==''))),
                        'Per conservar el pagament FINAL, indica l’acord o condicions acreditades després del motiu original, sense demanar retorn.');
                }
                if ($paid===0 || getenv('INTRA_CANCELLATION_2008_PAID')==='1') {
                    self::ensure($intent['skip'] || filter_var(trim((string)$row['CORREU']),FILTER_VALIDATE_EMAIL)!==false,
                        'El correu de l’alumne no és vàlid. Revisa les dades personals o marca «No enviar correu a l’alumne/a».');
                    $intent['notices']=self::notices($db,$row,$finalTicket!==null?($savedIntent['notices']??null):null);
                    $intent['mail']=self::mailContext($db,$row,$user,$intent['notices'],$batch);
                    if ($batch!==null && $job) {
                        self::assertMailContext($intent['mail'],$savedIntent['mail']??null,true);
                        // Preserve original bytes and digest; never substitute current presentation metadata.
                        $intent['mail']=$savedIntent['mail'];
                    }
                }
                if ($finalTicket!==null) $intent['final_ticket']=$finalTicket;
                if ($batch!==null) {
                    self::ensure(isset($intent['mail'],$intent['notices']) && $intent['notices']['tutor_hash']===null,
                        'Cal el circuit canònic de revisió de la baixa.','CUR010_UC006_NOTICE_SCOPE_UNVERIFIED');
                    $intent['course_cancellation']=$batch;
                    if ($batchGuard!==null) $batchGuard();
                }
                $digest=self::fingerprint($intent);
                if (!$job) {
                    $request=$batch['baixa_request']??('CANCEL-'.bin2hex(random_bytes(16)));
                    $db->prepare('INSERT INTO '.self::TABLE.' (enrollment_id,request_id,actor,source_hash,input_hash,decision_json,phase)
                        VALUES (?,?,?,?,?,?,?)')->execute([$id,$request,$actor,$hash,$digest,json_encode($intent,JSON_THROW_ON_ERROR),'PREPARING']);
                } else {
                    $request=$job['request_id'];
                    if ($reconciled) {
                        if($batch!==null)self::ensure($digest===$job['input_hash'],'La decisió original del lot ha canviat.');
                        $status=$clientForOperation()->manageEnrollmentCancellation($actor,$roles,
                            ['action'=>'status','request_id'=>$request,'id_insc'=>$id]);
                        $case=$status['case']??[];
                        self::ensure(($status['_http_status']??null)===200 && ($status['ok']??null)===true
                            && ($case['request_id']??null)===$request && ($case['enrollment_id']??null)===$id
                            && ($case['reason_code']??null)==='ADMIN_CANCELLATION'
                            && ($case['state']??null)==='DECISION_REQUIRED'
                            && ($case['fiscal_intent_locked']??null)!==true
                            && array_key_exists('decision',$case) && $case['decision']===null
                            && array_key_exists('result',$case) && $case['result']===null,
                            'El SIF no confirma una baixa pendent sense decisió. Cal revisar l’expedient.');
                    } elseif ($digest!==$job['input_hash']) {
                        self::ensure($batch===null,'La preparació original del lot ha canviat. Cal conciliar-la.');
                        // A lost preview may have left an economic case behind. Never
                        // replace the recovered draft on an ambiguous or applied status.
                        if ($finalTicket===null && $job['phase']==='PREPARING') {
                            $existing=$clientForOperation()->manageEnrollmentCancellation($actor,$roles,
                                ['action'=>'status','request_id'=>$request,'id_insc'=>$id]);
                            $availability=self::individualStatus($existing,$request,$id);
                            self::ensure($availability==='absent' || ($availability==='present'
                                && ($existing['case']['state']??null)==='DECISION_REQUIRED'
                                && ($existing['case']['fiscal_intent_locked']??null)!==true
                                && array_key_exists('decision',$existing['case']) && $existing['case']['decision']===null
                                && array_key_exists('result',$existing['case']) && $existing['case']['result']===null),
                                'No es pot substituir l’esborrany sense verificar la decisió al SIF. Recupera la preparació.');
                        }
                        if ($job['phase']==='REVIEW') {
                            $status=$clientForOperation()->manageEnrollmentCancellation($actor,$roles,
                                ['action'=>'status','request_id'=>$request,'id_insc'=>$id]);
                            self::ensure(($status['_http_status']??null)===200 && ($status['ok']??false)===true && ($status['case']['request_id']??null)===$request
                                && ($status['case']['state']??null)==='DECISION_REQUIRED' && ($status['case']['fiscal_intent_locked']??null)!==true,
                                'La decisió fiscal iniciada no es pot modificar. Recupera la preparació original.');
                        }
                        self::ensure(in_array($job['phase'],['PREPARING','READY','REVIEW'],true),'Ja hi ha una baixa iniciada.');
                        $db->prepare("UPDATE ".self::TABLE." SET input_hash=?,decision_json=?,phase='PREPARING' WHERE request_id=?")
                            ->execute([$digest,json_encode($intent,JSON_THROW_ON_ERROR),$request]);
                    }
                }
            } else {
                self::ensure($job!==null,'No hi ha cap preparació desada per a aquesta matrícula. Prepara la baixa abans de continuar.');
                $request=$job['request_id'];
                $intent=json_decode($job['decision_json'],true,16,JSON_THROW_ON_ERROR);
                $digest=$job['input_hash'];
                self::ensure(is_array($intent));
                $intent=self::restoreIntent($intent,$digest);
            }
            if ($action==='propose_rectification') {
                self::ensure($batch===null && $job && $job['phase']==='REVIEW' && in_array($row['state'],['0','1','M'],true) && $paid===$intent['paid'],
                    'Cal una revisió de baixa oberta.');
                $keys=['final_amount','mode','type','facts'];
                self::ensure(count($payload)===count($keys) && !array_diff($keys,array_keys($payload))
                    && is_string($payload['final_amount']) && preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$payload['final_amount'])
                    && in_array($payload['mode'],['DIFERENCIES','SUBSTITUCIO'],true)
                    && in_array($payload['type'],['R1','R3','R4'],true)
                    && is_string($payload['facts']) && mb_strlen(trim($payload['facts']))>=12 && mb_strlen($payload['facts'])<=4000,
                    'Completa les dades i el motiu fiscal de la proposta.');
                $reply=$clientForOperation()->manageEnrollmentCancellation($actor,$roles,
                    ['action'=>'propose_grouped_rectification','request_id'=>$job['request_id'],'id_insc'=>$id,
                     'preview_only'=>getenv('INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED')!=='1']+$payload);
                self::ensure(($reply['_http_status']??null)===200 && ($reply['ok']??null)===true
                    && ($reply['cancellation_request']??null)===$job['request_id']
                    && in_array($reply['state']??null,['PREVIEW_ONLY','PROPOSED'],true),
                    'No es pot validar la proposta fiscal. Revisa la baixa i la factura original.');
                return ['ok'=>true,'phase'=>'REVIEW','proposal_state'=>$reply['state'],
                    'number'=>$reply['num_visible_rectificada'],'total'=>$reply['totals']['total']??null];
            }
            $ticket=hash('sha256',$request.$digest.($job['source_hash']??$hash));
            $phase=$job['phase']??'PREPARING';
            $approved=false;
            if ($job && $action!=='prepare' && getenv('INTRA_CANCELLATION_2008_PAID')==='1'
                && ($paid>0 || $job['phase']==='REVIEW' || $recovery)) {
                $status=$clientForOperation()->manageEnrollmentCancellation($actor,$roles,
                    ['action'=>'status','request_id'=>$request,'id_insc'=>$id]);
                $case=$status['case']??[];
                if (($case['decision']['mode']??null)==='INTRA_2008') {
                    self::ensure(($status['_http_status']??null)===200 && ($status['ok']??false)===true && self::approved($case,$job,$intent)
                        && ($recovery || ($case['state']??null)==='ECONOMIC_FISCAL_APPLIED')
                        && $paid===$intent['paid'],
                        'La decisió o la reserva ha canviat. Cal conciliar-la abans de continuar.');
                    $approved=true;
                    if (!$recovery && $phase==='REVIEW') $phase='APPROVED';
                    $ticket=hash('sha256',$ticket.'|APPROVED');
                }
            }
            if ($action==='resume') {
                self::ensure($paid===$intent['paid']);
                // A lost preview response leaves WEB in PREPARING. Recover only a
                // persisted SIF preview for the same actor, enrollment and request.
                $individualPreview = $phase==='PREPARING' && $batch===null && $finalTicket===null
                    && isset($intent['notices'],$intent['mail']);
                if ($individualPreview && !isset($status)) {
                    $status=$clientForOperation()->manageEnrollmentCancellation($actor,$roles,
                        ['action'=>'status','request_id'=>$request,'id_insc'=>$id]);
                }
                if ($individualPreview) {
                    $availability=self::individualStatus($status,$request,$id);
                    if ($availability!=='present') {
                        return ['ok'=>true,'phase'=>'PREPARING','draft'=>self::publicDraft($intent),
                            'sif_status'=>$availability]+self::tracking($request,$intent);
                    }
                }
                if (($batch!==null && $phase==='PREPARING')
                    || ($individualPreview && ($status['case']['state']??null)==='DECISION_REQUIRED')) {
                    // Recover the existing preview, never re-execute an
                    // economic decision or turn an unknown response into READY.
                    $client=$clientForOperation();
                    if (!isset($status)) $status=$client->manageEnrollmentCancellation($actor,$roles,
                        ['action'=>'status','request_id'=>$request,'id_insc'=>$id]);
                    if ($batchGuard!==null) $batchGuard();
                    self::ensure(self::notices($db,$row)===$intent['notices'],
                        'Cal verificar l’abast de l’avís original.','CUR010_UC006_NOTICE_SCOPE_UNVERIFIED');
                    self::assertMailContext(self::mailContext($db,$row,$user,$intent['notices'],$batch),$intent['mail']??null,$batch!==null);
                    $unblocked=false;
                    if (self::automatic($row,$status['case']['snapshot']??[],$intent)) {
                        $links=new SifPaymentLinkAdminService($client);
                        if ($individualPreview) {
                            $payCheck=self::checkReviewLink(['issues'=>[]],$links,$user,$id,$idpag,true);
                            $unblocked=$payCheck['pay_clear']===true;
                        } else {
                            $unblocked=($links->previewOriginalCourseLink($user,$id,$idpag)['link_blocked']??null)===false;
                        }
                    }
                    $phase=self::recoveredPreparationPhase($status,$job,$row,$intent,$unblocked,$individualPreview);
                    if ($batchGuard!==null) $batchGuard();
                    self::phase($db,$request,$phase);
                }
                $response=['ok'=>true,'phase'=>$phase,'ticket'=>$ticket,'draft'=>self::publicDraft($intent)];
                // A saved phase is not live evidence that PAY is still clear.
                // Keep the journal intact, including any decision already applied.
                if ($batch===null && $finalTicket===null && in_array($phase,['READY','APPROVED'],true)) {
                    $response['pay_check']=$payCheck??self::checkReviewLink(['issues'=>[]],
                        new SifPaymentLinkAdminService($clientForOperation()),$user,$id,$idpag,true);
                    if ($response['pay_check']['pay_clear']!==true) unset($response['ticket']);
                }
                if ($phase==='REVIEW') {
                    // Show the last persisted review, even on a newly opened
                    // modal. Status is read-only: do not refresh its revision,
                    // reserve funds or imply that the evidence is current.
                    if (!isset($status)) $status=$clientForOperation()->manageEnrollmentCancellation($actor,$roles,
                        ['action'=>'status','request_id'=>$request,'id_insc'=>$id]);
                    $case=$status['case']??[];
                    if (($status['_http_status']??null)===200 && ($status['ok']??false)===true
                        && ($case['request_id']??null)===$request && ($case['enrollment_id']??null)===$id
                        && ($case['state']??null)==='DECISION_REQUIRED' && is_array($case['snapshot']??null)) {
                        $snapshot=$case['snapshot'];
                        $response['review']=self::review($row,$snapshot,$intent);
                        if($batch===null&&$finalTicket===null)$response['review']=self::withFiscalAuthority($response['review'],$case);
                        if (isset($payCheck)) {
                            $response['review']['issues']=array_merge($response['review']['issues'],$payCheck['issues']);
                            $response['review']+=$payCheck;
                        } elseif ($finalTicket===null) {
                            $response['review']=self::checkReviewLink($response['review'],
                                new SifPaymentLinkAdminService($clientForOperation()),$user,$id,$idpag,
                                self::automatic($row,$snapshot,$intent));
                        }
                        $response['invoices']=$snapshot['related_invoice_count']??null;
                        $response['prior_invoice']=$snapshot['invoice_before_payment_detected']??null;
                        $response['review_stored']=true;
                        if(($case['fiscal_intent_locked']??null)===true)$response['fiscal_intent_locked']=true;
                        // A prior release sent legacy FACTURA_RELACIONADA=0
                        // to REVIEW. Recover that original no-invoice intent
                        // only when the current SIF snapshot and PAY agree.
                        if ($batch!==null && self::automatic($row,$snapshot,$intent)
                            && ($response['review']['pay_clear']??false)===true
                            && !isset($case['decision']['mode'])) {
                            $batchGuard();
                            self::ensure(self::notices($db,$row)===$intent['notices'],
                                'Cal verificar l’abast de l’avís original.','CUR010_UC006_NOTICE_SCOPE_UNVERIFIED');
                            self::assertMailContext(self::mailContext($db,$row,$user,$intent['notices'],$batch),$intent['mail']??null,$batch!==null);
                            self::phase($db,$request,'READY');
                            $response['phase']='READY';
                            unset($response['review'],$response['review_stored']);
                        }
                    }
                }
                return $response + self::tracking($request,$intent);
            }
            $individualPrepare=$action==='prepare' && $batch===null && $finalTicket===null;
            try {
                $client=$clientForOperation();
                $links=new SifPaymentLinkAdminService($client);
            } catch (Throwable $failure) {
                if (!$individualPrepare) throw $failure;
                throw new IntranetCancellationPreviewFailure('transport',$failure);
            }
            $previewStage='academic';
            $workflow=new EnrollmentCancellationWorkflow(
                static function($a,$r,$p) use($client,$intent,$approved,$job,$row,$action,$request,$finalTicket,$id,$batchGuard,$individualPrepare,&$previewStage) {
                    if ($individualPrepare) $previewStage=$p['action'];
                    if ($batchGuard!==null) $batchGuard();
                    if ($p['action']==='communicate') $p['intra_2008']=$intent['notices'];
                    $reply=$p['action']==='communicate' && $finalTicket!==null
                        ?$client->finalDebtClaimCommand($a,$r,$id,'queue_final_cancellation',$finalTicket,null,$request)
                        :$client->manageEnrollmentCancellation($a,$r,$p);
                    if ($individualPrepare && $p['action']==='status'
                        && self::individualStatus($reply,$request,$id)==='unverified') {
                        throw new RuntimeException('Unverified cancellation status',(int)($reply['_http_status']??0));
                    }
                    if ($p['action']==='status') {
                        $case=$reply['case']??[];
                        if ($approved) {
                            self::ensure(self::approved($case,$job,$intent),
                                'La decisió del SIF ha canviat. Cal conciliar-la.');
                        } elseif ($action==='confirm' && in_array($case['state']??null,
                            ['ECONOMIC_FISCAL_APPLIED','ACADEMIC_REVIEW_REQUIRED','ACADEMIC_APPLIED',
                                'COMMUNICATION_QUEUED','COMPLETED'],true)) {
                            self::ensure(($reply['_http_status']??null)===200 && ($reply['ok']??false)===true
                                && self::zeroDecisionCurrent($case,$job,$row,$intent),
                                'La baixa sense pagament no coincideix amb la decisió aplicada al SIF.');
                        }
                    }
                    if (in_array($p['action'],['academic','communicate'],true) && ($reply['ok']??false)===true) {
                        self::ensure(($reply['request_id']??null)===$request,
                            'La confirmació acadèmica no correspon a aquesta baixa.');
                    }
                    return $reply;
                },
                function($i,$q,$a,$reason) use($intent,$id,$dni,$job,$links,$user,$idpag,$db,$request,$finalTicket,$batchGuard) {
                    if ($batchGuard!==null) $batchGuard();
                    return EnrollmentCancellationRuntime::academic()->complete($i,$q,$a,$reason,$intent['notes'],
                        static function(PDO $connection,array $source) use($id,$dni,$job,$idpag,$finalTicket,$batchGuard): void {
                            if ($batchGuard!==null) $batchGuard();
                            $locked=self::one($connection,self::SOURCE.' FOR UPDATE',[$id,$dni]);
                            if ($locked!==null) self::checkFinishedCourse($connection,$locked);
                            self::ensure($locked!==null && (string)$locked['IDPAG']===(string)$idpag
                                && ($batchGuard===null || (int)$locked['members']===1 || CourseCancellationCommercialOwner::historicalChange($connection,$locked,true))
                                && ($source['INSC CURS']==='X' || self::fingerprint($locked)===$job['source_hash']));
                            if ($finalTicket!==null) {
                                $academic=self::one($connection,'SELECT CERTIFICAT,ENTITAT FROM inscripcions WHERE ID=? FOR UPDATE',[$id]);
                                self::ensure(($academic['CERTIFICAT']??null)==='no aprovat' && array_key_exists('ENTITAT',$academic) && $academic['ENTITAT']===null,
                                    'El resultat acadèmic FINAL ha canviat.');
                            }
                        },
                        static function() use($db,$request,$links,$user,$id,$idpag,$batchGuard): void {
                            if ($batchGuard!==null) $batchGuard();
                            // Only after the WEB commit: the canonical WITHDRAWAL reason requires DATA_BAIXA.
                            // Persist recovery before contacting PAY. Always repeat the canonical block
                            // (same actor/reason/identity), even if preview already shows a block.
                            self::phase($db,$request,'BLOCKING_PAY');
                            $links->blockOriginalCourseLink($user,$id,$idpag,'WITHDRAWAL');
                            self::ensure(($links->previewOriginalCourseLink($user,$id,$idpag)['link_blocked']??null)===true,
                                'Revocació PAY no confirmada. Recupera la mateixa baixa.');
                            if ($batchGuard!==null) $batchGuard();
                        },$idpag,$finalTicket!==null);
                },
                fn($i)=>EnrollmentCancellationRuntime::academic()->assertEligible($i),
                $finalTicket!==null?'UC012_FINAL':'ADMIN_CANCELLATION'
            );
            $requests=[$id=>$request];
            if ($action==='prepare') {
                self::ensure(in_array($phase,['PREPARING','REVIEW','READY'],true),'Recupera la baixa iniciada.');
                try {
                    $preview=$workflow->handle('preview',$id,$actor,$roles,[],$requests);
                } catch (Throwable $failure) {
                    if (!$individualPrepare || $failure instanceof IntranetCancellationValidation) throw $failure;
                    throw new IntranetCancellationPreviewFailure($previewStage,$failure);
                }
                self::ensure(($preview['decision']['mode']??null)!=='INTRA_2008',
                    'El SIF ja té una decisió. Recupera la preparació per verificar-la.');
                $snapshot=$preview['snapshot']??[];
                self::ensure(($preview['request_id']??null)===$request && ($snapshot['enrollment_id']??null)===$id,
                    'La preparació PAY no correspon a la matrícula original.','CUR010_UC006_PREVIEW_BINDING_UNVERIFIED');
                $phase=self::automatic($row,$snapshot,$intent) && empty($preview['resume'])
                    && ($preview['state']??null)==='DECISION_REQUIRED' ? 'READY':'REVIEW';
                if ($batch===null && $finalTicket===null) {
                    $review=self::checkReviewLink(self::review($row,$snapshot,$intent),$links,$user,$id,$idpag,
                        self::automatic($row,$snapshot,$intent));
                    if ($phase==='READY' && ($review['pay_clear']??false)!==true) $phase='REVIEW';
                    if ($phase==='READY') $review=null;
                    elseif($review!==null)$review=self::withFiscalAuthority($review,$preview);
                } else {
                    if ($phase==='READY') {
                        $link=$links->previewOriginalCourseLink($user,$id,$idpag);
                        if (($link['link_blocked']??null)!==false) $phase='REVIEW';
                    }
                    $review=$phase==='REVIEW'?self::review($row,$snapshot,$intent):null;
                    if ($review!==null && isset($link) && ($link['link_blocked']??null)!==false) $review['issues'][]='PAY_LINK';
                }
                if ($finalTicket!==null) {
                    $binding=$client->finalDebtClaimCommand($actor,$roles,$id,'bind_final_cancellation',$finalTicket,null,$request);
                    self::ensure(($binding['_http_status']??null)===200 && ($binding['ok']??null)===true
                        && ($binding['status']??null)==='UC006_BOUND' && ($binding['source_id']??null)===(string)$id,
                        'No s’ha confirmat el vincle UC012. Recupera la preparació.');
                }
                if ($reconciled) {
                    // Keep the old draft until the owner has refreshed this exact case.
                    self::ensure(($preview['state']??null)==='DECISION_REQUIRED' && empty($preview['resume'])
                        && $phase==='REVIEW' && self::fingerprint(self::one($db,self::SOURCE,[$id,$dni])??[])===$hash,
                        'La revisió ha canviat. Torna a comprovar la matrícula.');
                    $update=$db->prepare("UPDATE ".self::TABLE." SET source_hash=?,input_hash=?,decision_json=?
                        WHERE enrollment_id=? AND request_id=? AND actor=? AND phase='REVIEW' AND source_hash=? AND input_hash=?");
                    $update->execute([$hash,$digest,json_encode($intent,JSON_THROW_ON_ERROR),$id,$request,$actor,
                        $job['source_hash'],$job['input_hash']]);
                    self::ensure($update->rowCount()===1,'La preparació ha canviat. Recupera-la abans de continuar.');
                    $ticket=hash('sha256',$request.$digest.$hash);
                } else {
                    self::phase($db,$request,$phase);
                }
                return ['ok'=>true,'phase'=>$phase,'ticket'=>$ticket,'draft'=>self::publicDraft($intent),'review'=>$review,'invoices'=>$snapshot['related_invoice_count']??null,
                    'prior_invoice'=>$snapshot['invoice_before_payment_detected']??null]
                    +($batch!==null&&$reconciled&&$phase==='REVIEW'?['review_stored'=>true]:[])
                    + self::tracking($request,$intent);
            }
            self::ensure($action==='confirm' && array_keys($payload)===['ticket'] && $payload['ticket']===$ticket
                && (($approved && ($phase==='APPROVED' || $recovery))
                    || (in_array($phase,['READY','BLOCKING_PAY','APPLYING','ACADEMIC','MOODLE_REVIEW'],true)
                        && $intent['choice']==='NO_PAYMENT' && $paid===0)));
            if ($finalTicket!==null) {
                // A paid FINAL can only continue after the existing UC006
                // independent, fully released KEEP approval. REVIEW/retention
                // under a protected debt do not make a future-course reserve.
                if ($intent['paid']>0) self::ensure($approved && $intent['choice']==='KEEP'
                    && ($case['decision']['fiscal_action']??null)==='RECTIFICATION_COMPLETED'
                    && !array_key_exists('obligation_disposition',$case['decision'])
                    && !array_key_exists('protected_cents',$case['decision'])
                    && ($case['result']['reservation_id']??null)===null,
                    'Cal l’aprovació de Gestió de tot l’import per a una futura edició.');

                if ($row['state']!=='X') {
                    $binding=$client->finalDebtClaimCommand($actor,$roles,$id,'check_final_cancellation',$finalTicket,null,$request);
                    self::ensure(($binding['_http_status']??null)===200 && ($binding['ok']??null)===true
                        && ($binding['status']??null)==='UC006_BOUND','La prova de reclamació FINAL ha canviat.');
                }
            }
            if ($recovery && $row['state']!=='X') {
                self::ensure(($links->previewOriginalCourseLink($user,$id,$idpag)['link_blocked']??null)===false);
            }
            if ($row['state']!=='X') self::ensure(self::notices($db,$row,$finalTicket!==null?$intent['notices']:null)===$intent['notices']);
            if (!$recovery) {
                $liveMail=self::mailContext($db,$row,$user,$intent['notices'],$batch);
                self::assertMailContext($liveMail,$intent['mail']??null,$batch!==null);
                if (!$approved) {
                    $preview=$workflow->handle('preview',$id,$actor,$roles,[],$requests);
                    self::ensure(($preview['request_id']??null)===$request
                        && in_array($preview['state']??null,['DECISION_REQUIRED','ECONOMIC_FISCAL_APPLIED'],true)
                        && self::automatic($row,$preview['snapshot']??[],$intent));
                }
                self::ensure(($links->previewOriginalCourseLink($user,$id,$idpag)['link_blocked']??null)===false,
                    'Cal verificar l’enllaç original de PAY abans de confirmar la baixa.');
                self::ensure(self::fingerprint(self::one($db,self::SOURCE,[$id,$dni])??[])===$hash);
                if (!$approved) {
                    self::phase($db,$request,'APPLYING');
                    $result=$workflow->handle('execute',$id,$actor,$roles,['decision'=>[
                        'economic_action'=>'NO_RETURN','economic_reason'=>'Sense pagament ni fons atribuïts',
                        'fiscal_action'=>'NO_FISCAL_EFFECT','administrative_reason'=>$intent['reason']
                    ]],$requests);
                    self::ensure(($result['can_apply_academic']??false)===true && ($result['request_id']??null)===$request
                        && ($result['state']??null)==='ECONOMIC_FISCAL_APPLIED');
                }
                self::phase($db,$request,'ACADEMIC');
            }
            if ($batchGuard!==null) $batchGuard();
            $reply=$workflow->handle('complete',$id,$actor,$roles,[
                'motiu'=>$intent['reason'],'suppress_student_notification'=>$intent['skip']
            ],$requests);
            $phase=match($reply['state']??null){
                'COMPLETED'=>'COMPLETE','ACADEMIC_REVIEW_REQUIRED'=>'MOODLE_REVIEW',
                default=>throw new RuntimeException('Revisa la resposta de baixa',503)
            };
            self::phase($db,$request,$phase);
            if ($phase==='COMPLETE') return self::completed($request,$intent);
            return ['ok'=>true,'phase'=>$phase] + self::tracking($request,$intent);
        } finally {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
    }
}

