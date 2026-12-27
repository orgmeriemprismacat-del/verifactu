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
