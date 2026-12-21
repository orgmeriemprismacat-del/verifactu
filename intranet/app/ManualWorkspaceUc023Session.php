<?php
declare(strict_types=1);

/** UC023 command is never composed a second time from browser controls. */
final class ManualWorkspaceUc023Session
{
    private const SLOT='_manual_workspace_uc023';
    private const TTL=900;

    public static function remember(array &$session,string $actor,string $search,string $scope,array $preview):?string
    {
        if(self::pending($session,$actor)!==null)return null;
        unset($session[self::SLOT]);
        if(getenv('INTRA_MANUAL_LINKED_UC023_DEV_ENABLED')!=='1'||($preview['execution_available']??null)!==true)return null;
        $candidate=$preview['candidate']??null;$id=$preview['command_id']??null;
        $selection=ManualInvoiceEnrollmentSelection::resolve($session,$actor,$search,$scope);
        if(!is_array($candidate)||!ManualLinkedCollectionSession::uuid($id)
            ||($candidate['action']??null)!=='CONFIRM_WORKSPACE_FIRST_MANUAL'
            ||($candidate['command_id']??null)!==$id||($candidate['anchor']??null)!==$selection['root_id']
            ||array_keys($candidate)!==['action','command_id','anchor','collection','billing','fingerprint','fiscal_fingerprint','uuid_operation'])
            throw new RuntimeException('Proposta fiscal UC023 no vàlida',503);
        $session[self::SLOT]=['actor'=>$actor,'search'=>$search,'scope'=>$scope,'id'=>$id,
            'payload'=>$candidate,'state'=>'PREPARED','at'=>time()];
        return $id;
    }

    public static function reserve(array &$session,string $actor,string $id):array
    {
        $entry=$session[self::SLOT]??null;
        if(getenv('INTRA_MANUAL_LINKED_UC023_DEV_ENABLED')!=='1'||!ManualLinkedCollectionSession::uuid($id)
            ||!is_array($entry)||($entry['actor']??null)!==$actor||($entry['id']??null)!==$id
            ||($entry['state']??null)!=='PREPARED'||!is_int($entry['at']??null)
            ||$entry['at']>time()||time()-$entry['at']>self::TTL||!is_array($entry['payload']??null))
            throw new RuntimeException('Comanda fiscal caducada o ja enviada. Consulta el resultat.',409);
        if(ManualLinkedCollectionSession::pending($session,$actor)!==null)
            throw new RuntimeException('Hi ha un cobrament anterior pendent de recuperar.',409);
        ManualInvoiceEnrollmentSelection::resolve($session,$actor,$entry['search'],$entry['scope']);
        $session[self::SLOT]['state']='DISPATCHED';
        unset($session[self::SLOT]['payload']);
        return $entry['payload']+['confirmed'=>true];
    }

    public static function pending(array $session,string $actor):?string
    {
        $e=$session[self::SLOT]??null;
        return is_array($e)&&($e['actor']??null)===$actor&&($e['state']??null)==='DISPATCHED'
            &&ManualLinkedCollectionSession::uuid($e['id']??null)?$e['id']:null;
    }

    public static function reconcile(array &$session,string $actor,array $status):void
    {
        $id=self::pending($session,$actor);
        if($id!==null&&($status['command_id']??null)===$id&&($status['status']??null)==='UC023_COMMITTED'
            &&($status['can_repeat']??null)===false)unset($session[self::SLOT]);
    }
}
