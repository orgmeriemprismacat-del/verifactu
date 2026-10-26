<?php

declare(strict_types=1);

/**
 * UC-020b Intranet POST/response boundary. Authentication, fresh roles and
 * CSRF belong to UC020bSecretaryEvidenceGate; this class only permits a
 * minimal signed action and projects a strictly safe student-facing response.
 * Neither this class nor the browser is a source of commercial truth.
 */
final class UC020bSecretaryProjectionGate
{
    private const ACTIONS=[
        'inspect','bind-approved-amount','prepare','acknowledge','complete','reconcile','reconcile-notification',
    ];

    /**
     * @return array{action:string,uuid_validation:string,request_id:string,proof?:string}
     */
    public static function payload(array $post): array
    {
        $action=$post['action']??null;
        if(!is_string($action)||!in_array($action,self::ACTIONS,true)){
            throw new RuntimeException('UC020b projection action unavailable.',422);
        }
        $keys=array_keys($post);sort($keys);
        $expected=$action==='acknowledge'
            ? ['action','csrfToken','proof','request_id','uuid_validation']
            : ['action','csrfToken','request_id','uuid_validation'];
        if($keys!==$expected) {
            throw new RuntimeException('UC020b signed projection fields invalid.',422);
        }
        $uuid=$post['uuid_validation'];
        $id=$post['request_id'];
        if(!is_string($uuid)
            ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$uuid)!==1
            ||!is_string($id)
            ||preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$id)!==1) {
            throw new RuntimeException('UC020b case or request identity invalid.',422);
        }
        $safe=[
            'action'=>$action,'uuid_validation'=>strtolower($uuid),
            'request_id'=>$id,
        ];
        if($action==='acknowledge'){
            $proof=$post['proof'];
            if(!is_string($proof)||strlen($proof)<16||strlen($proof)>4096
                ||strpbrk($proof,"\0\r\n")!==false){
                throw new RuntimeException('UC020b reconfirmation proof invalid.',422);
            }
            $safe['proof']=$proof;
        }
        return $safe;
    }

    /** Never forward raw private SIF response to browser. */
    public static function publicResult(string $action,array $reply,string $uuid,?string $expectedRequestId=null):array
    {
        if(!in_array($action,self::ACTIONS,true)
            ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid)!==1
            ||($reply['payment_enabled']??null)!==false
            ||(array_key_exists('uuid_validation',$reply)
                &&($reply['uuid_validation']??null)!==$uuid)) {
            throw new RuntimeException('UC020b projection result binding invalid.',409);
        }
        $base=['ok'=>true,'uuid_validation'=>$uuid,'payment_enabled'=>false];
        if($action!=='inspect'){
            // Every durable phase belongs to the exact signed business request.
            // A transport nonce or another journal is not an idempotency key.
            if(!is_string($expectedRequestId)
                ||preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$expectedRequestId)!==1
                ||($reply['request_id']??null)!==$expectedRequestId){
                throw new RuntimeException('UC020b projection response request binding changed.',409);
            }
            $base['request_id']=$expectedRequestId;
        }
        if($action==='bind-approved-amount'){
            if(($reply['status']??null)!=='APPROVED_AMOUNT_BOUND'
                ||($reply['uuid_validation']??null)!==$uuid
                ||!is_bool($reply['idempotency_reused']??null)
                ||($reply['commercial_applied']??null)!==false){
                throw new RuntimeException('UC020b approved amount binding unconfirmed.',409);
            }
            return $base+['status'=>'APPROVED_AMOUNT_BOUND',
                'idempotency_reused'=>$reply['idempotency_reused'],'commercial_applied'=>false];
        }
        if($action==='inspect'){
            if(($reply['status']??null)!=='QUOTE_PREVIEW'
                ||($reply['requires_reconfirmation']??null)!==true
                ||($reply['commercial_applied']??null)!==false
                ||!is_string($reply['quote_revision']??null)
                ||preg_match('/^[A-Za-z0-9._:-]{2,80}$/D',$reply['quote_revision'])!==1
                ||!is_string($reply['proposed_net']??null)
                ||preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$reply['proposed_net'])!==1
                ||(float)$reply['proposed_net']<=0) {
                throw new RuntimeException('UC020b quote preview not verified.',409);
            }
            return $base+[
                'status'=>'QUOTE_PREVIEW',
                'proposed_net'=>$reply['proposed_net'],
                'quote_revision'=>$reply['quote_revision'],
                'requires_reconfirmation'=>true,'commercial_applied'=>false,
            ];
        }

        if($action==='prepare'||$action==='acknowledge'){
            $valid=$action==='prepare'
                ? ['WAITING_RECONFIRMATION','READY_FOR_WEB']
                : ['READY_FOR_WEB'];
            if(!in_array($reply['status']??null,$valid,true)
                ||!is_bool($reply['idempotency_reused']??null)
                ||($reply['web_applied']??null)!==false
                ||($action==='prepare'
                    &&($reply['requires_reconfirmation']??null)!==true)
                ||($action==='prepare'&&($reply['status']??null)==='READY_FOR_WEB'
                    &&($reply['idempotency_reused']??null)!==true)) {
                throw new RuntimeException('UC020b pending projection journal not confirmed.',409);
            }
            return $base+[
                'status'=>$reply['status'],
                'idempotency_reused'=>$reply['idempotency_reused'],
                'web_applied'=>false,
                'requires_reconfirmation'=>$action==='prepare',
            ];
        }
        if($action==='complete'||$action==='reconcile'){
            if(($reply['status']??null)!=='DONE'
                ||($reply['uuid_validation']??null)!==$uuid
                ||($reply['web_applied']??null)!==true
                ||!is_bool($reply['idempotency_reused']??null)
                ||array_key_exists('notification_recorded',$reply)
                    &&($reply['notification_recorded']!==true
                        ||($reply['notification_delivery_performed']??null)!==false)) {
                throw new RuntimeException('UC020b committed projection not confirmed.',409);
            }
            return $base+[
                'status'=>'DONE','web_applied'=>true,
                'idempotency_reused'=>$reply['idempotency_reused'],
                'notification_sent'=>false,
            ];
        }
        if(($reply['status']??null)!=='NOTIFICATION_RECORDED'
            ||($reply['uuid_validation']??null)!==$uuid
            ||($reply['notification_recorded']??null)!==true
            ||($reply['notification_delivery_performed']??null)!==false) {
            throw new RuntimeException('UC020b neutral notification record unconfirmed.',409);
        }
        return $base+[
            'status'=>'NOTIFICATION_RECORDED',
            'notification_recorded'=>true,'notification_sent'=>false,
        ];
    }
}
