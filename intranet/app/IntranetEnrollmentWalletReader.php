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

    public static function read(Usuari $user,int $id,string $dni,?callable $checkpoint=null):array
    {
        if ($checkpoint!==null) $checkpoint('WALLET_SUMMARY_GATE');
        if (getenv('SIF_ENV')!=='development'||getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'||getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1')
            throw new RuntimeException('Consulta de disponibilitat SIF no habilitada.',503);
        if ($checkpoint!==null) $checkpoint('WALLET_SUMMARY_INTRANET_ACL');
        try {
            self::assertRefundAccess($user);
        } catch (RuntimeException $error) {
            if ($error->getCode()===403) error_log('INTRA_STUDENT_WALLET_READ_DENIED stage=INTRANET_ACL');
            throw $error;
        }
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        require_once __DIR__.'/SifAuthenticatedActor.php';
        require_once __DIR__.'/PendingRefundInbox.php';
        if ($checkpoint!==null) $checkpoint('WALLET_SUMMARY_WEB_ANCHOR');
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        $roles=array_values(array_unique(array_merge($roles,['FAC044_READ'])));
        if ($checkpoint!==null) $checkpoint('WALLET_SUMMARY_PAY_READ');
        try {
            $response=PendingRefundInbox::dispatch($actor,$roles,
                ['action'=>'wallet_summary','enrollment_id'=>$id,'dni'=>$dni]);
        } catch (RuntimeException $error) {
            if ($error->getCode()===403) error_log('INTRA_STUDENT_WALLET_READ_DENIED stage=PAY_ACL');
            throw $error;
        }
        if ($checkpoint!==null) $checkpoint('WALLET_SUMMARY_PROJECTION');
        $result=self::project($response,$id);
        if ($checkpoint!==null) $checkpoint('WALLET_SUMMARY_WEB_REVALIDATION');
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        return $result;
    }

    /** Open only a FAC044 decision case. No refund authorization or payout. */
    public static function operatorRequest(Usuari $user,int $id,string $dni,array $input,bool $confirm):array
    {
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        require_once __DIR__.'/PendingRefundInbox.php';
        require_once __DIR__.'/IntranetDevAccess.php';
        IntranetStudentConsultationAccess::requireEditPermission($user);
        self::assertRefundAccess($user);
        IntranetPaymentLinkAuthorization::assertSameOrigin();
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        $stage='';$code=503;
        $identity=IntranetDevAccess::prepareBrowserSession($stage,$code);
        if (($identity['username']??null)!==$actor || getenv('SIF_ENV')!=='development'
            ||getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'||!PendingRefundInbox::writable($actor,$roles))
            throw new RuntimeException('Accés no autoritzat.',403);
        $cmd=self::operatorCommand($id,$identity['operator_name'],$input,$confirm);
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        $result=PendingRefundInbox::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),$cmd);
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        $status=$result['status']??null;
        $out=['ok'=>true,'id'=>$id,'status'=>$status];
        if (($result['ok']??null)===true) {
            if (!$confirm && $status==='READY_FOR_REVIEW' && ($result['cents']??null)===$cmd['cents']
                && is_string($result['review_token']??null) && preg_match('/^[a-f0-9]{64}$/D',$result['review_token']))
                return $out+['cents'=>$cmd['cents'],'review_token'=>$result['review_token']];
            if (($status==='REVIEW_EXISTING'||($confirm&&$status==='INCORPORATED'))
                &&is_string($result['case_id']??null)
                &&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$result['case_id']))
                return $out+['case_id'=>$result['case_id']];
        }
        if (($result['_http_status']??null)===409 && in_array($result['error_code']??null,[
            'FAC044_OPERATOR_RECEIPT_NOT_FOUND','FAC044_OPERATOR_RECEIPT_SCOPE','FAC044_OPERATOR_BALANCE_REVIEW',
            'FAC044_OPERATOR_AMOUNT_UNAVAILABLE','FAC044_OPERATOR_PREVIEW_CHANGED','FAC044_OPERATOR_FENCE_UNAVAILABLE',
            'FAC044_OPERATOR_REVIEW'],true))
            return ['ok'=>false,'error_code'=>$result['error_code']];
        throw new RuntimeException('Revisa el cobrament original.',409);
    }

    public static function operatorCommand(int $id,string $name,array $input,bool $confirm):array
    {
        $ref=static fn($v)=>is_string($v)&&trim($v)!==''&&trim($v)===$v&&strlen($v)<=128&&!preg_match('/[[:cntrl:]]/',$v);
        $duplicate=$input['duplicate_of']??null;
        if ($id<=0||$id>2147483647||trim($name)===''||mb_strlen($name)>200
            ||!$ref($input['payment']??null)||!in_array($input['kind']??null,['DUPLICATE','EXCESS','PRICE_REDUCTION'],true)
            ||($input['kind']==='DUPLICATE'?!$ref($duplicate)||$duplicate===$input['payment']:$duplicate!==null)
            ||!in_array($input['intent']??null,['REFUND','REVIEW'],true)
            ||!is_int($input['cents']??null)||$input['cents']<1||$input['cents']>2147483647
            ||!is_string($input['reason']??null)||trim($input['reason'])===''||mb_strlen($input['reason'])>450
            ||($confirm&&(!is_string($input['review_token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['review_token']))))
            throw new RuntimeException('Petició de reserva invàlida.',422);
        $cmd=['action'=>$confirm?'create_operator_request':'preview_operator_request','name'=>$name,
            'intent'=>$input['intent']==='REFUND'?'RETURN_REQUESTED':'DECIDE_LATER',
            'enrollment_id'=>$id,'payment'=>$input['payment'],'kind'=>$input['kind'],'duplicate_of'=>$duplicate,
            'cents'=>$input['cents'],'reason'=>($input['intent']==='REFUND'?'Sol·licitud de devolució · ':'Decisió ajornada · ').trim($input['reason'])];
        if ($confirm) $cmd['review_token']=$input['review_token'];
        return $cmd;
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

    /**
     * A confirmed SIF transfer has already committed. Complete its WEB projection
     * once, only for this reference. Never replay a money or fiscal command.
     */
    public static function projectConfirmedTransfer(array $cmd,array $receipt,callable $recover):array
    {
        $action=match($cmd['action']??null){
            'confirm_wallet_transfer'=>'recover_wallet_transfer',
            'confirm_wallet_multi_origin'=>'recover_wallet_multi_origin',
            default=>null,
        };
        if ($action===null || ($receipt['ok']??null)!==true || ($receipt['status']??null)!=='PROJECTION_PENDING'
            || !is_string($cmd['request_id']??null) || ($receipt['request_id']??null)!==$cmd['request_id'])
            return $receipt;
        $query=['action'=>$action,'selected'=>$cmd['selected'],'request_id'=>$cmd['request_id']];
        if ($action==='recover_wallet_transfer') {
            $query+=['counterpart'=>$cmd['counterpart'],'direction'=>$cmd['direction']];
        } else {
            $query['origins']=$cmd['origins'];
        }
        try {
            $reply=$recover($query);
            if (($reply['ok']??null)===true && ($reply['request_id']??null)===$cmd['request_id']
                && ($reply['status']??null)==='ACKNOWLEDGED') {
                $receipt['status']='ACKNOWLEDGED';
                if($action==='recover_wallet_transfer'&&($reply['combined_review']??false)===true)
                    $receipt['combined_review']=true;
                if($action==='recover_wallet_transfer'&&isset($reply['combined_usoc']))
                    $receipt['combined_usoc']=$reply['combined_usoc'];
            }
        } catch (RuntimeException $error) {
            // The original commit remains authoritative even if WEB is unreachable.
            error_log('INTRA_WALLET_PROJECTION_UNCONFIRMED action='.$action.' code='.(int)$error->getCode());
        }
        return $receipt;
    }

    private static function usocReceipts(mixed $parts):array
    {
        if(!is_array($parts)||!$parts||count($parts)>100)throw new RuntimeException('Falten cobraments USOC.',409);
        foreach($parts as $uuid=>$value){
            if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)
                ||!is_int($value)||$value<=0||$value>999999999999)
                throw new RuntimeException('Cobrament USOC invàlid.',409);
        }
        ksort($parts,SORT_STRING);
        return $parts;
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
            ||(($action==='wallet_transfer_draft'||($action==='wallet_transfer_confirm'&&array_key_exists('amount_cents',$input)))&&(!is_int($input['amount_cents']??null)||$input['amount_cents']<=0||$input['amount_cents']>999999999999))
            ||($action==='wallet_transfer_confirm'&&(!is_string($input['review_token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['review_token']))))
            throw new RuntimeException('Traspàs invàlid.',422);
        foreach ([$id,$counterpart] as $n) IntranetEnrollmentEconomicHistory::assertEnrollment($n,$dni);
        $cmd=['action'=>match($action){'wallet_transfer_preview'=>'preview_wallet_transfer',
            'wallet_transfer_confirm'=>'confirm_wallet_transfer','wallet_transfer_recover'=>'recover_wallet_transfer','wallet_transfer_draft'=>'draft_wallet_transfer',
            default=>throw new RuntimeException('Traspàs invàlid.',422)},
            'selected'=>['id'=>$id,'dni'=>$dni],'counterpart'=>$counterpart,'direction'=>$input['direction'],'request_id'=>$input['request_id']];
        if(array_key_exists('usoc_funding',$input)){
            if(!in_array($action,['wallet_transfer_preview','wallet_transfer_confirm'],true)
                ||$input['direction']!=='IN'||array_key_exists('amount_cents',$input))
                throw new RuntimeException('Repartiment USOC no aplicable.',422);
            $cmd['usoc_funding']=self::usocReceipts($input['usoc_funding']);
        }
        if ($action==='wallet_transfer_confirm') {
            if(!is_string($input['reason']??null)||!preg_match('/^[^\x00-\x1f\x7f]{1,130}$/uD',trim($input['reason'])))
                throw new RuntimeException('Motiu o acord invàlid.',422);
            $cmd['review_token']=$input['review_token'];
            $cmd['reason']=trim($input['reason']);
        }
        if ($action==='wallet_transfer_draft'||($action==='wallet_transfer_confirm'&&isset($input['amount_cents']))) $cmd['amount_cents']=$input['amount_cents'];
        $grants=array_values(array_unique(array_merge($roles,['FAC044_READ','FAC044_WRITE'])));
        $result=PendingRefundInbox::dispatch($actor,$grants,$cmd);
        foreach ([$id,$counterpart] as $n) IntranetEnrollmentEconomicHistory::assertEnrollment($n,$dni);
        if (($result['ok']??null)!==true||($result['request_id']??null)!==$input['request_id']
            ||!in_array($result['status']??null,['READY_FOR_REVIEW','FISCAL_REVIEW','FISCAL_READY','FISCAL_PENDING','PROJECTION_PENDING','ACKNOWLEDGED','UNSIGNED_REQUEST'],true))
            throw new RuntimeException('Traspàs no acreditat.',409);
        if ($result['status']==='PROJECTION_PENDING' && $action==='wallet_transfer_confirm') {
            $result=self::projectConfirmedTransfer($cmd,$result,
                static fn(array $query):array=>PendingRefundInbox::dispatch($actor,$grants,$query));
            foreach ([$id,$counterpart] as $n) IntranetEnrollmentEconomicHistory::assertEnrollment($n,$dni);
        }
        $out=['ok'=>true,'id'=>$id,'request_id'=>$result['request_id'],'status'=>$result['status']];
        if(isset($result['usoc_choices'])&&$result['status']==='READY_FOR_REVIEW'&&$input['direction']==='IN'){
            $choices=$result['usoc_choices'];
            $available=self::usocReceipts($choices['available']??null);
            $limit=$choices['limit']??null;
            if(!is_int($limit)||$limit<=0||$limit>array_sum($available)||$limit>999999999999)
                throw new RuntimeException('Límit USOC invàlid.',409);
            $out['usoc_choices']=compact('available','limit');
        }
        if(($result['combined_review']??false)===true&&$result['status']==='ACKNOWLEDGED')$out['combined_review']=true;
        if(isset($result['combined_usoc'])&&$input['direction']==='IN'&&in_array($result['status'],['READY_FOR_REVIEW','ACKNOWLEDGED'],true)){
            $plan=$result['combined_usoc'];
            $preview=$result['status']==='READY_FOR_REVIEW';
            $keys=['key','student_cents','entity_cents','invoice_cents','remaining_cents','nif'];
            if($preview)$keys[]='token';
            if(!is_array($plan)||array_diff($keys,array_keys($plan))||!is_string($plan['nif'])||trim($plan['nif'])===''||strlen($plan['nif'])>32)
                throw new RuntimeException('Proposta conjunta incompleta.',409);
            foreach($preview?['key','token']:['key'] as $k)
                if(!is_string($plan[$k])||!preg_match('/^[a-f0-9]{64}$/D',$plan[$k]))throw new RuntimeException('Referència conjunta invàlida.',409);
            foreach(['student_cents','entity_cents','invoice_cents','remaining_cents'] as $k)
                if(!is_int($plan[$k])||$plan[$k]<($k==='remaining_cents'?0:1)||$plan[$k]>999999999999)
                    throw new RuntimeException('Import conjunt invàlid.',409);
            if($plan['entity_cents']>$plan['invoice_cents']||($preview&&$plan['student_cents']!==($result['preview']['cents']??null)))
                throw new RuntimeException('Imports de la proposta incoherents.',409);
            if(isset($plan['funding'])){
                $plan['funding']=self::usocReceipts($plan['funding']);
                if(array_sum($plan['funding'])!==$plan['entity_cents']||($preview&&$plan['funding']!==($cmd['usoc_funding']??null)))
                    throw new RuntimeException('El repartiment USOC ha canviat.',409);
                $keys[]='funding';
            }
            if(!$preview){
                if(!in_array($plan['phase']??null,['INVOICE_PENDING','TRANSFER_PENDING','APPLIED'],true))
                    throw new RuntimeException('Fase del traspàs no acreditada.',409);
                $keys[]='phase';
                if($plan['phase']==='APPLIED'){
                    if(!is_string($plan['payment']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$plan['payment']))
                        throw new RuntimeException('Falta el justificant del traspàs.',409);
                    $keys[]='payment';
                }
            }
            $out['combined_usoc']=array_intersect_key($plan,array_flip($keys));
        }
        if(isset($cmd['usoc_funding'])&&$result['status']==='READY_FOR_REVIEW'&&!isset($out['combined_usoc']['funding']))
            throw new RuntimeException('Repartiment USOC no acreditat.',409);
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
            if(array_key_exists('first_usoc_student',$draft)){
                $quota=$draft['first_usoc_student'];
                $quota=self::transferQuota($quota,$safe['amount_cents'],$safe['schema']);
                $safe['first_usoc_student']=$quota;
            }
            $out['draft']=$safe;
        }
        if (in_array($result['status'],['READY_FOR_REVIEW','FISCAL_REVIEW'],true)) {
            if (($action!=='wallet_transfer_preview'&&!($action==='wallet_transfer_draft'&&$result['status']==='READY_FOR_REVIEW'))||!is_string($result['review_token']??null)
                ||!preg_match('/^[a-f0-9]{64}$/D',$result['review_token'])||!is_array($result['preview']??null))
                throw new RuntimeException('Proposta no acreditada.',409);
            $preview=[];
            foreach (['cents','retained_cents','target_after_cents','invoice_count','lot_count'] as $field) {
                $n=$result['preview'][$field]??null;
                if (!is_int($n)||$n<0||$n>999999999999) throw new RuntimeException('Proposta no acreditada.',409);
                $preview[$field]=$n;
            }
            if ($action==='wallet_transfer_draft' && $preview['cents']!==$input['amount_cents'])
                throw new RuntimeException('L’import de la proposta ha canviat.',409);
            $out+=['preview'=>$preview,'review_token'=>$result['review_token']];
        }
        return $out;
    }

    public static function pendingUsoc(mixed $rows,int $id,array $posted):array
    {
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>1)
            throw new RuntimeException('Historial USOC inconsistent.',409);
        $items=[];
        foreach($rows as $item){
            $from=$item['origin']??null;$ref=$item['request_id']??null;
            if(!is_int($from)||$from<1||$from>2147483647||$from===$id||($item['destination']??null)!==$id
                ||!is_string($ref)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$ref)||isset($posted[$ref])
                ||!in_array($item['phase']??null,['PROJECTION_PENDING','INVOICE_PENDING','TRANSFER_PENDING'],true))
                throw new RuntimeException('Referència pendent no acreditada.',409);
            foreach(['student_cents','entity_cents'] as $k)
                if(!is_int($item[$k]??null)||$item[$k]<1||$item[$k]>999999999999)
                    throw new RuntimeException('Import pendent invàlid.',409);
            $items[]=array_intersect_key($item,array_flip(['origin','destination','request_id','student_cents','entity_cents','phase']));
        }
        return $items;
    }

    /** The signed FAC044 route delegates to the original USOC student bank
     * installment or entity issuer with native roles and mail choice. */
    public static function usocEntityInvoice(Usuari $user,int $id,string $dni,string $action,array $input):array
    {
        require_once __DIR__.'/IntranetStudentConsultationAccess.php';
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        require_once __DIR__.'/PendingRefundInbox.php';
        require_once __DIR__.'/SifAuthenticatedActor.php';
        IntranetStudentConsultationAccess::requireEditPermission($user);self::assertRefundAccess($user);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        if(getenv('SIF_ENV')!=='development'||getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'||getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1'
            ||!PendingRefundInbox::writable($actor,$roles))throw new RuntimeException('Factura USOC no disponible.',403);
        if($action==='usoc_entity_transfer_history'){
            IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
            $r=PendingRefundInbox::dispatch($actor,array_values(array_unique(array_merge($roles,['FAC044_READ','FAC044_WRITE']))),
                ['action'=>'history_usoc_entity_transfer','selected'=>['id'=>$id,'dni'=>$dni]]);
            if(($r['ok']??null)!==true||($r['status']??null)!=='HISTORY'||($r['id']??null)!==$id
                ||!is_array($r['receipts']??null)||!array_is_list($r['receipts']))
                throw new RuntimeException('Historial no acreditat.',409);
            $seen=[];$items=[];$members=[$id=>true];
            foreach($r['receipts'] as $item){
                $from=$item['origin']??null;$to=$item['destination']??null;
                if(!is_int($from)||!is_int($to)||min($from,$to)<1||max($from,$to)>2147483647||$from===$to
                    ||!in_array($id,[$from,$to],true)||!is_int($item['amount_cents']??null)
                    ||$item['amount_cents']<1||$item['amount_cents']>999999999999)
                    throw new RuntimeException('Moviment invàlid.',409);
                foreach(['request_id','payment'] as $field){
                    $value=$item[$field]??null;
                    if(!is_string($value)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$value)||isset($seen[$field][$value]))
                        throw new RuntimeException('Justificant invàlid.',409);
                    $seen[$field][$value]=true;
                }
                $members[$from]=$members[$to]=true;
                $items[]=array_intersect_key($item,array_flip(['origin','destination','request_id','payment','amount_cents']));
            }
            $pending=self::pendingUsoc($r['pending']??[],$id,$seen['request_id']??[]);
            foreach($pending as $item)$members[$item['origin']]=true;
            foreach(array_keys($members) as $member)IntranetEnrollmentEconomicHistory::assertEnrollment($member,$dni);
            return ['ok'=>true,'id'=>$id,'receipts'=>$items,'pending'=>$pending];
        }
        if(!is_string($input['request_id']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$input['request_id']))
            throw new RuntimeException('Referència invàlida.',422);
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        if(str_starts_with($action,'usoc_entity_transfer_')){
            $from=$input['origin'];
            if(!is_int($from)||$from<1||$from===$id)throw new RuntimeException('Origen invàlid.',422);
            IntranetEnrollmentEconomicHistory::assertEnrollment($from,$dni);
            $cmd=['action'=>match($action){
                'usoc_entity_transfer_preview'=>'preview_usoc_entity_transfer',
                'usoc_entity_transfer_confirm'=>'confirm_usoc_entity_transfer',
                'usoc_entity_transfer_recover'=>'recover_usoc_entity_transfer',
                default=>throw new RuntimeException('Consulta invàlida.',422)},
                'selected'=>['id'=>$id,'dni'=>$dni],'origin'=>$from,'request_id'=>$input['request_id']];
            if(array_key_exists('amount_cents',$input)){
                if($action==='usoc_entity_transfer_recover'||!is_int($input['amount_cents'])
                    ||$input['amount_cents']<=0||$input['amount_cents']>999999999999)
                    throw new RuntimeException('Import invàlid.',422);
                $cmd['amount_cents']=$input['amount_cents'];
            }
            $checkFunding=static function(mixed $parts):array{
                if(!is_array($parts)||!$parts)throw new RuntimeException('Falten cobraments.',422);
                foreach($parts as $uuid=>$amount){
                    if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)
                        ||!is_int($amount)||$amount<=0||$amount>999999999999)
                        throw new RuntimeException('Cobrament invàlid.',422);
                }
                ksort($parts,SORT_STRING);
                return $parts;
            };
            if(array_key_exists('funding',$input)){
                $cmd['funding']=$checkFunding($input['funding']);
                if(array_sum($cmd['funding'])!==($cmd['amount_cents']??null))
                    throw new RuntimeException('El repartiment no quadra.',422);
            }
            if($action==='usoc_entity_transfer_confirm'){
                if(!is_string($input['review_token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['review_token']))
                    throw new RuntimeException('Confirmació invàlida.',422);
                $cmd['review_token']=$input['review_token'];
            }
            $r=PendingRefundInbox::dispatch($actor,array_values(array_unique(array_merge($roles,['FAC044_READ','FAC044_WRITE']))),$cmd);
            foreach([$from,$id] as $n)IntranetEnrollmentEconomicHistory::assertEnrollment($n,$dni);
            // PendingRefundInbox already validated the transport status.
            unset($r['_http_status']);
            if($action==='usoc_entity_transfer_recover'&&($r['status']??null)==='NOT_FOUND'
                &&($r['ok']??null)===true&&($r['origin']??null)===$from&&($r['destination']??null)===$id
                &&($r['request_id']??null)===$input['request_id']&&count($r)===5)
                return ['id'=>$id]+$r;
            $select=($r['status']??null)==='SELECT_FUNDING';
            $preview=($r['status']??null)==='REVIEW';
            if(($r['ok']??null)!==true||($r['origin']??null)!==$from||($r['destination']??null)!==$id
                ||($r['request_id']??null)!==$input['request_id']||!is_int($r['amount_cents']??null)
                ||$r['amount_cents']<=0||$r['amount_cents']>999999999999
                ||(isset($cmd['amount_cents'])&&$cmd['amount_cents']!==$r['amount_cents'])
                ||($select&&($action!=='usoc_entity_transfer_preview'||isset($cmd['funding'])))
                ||(!$select&&($preview?($action!=='usoc_entity_transfer_preview'||!is_string($r['review_token']??null)
                    ||!preg_match('/^[a-f0-9]{64}$/D',$r['review_token'])):
                    (($r['status']??null)!=='APPLIED'||!is_string($r['payment']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$r['payment'])))))
                throw new RuntimeException('Reassignació no acreditada.',409);
            $out=['id'=>$id]+array_intersect_key($r,array_flip(['ok','origin','destination','request_id','status','amount_cents',$preview?'review_token':'payment']));
            if($select){
                $out['available']=$checkFunding($r['available']??null);
                if(count($out['available'])<2||array_sum($out['available'])<=$r['amount_cents'])
                    throw new RuntimeException('Repartiment invàlid.',409);
                return $out;
            }
            if($preview){
                if(($r['policy']??null)!=='FAC044_USOC_STUDENT_FUNDS_V1')
                    throw new RuntimeException('Torna a revisar el traspàs USOC.',409);
                if(isset($r['combined_key'])){
                    if(!is_string($r['combined_key'])||!preg_match('/^[a-f0-9]{64}$/D',$r['combined_key'])
                        ||!is_string($r['target_invoice']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$r['target_invoice']))
                        throw new RuntimeException('Vincle de factura invàlid.',409);
                    $out+=['combined_key'=>$r['combined_key'],'target_invoice'=>$r['target_invoice']];
                }
                $out['policy']=$r['policy'];
                $out['target_paid']=self::usocPaid($r['target_paid']??null);
                if($out['target_paid']['entity_cents']<$r['amount_cents'])
                    throw new RuntimeException('Import USOC inconsistent.',409);
                $out['funding']=$checkFunding($r['funding']??null);
                if(array_sum($out['funding'])!==$r['amount_cents']||($cmd['funding']??$out['funding'])!==$out['funding'])
                    throw new RuntimeException('El repartiment ha canviat.',409);
            }
            if(!$preview){
                $scope=$r['scope_sha256']??null;
                if(!is_string($scope)||!preg_match('/^[a-f0-9]{64}$/D',$scope)
                    ||(isset($cmd['review_token'])&&!hash_equals($cmd['review_token'],$scope)))
                    throw new RuntimeException('El justificant no correspon a la proposta.',409);
                $out['scope_sha256']=$scope;
            }
            if($preview)foreach(['remaining_cents','pending_cents'] as $key){
                if(!is_int($r[$key]??null)||$r[$key]<0||$r[$key]>999999999999)
                    throw new RuntimeException('Romanent invàlid.',409);
                $out[$key]=$r[$key];
            }
            if($preview)foreach(['source_number','target_number'] as $key){
                if(!is_string($r[$key]??null)||trim($r[$key])===''||strlen($r[$key])>120)throw new RuntimeException('Falta la factura USOC.',409);
                $out[$key]=$r[$key];
            }
            return $out;
        }
        $cmd=['action'=>match($action){
            'usoc_entity_invoice_preview'=>'preview_usoc_entity_invoice','usoc_entity_invoice_confirm'=>'confirm_usoc_entity_invoice',
            'usoc_entity_invoice_recover'=>'recover_usoc_entity_invoice',
            'usoc_student_invoice_preview'=>'preview_usoc_student_invoice','usoc_student_invoice_confirm'=>'confirm_usoc_student_invoice',
            'usoc_student_invoice_recover'=>'recover_usoc_student_invoice',default=>throw new RuntimeException('Consulta invàlida.',422)},
            'selected'=>['id'=>$id,'dni'=>$dni],'request_id'=>$input['request_id']];
        $student=str_starts_with($action,'usoc_student_invoice_');
        $recover=str_ends_with($action,'_recover');$confirm=str_ends_with($action,'_confirm');$preview=str_ends_with($action,'_preview');
        if(!$recover){
            $b=$input['billing']??null;$keys=['name','nif','address','cp','city','province','country','email'];
            if(!is_array($b)||count($b)!==count($keys)||array_diff(array_keys($b),$keys)!==[])throw new RuntimeException('Dades fiscals invàlides.',422);
            foreach($b as $v)if(!is_string($v)||strlen($v)>760)throw new RuntimeException('Dades fiscals invàlides.',422);
            $cmd['billing']=$b;
            if($student){
                $c=$input['collection']??null;$keys=['mode','amount','date','bank','reference'];
                if(!is_array($c)||count($c)!==count($keys)||array_diff(array_keys($c),$keys)!==[]||($c['mode']??null)!=='TRANSFER'
                    ||!in_array($c['bank']??null,['BBVA','CAIXA'],true)||!is_string($c['amount']??null)
                    ||!preg_match('/^(0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D',$c['amount'])
                    ||!is_string($c['date']??null)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$c['date'])
                    ||!is_string($c['reference']??null)||trim($c['reference'])===''||strlen($c['reference'])>120)
                    throw new RuntimeException('Justificant bancari invàlid.',422);
                $cmd['collection']=$c;
            }
        }
        if($confirm){
            $d=$input['delivery']??null;
            if(!is_string($input['review_token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['review_token'])
                ||!is_array($d)||count($d)!==2||!in_array($d['destination']??null,['GESTIO','CONTACT'],true)
                ||!is_string($d['fingerprint']??null)||!preg_match('/^[a-f0-9]{64}$/D',$d['fingerprint']))
                throw new RuntimeException('Confirmació invàlida.',422);
            $cmd['review_token']=$input['review_token'];$cmd['delivery']=$d;
        }
        $r=PendingRefundInbox::dispatch($actor,array_values(array_unique(array_merge($roles,['FAC044_READ','FAC044_WRITE']))),$cmd);
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        $valid=static function(bool $ok):void{if(!$ok)throw new RuntimeException('Factura USOC no acreditada.',409);};
        $valid(($r['ok']??null)===true&&($r['request_id']??null)===$input['request_id']
            &&in_array($r['status']??null,['READY_FOR_REVIEW','ISSUED','OUTCOME_UNCERTAIN','REVIEW_REQUIRED'],true)
            &&(($r['status']??null)!=='REVIEW_REQUIRED'||$recover));
        $out=['ok'=>true,'id'=>$id,'status'=>$r['status'],'request_id'=>$r['request_id']];
        if($r['status']==='READY_FOR_REVIEW'){
            $valid($preview&&is_string($r['review_token']??null)&&preg_match('/^[a-f0-9]{64}$/D',$r['review_token'])
                &&is_string($r['total']??null)&&preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$r['total'])
                &&is_bool($r['execution_available']??null)&&is_array($r['delivery']??null)&&is_array($r['billing']??null));
            $delivery=[];
            foreach($r['delivery'] as $k=>$d){
                $valid(in_array($k,['GESTIO','CONTACT'],true)&&is_array($d)&&is_string($d['to']??null)&&strlen($d['to'])<=190
                    &&is_string($d['fingerprint']??null)&&preg_match('/^[a-f0-9]{64}$/D',$d['fingerprint']));
                $delivery[$k]=['to'=>$d['to'],'fingerprint'=>$d['fingerprint']];
            }
            $billing=array_intersect_key($r['billing'],array_flip(['name','nif','address','cp','city','province','country','email']));
            foreach($billing as $v)$valid(is_string($v)&&strlen($v)<=760);
            $out+=['total'=>$r['total'],'billing'=>$billing,'review_token'=>$r['review_token'],'execution_available'=>$r['execution_available'],'delivery'=>$delivery];
        }elseif($r['status']==='ISSUED'){
            $valid(is_string($r['uuid_factura']??null)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$r['uuid_factura'])
                &&is_string($r['total']??null)&&preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$r['total'])
                &&is_string($r['num_visible']??null)&&strlen($r['num_visible'])<=80);
            $mail=$r['mail_reservation']??'NOT_CHECKED';
            $valid(in_array($mail,['NOT_CHECKED','RESERVED','PENDING_DISABLED','PENDING_RECOVERY','NOT_REQUESTED'],true));
            $out+=['uuid_factura'=>$r['uuid_factura'],'num_visible'=>$r['num_visible'],'total'=>$r['total'],'mail_reservation'=>$mail];
            if($student){
                $balance=$r['student_balance']??null;
                $valid(is_string($r['uuid_payment']??null)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$r['uuid_payment'])
                    &&is_array($balance)&&count($balance)===2&&isset($balance['paid'],$balance['pending'])
                    &&is_string($balance['paid'])&&preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$balance['paid'])
                    &&is_string($balance['pending'])&&preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$balance['pending'])
                    &&in_array($r['web_projection_status']??null,['PROJECTED','PENDING'],true));
                $out+=['uuid_payment'=>$r['uuid_payment'],'student_balance'=>$balance,'web_projection_status'=>$r['web_projection_status']];
            }
        }
        return $out;
    }

    /** Optional during PAY/INTRA deployment skew. Never infer the fiscal
     * amount from the total transfer; if supplied, require the exact split. */
    public static function multiFiscalBreakdown(array $preview,array $amounts,int $invoiceCount):array
    {
        if(!array_key_exists('fiscal_by_origin',$preview)&&!array_key_exists('fiscal_invoice_count',$preview)
            &&!array_key_exists('fiscal_joint_original_count',$preview))return [];
        $split=$preview['fiscal_by_origin']??null;$count=$preview['fiscal_invoice_count']??null;
        $valid=static function(bool $ok):void{if(!$ok)throw new RuntimeException('Abast fiscal conjunt no acreditat.',409);};
        $valid(is_array($split)&&array_keys($split)===array_keys($amounts)
            &&is_int($count)&&$count>=1&&$count<=$invoiceCount);
        $positive=0;$existing=0;
        foreach($amounts as $id=>$amount){
            $valid(is_int($split[$id])&&($split[$id]===0||$split[$id]===$amount));
            if($split[$id]>0)$positive++;else $existing++;
        }
        // Every origin in this bounded producer requires at least one dedicated F1.
        $valid($positive>0&&$count>=$positive&&$invoiceCount-$count>=$existing
            &&($existing>0||$invoiceCount===$count));
        $out=['fiscal_by_origin'=>$split,'fiscal_invoice_count'=>$count];
        if(array_key_exists('fiscal_joint_original_count',$preview)){
            $valid($preview['fiscal_joint_original_count']===1&&$positive>=2&&$existing===0);
            $out['fiscal_joint_original_count']=1;
        }
        return $out;
    }

    /** Shared origins are an already issued V2 handoff, not preparation.
     * Each common original covers at least two distinct selected lots. */
    public static function multiSharedOriginals(array $p,string $status,int $lots,int $invoices,int $origins):array
    {
        if(!array_key_exists('shared_fiscal_original_count',$p)){
            if(array_key_exists('joint_fiscal_original_count',$p))
                throw new RuntimeException('Documents fiscals compartits no acreditats.',409);
            return [];
        }
        $n=$p['shared_fiscal_original_count'];
        if($status!=='READY_FOR_REVIEW'||!is_int($n)||$n<1||$n>intdiv($lots,2)
            ||$origins<2||$invoices<$origins)
            throw new RuntimeException('Documents fiscals compartits no acreditats.',409);
        $out=['shared_fiscal_original_count'=>$n];
        if(array_key_exists('joint_fiscal_original_count',$p)){
            $joint=$p['joint_fiscal_original_count'];
            if(!is_int($joint)||$joint<1||$joint>$n)
                throw new RuntimeException('Rectificatives conjuntes no acreditades.',409);
            $out['joint_fiscal_original_count']=$joint;
        }
        return $out;
    }

    /** Each source must pass its own enrollment and actor ACL; no source is
     * implicitly authorized by the destination student's search. */
    public static function multiOrigin(Usuari $user,int $id,string $dni,string $action,array $input):array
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
            ||!PendingRefundInbox::writable($actor,$roles))throw new RuntimeException('Traspàs conjunt no disponible.',403);
        $uuid=static fn($v)=>is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v);
        $sha=static fn($v)=>is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v);
        $money=static fn($v)=>is_int($v)&&$v>=0&&$v<=999999999999;
        $draft=$action==='wallet_multi_origin_draft';$confirm=$action==='wallet_multi_origin_confirm';
        if(!$uuid($input['request_id']??null)||($confirm&&!$sha($input['review_token']??null)))
            throw new RuntimeException('Referència invàlida.',422);
        $origins=[];$total=0;
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        foreach($input['origins'] as $row){
            $n=$row['id'];
            if($n===$id||isset($origins[$n])||($draft&&(!$money($row['amount_cents'])||$row['amount_cents']<=0
                ||$row['amount_cents']>999999999999-$total)))throw new RuntimeException('Origen invàlid.',422);
            IntranetEnrollmentEconomicHistory::assertEnrollment($n,$row['dni']);
            $origins[$n]=$row;if($draft)$total+=$row['amount_cents'];
        }
        ksort($origins,SORT_NUMERIC);
        $cmd=['action'=>match($action){
            'wallet_multi_origin_draft'=>'draft_wallet_multi_origin','wallet_multi_origin_preview'=>'preview_wallet_multi_origin',
            'wallet_multi_origin_confirm'=>'confirm_wallet_multi_origin','wallet_multi_origin_recover'=>'recover_wallet_multi_origin',
            default=>throw new RuntimeException('Traspàs invàlid.',422)},
            'selected'=>['id'=>$id,'dni'=>$dni],'request_id'=>$input['request_id'],'origins'=>array_values($origins)];
        if($confirm)$cmd['review_token']=$input['review_token'];
        $grants=array_values(array_unique(array_merge($roles,['FAC044_READ','FAC044_WRITE'])));
        $r=PendingRefundInbox::dispatch($actor,$grants,$cmd);
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        foreach($origins as $n=>$row)IntranetEnrollmentEconomicHistory::assertEnrollment($n,$row['dni']);
        $valid=static function(bool $ok):void{if(!$ok)throw new RuntimeException('Traspàs conjunt no acreditat.',409);};
        $valid(($r['ok']??null)===true&&($r['request_id']??null)===$input['request_id']
            &&in_array($r['status']??null,['UNSIGNED_REQUEST','READY_FOR_REVIEW','FISCAL_REVIEW','FISCAL_PENDING','FISCAL_READY','PROJECTION_PENDING','ACKNOWLEDGED'],true));
        if($r['status']==='FISCAL_PENDING')$valid($action==='wallet_multi_origin_recover');
        if($r['status']==='FISCAL_READY')$valid($confirm||$action==='wallet_multi_origin_recover');
        if ($r['status']==='PROJECTION_PENDING' && $confirm) {
            $r=self::projectConfirmedTransfer($cmd,$r,
                static fn(array $query):array=>PendingRefundInbox::dispatch($actor,$grants,$query));
            IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
            foreach($origins as $n=>$row)IntranetEnrollmentEconomicHistory::assertEnrollment($n,$row['dni']);
        }
        $out=['ok'=>true,'id'=>$id,'request_id'=>$r['request_id'],'status'=>$r['status']];
        if($r['status']==='UNSIGNED_REQUEST'){
            $d=$r['draft']??null;
            $valid($draft&&is_array($d)&&($d['schema']??null)==='FAC044_MULTI_ORIGIN_REQUEST_V1'
                &&($d['request_id']??null)===$input['request_id']&&($d['actor_id']??null)===$actor
                &&($d['destination']??null)===$id&&($d['amount_cents']??null)===$total&&($d['executable']??null)===false
                &&is_array($d['children']??null)&&array_keys($d['children'])===array_keys($origins));
            $safe=[];$quota=null;$funded=0;
            foreach($d['children'] as $n=>$c){
                $valid(is_array($c)&&in_array($c['schema']??null,['FAC044_FREE_SCOPED_REQUEST_V1','FAC044_FREE_FISCAL_REQUEST_V2'],true)
                    &&$uuid($c['request_id']??null)&&($c['actor_id']??null)===$actor&&($c['executable']??null)===false
                    &&($c['origin']??null)===$n&&($c['destination']??null)===$id
                    &&($c['amount_cents']??null)===$origins[$n]['amount_cents']&&$sha($c['scope_sha256']??null));
                foreach(['parts','source_invoices_by_lot','destination_candidates_cents'] as $key){
                    $valid(is_array($c[$key]??null)&&count($c[$key])<=100);
                    foreach($c[$key] as $k=>$v)$valid($uuid($k)&&($key==='source_invoices_by_lot'?$uuid($v):($money($v)&&$v>0)));
                }
                $valid(array_sum($c['parts'])===$c['amount_cents']&&array_diff_key($c['parts'],$c['source_invoices_by_lot'])===[]
                    &&array_diff_key($c['source_invoices_by_lot'],$c['parts'])===[]);
                if(array_key_exists('first_usoc_student',$c)){
                    $part=self::transferQuota($c['first_usoc_student'],$total,$c['schema']);
                    $valid($quota===null||$part===$quota);
                    $quota=$part;++$funded;
                }
                $safe[$n]=array_intersect_key($c,array_flip(['schema','request_id','actor_id','origin','destination','scope_sha256',
                    'parts','source_invoices_by_lot','destination_candidates_cents','amount_cents','executable']));
            }
            $out['draft']=array_intersect_key($d,array_flip(['schema','request_id','actor_id','destination','amount_cents','executable']))+['children'=>$safe];
            if($quota!==null){
                $valid($funded===count($safe));
                $out['draft']['first_usoc_student']=$quota;
            }
        }elseif(in_array($r['status'],['READY_FOR_REVIEW','FISCAL_REVIEW'],true)){
            $p=$r['preview']??null;
            $valid($action==='wallet_multi_origin_preview'&&$sha($r['review_token']??null)&&is_array($p));
            $preview=[];
            foreach(['cents','target_after_cents','invoice_count','lot_count','origin_count'] as $f){
                $valid($money($p[$f]??null));$preview[$f]=$p[$f];
            }
            $valid($preview['cents']>0&&$preview['origin_count']===count($origins)&&$preview['invoice_count']>0
                &&$preview['lot_count']>0&&$preview['target_after_cents']>=$preview['cents']
                &&is_array($p['retained_by_origin']??null)&&array_keys($p['retained_by_origin'])===array_keys($origins));
            $valid(is_array($p['amount_by_origin']??null)&&array_keys($p['amount_by_origin'])===array_keys($origins));
            foreach($p['amount_by_origin'] as $n)$valid($money($n)&&$n>0);
            $valid(array_sum($p['amount_by_origin'])===$preview['cents']);
            $preview['amount_by_origin']=$p['amount_by_origin'];
            if($r['status']==='FISCAL_REVIEW')$preview+=self::multiFiscalBreakdown($p,$preview['amount_by_origin'],$preview['invoice_count']);
            else $valid(!array_key_exists('fiscal_joint_original_count',$p));
            $preview+=self::multiSharedOriginals($p,$r['status'],$preview['lot_count'],$preview['invoice_count'],$preview['origin_count']);
            foreach($p['retained_by_origin'] as $n)$valid($money($n));
            $out+=['preview'=>$preview+['retained_by_origin'=>$p['retained_by_origin']],'review_token'=>$r['review_token']];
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

    /** A durable REGAL stage can require the original, native Moodle job
     * and a subsequent PAY acknowledgement. Preserve its reference even
     * if either service fails. Never repeat the original confirmation. */
    public static function continueGiftCourse(array $cmd,array $receipt,callable $finish,callable $recover):array
    {
        if(($receipt['ok']??null)!==true||($receipt['status']??null)!=='MOODLE_PENDING')return $receipt;
        $id=$cmd['selected']['id']??null;
        $scope=$receipt['scope_hash']??null;
        $destination=$receipt['destination']??null;
        $matches=static fn(array $r):bool=>($r['ok']??null)===true
            &&($r['request_id']??null)===($cmd['request_id']??null)
            &&($r['monetary_effect']??null)===false&&($r['fiscal_effect']??null)===false
            &&($r['scope_hash']??null)===$scope&&($r['destination']??null)===$destination;
        if(!in_array($cmd['action']??null,['confirm_gift_course_change','recover_gift_course_change'],true)
            ||!is_string($cmd['request_id']??null)||!is_int($id)
            ||!is_int($destination)||$destination<1||$destination===$id
            ||!$matches($receipt)||!is_string($scope)||!preg_match('/^[a-f0-9]{64}$/D',$scope))
            throw new RuntimeException('Resposta Moodle no autoritzada.',409);
        foreach(['stage_hash','source_user_hash','source_snapshot_hash','academic_plan_hash'] as $key){
            if(!is_string($receipt[$key]??null)||!preg_match('/^[a-f0-9]{64}$/D',$receipt[$key]))
                throw new RuntimeException('Resposta Moodle no acreditada.',409);
        }
        try {
            $finish($receipt);
            $query=$cmd;
            unset($query['academic_plan'],$query['review_token']);
            $query['action']='recover_gift_course_change';
            $reply=$recover($query);
            if($matches($reply)&&($reply['status']??null)==='ACKNOWLEDGED')return $reply;
        }catch(RuntimeException $error){
            // No claim that Moodle is unfinished or that the right has moved.
            // Retain the durable stage; the operator may recover the same scope.
            error_log('INTRA_GIFT_COURSE_CONTINUATION_UNCONFIRMED code='.(int)$error->getCode());
        }
        return $receipt;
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
        $r=self::continueGiftCourse($cmd,$r,
            static fn(array $receipt)=>IntranetGiftCourseChangeMoodle::finish($id,$dni,$actor,$input['request_id'],$receipt),
            static fn(array $query):array=>PendingRefundInbox::dispatch($actor,$grants,$query));
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        if(($r['ok']??null)!==true||($r['request_id']??null)!==$input['request_id']
            ||($r['monetary_effect']??null)!==false||($r['fiscal_effect']??null)!==false
            ||!is_string($r['scope_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['scope_hash'])
            ||!in_array($r['status']??null,['DRAFT','READY','MOODLE_PENDING','ACKNOWLEDGED'],true))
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
        if(in_array($r['status'],['MOODLE_PENDING','ACKNOWLEDGED'],true)){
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
        if ($response['status']==='CALCULATED') {
            foreach (['original','retained','available','committed','undecided'] as $required)
                if ($metrics[$required]===null) throw new UnexpectedValueException('Incomplete calculated wallet');
            if ($metrics['available']>$metrics['retained']) throw new UnexpectedValueException('Invalid available wallet amount');
        }
        $out=['ok'=>true,'id'=>$id,'coverage'=>'SELECTED_ENROLLMENT_WALLET','status'=>$response['status'],
            'read_only'=>true,'metrics'=>$metrics];
        if (array_key_exists('transfers',$response)) {
            $flows=$response['transfers'];
            if ($response['status']!=='CALCULATED'||!is_array($flows)||count($flows)!==2)
                throw new UnexpectedValueException('Invalid transfer summary');
            foreach (['incoming_cents','outgoing_cents'] as $field) {
                $cents=$flows[$field]??null;
                if (!is_int($cents)||$cents<0||$cents>999999999999)
                    throw new UnexpectedValueException('Invalid transfer amount');
                $out['transfers'][$field]=$cents;
            }
        }
        if (array_key_exists('transfer_available_cents',$response)||array_key_exists('transfer_restriction',$response)) {
            if ($response['status']!=='CALCULATED'||($response['transfer_available_cents']??null)!==0
                ||($response['transfer_restriction']??null)!=='HISTORICAL_PROVENANCE_ONLY')
                throw new UnexpectedValueException('Invalid historical wallet transfer restriction');
            $out['transfer_available_cents']=0;
            $out['transfer_restriction']='HISTORICAL_PROVENANCE_ONLY';
            if(isset($response['restriction_reasons'])){
                $reasons=$response['restriction_reasons'];
                if(!is_array($reasons)||!array_is_list($reasons)||count($reasons)>4)
                    throw new UnexpectedValueException('Invalid transfer reasons');
                foreach($reasons as $reason)if(!in_array($reason,['SHARED_RECEIPT','MIXED_ROOTS','COMPENSATION','LEGACY_SCOPE'],true))
                    throw new UnexpectedValueException('Unexpected transfer reason');
                $out['restriction_reasons']=$reasons;
            }
        }
        if ($response['status']==='CALCULATED'&&array_key_exists('usoc_paid',$response)) {
            $out['usoc_paid']=$response['usoc_paid']===null?null:self::usocPaid($response['usoc_paid']);
        }
        if ($response['status']==='CALCULATED'&&isset($response['payment_balance'])) {
            require_once __DIR__.'/IntranetEnrollmentBalanceReader.php';
            if (!is_array($response['payment_balance'])) throw new UnexpectedValueException('Invalid wallet balance');
            $balance=IntranetEnrollmentBalanceReader::row($response['payment_balance'],$id,['SIF_VERIFIED']);
            if ($metrics['retained']===null||$metrics['committed']===null||$metrics['undecided']===null
                ||$balance['paid_cents']!==$metrics['retained']+$metrics['committed']+$metrics['undecided'])
                throw new UnexpectedValueException('Inconsistent wallet balance');
            $out['payment_balance']=$balance;
        }
        if ($response['status']==='REVIEW' && in_array($response['reason']??null,
            ['OWNER_DISABLED','FENCE_DISABLED','EVIDENCE_UNRECONCILED','OWNER_NOT_PROVISIONED','OWNER_PERMISSIONS_UNSAFE','OWNER_CONTRACT_INVALID'],true)) $out['reason']=$response['reason'];
        return $out;
    }

    private static function transferQuota(mixed $quota,int $amount,string $schema):array
    {
        if(!is_array($quota)||$schema!=='FAC044_FREE_FISCAL_REQUEST_V2'
            ||($quota['requires_native_fiscal_issue']??null)!==true
            ||!is_int($quota['student_cents']??null)||$quota['student_cents']>999999999999
            ||!is_int($quota['entity_cents']??null)||$quota['entity_cents']<=0||$quota['entity_cents']>999999999999
            ||$amount<=0)throw new RuntimeException('Proposta USOC no acreditada.',409);
        $before=array_key_exists('before_cents',$quota)?$quota['before_cents']:0;
        if(!is_int($before)||$before<0||$amount>$quota['student_cents']-$before
            ||array_diff_key($quota,array_flip(['student_cents','entity_cents','before_cents','requires_native_fiscal_issue']))!==[])
            throw new RuntimeException('Import USOC no acreditat.',409);
        return ['student_cents'=>$quota['student_cents'],'entity_cents'=>$quota['entity_cents'],
            'before_cents'=>$before,'requires_native_fiscal_issue'=>true];
    }

    private static function usocPaid(mixed $v):array
    {
        foreach(['student_cents','entity_cents','total_cents'] as $key){
            if(!is_int($v[$key]??null)||$v[$key]<0)throw new RuntimeException('Import USOC invàlid.',409);
            $result[$key]=$v[$key];
        }
        if($result['student_cents']+$result['entity_cents']!==$result['total_cents'])
            throw new RuntimeException('Total USOC inconsistent.',409);
        return $result;
    }
}
