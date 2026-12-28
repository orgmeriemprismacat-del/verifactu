<?php
declare(strict_types=1);

/** FAC044 retention from one enrollment. No bank, general transition or
 * unreserved money commands are accepted through the student screen. */
final class IntranetWalletRetention
{
    private static function need(bool $ok):void
    {
        if (!$ok) throw new RuntimeException('Cal tornar a consultar la reserva.',409);
    }

    /** Return only the selected case, without exposing other students or payment UUIDs. */
    public static function selection(array $cases,int $id,string $dni,string $uuid):array
    {
        self::need(array_is_list($cases)&&$id>0&&trim($dni)!==''
            &&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)===1);
        $matches=array_filter($cases,static fn($c)=>is_array($c)&&($c['case_id']??null)===$uuid);
        self::need(count($matches)===1);
        $c=reset($matches);
        self::need(($c['dni']??null)===$dni&&($c['enrollment_ids']??null)===[$id]
            &&($c['decide']??null)===true&&($c['retention_preview_only']??null)===false
            &&($c['state']??null)==='DECISION_REQUIRED'&&($c['resolution']??null)!=='CHANGE_PENDING'
            &&in_array($c['origin']??null,['Baixa','Anul·lació de curs'],true)
            &&is_int($c['version']??null)&&$c['version']>0&&$c['version']<=4294967295);
        foreach (['unallocated_receipt','usoc_entity_account','uc004_entity_account','gift_buyer_principal_account'] as $flag)
            self::need(($c[$flag]??false)===false);
        foreach (['confirmed_cents','reserved_cents','requested_cents','authorized_cents'] as $k)
            self::need(is_int($c[$k]??null)&&$c[$k]>=0&&$c[$k]<=999999999999);
        $reserved=$c['reserved_cents'];
        self::need($reserved>0&&$c['confirmed_cents']===$c['authorized_cents']
            &&($c['confirmed_cents']===0||($c['projection_status']??null)==='ACKNOWLEDGED')
            &&(!array_key_exists('transferred_cents',$c)||(is_int($c['transferred_cents'])&&$c['transferred_cents']>0
                &&($c['transfer_projection_status']??null)==='ACKNOWLEDGED'))
            &&$c['requested_cents']-$c['confirmed_cents']-($c['transferred_cents']??0)===$reserved);
        $caps=[];
        if (($c['protected_split_available']??null)===true) {
            self::need($c['confirmed_cents']===0&&$reserved>1&&is_array($c['decision_lots']??null)
                &&array_is_list($c['decision_lots'])&&count($c['decision_lots'])<=100);
            foreach ($c['decision_lots'] as $lot) {
                self::need(($lot['enrollment']??null)===$id&&is_int($lot['cents']??null)
                    &&$lot['cents']>=0&&$lot['cents']<=$reserved&&is_string($lot['short']??null)
                    &&preg_match('/^[a-f0-9]{8}$/D',$lot['short'])===1);
                $caps[]=['short'=>$lot['short'],'cents'=>$lot['cents']];
            }
            self::need(array_sum(array_column($caps,'cents'))===$reserved);
        }
        return ['case_id'=>$uuid,'version'=>$c['version'],'reserved_cents'=>$reserved,'lots'=>$caps];
    }

    public static function command(array $case,array $input,string $name):array
    {
        self::need(($input['case_id']??null)===$case['case_id']&&($input['version']??null)===$case['version']
            &&trim($name)!==''&&mb_strlen($name)<=200);
        foreach (['agreement'=>160,'reason'=>600] as $field=>$max) {
            $value=$input[$field]??null;
            self::need(is_string($value)&&trim($value)!==''&&mb_strlen($value)<=$max
                &&!preg_match('/[[:cntrl:]]/u',$value)&&!str_contains($value,' · Justificació: '));
        }
        $selected=$input['selected']??null;
        self::need(is_array($selected)&&array_is_list($selected));
        if ($selected!==[]) {
            self::need(count($selected)===count($case['lots']));
            foreach ($selected as $i=>$amount)
                self::need(is_int($amount)&&$amount>=0&&$amount<=$case['lots'][$i]['cents']);
            self::need(array_sum($selected)>0&&array_sum($selected)<$case['reserved_cents']);
        }
        return ['name'=>$name,'case_id'=>$case['case_id'],'version'=>$case['version'],
            'action'=>$selected===[]?'retain_protected':'split_protected','selected'=>$selected,
            'reason'=>'Acord acreditat: '.trim($input['agreement']).' · Justificació: '.trim($input['reason'])];
    }

    public static function run(Usuari $user,int $id,string $dni,array $input,bool $confirm):array
    {
        require_once __DIR__.'/IntranetDevAccess.php';
        require_once __DIR__.'/SifAuthenticatedActor.php';
        require_once __DIR__.'/LegacyInvoiceReadAuthorization.php';
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        require_once __DIR__.'/PendingRefundInbox.php';
        IntranetStudentConsultationAccess::requireEditPermission($user);
        LegacyInvoiceReadAuthorization::assertCanView($user,PendingRefundRoute::FACTURACIO);
        IntranetPaymentLinkAuthorization::assertSameOrigin();
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        $stage='';$code=503;
        $identity=IntranetDevAccess::prepareBrowserSession($stage,$code);
        if (($identity['username']??null)!==$actor||getenv('SIF_ENV')!=='development'
            ||getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'||getenv('INTRA_PENDING_REFUNDS_RETENTION_DEV')!=='1'
            ||getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'||getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1'
            ||!PendingRefundInbox::writable($actor,$roles)) throw new RuntimeException('Accés no autoritzat.',403);
        self::need(is_string($input['case_id']??null));
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        $response=PendingRefundInbox::dispatch($actor,['FAC044_READ'],['action'=>'list','view'=>'detail']);
        $case=self::selection($response['cases']??[],$id,$dni,$input['case_id']);
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        $token=hash_hmac('sha256',json_encode(['retention',$actor,$id,$dni,$case],JSON_THROW_ON_ERROR),
            IntranetMutationCsrf::token(IntranetStudentConsultationAccess::CSRF_SCOPE));
        if (!$confirm) return ['ok'=>true,'id'=>$id,'review_token'=>$token]+$case;
        self::need(is_string($input['review_token']??null)&&hash_equals($token,$input['review_token']));
        $cmd=self::command($case,$input,$identity['operator_name']);
        $result=PendingRefundInbox::dispatch($actor,['FAC044_READ','FAC044_WRITE'],$cmd);
        if (!in_array($result['status']??null,[$cmd['selected']===[]?'RETAINED':'SPLIT','REUSED'],true))
            throw new RuntimeException('Resultat pendent de comprovar.',503);
        return ['ok'=>true,'id'=>$id,'case_id'=>$case['case_id'],'status'=>$result['status']];
    }
}
