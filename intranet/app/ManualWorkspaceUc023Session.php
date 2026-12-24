<?php
declare(strict_types=1);

/** UC023 command is never composed a second time from browser controls. */
final class ManualWorkspaceUc023Session
{
    private const SLOT='_manual_workspace_uc023';
    private const TTL=900;

    private static function flag(string $mode):string
    {
        return match($mode){
            'UC004'=>'INTRA_MANUAL_UC004_WORKSPACE_DEV_ENABLED',
            'SHARED_FISCAL'=>'INTRA_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED',
            'HISTORICAL_RECEIPT'=>'INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED',
            'HISTORICAL_FISCAL'=>'INTRA_MANUAL_HISTORICAL_FISCAL_DEV_ENABLED',
            default=>'INTRA_MANUAL_LINKED_UC023_DEV_ENABLED'
        };
    }

    public static function remember(array &$session,string $actor,string $search,string $scope,array $preview):?string
    {
        if(self::pending($session,$actor)!==null)return null;
        unset($session[self::SLOT]);
        $candidate=$preview['candidate']??null;$id=$preview['command_id']??null;
        $mode=match($preview['status']??null){
            'UC004_FISCAL_PREVIEW'=>'UC004','SHARED_WORKSPACE_FISCAL_PREVIEW'=>'SHARED_FISCAL',
            'HISTORICAL_FISCAL_PREVIEW'=>'HISTORICAL_FISCAL','HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW'=>'HISTORICAL_RECEIPT',default=>'UC023'
        };
        $flag=self::flag($mode);
        if(getenv($flag)!=='1'||($preview['execution_available']??null)!==true)return null;
        $selection=ManualInvoiceEnrollmentSelection::resolve($session,$actor,$search,$scope);
        $expected=match($mode){
            'UC004'=>['action','command_id','anchor','billing','fingerprint'],
            'SHARED_FISCAL'=>['action','command_id','anchor','collection','billing','fingerprint','payer_document'],
            'HISTORICAL_RECEIPT'=>['action','command_id','anchor','reference','fingerprint'],
            'HISTORICAL_FISCAL'=>['action','command_id','anchor','collection','billing','fingerprint'],
            default=>['action','command_id','anchor','collection','billing','fingerprint','fiscal_fingerprint','uuid_operation']
        };
        $actions=match($mode){
            'UC004'=>['CONFIRM_WORKSPACE_UC004'],'SHARED_FISCAL'=>['CONFIRM_SHARED_WORKSPACE_FISCAL'],
            'HISTORICAL_RECEIPT'=>['CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT'],
            'HISTORICAL_FISCAL'=>['CONFIRM_HISTORICAL_FISCAL'],
            default=>['CONFIRM_WORKSPACE_FIRST_MANUAL','CONFIRM_WORKSPACE_LATER_MANUAL']
        };
        if(!is_array($candidate)||!ManualLinkedCollectionSession::uuid($id)
            ||!in_array($candidate['action']??null,$actions,true)
            ||($candidate['command_id']??null)!==$id||($candidate['anchor']??null)!==$selection['root_id']
            ||array_keys($candidate)!==$expected)
            throw new RuntimeException('Proposta fiscal vinculada no vàlida',503);
        $choices=[];
        foreach(['GESTIO','CONTACT'] as $destination){
            $hash=$preview['mail_previews'][$destination]['fingerprint']??null;
            if(is_string($hash)&&preg_match('/^[a-f0-9]{64}$/D',$hash))$choices[$destination]=$hash;
        }
        if($mode!=='HISTORICAL_RECEIPT'&&!isset($choices['GESTIO']))throw new RuntimeException('Falta previsualització del correu de factura',503);
        $session[self::SLOT]=['actor'=>$actor,'search'=>$search,'scope'=>$scope,'id'=>$id,
            'payload'=>$candidate,'mail_choices'=>$choices,'mode'=>$mode,'state'=>'PREPARED','at'=>time()];
        return $id;
    }

    public static function reserve(array &$session,string $actor,string $id,string $mode='UC023',?string $destination=null):array
    {
        $entry=$session[self::SLOT]??null;
        $flag=self::flag($mode);
        if(getenv($flag)!=='1'||!ManualLinkedCollectionSession::uuid($id)
            ||!is_array($entry)||($entry['mode']??'UC023')!==$mode||($entry['actor']??null)!==$actor||($entry['id']??null)!==$id
            ||($entry['state']??null)!=='PREPARED'||!is_int($entry['at']??null)
            ||$entry['at']>time()||time()-$entry['at']>self::TTL||!is_array($entry['payload']??null))
            throw new RuntimeException('Comanda fiscal caducada o ja enviada. Consulta el resultat.',409);
        if(ManualLinkedCollectionSession::pending($session,$actor)!==null)
            throw new RuntimeException('Hi ha un cobrament anterior pendent de recuperar.',409);
        ManualInvoiceEnrollmentSelection::resolve($session,$actor,$entry['search'],$entry['scope']);
        if($mode==='HISTORICAL_RECEIPT'){
            if($destination!==null)throw new RuntimeException('La conciliació no emet una factura ni un correu',422);
            $session[self::SLOT]['state']='DISPATCHED';unset($session[self::SLOT]['payload']);
            return $entry['payload']+['confirmed'=>true];
        }
        $fingerprint=$entry['mail_choices'][$destination??'']??null;
        if(!is_string($fingerprint))throw new RuntimeException('Selecciona el destinatari del correu abans d’emetre',422);
        $session[self::SLOT]['state']='DISPATCHED';
        unset($session[self::SLOT]['payload']);
        $delivery=['destination'=>$destination,'fingerprint'=>$fingerprint];
        if($mode==='SHARED_FISCAL'){
            $payload=$entry['payload'];$payer=$payload['payer_document'];unset($payload['payer_document']);
            return $payload+['delivery'=>$delivery,'payer_document'=>$payer,'confirmed'=>true];
        }
        return $entry['payload']+['confirmed'=>true,'delivery'=>$delivery];
    }

    public static function pending(array $session,string $actor,?string $mode=null):?string
    {
        $e=$session[self::SLOT]??null;
        return is_array($e)&&($mode===null||($e['mode']??'UC023')===$mode)&&($e['actor']??null)===$actor&&($e['state']??null)==='DISPATCHED'
            &&ManualLinkedCollectionSession::uuid($e['id']??null)?$e['id']:null;
    }

    public static function reconcile(array &$session,string $actor,array $status):void
    {
        $mode=match($status['status']??null){'UC004_COMMITTED'=>'UC004','SHARED_FISCAL_COMMITTED'=>'SHARED_FISCAL','HISTORICAL_RECEIPT_COMMITTED'=>'HISTORICAL_RECEIPT','HISTORICAL_FISCAL_COMMITTED'=>'HISTORICAL_FISCAL',default=>'UC023'};
        $id=self::pending($session,$actor,$mode);
        if($id!==null&&($status['command_id']??null)===$id&&($status['status']??null)===$mode.'_COMMITTED'
            &&($status['can_repeat']??null)===false)unset($session[self::SLOT]);
    }
}
