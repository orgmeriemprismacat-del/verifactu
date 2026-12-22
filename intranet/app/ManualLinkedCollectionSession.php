<?php
declare(strict_types=1);

/** Session-bound server-produced UC002 candidate, never browser payment data. */
final class ManualLinkedCollectionSession
{
    private const SLOT='_manual_linked_collection';
    private const TTL=900;

    public static function remember(array &$session,string $actor,string $search,string $scope,mixed $candidate):?string
    {
        $old=$session[self::SLOT]??null;
        if(is_array($old)&&($old['actor']??null)===$actor&&($old['state']??null)==='DISPATCHED')return null;
        unset($session[self::SLOT]);
        if(!is_array($candidate))return null;
        $id=$candidate['command_id']??null;$payload=$candidate['payload']??null;
        $shared=($payload['action']??null)==='CONFIRM_SHARED_WORKSPACE_COLLECTION';
        if(getenv($shared?'INTRA_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED':'INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED')!=='1')return null;
        if($shared){
            if(!self::uuid($id)||($payload['command_id']??null)!==$id||!is_int($payload['anchor']??null)
                ||!is_array($payload['member_ids']??null)||!is_string($payload['fingerprint']??null))
                throw new RuntimeException('Proposta de cobrament de pack/grup no vàlida',503);
        }elseif(!self::uuid($id)||!is_array($payload)||($payload['correlation_id']??null)!==$id
            ||($payload['idempotency_key']??null)!=='INTRANET|PAGAMENT|COMMAND:'.$id||($payload['created_by']??null)!==$actor
            ||!is_array($payload['manual_linked_scope']??null))throw new RuntimeException('Proposta de cobrament no vàlida',503);
        $session[self::SLOT]=['actor'=>$actor,'search'=>$search,'scope'=>$scope,'command'=>$id,'payload'=>$payload,
            'at'=>time(),'state'=>'PREPARED','shared'=>$shared];
        return $id;
    }

    public static function reserve(array &$session,string $actor,mixed $id):array
    {
        $e=$session[self::SLOT]??null;
        if(getenv(($e['shared']??false)?'INTRA_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED':'INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED')!=='1'||!self::uuid($id)||!is_array($e)
            ||($e['actor']??null)!==$actor||($e['command']??null)!==$id||($e['state']??null)!=='PREPARED'
            ||!is_int($e['at']??null)||$e['at']>time()||time()-$e['at']>self::TTL)
            throw new RuntimeException('La comanda ha caducat o ja s’ha enviat. Consulta el resultat.',409);
        // Caller reuses session-bound selection, never an arbitrary enrollment.
        ManualInvoiceEnrollmentSelection::resolve($session,$actor,$e['search'],$e['scope']);
        if(!is_array($e['payload']??null))throw new RuntimeException('Falta la comanda original',409);
        $session[self::SLOT]['state']='DISPATCHED';
        // Do not store bank data after dispatch. The durable SIF receipt and
        // UC086 journal are the recovery source, not a second payment attempt.
        unset($session[self::SLOT]['payload']);
        return $e['payload']+['manual_linked_confirmed'=>true];
    }

    public static function pending(array $session,string $actor):?string
    {
        $e=$session[self::SLOT]??null;
        return is_array($e)&&($e['actor']??null)===$actor&&($e['state']??null)==='DISPATCHED'
            &&self::uuid($e['command']??null)?$e['command']:null;
    }

    public static function reconcile(array &$session,string $actor,array $result):void
    {
        $id=self::pending($session,$actor);
        if($id!==null&&($result['command_id']??null)===$id&&in_array($result['status']??null,['COLLECTION_COMMITTED','REJECTED_REVIEW_REQUIRED'],true)
            &&($result['can_repeat']??null)===false)unset($session[self::SLOT]);
    }

    public static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$v)===1;}
}
