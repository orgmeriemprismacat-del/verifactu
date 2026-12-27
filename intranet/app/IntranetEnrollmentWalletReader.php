<?php
declare(strict_types=1);

/** SIF owns all monetary amounts. This route verifies the selected WEB
 * anchor and the current FAC044 read grant; never computes availability. */
final class IntranetEnrollmentWalletReader
{
    private const METRICS=['original','returned','retained','available','committed','undecided'];

    private static function assertRefundAccess(Usuari $user):void
    {
        $seen=$_SESSION['dev_seen_at']??null;
        if (session_status()!==PHP_SESSION_ACTIVE||!is_int($seen)||$seen>time()||time()-$seen>1800)
            throw new RuntimeException('Sessió de devolucions no disponible.',403);
        require_once __DIR__.'/LegacyInvoiceReadAuthorization.php';
        LegacyInvoiceReadAuthorization::assertCanView($user,'/gestio/devolucions/');
    }

    public static function read(Usuari $user,int $id,string $dni):array
    {
        if (getenv('SIF_ENV')!=='development'||getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'||getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1')
            throw new RuntimeException('Consulta de disponibilitat SIF no habilitada.',503);
        self::assertRefundAccess($user);
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        require_once __DIR__.'/SifAuthenticatedActor.php';
        require_once __DIR__.'/PendingRefundInbox.php';
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        $roles=array_values(array_unique(array_merge($roles,['FAC044_READ'])));
        $response=PendingRefundInbox::dispatch($actor,$roles,
            ['action'=>'wallet_summary','enrollment_id'=>$id,'dni'=>$dni]);
        $result=self::project($response,$id);
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        return $result;
    }

    /** Reuse FAC044 direct intake, not a second reservation producer.
     * Only the selected, independently signed receipt request is accepted. */
    public static function intake(Usuari $user,int $id,string $dni,string $action,array $input):array
    {
        require_once __DIR__.'/IntranetStudentConsultationAccess.php';
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        require_once __DIR__.'/PendingRefundInbox.php';
        require_once __DIR__.'/SifAuthenticatedActor.php';
        IntranetStudentConsultationAccess::requireEditPermission($user);
        self::assertRefundAccess($user);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        if (getenv('SIF_ENV')!=='development'||getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV')!=='1'||!PendingRefundInbox::writable($actor,$roles))
            throw new RuntimeException('Incorporació de peticions acreditades no disponible.',403);
        $grants=array_values(array_unique(array_merge($roles,['FAC044_READ','FAC044_WRITE'])));
        $uuid=static fn(mixed $v):bool=>is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;
        $cmd=['selected'=>['id'=>$id,'dni'=>$dni]];
        if ($action==='wallet_intake_list') {
            if (count($input)!==3||!is_string($input['after']??null)||($input['after']!==''&&!$uuid($input['after'])))
                throw new RuntimeException('Consulta de peticions invàlida.',422);
            $cmd+=['action'=>'list_direct_requests','after'=>$input['after']];
        } else {
            $confirm=$action==='wallet_intake_confirm';
            if (!in_array($action,['wallet_intake_preview','wallet_intake_confirm'],true)
                ||count($input)!==($confirm?4:3)||!$uuid($input['request_id']??null)
                ||($confirm&&(!is_string($input['review_token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['review_token']))))
                throw new RuntimeException('Petició invàlida.',422);
            $cmd+=['action'=>$confirm?'create_direct_request':'preview_direct_request','request_id'=>$input['request_id'],'name'=>$actor];
            if ($confirm) $cmd['review_token']=$input['review_token'];
        }
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        $result=PendingRefundInbox::dispatch($actor,$grants,$cmd);
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        // No transport metadata or private proof may escape to the modal.
        return array_intersect_key($result,array_flip(['ok','requests','next_cursor','status','preview','review_token','case_id']))+['id'=>$id];
    }

    /** Free transfer uses a selected signed request, not a case or typed
     * amount. The SIF owner revalidates both enrollments and their payer. */
    public static function transfer(Usuari $user,int $id,string $dni,int $counterpart,string $action,array $input):array
    {
        require_once __DIR__.'/IntranetStudentConsultationAccess.php';
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        require_once __DIR__.'/PendingRefundInbox.php';
        require_once __DIR__.'/SifAuthenticatedActor.php';
        IntranetStudentConsultationAccess::requireEditPermission($user);
        self::assertRefundAccess($user);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        if (getenv('SIF_ENV')!=='development'||getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'||getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1'
            ||!PendingRefundInbox::writable($actor,$roles))
            throw new RuntimeException('Traspàs acreditat no disponible.',403);
        if ($id===$counterpart||!in_array($input['direction']??null,['OUT','IN'],true)
            ||!is_string($input['request_id']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$input['request_id'])
            ||($action==='wallet_transfer_draft'&&(!is_int($input['amount_cents']??null)||$input['amount_cents']<=0||$input['amount_cents']>999999999999))
            ||($action==='wallet_transfer_confirm'&&(!is_string($input['review_token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['review_token']))))
            throw new RuntimeException('Traspàs invàlid.',422);
        foreach ([$id,$counterpart] as $n) IntranetEnrollmentEconomicHistory::assertEnrollment($n,$dni);
        $cmd=['action'=>match($action){'wallet_transfer_preview'=>'preview_wallet_transfer',
            'wallet_transfer_confirm'=>'confirm_wallet_transfer','wallet_transfer_recover'=>'recover_wallet_transfer','wallet_transfer_draft'=>'draft_wallet_transfer',
            default=>throw new RuntimeException('Traspàs invàlid.',422)},
            'selected'=>['id'=>$id,'dni'=>$dni],'counterpart'=>$counterpart,'direction'=>$input['direction'],'request_id'=>$input['request_id']];
        if ($action==='wallet_transfer_confirm') $cmd['review_token']=$input['review_token'];
        if ($action==='wallet_transfer_draft') $cmd['amount_cents']=$input['amount_cents'];
        $result=PendingRefundInbox::dispatch($actor,array_values(array_unique(array_merge($roles,['FAC044_READ','FAC044_WRITE']))),$cmd);
        foreach ([$id,$counterpart] as $n) IntranetEnrollmentEconomicHistory::assertEnrollment($n,$dni);
        if (($result['ok']??null)!==true||($result['request_id']??null)!==$input['request_id']
            ||!in_array($result['status']??null,['READY_FOR_REVIEW','FISCAL_REVIEW','FISCAL_READY','FISCAL_PENDING','PROJECTION_PENDING','ACKNOWLEDGED','UNSIGNED_REQUEST'],true))
            throw new RuntimeException('Traspàs no acreditat.',409);
        $out=['ok'=>true,'id'=>$id,'request_id'=>$result['request_id'],'status'=>$result['status']];
        if ($result['status']==='UNSIGNED_REQUEST') {
            $draft=$result['draft']??null;
            if ($action!=='wallet_transfer_draft'||!is_array($draft)||!in_array($draft['schema']??null,['FAC044_FREE_SCOPED_REQUEST_V1','FAC044_FREE_FISCAL_REQUEST_V2'],true)
                ||($draft['executable']??null)!==false||($draft['request_id']??null)!==$input['request_id']
                ||($draft['actor_id']??null)!==$actor||($draft['amount_cents']??null)!==$input['amount_cents']
                ||($draft['origin']??null)!==($input['direction']==='OUT'?$id:$counterpart)
                ||($draft['destination']??null)!==($input['direction']==='OUT'?$counterpart:$id)
                ||!is_string($draft['scope_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$draft['scope_sha256']))
                throw new RuntimeException('Proposta no acreditada.',409);
            // Strictly project invoice and lot UUIDs and cents; no raw provider proof.
            $safe=array_intersect_key($draft,array_flip(['schema','request_id','actor_id','origin','destination','scope_sha256','parts',
                'source_invoices_by_lot','destination_candidates_cents','amount_cents','executable']));
            $uuid=static fn($v)=>is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v);
            foreach (['parts','source_invoices_by_lot','destination_candidates_cents'] as $key) {
                if (!is_array($safe[$key]??null)||($safe[$key]===[]&&($key!=='destination_candidates_cents'||$safe['schema']!=='FAC044_FREE_FISCAL_REQUEST_V2'))||count($safe[$key])>100)
                    throw new RuntimeException('Proposta no acreditada.',409);
                foreach ($safe[$key] as $k=>$v)
                    if (!$uuid($k)||($key==='source_invoices_by_lot'?!$uuid($v):(!is_int($v)||$v<=0||$v>999999999999)))
                        throw new RuntimeException('Proposta no acreditada.',409);
            }
            if (array_sum($safe['parts'])!==$safe['amount_cents']
                ||array_diff_key($safe['parts'],$safe['source_invoices_by_lot'])!==[]||array_diff_key($safe['source_invoices_by_lot'],$safe['parts'])!==[])
                throw new RuntimeException('Proposta no acreditada.',409);
            $out['draft']=$safe;
        }
        if (in_array($result['status'],['READY_FOR_REVIEW','FISCAL_REVIEW'],true)) {
            if ($action!=='wallet_transfer_preview'||!is_string($result['review_token']??null)
                ||!preg_match('/^[a-f0-9]{64}$/D',$result['review_token'])||!is_array($result['preview']??null))
                throw new RuntimeException('Proposta no acreditada.',409);
            $preview=[];
            foreach (['cents','retained_cents','target_after_cents','invoice_count','lot_count'] as $field) {
                $n=$result['preview'][$field]??null;
                if (!is_int($n)||$n<0||$n>999999999999) throw new RuntimeException('Proposta no acreditada.',409);
                $preview[$field]=$n;
            }
            $out+=['preview'=>$preview,'review_token'=>$result['review_token']];
        }
        return $out;
    }

    /** Identical signed route and enrollment ACL as a monetary transfer,
     * but no amount, payer, invoice or cash operation is accepted. */
    public static function giftRight(Usuari $user,int $id,string $dni,int $counterpart,string $action,array $input):array
    {
        require_once __DIR__.'/IntranetStudentConsultationAccess.php';
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        require_once __DIR__.'/PendingRefundInbox.php';
        require_once __DIR__.'/SifAuthenticatedActor.php';
        IntranetStudentConsultationAccess::requireEditPermission($user);
        self::assertRefundAccess($user);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        if(getenv('SIF_ENV')!=='development'||getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'||getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1'
            ||!PendingRefundInbox::writable($actor,$roles))
            throw new RuntimeException('Traspàs de dret REGAL no disponible.',403);
        if($id===$counterpart||!is_string($input['request_id']??null)
            ||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$input['request_id'])
            ||($action==='gift_right_confirm'&&(!is_string($input['review_token']??null)
                ||!preg_match('/^[a-f0-9]{64}$/D',$input['review_token']))))
            throw new RuntimeException('Traspàs de dret invàlid.',422);
        foreach([$id,$counterpart] as $n)IntranetEnrollmentEconomicHistory::assertEnrollment($n,$dni);
        $cmd=['action'=>match($action){
            'gift_right_draft'=>'draft_gift_right_transfer','gift_right_preview'=>'preview_gift_right_transfer',
            'gift_right_confirm'=>'confirm_gift_right_transfer','gift_right_recover'=>'recover_gift_right_transfer',
            default=>throw new RuntimeException('Traspàs de dret invàlid.',422)},
            'selected'=>['id'=>$id,'dni'=>$dni],'counterpart'=>$counterpart,'request_id'=>$input['request_id']];
        if($action==='gift_right_confirm')$cmd['review_token']=$input['review_token'];
        $r=PendingRefundInbox::dispatch($actor,array_values(array_unique(array_merge($roles,['FAC044_READ','FAC044_WRITE']))),$cmd);
        foreach([$id,$counterpart] as $n)IntranetEnrollmentEconomicHistory::assertEnrollment($n,$dni);
        if(($r['ok']??null)!==true||($r['request_id']??null)!==$input['request_id']
            ||($r['monetary_effect']??null)!==false||($r['fiscal_effect']??null)!==false
            ||!is_string($r['scope_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['scope_hash'])
            ||!in_array($r['status']??null,['DRAFT','READY','ACKNOWLEDGED'],true))
            throw new RuntimeException('Traspàs de dret no acreditat.',409);
        $out=['ok'=>true,'id'=>$id,'request_id'=>$r['request_id'],'status'=>$r['status'],'scope_hash'=>$r['scope_hash']];
        if($r['status']==='DRAFT'){
            if($action!=='gift_right_draft')throw new RuntimeException('Resposta no acreditada.',409);
            $out['draft']=['schema'=>'FAC044_GIFT_RIGHT_APPROVAL_V1','request'=>$r['request_id'],
                'actor'=>$actor,'scope_hash'=>$r['scope_hash'],'action'=>'ACADEMIC_RIGHT_ONLY'];
        }
        if($r['status']==='READY'){
            if($action!=='gift_right_preview'||!is_string($r['review_token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['review_token']))
                throw new RuntimeException('Resposta no acreditada.',409);
            $out['review_token']=$r['review_token'];
        }
        return $out;
    }

    public static function giftCourseChange(Usuari $user,int $id,string $dni,string $action,array $input):array
    {
        require_once __DIR__.'/IntranetStudentConsultationAccess.php';
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        require_once __DIR__.'/PendingRefundInbox.php';
        require_once __DIR__.'/SifAuthenticatedActor.php';
        IntranetStudentConsultationAccess::requireEditPermission($user);
        self::assertRefundAccess($user);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        if(getenv('SIF_ENV')!=='development'||getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'||getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1'
            ||!PendingRefundInbox::writable($actor,$roles))
            throw new RuntimeException('Traspàs de dret REGAL no disponible.',403);
        if(!is_string($input['year']??null)||!preg_match('/^20[0-9]{2}$/D',$input['year'])
            ||!is_string($input['month']??null)||!preg_match('/^(0[1-9]|1[0-2])$/D',$input['month'])
            ||!is_string($input['course']??null)||!preg_match('/^[A-Z0-9]{1,24}$/D',$input['course'])
            ||!is_string($input['request_id']??null)
            ||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$input['request_id'])
            ||($action==='gift_course_confirm'&&(!is_string($input['review_token']??null)
                ||!preg_match('/^[a-f0-9]{64}$/D',$input['review_token']))))
            throw new RuntimeException('Traspàs de dret invàlid.',422);
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        $cmd=['action'=>match($action){
            'gift_course_draft'=>'draft_gift_course_change','gift_course_preview'=>'preview_gift_course_change',
            'gift_course_confirm'=>'confirm_gift_course_change','gift_course_recover'=>'recover_gift_course_change',
            default=>throw new RuntimeException('Traspàs de dret invàlid.',422)},
            'selected'=>['id'=>$id,'dni'=>$dni],'edition'=>[$input['year'],$input['month'],$input['course']],'request_id'=>$input['request_id']];
        if($action==='gift_course_confirm')$cmd['review_token']=$input['review_token'];
        require_once __DIR__.'/IntranetGiftCourseChangeMoodle.php';
        if($action!=='gift_course_recover')$cmd['academic_plan']=IntranetGiftCourseChangeMoodle::plan($id,$dni);
        $grants=array_values(array_unique(array_merge($roles,['FAC044_READ','FAC044_WRITE'])));
        $r=PendingRefundInbox::dispatch($actor,$grants,$cmd);
        if(($r['ok']??null)===true&&($r['status']??null)==='MOODLE_PENDING'){
            if(!in_array($action,['gift_course_confirm','gift_course_recover'],true))
                throw new RuntimeException('Resposta Moodle no autoritzada.',409);
            IntranetGiftCourseChangeMoodle::finish($id,$dni,$actor,$input['request_id'],$r);
            unset($cmd['academic_plan'],$cmd['review_token']);
            $cmd['action']='recover_gift_course_change';
            $r=PendingRefundInbox::dispatch($actor,$grants,$cmd);
        }
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        if(($r['ok']??null)!==true||($r['request_id']??null)!==$input['request_id']
            ||($r['monetary_effect']??null)!==false||($r['fiscal_effect']??null)!==false
            ||!is_string($r['scope_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['scope_hash'])
            ||!in_array($r['status']??null,['DRAFT','READY','ACKNOWLEDGED'],true))
            throw new RuntimeException('Traspàs de dret no acreditat.',409);
        $out=['ok'=>true,'id'=>$id,'request_id'=>$r['request_id'],'status'=>$r['status'],'scope_hash'=>$r['scope_hash']];
        if($r['status']==='DRAFT'){
            if($action!=='gift_course_draft')throw new RuntimeException('Resposta no acreditada.',409);
            $out['draft']=['schema'=>'FAC044_GIFT_RIGHT_APPROVAL_V1','request'=>$r['request_id'],
                'actor'=>$actor,'scope_hash'=>$r['scope_hash'],'action'=>'ACADEMIC_RIGHT_ONLY'];
        }
        if($r['status']==='READY'){
            if($action!=='gift_course_preview'||!is_string($r['review_token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['review_token']))
                throw new RuntimeException('Resposta no acreditada.',409);
            $out['review_token']=$r['review_token'];
        }
        if($r['status']==='ACKNOWLEDGED'){
            if(!is_int($r['destination']??null)||$r['destination']<1||$r['destination']===$id)throw new RuntimeException('Destí no acreditat.',409);
            IntranetEnrollmentEconomicHistory::assertEnrollment($r['destination'],$dni);
            $out['destination']=$r['destination'];
        }
        return $out;
    }

    public static function project(array $response,int $id):array
    {
        if (($response['ok']??null)!==true||($response['id']??null)!==$id
            ||($response['coverage']??null)!=='SELECTED_ENROLLMENT_WALLET'||($response['read_only']??null)!==true
            ||!in_array($response['status']??null,['CALCULATED','REVIEW','GIFT_ENTITLEMENT'],true)
            ||!is_array($response['metrics']??null)||count($response['metrics'])!==count(self::METRICS))
            throw new UnexpectedValueException('Invalid SIF wallet scope');
        $metrics=[];
        foreach (self::METRICS as $key) {
            if (!array_key_exists($key,$response['metrics'])) throw new UnexpectedValueException('Incomplete SIF wallet');
            $value=$response['metrics'][$key];
            if ($value!==null&&($response['status']!=='CALCULATED'||!is_int($value)||$value<0||$value>999999999999))
                throw new UnexpectedValueException('Invalid SIF wallet amount');
            $metrics[$key]=$value;
        }
        return ['ok'=>true,'id'=>$id,'coverage'=>'SELECTED_ENROLLMENT_WALLET','status'=>$response['status'],
            'read_only'=>true,'metrics'=>$metrics];
    }
}
